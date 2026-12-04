<?php

declare(strict_types=1);

namespace Datamints\Analytics\Middleware;

use Datamints\Analytics\Configuration\EngagementSettings;
use Datamints\Analytics\Domain\Repository\EngagementRepository;
use Datamints\Analytics\Engagement\CollectPayload;
use Datamints\Analytics\Service\BotDetectionService;
use Datamints\Analytics\Service\VisitorHashService;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Datamints\Analytics\RateLimiter\RateLimitStorage;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\Clock\SystemClock;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Public beacon endpoint (POST <site base>/_analytics/collect). Untrusted input:
 * it only ever enriches existing pageview rows and always answers 204.
 */
class CollectMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const ENDPOINT_PATH = '/_analytics/collect';
    private const MAX_EVENTS_PER_PAGEVIEW = 20;
    private const MATCH_TOLERANCE_SECONDS = 10;
    private const DEFAULT_MAX_EVENT_TYPES = 50;

    private ClockInterface $clock;

    public function __construct(
        private readonly VisitorHashService $visitorHashService,
        private readonly BotDetectionService $botDetectionService,
        private readonly EngagementRepository $engagementRepository,
        private readonly RateLimitStorage $rateLimitStorage,
        ?ClockInterface $clock = null,
        private readonly int $visitorLimit = 30,
        private readonly int $ipLimit = 300
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !$this->matchesPath($request, $site)) {
            return $handler->handle($request);
        }

        try {
            $this->collect($request, $site);
        } catch (\Throwable $exception) {
            $this->logger?->error('Analytics collect failed: ' . $exception->getMessage(), ['exception' => $exception]);
        }

        return new Response('php://temp', 204);
    }

    /**
     * Public path of the beacon endpoint for a site (relative to the host).
     */
    public static function endpointPath(Site $site): string
    {
        return rtrim($site->getBase()->getPath(), '/') . self::ENDPOINT_PATH;
    }

    private function matchesPath(ServerRequestInterface $request, Site $site): bool
    {
        $expected = self::endpointPath($site);

        return $request->getUri()->getPath() === $expected;
    }

    private function collect(ServerRequestInterface $request, Site $site): void
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return;
        }

        $settings = EngagementSettings::fromSite($site);
        if (!$settings->enabled) {
            return;
        }

        if (!empty($GLOBALS['BE_USER']->user['uid'] ?? null)) {
            return;
        }

        $userAgent = $request->getHeaderLine('User-Agent');
        if ($this->botDetectionService->isBot($userAgent)) {
            return;
        }

        $fetchSite = $request->getHeaderLine('Sec-Fetch-Site');
        if ($fetchSite !== '' && $fetchSite !== 'same-origin') {
            return;
        }

        if (!$this->originMatchesSite($request, $site)) {
            return;
        }

        $payload = CollectPayload::fromJson($this->readBody($request));
        if ($payload === null) {
            return;
        }

        $normalizedParams = $request->getAttribute('normalizedParams');
        $ip = $normalizedParams !== null
            ? $normalizedParams->getRemoteAddress()
            : (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $siteIdentifier = $site->getIdentifier();

        $now = $this->clock->now()->getTimestamp();
        $loadTime = $now - (int)ceil($payload->sinceLoadMs / 1000);
        // Same hash as the pageview: derived from the load time, server timezone.
        $hash = $this->visitorHashService->hash($ip, $userAgent, $siteIdentifier, (new \DateTimeImmutable('@' . $loadTime))->setTimezone(new \DateTimeZone(date_default_timezone_get())));

        // Both limits must accept; no raw IP is used as key.
        $ipKey = $siteIdentifier . ':' . $this->visitorHashService->stableHash($ip, '', $siteIdentifier);
        if (
            !$this->limiter($this->visitorLimit)->create($siteIdentifier . ':' . $hash)->consume(1)->isAccepted()
            || !$this->limiter($this->ipLimit)->create($ipKey)->consume(1)->isAccepted()
        ) {
            return;
        }

        $eventUid = $this->engagementRepository->findMatchingEventUid(
            $siteIdentifier,
            $payload->pageId,
            $payload->languageId,
            $hash,
            $loadTime - self::MATCH_TOLERANCE_SECONDS,
            $loadTime + self::MATCH_TOLERANCE_SECONDS
        );
        if ($eventUid === null) {
            return;
        }

        // A matched beacon marks the view as measured. Time and scroll depth are
        // only written if the engagement module is on (then 0 is a real value).
        if (in_array('engagement', $settings->modules, true)) {
            $this->engagementRepository->applyEngagement($eventUid, $payload->engagedMs, $payload->maxScroll);
        } else {
            $this->engagementRepository->markBeaconMatched($eventUid);
        }

        if (in_array('events', $settings->modules, true)) {
            $this->storeEvents($payload, $settings, $siteIdentifier, $eventUid, $now);
        }
    }

    private function limiter(int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory([
            'id' => 'analytics-collect-' . $limit,
            'policy' => 'fixed_window',
            'limit' => $limit,
            'interval' => '1 minute',
        ], $this->rateLimitStorage);
    }

    private function storeEvents(
        CollectPayload $payload,
        EngagementSettings $settings,
        string $siteIdentifier,
        int $eventUid,
        int $now
    ): void {
        if ($payload->events === []) {
            return;
        }
        $free = self::MAX_EVENTS_PER_PAGEVIEW - $this->engagementRepository->countCustomEventsForEvent($eventUid);
        $maxTypes = $settings->maxEventTypesPerDay < 1 ? self::DEFAULT_MAX_EVENT_TYPES : $settings->maxEventTypesPerDay;
        $dayStart = intdiv($now, 86400) * 86400;

        foreach ($payload->events as [$category, $name]) {
            if ($free <= 0) {
                return;
            }
            if (
                !$this->engagementRepository->isKnownEventTypeSince($siteIdentifier, $dayStart, $category, $name)
                && $this->engagementRepository->countDistinctEventTypesSince($siteIdentifier, $dayStart) >= $maxTypes
            ) {
                continue;
            }
            $this->engagementRepository->insertCustomEvent($eventUid, $siteIdentifier, $category, $name, $now);
            $free--;
        }
    }

    private function originMatchesSite(ServerRequestInterface $request, Site $site): bool
    {
        $source = $request->getHeaderLine('Origin');
        if ($source === '') {
            $source = $request->getHeaderLine('Referer');
        }
        $parts = parse_url($source);
        $sourceHost = strtolower((string)($parts['host'] ?? ''));
        if ($sourceHost === '') {
            return false;
        }
        $base = $site->getBase();
        $siteHost = $base->getHost() !== '' ? $base->getHost() : $request->getUri()->getHost();
        $siteScheme = $base->getHost() !== '' ? $base->getScheme() : $request->getUri()->getScheme();
        $sitePort = $base->getHost() !== '' ? $base->getPort() : $request->getUri()->getPort();

        return $sourceHost === strtolower($siteHost)
            && $this->effectivePort($parts['scheme'] ?? '', $parts['port'] ?? null)
                === $this->effectivePort($siteScheme, $sitePort);
    }

    private function effectivePort(string $scheme, ?int $port): int
    {
        return $port ?? (strtolower($scheme) === 'http' ? 80 : 443);
    }

    private function readBody(ServerRequestInterface $request): string
    {
        $limit = CollectPayload::MAX_BODY_BYTES + 1;
        $stream = $request->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (strlen($body) < $limit && !$stream->eof()) {
            $chunk = $stream->read($limit - strlen($body));
            if ($chunk === '') {
                break;
            }
            $body .= $chunk;
        }

        return $body;
    }
}
