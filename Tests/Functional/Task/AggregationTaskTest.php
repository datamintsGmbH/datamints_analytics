<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Task;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Task\AggregationTask;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Scheduler;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class AggregationTaskTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['encryptionKey' => 'test-encryption-key'],
    ];

    #[Test]
    public function rebuildDayAggregatesRawEventsCorrectly(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        foreach (['hash-a', 'hash-a', 'hash-b'] as $hash) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $day + 3600,
                'site_identifier' => 'main',
                'page_id' => 8,
                'language_uid' => 0,
                'url_path' => '/news/example',
                'visitor_hash' => $hash,
                'referrer_type' => 'direct',
                'device_type' => 'desktop',
                'content_namespace' => null,
                'content_identifier' => null,
            ]);
        }

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $rows = $summaryRepository->getPageSummary(8, 1);
        self::assertSame(3, (int)$rows[0]['pageviews']);
        self::assertSame(2, (int)$rows[0]['unique_visitors']);
    }

    #[Test]
    public function rebuildDayIsIdempotent(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');
        $summaryRepository->rebuildDay($day, 'main');

        $rows = $summaryRepository->getPageSummary(8, 1);
        self::assertCount(1, $rows);
        self::assertSame(1, (int)$rows[0]['pageviews']);
    }

    #[Test]
    public function rebuildDayKeepsPreviousSummaryWhenALaterStepFails(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $event = [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ];
        $connection->insert('tx_analytics_event', $event);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        // A second hit arrives, then the last aggregation step fails.
        $connection->insert('tx_analytics_event', ['visitor_hash' => 'hash-b'] + $event);
        $connection->executeStatement('RENAME TABLE tx_analytics_summary_visitor_type TO tx_analytics_summary_visitor_type_off');
        try {
            $summaryRepository->rebuildDay($day, 'main');
            self::fail('rebuildDay() should fail while a summary table is missing');
        } catch (\Throwable) {
            // expected
        } finally {
            $connection->executeStatement('RENAME TABLE tx_analytics_summary_visitor_type_off TO tx_analytics_summary_visitor_type');
        }

        // The page summary written before the failure must be rolled back:
        // the day stays complete in its previous state instead of half-rebuilt.
        $rows = $summaryRepository->getPageSummary(8, 1);
        self::assertCount(1, $rows);
        self::assertSame(1, (int)$rows[0]['pageviews']);
    }

    #[Test]
    public function aggregationUsesUtcDayBucketFromGetDaysNeedingAggregation(): void
    {
        $requestTime = (new \DateTimeImmutable('now'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        foreach (['hash-a', 'hash-a', 'hash-b'] as $hash) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $requestTime,
                'site_identifier' => 'main',
                'page_id' => 8,
                'language_uid' => 0,
                'url_path' => '/news/example',
                'visitor_hash' => $hash,
                'referrer_type' => 'direct',
                'device_type' => 'desktop',
                'content_namespace' => null,
                'content_identifier' => null,
            ]);
        }

        $summaryRepository = new SummaryRepository();
        $days = $summaryRepository->getDaysNeedingAggregation('main');

        self::assertCount(1, $days);
        $utcDay = $days[0];
        self::assertSame(0, $utcDay % 86400, 'day returned by getDaysNeedingAggregation must be UTC-midnight aligned');

        $summaryRepository->rebuildDay($utcDay, 'main');

        $rows = $summaryRepository->getPageSummary(8, 1);
        self::assertSame(3, (int)$rows[0]['pageviews']);
        self::assertSame(2, (int)$rows[0]['unique_visitors']);
    }

    #[Test]
    public function getDaysNeedingAggregationReturnsDaysSortedAscending(): void
    {
        $now = (new \DateTimeImmutable('now'))->getTimestamp();
        // Inserted deliberately out of chronological order: today, then 5 days
        // ago, then 2 days ago.
        $requestTimes = [$now, $now - 5 * 86400, $now - 2 * 86400];
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        foreach ($requestTimes as $requestTime) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $requestTime, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
                'url_path' => '/a', 'visitor_hash' => 'hash-' . $requestTime, 'referrer_type' => 'direct', 'device_type' => 'desktop',
            ]);
        }

        // Expected UTC-day buckets, computed with the same formula
        // getDaysNeedingAggregation() uses, then sorted ascending - this must
        // not assume the test environment's timezone is UTC (it may not be).
        $expectedDays = array_map(
            static function (int $requestTime): int {
                return $requestTime - ($requestTime % 86400);
            },
            $requestTimes
        );
        sort($expectedDays);

        $summaryRepository = new SummaryRepository();
        $days = $summaryRepository->getDaysNeedingAggregation('main');

        self::assertSame($expectedDays, $days);
    }

    #[Test]
    public function rebuildDayGroupsDeviceAndBrowserStatsByPage(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'browser' => 'chrome',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 200, 'site_identifier' => 'main', 'page_id' => 9, 'language_uid' => 0,
            'url_path' => '/b', 'visitor_hash' => 'hash-b', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'browser' => 'firefox',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $deviceConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_device');
        self::assertSame(2, $deviceConnection->count('*', 'tx_analytics_summary_device', ['day' => $day, 'site_identifier' => 'main']));

        $browserConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_browser');
        $page8Browser = $browserConnection->select(['browser'], 'tx_analytics_summary_browser', ['day' => $day, 'site_identifier' => 'main', 'page_id' => 8])->fetchOne();
        $page9Browser = $browserConnection->select(['browser'], 'tx_analytics_summary_browser', ['day' => $day, 'site_identifier' => 'main', 'page_id' => 9])->fetchOne();

        self::assertSame('chrome', $page8Browser);
        self::assertSame('firefox', $page9Browser);
    }

    #[Test]
    public function rebuildDayPopulatesTransitionSummaryFromEvents(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        // hash-a: page 8 -> page 9 (one transition, then session end on page 9)
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 200, 'site_identifier' => 'main', 'page_id' => 9, 'language_uid' => 0,
            'url_path' => '/b', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        // hash-b: only page 8 (session end directly on page 8)
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-b', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $nextPages = $summaryRepository->getNextPageHitsForPage(8, 1);

        self::assertSame(1, $nextPages[9]);
        self::assertSame(1, $nextPages[0]);
    }

    #[Test]
    public function aggregationStoresMostFrequentUrlPath(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        // The tracker stores the path without query string, so "/news/a?x" arrives as "/news/a".
        foreach (['/news/a', '/news/a', '/news/a', '/news/a', '/en/news/a'] as $i => $path) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $day + 100 + $i, 'site_identifier' => 'main', 'page_id' => 8,
                'language_uid' => $path === '/en/news/a' ? 1 : 0,
                'url_path' => $path, 'visitor_hash' => 'hash-' . $i, 'referrer_type' => 'direct', 'device_type' => 'desktop',
            ]);
        }

        (new SummaryRepository())->rebuildDay($day, 'main');

        $rows = $connection->executeQuery(
            'SELECT language_uid, url_path FROM tx_analytics_summary_page ORDER BY language_uid'
        )->fetchAllAssociative();
        self::assertSame([
            ['language_uid' => 0, 'url_path' => '/news/a'],
            ['language_uid' => 1, 'url_path' => '/en/news/a'],
        ], array_map(static fn(array $r): array => ['language_uid' => (int)$r['language_uid'], 'url_path' => $r['url_path']], $rows));
    }

    #[Test]
    public function urlPathTieBreaksAlphabetically(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        foreach (['/b', '/a'] as $i => $path) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $day + 100 + $i, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
                'url_path' => $path, 'visitor_hash' => 'hash-' . $i, 'referrer_type' => 'direct', 'device_type' => 'desktop',
            ]);
        }

        (new SummaryRepository())->rebuildDay($day, 'main');

        self::assertSame('/a', $connection->executeQuery('SELECT url_path FROM tx_analytics_summary_page')->fetchOne());
    }

    #[Test]
    public function rebuildDayExcludesBotEventsFromSummaryPage(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'is_bot' => 0,
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-bot', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'is_bot' => 1,
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $rows = $summaryRepository->getPageSummary(8, 1);
        self::assertSame(1, (int)$rows[0]['pageviews']);
    }

    #[Test]
    public function rebuildDayPopulatesTrafficSummaryWithBotAndHumanHitsSeparately(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        foreach (['hash-a', 'hash-b'] as $hash) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
                'url_path' => '/a', 'visitor_hash' => $hash, 'referrer_type' => 'direct', 'device_type' => 'desktop',
                'is_bot' => 0,
            ]);
        }
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-bot', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'is_bot' => 1,
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $breakdown = $summaryRepository->getTrafficTypeBreakdownForSites(['main'], 1);
        self::assertSame(2, $breakdown['human']);
        self::assertSame(1, $breakdown['bot']);
    }

    #[Test]
    public function purgeEventsOlderThanRemovesOldRows(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $old = (new \DateTimeImmutable('-60 days'))->getTimestamp();
        $connection->insert('tx_analytics_event', [
            'request_time' => $old, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->purgeEventsOlderThan('main', 30);

        self::assertSame(0, $connection->count('*', 'tx_analytics_event', []));
    }

    #[Test]
    public function executeRunsWithoutError(): void
    {
        // AbstractTask::__construct() resolves TYPO3\CMS\Scheduler\Scheduler via
        // GeneralUtility::makeInstance(), which (a) requires a LoggerInterface
        // constructor argument the container does not autowire for this
        // non-public service in the functional test environment, and (b) would,
        // if constructed normally, look up an "scheduler" extension configuration
        // record that this minimal test instance never provisions. Pre-seed the
        // singleton with a constructor-less instance so AbstractTask::__construct()
        // can proceed; AggregationTask::execute() never touches $this->scheduler.
        GeneralUtility::setSingletonInstance(
            Scheduler::class,
            (new \ReflectionClass(Scheduler::class))->newInstanceWithoutConstructor()
        );

        $task = new AggregationTask();

        self::assertTrue($task->execute());
    }

    #[Test]
    public function purgeVisitorSeenOlderThanRemovesOnlyStaleRows(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_visitor_seen');
        $oldDay = (intdiv((new \DateTimeImmutable('-60 days'))->getTimestamp(), 86400)) * 86400;
        $recentDay = (intdiv((new \DateTimeImmutable('today'))->getTimestamp(), 86400)) * 86400;

        $connection->insert('tx_analytics_visitor_seen', [
            'site_identifier' => 'main', 'stable_visitor_hash' => 'stale-hash',
            'first_seen_day' => $oldDay, 'last_seen_day' => $oldDay,
        ]);
        $connection->insert('tx_analytics_visitor_seen', [
            'site_identifier' => 'main', 'stable_visitor_hash' => 'fresh-hash',
            'first_seen_day' => $recentDay, 'last_seen_day' => $recentDay,
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->purgeVisitorSeenOlderThan('main', 30);

        self::assertSame(0, $connection->count('*', 'tx_analytics_visitor_seen', ['stable_visitor_hash' => 'stale-hash']));
        self::assertSame(1, $connection->count('*', 'tx_analytics_visitor_seen', ['stable_visitor_hash' => 'fresh-hash']));
    }

    #[Test]
    public function rebuildDayGroupsLanguageStatsByPage(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 1,
            'url_path' => '/a-en', 'visitor_hash' => 'hash-b', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 160, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 1,
            'url_path' => '/a-en', 'visitor_hash' => 'hash-c', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $breakdown = $summaryRepository->getLanguageBreakdownForPage(8, 1);

        self::assertSame(1, $breakdown[0]);
        self::assertSame(2, $breakdown[1]);
    }

    #[Test]
    public function rebuildDayPopulatesBounceSummaryFromEvents(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        // hash-a: enters on page 8, moves to page 9 -> not a bounce
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 200, 'site_identifier' => 'main', 'page_id' => 9, 'language_uid' => 0,
            'url_path' => '/b', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        // hash-b: enters on page 8, only reloads page 8 -> bounce
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-b', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 160, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-b', 'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $stats = $summaryRepository->getBounceStatsForPage(8, 1);

        self::assertSame(2, $stats['sessions']);
        self::assertSame(1, $stats['bounces']);
        self::assertSame(50.0, $stats['rate']);
    }

    #[Test]
    public function rebuildDayCountsFirstTimeVisitorsAsNew(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'stable_visitor_hash' => 'stable-a',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $breakdown = $summaryRepository->getVisitorTypeBreakdownForPage(8, 1);
        self::assertSame(1, $breakdown['new']);
        self::assertSame(0, $breakdown['returning']);
    }

    #[Test]
    public function rebuildDayCountsTheSameVisitorOnALaterDayAsReturning(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $yesterday = $today - 86400;
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        $connection->insert('tx_analytics_event', [
            'request_time' => $yesterday + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a-day1', 'stable_visitor_hash' => 'stable-a',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $today + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a-day2', 'stable_visitor_hash' => 'stable-a',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($yesterday, 'main');
        $summaryRepository->rebuildDay($today, 'main');

        $breakdown = $summaryRepository->getVisitorTypeBreakdownForPage(8, 2);
        self::assertSame(1, $breakdown['new']);
        self::assertSame(1, $breakdown['returning']);
    }

    #[Test]
    public function rebuildDayVisitorTypeAggregationIsIdempotentForTheSameDay(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-a', 'stable_visitor_hash' => 'stable-a',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');
        $summaryRepository->rebuildDay($day, 'main');

        $breakdown = $summaryRepository->getVisitorTypeBreakdownForPage(8, 1);
        self::assertSame(1, $breakdown['new']);
        self::assertSame(0, $breakdown['returning']);
    }

    #[Test]
    public function rebuildDaySkipsEventsWithEmptyStableVisitorHash(): void
    {
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');

        // Legacy-style events tracked before stable_visitor_hash existed:
        // 'stable_visitor_hash' is omitted entirely, same as this file's
        // pre-Task-4-style fixtures, so the column falls back to its schema
        // default of ''. Two such rows on the same page must NOT collapse
        // into one phantom "visitor" with hash ''.
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 100, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-legacy-1',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 150, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-legacy-2',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);
        // A normal event with a real stable_visitor_hash on the same page,
        // to prove the fix is scoped to the empty-hash case only and does not
        // regress normal counting.
        $connection->insert('tx_analytics_event', [
            'request_time' => $day + 200, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'url_path' => '/a', 'visitor_hash' => 'hash-real', 'stable_visitor_hash' => 'stable-real',
            'referrer_type' => 'direct', 'device_type' => 'desktop',
        ]);

        $summaryRepository = new SummaryRepository();
        $summaryRepository->rebuildDay($day, 'main');

        $breakdown = $summaryRepository->getVisitorTypeBreakdownForPage(8, 1);
        self::assertSame(1, $breakdown['new'], 'only the real stable_visitor_hash should be counted, not the empty-hash rows');
        self::assertSame(0, $breakdown['returning']);
    }

    #[Test]
    public function rebuildDaySumsEngagedTimeBeyondThe32BitRange(): void
    {
        $day = intdiv(time(), 86400) * 86400;
        $rows = [];
        for ($i = 0; $i < 300; $i++) {
            $rows[] = [$day + 100 + $i, 'main', 8, 0, '/a', 'hash-' . $i, 'direct', 'desktop', 14400000, 100];
        }
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_event')->bulkInsert(
            'tx_analytics_event',
            $rows,
            ['request_time', 'site_identifier', 'page_id', 'language_uid', 'url_path', 'visitor_hash', 'referrer_type', 'device_type', 'engaged_ms', 'max_scroll']
        );

        (new SummaryRepository())->rebuildDay($day, 'main');

        $sum = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')
            ->select(['engaged_ms_sum'], 'tx_analytics_summary_page', ['day' => $day, 'site_identifier' => 'main', 'page_id' => 8])
            ->fetchOne();
        self::assertSame('4320000000', (string)$sum);
    }

    #[Test]
    public function executePurgesEverySiteAndContinuesAfterAFailingDay(): void
    {
        GeneralUtility::setSingletonInstance(
            Scheduler::class,
            (new \ReflectionClass(Scheduler::class))->newInstanceWithoutConstructor()
        );
        foreach (['main', 'second'] as $index => $identifier) {
            $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
            GeneralUtility::mkdir_deep($configPath);
            file_put_contents($configPath . '/config.yaml', Yaml::dump([
                'rootPageId' => $index + 1,
                'base' => 'https://' . $identifier . '.example.com/',
                'analytics' => ['enabled' => true],
            ]));
        }

        $today = intdiv(time(), 86400) * 86400;
        $failingDay = $today - 86400;
        $old = $today - 60 * 86400;
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        foreach (['main', 'second'] as $site) {
            foreach ([$old + 100, $failingDay + 100, $today + 100] as $time) {
                $connection->insert('tx_analytics_event', [
                    'request_time' => $time, 'site_identifier' => $site, 'page_id' => 8, 'language_uid' => 0,
                    'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
                ]);
            }
        }

        $repository = new class ($failingDay) extends SummaryRepository {
            public function __construct(private readonly int $failingDay)
            {
                parent::__construct();
            }

            public function rebuildDay(int $day, string $siteIdentifier): void
            {
                if ($siteIdentifier === 'main' && $day === $this->failingDay) {
                    throw new \RuntimeException('simulated aggregation failure');
                }
                parent::rebuildDay($day, $siteIdentifier);
            }
        };
        GeneralUtility::addInstance(SummaryRepository::class, $repository);

        self::assertFalse((new AggregationTask())->execute(), 'a failed day must be reported to the scheduler');

        $remaining = $connection->executeQuery('SELECT COUNT(*) FROM tx_analytics_event WHERE request_time < ' . ($today - 30 * 86400))->fetchOne();
        self::assertSame(0, (int)$remaining, 'old raw events of every site are purged despite the failure');

        $summary = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site');
        self::assertSame(1, $summary->count('*', 'tx_analytics_summary_site', ['site_identifier' => 'main', 'day' => $today]), 'later days of the failing site are still aggregated');
        self::assertSame(0, $summary->count('*', 'tx_analytics_summary_site', ['site_identifier' => 'main', 'day' => $failingDay]));
        self::assertSame(1, $summary->count('*', 'tx_analytics_summary_site', ['site_identifier' => 'second', 'day' => $failingDay]));
        self::assertSame(1, $summary->count('*', 'tx_analytics_summary_site', ['site_identifier' => 'second', 'day' => $today]));
    }

    #[Test]
    public function executeRebuildsFinalDaysOnlyOnce(): void
    {
        $this->createSites(['main']);
        $today = intdiv(time(), 86400) * 86400;
        $this->insertEventsOnDays('main', [$today - 3 * 86400, $today - 2 * 86400, $today]);

        $first = $this->runTaskRecordingRebuiltDays();
        $second = $this->runTaskRecordingRebuiltDays();

        self::assertSame([$today - 3 * 86400, $today - 2 * 86400, $today], $first);
        // Days older than the 4-hour beacon window cannot change any more; today still can.
        self::assertSame([$today], $second);
    }

    #[Test]
    public function executeRetriesAFailedDayAndTheDaysAfterIt(): void
    {
        $this->createSites(['main']);
        $today = intdiv(time(), 86400) * 86400;
        $failingDay = $today - 5 * 86400;
        $this->insertEventsOnDays('main', [$failingDay, $today - 3 * 86400, $today]);

        $first = $this->runTaskRecordingRebuiltDays($failingDay);
        $second = $this->runTaskRecordingRebuiltDays();
        $third = $this->runTaskRecordingRebuiltDays();

        self::assertSame([$failingDay, $today - 3 * 86400, $today], $first);
        self::assertSame([$failingDay, $today - 3 * 86400, $today], $second, 'nothing after a failed day counts as final');
        self::assertSame([$today], $third);
    }

    #[Test]
    public function executeTracksFinalDaysPerSite(): void
    {
        $this->createSites(['main', 'second']);
        $today = intdiv(time(), 86400) * 86400;
        $this->insertEventsOnDays('main', [$today - 2 * 86400]);
        $this->runTaskRecordingRebuiltDays();
        $this->insertEventsOnDays('second', [$today - 2 * 86400]);

        self::assertSame([$today - 2 * 86400], $this->runTaskRecordingRebuiltDays(), 'the new site is aggregated, the finished one is not');
    }

    /**
     * @param list<string> $identifiers
     */
    private function createSites(array $identifiers): void
    {
        GeneralUtility::setSingletonInstance(
            Scheduler::class,
            (new \ReflectionClass(Scheduler::class))->newInstanceWithoutConstructor()
        );
        foreach ($identifiers as $index => $identifier) {
            $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
            GeneralUtility::mkdir_deep($configPath);
            file_put_contents($configPath . '/config.yaml', Yaml::dump([
                'rootPageId' => $index + 1,
                'base' => 'https://' . $identifier . '.example.com/',
                'analytics' => ['enabled' => true],
            ]));
        }
    }

    /**
     * @param list<int> $days
     */
    private function insertEventsOnDays(string $site, array $days): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        foreach ($days as $day) {
            $connection->insert('tx_analytics_event', [
                'request_time' => $day + 100, 'site_identifier' => $site, 'page_id' => 8, 'language_uid' => 0,
                'url_path' => '/a', 'visitor_hash' => 'hash-a', 'referrer_type' => 'direct', 'device_type' => 'desktop',
            ]);
        }
    }

    /**
     * @return list<int> the days rebuilt in this run (all sites), in order
     */
    private function runTaskRecordingRebuiltDays(?int $failingDay = null): array
    {
        $repository = new class ($failingDay) extends SummaryRepository {
            /** @var list<int> */
            public array $rebuiltDays = [];

            public function __construct(private readonly ?int $failingDay)
            {
                parent::__construct();
            }

            public function rebuildDay(int $day, string $siteIdentifier): void
            {
                $this->rebuiltDays[] = $day;
                if ($day === $this->failingDay) {
                    throw new \RuntimeException('simulated aggregation failure');
                }
                parent::rebuildDay($day, $siteIdentifier);
            }
        };
        GeneralUtility::addInstance(SummaryRepository::class, $repository);
        (new AggregationTask())->execute();

        return $repository->rebuiltDays;
    }
}
