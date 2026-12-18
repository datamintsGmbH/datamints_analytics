<?php

declare(strict_types=1);

namespace Datamints\Analytics\Middleware;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Domain\Repository\EventRepository;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Service\BotDetectionService;
use Datamints\Analytics\Service\BrowserClassifier;
use Datamints\Analytics\Service\DeviceTypeClassifier;
use Datamints\Analytics\Service\ReferrerClassifier;
use Datamints\Analytics\Service\VisitorHashService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;

class TrackingMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private VisitorHashService $visitorHashService;

    private BotDetectionService $botDetectionService;

    private DeviceTypeClassifier $deviceTypeClassifier;

    private BrowserClassifier $browserClassifier;

    private ReferrerClassifier $referrerClassifier;

    private ContentContextResolverRegistry $contentContextResolverRegistry;

    private EventRepository $eventRepository;

    private PageRepository $pageRepository;

    public function __construct(
        VisitorHashService $visitorHashService,
        BotDetectionService $botDetectionService,
        DeviceTypeClassifier $deviceTypeClassifier,
        BrowserClassifier $browserClassifier,
        ReferrerClassifier $referrerClassifier,
        ContentContextResolverRegistry $contentContextResolverRegistry,
        EventRepository $eventRepository,
        PageRepository $pageRepository
    ) {
        $this->visitorHashService = $visitorHashService;
        $this->botDetectionService = $botDetectionService;
        $this->deviceTypeClassifier = $deviceTypeClassifier;
        $this->browserClassifier = $browserClassifier;
        $this->referrerClassifier = $referrerClassifier;
        $this->contentContextResolverRegistry = $contentContextResolverRegistry;
        $this->eventRepository = $eventRepository;
        $this->pageRepository = $pageRepository;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $this->track($request);
        } catch (\Throwable $exception) {
            if ($this->logger !== null) {
                $this->logger->error('Analytics tracking failed: ' . $exception->getMessage());
            }
        }

        return $handler->handle($request);
    }

    private function track(ServerRequestInterface $request): void
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return;
        }

        $settings = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration());
        if (!$settings->enabled) {
            return;
        }

        if (!empty($GLOBALS['BE_USER']->user['uid'] ?? null)) {
            return;
        }

        $routing = $request->getAttribute('routing');
        if (!$routing instanceof PageArguments) {
            return;
        }

        $pageId = $routing->getPageId();
        if (in_array($pageId, $settings->excludePageIds, true)) {
            return;
        }

        if (in_array($this->pageRepository->getDoktype($pageId), $settings->excludeDoktypes, true)) {
            return;
        }

        $userAgent = $request->getHeaderLine('User-Agent');
        $isBot = $this->botDetectionService->isBot($userAgent);

        $now = new \DateTimeImmutable('now');
        $currentHost = (string)$request->getUri()->getHost();
        $utmSource = $request->getQueryParams()['utm_source'] ?? null;
        $referrer = $this->referrerClassifier->classify(
            $request->getHeaderLine('Referer') ?: null,
            $currentHost,
            is_string($utmSource) ? $utmSource : null
        );
        [$contentNamespace, $contentIdentifier] = $this->contentContextResolverRegistry->extractContext($routing);
        $normalizedParams = $request->getAttribute('normalizedParams');
        $ip = $normalizedParams !== null ? $normalizedParams->getRemoteAddress() : ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $language = $request->getAttribute('language');

        $this->eventRepository->insertEvent([
            'request_time' => $now->getTimestamp(),
            'site_identifier' => $site->getIdentifier(),
            'page_id' => $pageId,
            'language_uid' => $language !== null ? $language->getLanguageId() : 0,
            'url_path' => (string)$request->getUri()->getPath(),
            'visitor_hash' => $this->visitorHashService->hash($ip, $userAgent, $site->getIdentifier(), $now),
            'stable_visitor_hash' => $this->visitorHashService->stableHash($ip, $userAgent, $site->getIdentifier()),
            'referrer_host' => $referrer['host'],
            'referrer_type' => $referrer['type'],
            'device_type' => $this->deviceTypeClassifier->classify($userAgent),
            'browser' => $this->browserClassifier->classify($userAgent),
            'content_namespace' => $contentNamespace,
            'content_identifier' => $contentIdentifier,
            'is_bot' => $isBot ? 1 : 0,
        ]);
    }
}
