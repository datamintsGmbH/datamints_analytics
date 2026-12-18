<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Middleware;

use Datamints\Analytics\ExportApi\ExportApiAccess;
use Datamints\Analytics\Middleware\ExportApiMiddleware;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ExportApiMiddlewareTest extends FunctionalTestCase
{
    private const IP = '203.0.113.5';

    protected array $coreExtensionsToLoad = ['dashboard', 'scheduler'];
    protected array $testExtensionsToLoad = ['typo3conf/ext/datamints_analytics'];

    private function site(string $base = 'https://www.example.com/'): Site
    {
        return new Site('main', 1, ['base' => $base]);
    }

    private function access(): ExportApiAccess
    {
        return $this->get(ExportApiAccess::class);
    }

    private function request(
        ?string $token,
        string $query = 'from=2026-01-01&to=2026-01-03',
        string $method = 'GET',
        string $ip = self::IP,
        string $path = '/_analytics/api/v1/days',
        string $scheme = 'https'
    ): ServerRequestInterface {
        $request = $this->withNormalizedParams(
            new ServerRequest($scheme . '://www.example.com' . $path . '?' . $query, $method, 'php://temp', [], [
                'REMOTE_ADDR' => $ip,
                'HTTPS' => $scheme === 'https' ? 'on' : 'off',
            ])
        )->withAttribute('site', $this->site());
        parse_str($query, $params);
        $request = $request->withQueryParams($params);
        if ($token !== null) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $token);
        }

        return $request;
    }

    /**
     * Like the TYPO3 request bootstrap: the production path reads scheme and client IP from normalizedParams.
     */
    private function withNormalizedParams(ServerRequestInterface $request, ?array $sysConfig = null): ServerRequestInterface
    {
        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request, $sysConfig));
    }

    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response('php://temp', 200, ['X-Passed' => '1']);
            }
        };
    }

    /** @var list<string> */
    private array $logs = [];

    private function subject(): ExportApiMiddleware
    {
        $subject = $this->get(ExportApiMiddleware::class);
        $this->logs = [];
        $logs = &$this->logs;
        $subject->setLogger(new class($logs) extends AbstractLogger {
            public function __construct(private array &$logs) {}
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logs[] = $level . ' ' . $message . ' ' . json_encode($context);
            }
        });

        return $subject;
    }

    private function call(ServerRequestInterface $request, ?ExportApiMiddleware $subject = null): ResponseInterface
    {
        return ($subject ?? $this->subject())->process($request, $this->handler());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->get(CacheManager::class)->getCache('datamints_analytics_ratelimit')->flush();
    }

    #[Test]
    public function isAutowiredAndOrderedInFrontendStack(): void
    {
        self::assertInstanceOf(ExportApiMiddleware::class, $this->get(ExportApiMiddleware::class));
        $keys = array_reverse(array_keys($this->get(\TYPO3\CMS\Core\Http\MiddlewareStackResolver::class)->resolve('frontend')->getArrayCopy()));
        $own = array_search('datamints/analytics/export-api', $keys, true);
        self::assertNotFalse($own);
        self::assertGreaterThan(array_search('typo3/cms-frontend/authentication', $keys, true), $own);
        self::assertLessThan(array_search('typo3/cms-frontend/page-resolver', $keys, true), $own);
    }

    #[Test]
    public function passesThroughWhenDisabled(): void
    {
        $response = $this->call($this->request('whatever'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('1', $response->getHeaderLine('X-Passed'));
    }

    #[Test]
    public function passesThroughOtherPaths(): void
    {
        $this->access()->enable('main', 'tester');
        $response = $this->call($this->request('x', path: '/news'));
        self::assertSame('1', $response->getHeaderLine('X-Passed'));
    }

    #[Test]
    public function returnsDataWithValidToken(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $response = $this->call($this->request($token));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, json_decode((string)$response->getBody(), true)['api_version']);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'));
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $state = $this->access()->get('main');
        self::assertNotNull($state->lastAccessAt);
        self::assertSame(self::IP, $state->lastAccessIp);
    }

    #[Test]
    public function acceptsLowercaseSchemeAndServerParamFallback(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $request = $this->request($token)->withHeader('Authorization', 'bearer ' . $token);
        self::assertSame(200, $this->call($request)->getStatusCode());

        $request = (new ServerRequest('https://www.example.com/_analytics/api/v1/days?from=2026-01-01&to=2026-01-01', 'GET', 'php://temp', [], [
            'REMOTE_ADDR' => self::IP,
            'HTTPS' => 'on',
            'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]))->withAttribute('site', $this->site())->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01']);
        self::assertSame(200, $this->call($this->withNormalizedParams($request))->getStatusCode());
    }

    #[Test]
    public function fallbacksWithoutNormalizedParamsStillWork(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $request = $this->request($token)->withAttribute('normalizedParams', null);
        self::assertSame(200, $this->call($request)->getStatusCode());
        self::assertSame(403, $this->call($this->request($token, scheme: 'http')->withAttribute('normalizedParams', null))->getStatusCode());
    }

    #[Test]
    public function httpsIsDecidedByNormalizedParamsNotUriScheme(): void
    {
        $token = $this->access()->enable('main', 'tester');
        // URI says http, server params say https (e.g. TLS terminated by the web server): accepted.
        $request = $this->withNormalizedParams(
            (new ServerRequest('http://www.example.com/_analytics/api/v1/days', 'GET', 'php://temp', [], ['REMOTE_ADDR' => self::IP, 'HTTPS' => 'on']))
                ->withAttribute('site', $this->site())
                ->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01'])
                ->withHeader('Authorization', 'Bearer ' . $token)
        );
        self::assertSame(200, $this->call($request)->getStatusCode());
        // URI says https, server params say plain http: rejected.
        $request = $this->withNormalizedParams(
            (new ServerRequest('https://www.example.com/_analytics/api/v1/days', 'GET', 'php://temp', [], ['REMOTE_ADDR' => self::IP, 'HTTPS' => 'off']))
                ->withAttribute('site', $this->site())
                ->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01'])
                ->withHeader('Authorization', 'Bearer ' . $token)
        );
        self::assertSame(403, $this->call($request)->getStatusCode());
    }

    #[Test]
    public function behindTrustedProxyUsesForwardedHttpsAndClientIp(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $this->access()->setAllowedIps('main', '198.51.100.7');
        $sys = ['reverseProxyIP' => '10.0.0.1', 'reverseProxyHeaderMultiValue' => 'first', 'reverseProxySSL' => '10.0.0.1'];
        $proxied = function (string $clientIp, string $remote = '10.0.0.1') use ($token, $sys): ServerRequestInterface {
            return $this->withNormalizedParams(
                (new ServerRequest('http://www.example.com/_analytics/api/v1/days', 'GET', 'php://temp', [], [
                    'REMOTE_ADDR' => $remote,
                    'HTTP_X_FORWARDED_FOR' => $clientIp,
                ]))
                    ->withAttribute('site', $this->site())
                    ->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01'])
                    ->withHeader('Authorization', 'Bearer ' . $token),
                $sys
            );
        };
        // Trusted proxy, forwarded client is on the allow list, connection counts as HTTPS.
        self::assertSame(200, $this->call($proxied('198.51.100.7'))->getStatusCode());
        // The proxy's own address is not what the allow list is checked against.
        self::assertSame(403, $this->call($proxied('203.0.113.77'))->getStatusCode());
        // An untrusted peer cannot spoof X-Forwarded-For (and is plain http).
        self::assertSame(403, $this->call($proxied('198.51.100.7', '192.0.2.9'))->getStatusCode());
    }

    #[Test]
    public function failureLockKeyUsesForwardedClientIp(): void
    {
        $this->access()->enable('main', 'tester');
        $sys = ['reverseProxyIP' => '10.0.0.1', 'reverseProxyHeaderMultiValue' => 'first', 'reverseProxySSL' => '10.0.0.1'];
        $attempt = fn(string $clientIp): ResponseInterface => $this->call($this->withNormalizedParams(
            (new ServerRequest('http://www.example.com/_analytics/api/v1/days', 'GET', 'php://temp', [], [
                'REMOTE_ADDR' => '10.0.0.1',
                'HTTP_X_FORWARDED_FOR' => $clientIp,
            ]))
                ->withAttribute('site', $this->site())
                ->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01'])
                ->withHeader('Authorization', 'Bearer wrong'),
            $sys
        ));
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(401, $attempt('203.0.113.50')->getStatusCode());
        }
        self::assertSame(429, $attempt('203.0.113.50')->getStatusCode());
        // A different client behind the same proxy is not locked.
        self::assertSame(401, $attempt('203.0.113.51')->getStatusCode());
    }

    #[Test]
    public function rejectsTokenInQuery(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $response = $this->call($this->request(null, 'from=2026-01-01&to=2026-01-03&token=' . $token . '&access_token=' . $token));
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function rejectsMalformedAuthorizationHeader(): void
    {
        $token = $this->access()->enable('main', 'tester');
        foreach (['Basic ' . $token, 'Bearer', 'Bearer  ' . $token . ' x', $token] as $value) {
            $response = $this->call($this->request(null)->withHeader('Authorization', $value));
            self::assertSame(401, $response->getStatusCode(), $value);
        }
    }

    #[Test]
    public function rejectsWrongToken(): void
    {
        $this->access()->enable('main', 'tester');
        $response = $this->call($this->request('wrong'));
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Unauthorized', json_decode((string)$response->getBody(), true)['error']);
    }

    #[Test]
    public function rejectsPost(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $response = $this->call($this->request($token, method: 'POST'));
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    #[Test]
    public function rejectsHttp(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $response = $this->call($this->request($token, scheme: 'http'));
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('HTTPS required', json_decode((string)$response->getBody(), true)['error']);
    }

    #[Test]
    public function rejectsIpOutsideList(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $this->access()->setAllowedIps('main', '198.51.100.0/24');
        self::assertSame(403, $this->call($this->request($token))->getStatusCode());
        self::assertSame(200, $this->call($this->request($token, ip: '198.51.100.7'))->getStatusCode());
    }

    #[Test]
    public function locksAfterTenFailures(): void
    {
        $token = $this->access()->enable('main', 'tester');
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(401, $this->call($this->request('wrong' . $i))->getStatusCode());
        }
        $locked = $this->call($this->request('wrong'));
        self::assertSame(429, $locked->getStatusCode());
        self::assertGreaterThan(0, (int)$locked->getHeaderLine('Retry-After'));
        // Even the valid token is refused from the locked IP ...
        self::assertSame(429, $this->call($this->request($token))->getStatusCode());
        // ... but not from another one.
        self::assertSame(200, $this->call($this->request($token, ip: '203.0.113.99'))->getStatusCode());
    }

    #[Test]
    public function successLimitIsPerSite(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $subject = new ExportApiMiddleware(
            $this->get(ExportApiAccess::class),
            $this->get(\Datamints\Analytics\ExportApi\ExportDataBuilder::class),
            $this->get(\Datamints\Analytics\RateLimiter\RateLimitStorage::class),
            $this->get(\Datamints\Analytics\Service\VisitorHashService::class),
            null,
            10,
            2
        );
        self::assertSame(200, $this->call($this->request($token), $subject)->getStatusCode());
        self::assertSame(200, $this->call($this->request($token), $subject)->getStatusCode());
        $limited = $this->call($this->request($token), $subject);
        self::assertSame(429, $limited->getStatusCode());
        self::assertNotSame('', $limited->getHeaderLine('Retry-After'));
    }

    #[Test]
    public function rejectsBadRange(): void
    {
        $token = $this->access()->enable('main', 'tester');
        foreach ([
            'from=2026-01-05&to=2026-01-01',
            'from=2026-01-01&to=2026-02-01',
            'from=01.01.2026&to=2026-01-03',
            'from=2026-02-30&to=2026-03-01',
            'from=2026-01-01',
            'from[]=2026-01-01&to=2026-01-02',
        ] as $query) {
            self::assertSame(400, $this->call($this->request($token, $query))->getStatusCode(), $query);
        }
        // exactly 31 days is fine
        self::assertSame(200, $this->call($this->request($token, 'from=2026-01-01&to=2026-01-31'))->getStatusCode());
    }

    #[Test]
    public function logDoesNotContainToken(): void
    {
        $this->access()->enable('main', 'tester');
        $subject = $this->subject();
        $this->call($this->request('secret123'), $subject);
        $this->call($this->request(null, 'from=2026-01-01&to=2026-01-03&token=secret123'), $subject);
        self::assertNotEmpty($this->logs);
        self::assertStringContainsString('invalid token', $this->logs[0]);
        self::assertStringContainsString(self::IP, $this->logs[0]);
        self::assertStringNotContainsString('secret123', implode("\n", $this->logs));
    }

    #[Test]
    public function disableTakesEffectImmediately(): void
    {
        $token = $this->access()->enable('main', 'tester');
        self::assertSame(200, $this->call($this->request($token))->getStatusCode());
        $this->access()->disable('main');
        self::assertSame('1', $this->call($this->request($token))->getHeaderLine('X-Passed'));
    }

    #[Test]
    public function rotatedTokenInvalidatesOldOne(): void
    {
        $old = $this->access()->enable('main', 'tester');
        $new = $this->access()->rotate('main', 'tester');
        self::assertSame(401, $this->call($this->request($old))->getStatusCode());
        self::assertSame(200, $this->call($this->request($new))->getStatusCode());
    }

    #[Test]
    public function hostLessSiteReturnsAbsoluteUrlsFromRequestOrigin(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $day = 1_767_225_600; // 2026-01-01 UTC
        $connection = $this->get(\TYPO3\CMS\Core\Database\ConnectionPool::class);
        $connection->getConnectionForTable('tx_analytics_summary_site')->insert('tx_analytics_summary_site', ['day' => $day, 'site_identifier' => 'main', 'pageviews' => 1]);
        $connection->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', ['day' => $day, 'site_identifier' => 'main', 'page_id' => 12, 'language_uid' => 0, 'url_path' => '/kontakt', 'pageviews' => 1]);
        $this->get(\TYPO3\CMS\Core\Registry::class)->set('datamints_analytics', \Datamints\Analytics\Service\AggregationState::registryKey('main'), $day + 86400);

        $request = $this->request($token, 'from=2026-01-01&to=2026-01-01')->withAttribute('site', $this->site('/'));
        $response = $this->call($request);

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode((string)$response->getBody(), true);
        self::assertSame('https://www.example.com/', $data['base']);
        self::assertSame('https://www.example.com/kontakt', $data['days'][0]['pages'][0]['url']);
    }

    #[Test]
    public function invalidUtf8InDataDoesNotEscapeAsException(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $builder = new class(
            $this->get(\TYPO3\CMS\Core\Database\ConnectionPool::class),
            $this->get(\Datamints\Analytics\Domain\Repository\SummaryRepository::class),
            $this->get(\Datamints\Analytics\Service\AggregationState::class),
            $this->get(\Datamints\Analytics\ContentContext\ContentContextResolverRegistry::class),
        ) extends \Datamints\Analytics\ExportApi\ExportDataBuilder {
            public function build(Site $site, \DateTimeImmutable $from, \DateTimeImmutable $to, ?string $requestOrigin = null): array
            {
                return ['days' => [['pages' => [['title' => "Bad \xB1 title"]]]]];
            }
        };
        $subject = new ExportApiMiddleware($this->access(), $builder, $this->get(\Datamints\Analytics\RateLimiter\RateLimitStorage::class), $this->get(\Datamints\Analytics\Service\VisitorHashService::class));

        $response = $this->call($this->request($token), $subject);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("Bad \u{FFFD} title", json_decode((string)$response->getBody(), true)['days'][0]['pages'][0]['title']);
    }

    #[Test]
    public function rejectsBearerTokenWithTrailingNewline(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $request = (new ServerRequest('https://www.example.com/_analytics/api/v1/days?from=2026-01-01&to=2026-01-01', 'GET', 'php://temp', [], [
            'REMOTE_ADDR' => self::IP,
            'HTTPS' => 'on',
            'HTTP_AUTHORIZATION' => "Bearer " . $token . "\n",
        ]))->withAttribute('site', $this->site())->withQueryParams(['from' => '2026-01-01', 'to' => '2026-01-01']);

        self::assertSame(401, $this->call($this->withNormalizedParams($request))->getStatusCode());
    }

    #[Test]
    public function validTokenOverHttpLogsRotationWarningWithoutToken(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $subject = $this->subject();
        $response = $this->call($this->request($token, scheme: 'http'), $subject);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('HTTPS required', json_decode((string)$response->getBody(), true)['error']);
        self::assertCount(1, $this->logs);
        self::assertStringStartsWith('warning ', $this->logs[0]);
        self::assertStringContainsString('unencrypted', $this->logs[0]);
        self::assertStringContainsString('rotated', $this->logs[0]);
        self::assertStringNotContainsString($token, implode("\n", $this->logs));
    }

    #[Test]
    public function invalidTokenOverHttpLogsNoUnencryptedWarning(): void
    {
        $this->access()->enable('main', 'tester');
        $subject = $this->subject();
        $response = $this->call($this->request('wrong-token', scheme: 'http'), $subject);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], $this->logs);
        self::assertSame(403, $this->call($this->request(null, scheme: 'http'), $subject)->getStatusCode());
        self::assertSame([], $this->logs);
    }

    #[Test]
    public function builderFailureReturnsJson500AndLogsError(): void
    {
        $token = $this->access()->enable('main', 'tester');
        $builder = new class(
            $this->get(\TYPO3\CMS\Core\Database\ConnectionPool::class),
            $this->get(\Datamints\Analytics\Domain\Repository\SummaryRepository::class),
            $this->get(\Datamints\Analytics\Service\AggregationState::class),
            $this->get(\Datamints\Analytics\ContentContext\ContentContextResolverRegistry::class),
        ) extends \Datamints\Analytics\ExportApi\ExportDataBuilder {
            public function build(Site $site, \DateTimeImmutable $from, \DateTimeImmutable $to, ?string $requestOrigin = null): array
            {
                throw new \RuntimeException('boom');
            }
        };
        $subject = new ExportApiMiddleware($this->access(), $builder, $this->get(\Datamints\Analytics\RateLimiter\RateLimitStorage::class), $this->get(\Datamints\Analytics\Service\VisitorHashService::class));
        $this->logs = [];
        $logs = &$this->logs;
        $subject->setLogger(new class($logs) extends AbstractLogger {
            public function __construct(private array &$logs) {}
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logs[] = $level . ' ' . $message;
            }
        });

        $response = $this->call($this->request($token), $subject);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('Internal error', json_decode((string)$response->getBody(), true)['error']);
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertCount(1, $this->logs);
        self::assertStringStartsWith('error ', $this->logs[0]);
        self::assertStringContainsString('boom', $this->logs[0]);
        self::assertStringNotContainsString($token, $this->logs[0]);
    }
}
