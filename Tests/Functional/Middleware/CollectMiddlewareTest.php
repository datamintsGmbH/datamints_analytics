<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Middleware;

use Datamints\Analytics\Middleware\CollectMiddleware;
use Datamints\Analytics\Service\VisitorHashService;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class CollectMiddlewareTest extends FunctionalTestCase
{
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
    private const IP = '203.0.113.5';
    private const T = 1_800_000_000;

    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private function site(bool $enabled = true, int $maxTypes = 50, array $modules = ['engagement', 'events']): Site
    {
        return new Site('main', 1, [
            'base' => 'https://www.example.com/',
            'analytics' => ['enabled' => true],
        ], SiteSettings::create(new Settings([
            'analytics.engagement.enabled' => $enabled,
            'analytics.engagement.maxEventTypesPerDay' => $maxTypes,
            'analytics.engagement.modules' => $modules,
        ])));
    }

    private function request(array|string $body, array $headers = [], string $method = 'POST', string $path = '/_analytics/collect', ?Site $site = null): ServerRequestInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write(is_array($body) ? json_encode($body) : $body);
        $stream->rewind();
        $request = (new ServerRequest('https://www.example.com' . $path, $method, $stream, [], ['REMOTE_ADDR' => self::IP]))
            ->withAttribute('site', $site ?? $this->site())
            ->withHeader('User-Agent', self::UA)
            ->withHeader('Origin', 'https://www.example.com');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        return $request;
    }

    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response('php://temp', 200);
            }
        };
    }

    private string $originalTimezone = 'UTC';

    protected function setUp(): void
    {
        $this->originalTimezone = date_default_timezone_get();
        parent::setUp();
        $this->get(\TYPO3\CMS\Core\Cache\CacheManager::class)->getCache('datamints_analytics_ratelimit')->flush();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
        parent::tearDown();
    }

    private function subject(int $now = self::T, int $ipLimit = 300): CollectMiddleware
    {
        $clock = new class($now) implements ClockInterface {
            public function __construct(private int $now) {}
            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('@' . $this->now);
            }
        };
        return new CollectMiddleware(
            $this->get(VisitorHashService::class),
            $this->get(\Datamints\Analytics\Service\BotDetectionService::class),
            $this->get(\Datamints\Analytics\Domain\Repository\EngagementRepository::class),
            $this->get(\Datamints\Analytics\RateLimiter\RateLimitStorage::class),
            $clock,
            30,
            $ipLimit
        );
    }

    private function insertEvent(int $time, ?string $hash = null): int
    {
        // Like TrackingMiddleware: the daily salt follows the server timezone.
        $hash ??= $this->get(VisitorHashService::class)->hash(self::IP, self::UA, 'main', $this->localTime($time));
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $connection->insert('tx_analytics_event', [
            'request_time' => $time,
            'site_identifier' => 'main',
            'page_id' => 8,
            'language_uid' => 0,
            'visitor_hash' => $hash,
            'is_bot' => 0,
        ]);
        return (int)$connection->lastInsertId();
    }

    private function localTime(int $timestamp): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    private function row(int $uid): array
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event')
            ->select(['*'], 'tx_analytics_event', ['uid' => $uid])->fetchAssociative();
    }

    private function rows(string $table): int
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)->count('*', $table, []);
    }

    private function process(ServerRequestInterface $request, ?CollectMiddleware $subject = null): ResponseInterface
    {
        return ($subject ?? $this->subject())->process($request, $this->handler());
    }

    private function beacon(array $overrides = []): array
    {
        return $overrides + ['p' => 8, 'l' => 0, 't' => 5000, 'd' => 6000, 's' => 40, 'e' => []];
    }

    #[Test]
    public function isAutowiredAndOrderedInFrontendStack(): void
    {
        self::assertInstanceOf(CollectMiddleware::class, $this->get(CollectMiddleware::class));
        $stack = $this->get(\TYPO3\CMS\Core\Http\MiddlewareStackResolver::class)->resolve('frontend');
        // The resolved stack lists the outermost (last executed) middleware first.
        $keys = array_reverse(array_keys($stack->getArrayCopy()));
        $own = array_search('datamints/analytics/collect', $keys, true);
        self::assertNotFalse($own);
        self::assertGreaterThan(array_search('typo3/cms-frontend/site', $keys, true), $own);
        self::assertGreaterThan(array_search('typo3/cms-frontend/authentication', $keys, true), $own);
        self::assertGreaterThan(array_search('typo3/cms-frontend/backend-user-authentication', $keys, true), $own);
        self::assertLessThan(array_search('typo3/cms-frontend/base-redirect-resolver', $keys, true), $own);
        self::assertLessThan(array_search('typo3/cms-frontend/page-resolver', $keys, true), $own);
    }

    #[Test]
    public function passesThroughOtherPaths(): void
    {
        $response = $this->process($this->request($this->beacon(), [], 'POST', '/news'));
        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function alwaysReturns204(): void
    {
        self::assertSame(204, $this->process($this->request('{broken'))->getStatusCode());
        self::assertSame(204, $this->process($this->request('', [], 'GET'))->getStatusCode());
    }

    #[Test]
    public function updatesMatchingPageview(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $this->process($this->request($this->beacon()));
        $row = $this->row($uid);
        self::assertSame(5000, (int)$row['engaged_ms']);
        self::assertSame(40, (int)$row['max_scroll']);
    }

    #[Test]
    public function neverCreatesPageviews(): void
    {
        $this->process($this->request($this->beacon()));
        self::assertSame(0, $this->rows('tx_analytics_event'));
    }

    private function assertUntouched(ServerRequestInterface $request): void
    {
        $uid = $this->insertEvent(self::T - 6);
        self::assertSame(204, $this->process($request)->getStatusCode());
        self::assertSame(0, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function rejectsGetRequests(): void
    {
        $this->assertUntouched($this->request($this->beacon(), [], 'GET'));
    }

    #[Test]
    public function rejectsForeignOrigin(): void
    {
        $this->assertUntouched($this->request($this->beacon(), ['Origin' => 'https://evil.example.org']));
    }

    #[Test]
    public function rejectsCrossSiteFetchMetadata(): void
    {
        $this->assertUntouched($this->request($this->beacon(), ['Sec-Fetch-Site' => 'cross-site']));
    }

    #[Test]
    public function rejectsBots(): void
    {
        $this->assertUntouched($this->request($this->beacon(), ['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)']));
    }

    #[Test]
    public function ignoresWhenEngagementDisabled(): void
    {
        $this->assertUntouched($this->request($this->beacon(), [], 'POST', '/_analytics/collect', $this->site(false)));
    }

    #[Test]
    public function matchesPageviewAcrossMidnight(): void
    {
        // Midnight of the server timezone, where the visitor hash changes its daily salt.
        $midnight = $this->localTime(self::T)->modify('tomorrow')->getTimestamp();
        $uid = $this->insertEvent($midnight - 10);
        $this->process($this->request($this->beacon(['d' => 30000])), $this->subject($midnight + 20));
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function matchesOlderTabByLoadTime(): void
    {
        $old = $this->insertEvent(self::T);
        $newer = $this->insertEvent(self::T + 60);
        $this->process($this->request($this->beacon(['d' => 100000])), $this->subject(self::T + 100));
        self::assertSame(5000, (int)$this->row($old)['engaged_ms']);
        self::assertSame(0, (int)$this->row($newer)['engaged_ms']);
    }

    #[Test]
    public function repeatedBeaconsNeverDecreaseAndCapEventsAt20(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $first = array_map(static fn(int $i): array => ['cta', 'a' . $i], range(1, 15));
        $second = array_map(static fn(int $i): array => ['cta', 'b' . $i], range(1, 15));
        $this->process($this->request($this->beacon(['e' => $first])));
        $this->process($this->request($this->beacon(['t' => 100, 's' => 5, 'e' => $second])));
        $row = $this->row($uid);
        self::assertSame(5000, (int)$row['engaged_ms']);
        self::assertSame(40, (int)$row['max_scroll']);
        self::assertSame(20, $this->rows('tx_analytics_custom_event'));
    }

    #[Test]
    public function skipsNewEventTypesAboveDailyLimit(): void
    {
        $this->insertEvent(self::T - 6);
        $events = [['cta', 'one'], ['cta', 'two'], ['cta', 'three'], ['cta', 'one']];
        $request = $this->request($this->beacon(['e' => $events]), [], 'POST', '/_analytics/collect', $this->site(true, 2));
        $this->process($request);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_custom_event');
        $types = $connection->executeQuery('SELECT COUNT(DISTINCT CONCAT(category, name)) FROM tx_analytics_custom_event')->fetchOne();
        self::assertSame(2, (int)$types);
        self::assertSame(3, $this->rows('tx_analytics_custom_event'));
    }

    #[Test]
    public function rateLimitsPerVisitor(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $subject = $this->subject();
        for ($i = 0; $i < 30; $i++) {
            $this->process($this->request($this->beacon()), $subject);
        }
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
        $this->process($this->request($this->beacon(['t' => 9000])), $subject);
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function rateLimitsPerIpAcrossUserAgents(): void
    {
        $subject = $this->subject(self::T, 5);
        $uids = [];
        for ($i = 0; $i < 6; $i++) {
            $ua = self::UA . ' v' . $i;
            $hash = $this->get(VisitorHashService::class)->hash(self::IP, $ua, 'main', new \DateTimeImmutable('@' . (self::T - 6)));
            $uids[] = $this->insertEvent(self::T - 6, $hash);
            $this->process($this->request($this->beacon(), ['User-Agent' => $ua]), $subject);
        }
        $engaged = array_map(fn(int $uid): int => (int)$this->row($uid)['engaged_ms'], $uids);
        self::assertSame([5000, 5000, 5000, 5000, 5000, 0], $engaged);
    }

    #[Test]
    public function matchesPageviewInLocalTimezoneDayBetweenLocalAndUtcMidnight(): void
    {
        date_default_timezone_set('Europe/Berlin');
        // 00:30 Berlin on the day after self::T's local date = previous day in UTC.
        $local = (new \DateTimeImmutable('2027-01-15 00:30:00', new \DateTimeZone('Europe/Berlin')))->getTimestamp();
        $hash = $this->get(VisitorHashService::class)->hash(self::IP, self::UA, 'main', (new \DateTimeImmutable('@' . $local))->setTimezone(new \DateTimeZone('Europe/Berlin')));
        $uid = $this->insertEvent($local, $hash);
        $this->process($this->request($this->beacon(['d' => 6000])), $this->subject($local + 6));
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function acceptsRefererWhenOriginMissing(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $request = $this->request($this->beacon())->withoutHeader('Origin')->withHeader('Referer', 'https://www.example.com/news/x');
        $this->process($request);
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function rejectsWhenOriginAndRefererMissing(): void
    {
        $this->assertUntouched($this->request($this->beacon())->withoutHeader('Origin'));
    }

    #[Test]
    public function rejectsOversizedBody(): void
    {
        $body = json_encode($this->beacon());
        $body .= str_repeat(' ', 4097 - strlen($body));
        self::assertSame(4097, strlen($body));
        $this->assertUntouched($this->request($body));
    }

    #[Test]
    public function acceptsSameOriginFetchMetadata(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $this->process($this->request($this->beacon(), ['Sec-Fetch-Site' => 'same-origin']));
        self::assertSame(5000, (int)$this->row($uid)['engaged_ms']);
    }

    #[Test]
    public function rejectsOriginWithDifferentPort(): void
    {
        $this->assertUntouched($this->request($this->beacon(), ['Origin' => 'https://www.example.com:8443']));
    }

    #[Test]
    public function matchedBeaconIsMarkedAndUnmatchedRowsStayUnmarked(): void
    {
        $matched = $this->insertEvent(self::T - 6);
        $other = $this->insertEvent(self::T - 600);
        $this->process($this->request($this->beacon()));
        self::assertSame(1, (int)$this->row($matched)['beacon_matched']);
        self::assertSame(0, (int)$this->row($other)['beacon_matched']);
    }

    #[Test]
    public function zeroMeasurementIsStoredAsRealValue(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $this->process($this->request($this->beacon(['t' => 0, 's' => 0])));
        $row = $this->row($uid);
        self::assertSame(1, (int)$row['beacon_matched']);
        self::assertNotNull($row['engaged_ms']);
        self::assertSame(0, (int)$row['engaged_ms']);
        self::assertNotNull($row['max_scroll']);
        self::assertSame(0, (int)$row['max_scroll']);
    }

    #[Test]
    public function eventsOnlySiteStoresEventsButNoEngagement(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $site = $this->site(true, 50, ['events']);
        $this->process($this->request($this->beacon(['e' => [['cta', 'click']]]), [], 'POST', '/_analytics/collect', $site));
        $row = $this->row($uid);
        self::assertNull($row['engaged_ms']);
        self::assertNull($row['max_scroll']);
        self::assertSame(1, (int)$row['beacon_matched']);
        self::assertSame(1, $this->rows('tx_analytics_custom_event'));
    }

    #[Test]
    public function engagementOnlySiteIgnoresEvents(): void
    {
        $uid = $this->insertEvent(self::T - 6);
        $site = $this->site(true, 50, ['engagement']);
        $this->process($this->request($this->beacon(['e' => [['cta', 'click']]]), [], 'POST', '/_analytics/collect', $site));
        $row = $this->row($uid);
        self::assertSame(5000, (int)$row['engaged_ms']);
        self::assertSame(40, (int)$row['max_scroll']);
        self::assertSame(1, (int)$row['beacon_matched']);
        self::assertSame(0, $this->rows('tx_analytics_custom_event'));
    }
}
