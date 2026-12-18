<?php

declare(strict_types=1);

namespace Datamints\Analytics\Middleware;

use Datamints\Analytics\ExportApi\ExportApiAccess;
use Datamints\Analytics\ExportApi\ExportDataBuilder;
use Datamints\Analytics\RateLimiter\RateLimitStorage;
use Datamints\Analytics\Service\VisitorHashService;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use TYPO3\CMS\Core\Clock\SystemClock;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Token protected JSON export (GET <site base>/_analytics/api/v1/days?from=&to=).
 * Off by default: without an access entry for the site the request is passed on untouched.
 */
class ExportApiMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const ENDPOINT_PATH = '/_analytics/api/v1/days';
    private const MAX_DAYS = 31;

    private ClockInterface $clock;

    public function __construct(
        private readonly ExportApiAccess $access,
        private readonly ExportDataBuilder $dataBuilder,
        private readonly RateLimitStorage $rateLimitStorage,
        private readonly VisitorHashService $visitorHashService,
        ?ClockInterface $clock = null,
        private readonly int $failureLimit = 10,
        private readonly int $successLimit = 120
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    public static function endpointPath(Site $site): string
    {
        return rtrim($site->getBase()->getPath(), '/') . self::ENDPOINT_PATH;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $request->getUri()->getPath() !== self::endpointPath($site)) {
            return $handler->handle($request);
        }
        $siteIdentifier = $site->getIdentifier();
        $state = $this->access->get($siteIdentifier);
        if ($state === null) {
            return $handler->handle($request);
        }

        if (strtoupper($request->getMethod()) !== 'GET') {
            return $this->error(405, 'Method not allowed', ['Allow' => 'GET']);
        }
        if (!$this->isHttps($request) && !Environment::getContext()->isDevelopment()) {
            $plainToken = $this->extractToken($request);
            if ($plainToken !== null && $this->access->verify($siteIdentifier, $plainToken)) {
                // Never log the token itself.
                $this->logger?->warning('Analytics export API: a valid token was sent over unencrypted HTTP and should be rotated', [
                    'site' => $siteIdentifier,
                    'ip' => $this->remoteAddress($request),
                ]);
            }

            return $this->error(403, 'HTTPS required');
        }

        $ip = $this->remoteAddress($request);
        if ($state->allowedIps !== '' && !GeneralUtility::cmpIP($ip, $state->allowedIps)) {
            $this->reject($siteIdentifier, $ip, 'ip not allowed');
            return $this->error(403, 'Forbidden');
        }

        // Failure counter per site and hashed IP (never the raw IP in the cache). Checked before
        // the token is compared so a locked client cannot keep guessing.
        $failureKey = $siteIdentifier . ':' . $this->visitorHashService->stableHash($ip, '', $siteIdentifier);
        $failureLimiter = $this->limiter('failure', $this->failureLimit)->create($failureKey);
        $peek = $failureLimiter->consume(0);
        if ($peek->getRemainingTokens() <= 0) {
            $this->reject($siteIdentifier, $ip, 'locked');
            return $this->tooManyRequests($peek->getRetryAfter());
        }

        $token = $this->extractToken($request);
        if ($token === null) {
            $failureLimiter->consume(1);
            $this->reject($siteIdentifier, $ip, 'missing token');
            return $this->error(401, 'Unauthorized', ['WWW-Authenticate' => 'Bearer']);
        }
        if (!$this->access->verify($siteIdentifier, $token)) {
            $failureLimiter->consume(1);
            $this->reject($siteIdentifier, $ip, 'invalid token');
            return $this->error(401, 'Unauthorized', ['WWW-Authenticate' => 'Bearer']);
        }

        $success = $this->limiter('success', $this->successLimit)->create($siteIdentifier)->consume(1);
        if (!$success->isAccepted()) {
            return $this->tooManyRequests($success->getRetryAfter());
        }

        $range = $this->parseRange($request);
        if ($range === null) {
            return $this->error(400, 'Invalid or missing from/to (format Y-m-d, from <= to, max ' . self::MAX_DAYS . ' days)');
        }

        $this->access->recordAccess($siteIdentifier, $token, $ip);

        try {
            return $this->json(200, $this->dataBuilder->build($site, $range[0], $range[1], $this->requestOrigin($request)));
        } catch (\Throwable $exception) {
            $this->logger?->error('Analytics export failed: ' . $exception->getMessage(), ['exception' => $exception]);
            return $this->error(500, 'Internal error');
        }
    }

    private function requestOrigin(ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        if ($normalizedParams !== null) {
            $host = rtrim($normalizedParams->getRequestHost(), '/');
            if (parse_url($host, PHP_URL_HOST) !== null) {
                return $host;
            }
        }
        $uri = $request->getUri();

        return $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
    }

    private function isHttps(ServerRequestInterface $request): bool
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        if ($normalizedParams !== null) {
            return $normalizedParams->isHttps();
        }

        return strtolower($request->getUri()->getScheme()) === 'https';
    }

    private function remoteAddress(ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams');

        return $normalizedParams !== null
            ? $normalizedParams->getRemoteAddress()
            : (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
    }

    /**
     * Only "Authorization: Bearer <token>" is accepted, never a query parameter.
     */
    private function extractToken(ServerRequestInterface $request): ?string
    {
        $server = $request->getServerParams();
        $header = $request->getHeaderLine('Authorization');
        if ($header === '') {
            $header = (string)($server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        }
        if (preg_match('/^bearer ([^\s]+)\z/i', $header, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    private function parseRange(ServerRequestInterface $request): ?array
    {
        $query = $request->getQueryParams();
        $from = $this->parseDate($query['from'] ?? null);
        $to = $this->parseDate($query['to'] ?? null);
        if ($from === null || $to === null || $from > $to) {
            return null;
        }
        if ((int)$from->diff($to)->days + 1 > self::MAX_DAYS) {
            return null;
        }

        return [$from, $to];
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function limiter(string $kind, int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory([
            'id' => 'analytics-export-' . $kind . '-' . $limit,
            'policy' => 'fixed_window',
            'limit' => $limit,
            'interval' => '1 hour',
        ], $this->rateLimitStorage);
    }

    private function reject(string $site, string $ip, string $reason): void
    {
        // Never log the received token.
        $this->logger?->warning('Analytics export API access rejected', ['site' => $site, 'ip' => $ip, 'reason' => $reason]);
    }

    private function tooManyRequests(\DateTimeImmutable $retryAfter): ResponseInterface
    {
        $seconds = max(1, $retryAfter->getTimestamp() - $this->clock->now()->getTimestamp());

        return $this->error(429, 'Too many requests', ['Retry-After' => (string)$seconds]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function error(int $status, string $message, array $headers = []): ResponseInterface
    {
        return $this->json($status, ['error' => $message], $headers);
    }

    /**
     * @param array<mixed> $data
     * @param array<string, string> $headers
     */
    private function json(int $status, array $data, array $headers = []): ResponseInterface
    {
        $response = new Response('php://temp', $status);
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        $response = $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
