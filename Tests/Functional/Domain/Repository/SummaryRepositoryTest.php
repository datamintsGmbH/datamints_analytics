<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SummaryRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private SummaryRepository $subject;

    private int $twoDaysAgo;

    private int $tenDaysAgo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new SummaryRepository();

        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $this->twoDaysAgo = (new \DateTimeImmutable('today -2 days'))->getTimestamp();
        $this->tenDaysAgo = (new \DateTimeImmutable('today -10 days'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page');
        $connection->insert('tx_analytics_summary_page', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => 'tx_news_pi1', 'content_identifier' => 'news:42', 'pageviews' => 3, 'unique_visitors' => 2,
        ]);
        $connection->insert('tx_analytics_summary_page', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => 'tx_news_pi1', 'content_identifier' => 'news:43', 'pageviews' => 7, 'unique_visitors' => 5,
        ]);
        $connection->insert('tx_analytics_summary_page', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 5, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 5, 'unique_visitors' => 4,
        ]);

        $siteConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site');
        $siteConnection->insert('tx_analytics_summary_site', [
            'day' => $today, 'site_identifier' => 'main', 'pageviews' => 15, 'unique_visitors' => 9,
        ]);

        // Fixture for the range queries: only today and twoDaysAgo lie inside the tested ranges.
        foreach ([[$today, 10, 8], [$this->twoDaysAgo, 4, 3], [$this->tenDaysAgo, 999, 99]] as [$day, $pageviews, $uniqueVisitors]) {
            $connection->insert('tx_analytics_summary_page', [
                'day' => $day, 'site_identifier' => 'range-test-site', 'page_id' => 50, 'language_uid' => 0,
                'content_namespace' => null, 'content_identifier' => null, 'pageviews' => $pageviews, 'unique_visitors' => $uniqueVisitors,
            ]);
            $siteConnection->insert('tx_analytics_summary_site', [
                'day' => $day, 'site_identifier' => 'range-test-site', 'pageviews' => $pageviews, 'unique_visitors' => $uniqueVisitors,
            ]);
        }

        $deviceConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_device');
        $deviceConnection->insert('tx_analytics_summary_device', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'device_type' => 'desktop', 'hits' => 6]);
        $deviceConnection->insert('tx_analytics_summary_device', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'device_type' => 'mobile', 'hits' => 4]);
        $deviceConnection->insert('tx_analytics_summary_device', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 5, 'device_type' => 'desktop', 'hits' => 9]);

        $browserConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_browser');
        $browserConnection->insert('tx_analytics_summary_browser', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'browser' => 'chrome', 'hits' => 7]);
        $browserConnection->insert('tx_analytics_summary_browser', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'browser' => 'firefox', 'hits' => 3]);

        $referrerConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_referrer');
        $referrerConnection->insert('tx_analytics_summary_referrer', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'referrer_type' => 'direct', 'referrer_host' => null, 'hits' => 5]);
        $referrerConnection->insert('tx_analytics_summary_referrer', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'referrer_type' => 'search', 'referrer_host' => 'www.google.de', 'hits' => 4]);
        $referrerConnection->insert('tx_analytics_summary_referrer', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'referrer_type' => 'search', 'referrer_host' => 'www.bing.com', 'hits' => 1]);

        $trafficConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_traffic');
        $trafficConnection->insert('tx_analytics_summary_traffic', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'is_bot' => 0, 'hits' => 8]);
        $trafficConnection->insert('tx_analytics_summary_traffic', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 8, 'is_bot' => 1, 'hits' => 2]);
        $trafficConnection->insert('tx_analytics_summary_traffic', ['day' => $today, 'site_identifier' => 'main', 'page_id' => 5, 'is_bot' => 0, 'hits' => 5]);

        $transitionConnection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_transition');
        $transitionConnection->insert('tx_analytics_summary_transition', ['day' => $today, 'site_identifier' => 'main', 'from_page_id' => 8, 'to_page_id' => 5, 'hits' => 6]);
        $transitionConnection->insert('tx_analytics_summary_transition', ['day' => $today, 'site_identifier' => 'main', 'from_page_id' => 8, 'to_page_id' => 0, 'hits' => 4]);
        $transitionConnection->insert('tx_analytics_summary_transition', ['day' => $today, 'site_identifier' => 'main', 'from_page_id' => 5, 'to_page_id' => 8, 'hits' => 2]);
    }

    #[Test]
    public function getPageSummaryGroupsByContentIdentifier(): void
    {
        $rows = $this->subject->getPageSummary(8, 30);

        self::assertCount(2, $rows);
        $newsRow = current(array_filter($rows, fn (array $row) => $row['content_identifier'] === 'news:42'));
        self::assertSame(3, (int)$newsRow['pageviews']);
    }

    #[Test]
    public function getDeviceBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getDeviceBreakdownForSites(['main'], 7);

        self::assertSame(15, $breakdown['desktop']);
        self::assertSame(4, $breakdown['mobile']);
    }

    #[Test]
    public function getDeviceBreakdownForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getDeviceBreakdownForSites([], 7));
    }

    #[Test]
    public function getBrowserBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getBrowserBreakdownForSites(['main'], 7);

        self::assertSame(7, $breakdown['chrome']);
        self::assertSame(3, $breakdown['firefox']);
    }

    #[Test]
    public function getTopPagesForSitesReturnsDescendingLimitedList(): void
    {
        $top = $this->subject->getTopPagesForSites(['main'], 7, 1);

        self::assertCount(1, $top);
        self::assertSame(8, $top[0]['page_id']);
        self::assertSame(10, $top[0]['pageviews']);
    }

    #[Test]
    public function getDeviceBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getDeviceBreakdownForPage(8, 7);

        self::assertSame(['desktop' => 6, 'mobile' => 4], $breakdown);
    }

    #[Test]
    public function getBrowserBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getBrowserBreakdownForPage(8, 7);

        self::assertSame(['chrome' => 7, 'firefox' => 3], $breakdown);
    }

    #[Test]
    public function getReferrerTypeBreakdownForPageGroupsByType(): void
    {
        $breakdown = $this->subject->getReferrerTypeBreakdownForPage(8, 7);

        self::assertSame(5, $breakdown['direct']);
        self::assertSame(5, $breakdown['search']);
    }

    #[Test]
    public function getTopReferrerHostsForPageReturnsDescendingList(): void
    {
        $top = $this->subject->getTopReferrerHostsForPage(8, 7, 5);

        self::assertSame('www.google.de', $top[0]['referrer_host']);
        self::assertSame(4, $top[0]['hits']);
    }

    #[Test]
    public function getPageviewsForPageIdsSumsAcrossContentItems(): void
    {
        $map = $this->subject->getPageviewsForPageIds([8, 5], 7);

        self::assertSame(10, $map[8]);
        self::assertSame(5, $map[5]);
    }

    #[Test]
    public function getPageviewsForPageIdsOmitsPageIdsWithoutData(): void
    {
        $map = $this->subject->getPageviewsForPageIds([8, 999999], 7);

        self::assertSame([8 => 10], $map);
    }

    #[Test]
    public function getPageviewsForPageIdsReturnsEmptyArrayForEmptyInput(): void
    {
        self::assertSame([], $this->subject->getPageviewsForPageIds([], 7));
    }

    #[Test]
    public function getSearchLandingPageviewsForSitesOnlyCountsSearchReferrers(): void
    {
        $map = $this->subject->getSearchLandingPageviewsForSites(['main'], 7);

        // 4 (google.de) + 1 (bing.com) from the fixture, the "direct" row (hits: 5) excluded.
        self::assertSame([8 => 5], $map);
    }

    #[Test]
    public function getSearchLandingPageviewsForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getSearchLandingPageviewsForSites([], 7));
    }

    #[Test]
    public function getNextPageHitsForPageOnlyIncludesTransitionsFromThatPage(): void
    {
        $map = $this->subject->getNextPageHitsForPage(8, 7);

        self::assertSame(6, $map[5]);
        self::assertSame(4, $map[0]);
        self::assertCount(2, $map);
    }

    #[Test]
    public function getNextPageHitsForPageReturnsEmptyArrayWhenNoTransitionsExist(): void
    {
        self::assertSame([], $this->subject->getNextPageHitsForPage(999999, 7));
    }

    #[Test]
    public function getTrafficTypeBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getTrafficTypeBreakdownForSites(['main'], 7);

        self::assertSame(13, $breakdown['human']);
        self::assertSame(2, $breakdown['bot']);
    }

    #[Test]
    public function getTrafficTypeBreakdownForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getTrafficTypeBreakdownForSites([], 7));
    }

    #[Test]
    public function getTrafficTypeBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getTrafficTypeBreakdownForPage(8, 7);

        self::assertSame(['human' => 8, 'bot' => 2], $breakdown);
    }

    #[Test]
    public function getDailyPageviewsSeriesForRangeExcludesDaysOutsideTheRange(): void
    {
        $series = $this->subject->getDailyPageviewsSeriesForRange(['range-test-site'], $this->twoDaysAgo, $this->twoDaysAgo + 86400);

        self::assertArrayNotHasKey((new \DateTimeImmutable('@' . $this->tenDaysAgo))->format('Y-m-d'), $series);
        self::assertSame(4, $series[(new \DateTimeImmutable('@' . $this->twoDaysAgo))->format('Y-m-d')]);
    }

    #[Test]
    public function getTopPagesForRangeSumsOnlyWithinRange(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $rows = $this->subject->getTopPagesForRange(['range-test-site'], $this->twoDaysAgo, $today, 10);

        self::assertSame(50, $rows[0]['page_id']);
        self::assertSame(10 + 4, $rows[0]['pageviews']); // today's 10 + twoDaysAgo's 4, excludes tenDaysAgo's 999
    }

    #[Test]
    public function getPageviewsByPageForRangeReturnsAPlainMap(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $map = $this->subject->getPageviewsByPageForRange(['range-test-site'], $this->twoDaysAgo, $today);

        self::assertSame(10 + 4, $map[50]);
        self::assertArrayNotHasKey(999, $map); // sanity: no stray key from the excluded fixture
    }

    #[Test]
    public function getTotalUniqueVisitorsForRangeSumsOnlyWithinRange(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        self::assertSame(8 + 3, $this->subject->getTotalUniqueVisitorsForRange(['range-test-site'], $this->twoDaysAgo, $today));
    }

    #[Test]
    public function getEarliestAggregatedDayReturnsTheOldestDay(): void
    {
        self::assertSame($this->tenDaysAgo, $this->subject->getEarliestAggregatedDay(['range-test-site']));
    }

    #[Test]
    public function getEarliestAggregatedDayReturnsNullWithoutAnySites(): void
    {
        self::assertNull($this->subject->getEarliestAggregatedDay([]));
    }

    #[Test]
    public function getSearchConsoleSummaryForPageComputesCtrAndPositionFromSums(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $yesterday = $today - 86400;
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        $connection->insert('tx_analytics_gsc_page', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 300,
            'clicks' => 1, 'impressions' => 10, 'position_sum' => 20,
        ]);
        $connection->insert('tx_analytics_gsc_page', [
            'day' => $yesterday, 'site_identifier' => 'main', 'page_id' => 300,
            'clicks' => 3, 'impressions' => 30, 'position_sum' => 90,
        ]);

        $summary = $this->subject->getSearchConsoleSummaryForPage(300, 7);

        self::assertSame(4, $summary['clicks']);
        self::assertSame(40, $summary['impressions']);
        self::assertEqualsWithDelta(0.1, $summary['ctr'], 0.001); // 4/40
        self::assertEqualsWithDelta(2.75, $summary['position'], 0.001); // (20+90)/40
    }

    #[Test]
    public function getSearchConsoleSummaryForPageReturnsZeroesWhenNoData(): void
    {
        self::assertSame(
            ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0],
            $this->subject->getSearchConsoleSummaryForPage(999999, 7)
        );
    }

    #[Test]
    public function getTopSearchQueriesForPageOrdersByClicksDescending(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query');
        $connection->insert('tx_analytics_gsc_query', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 301, 'query' => 'top query',
            'clicks' => 10, 'impressions' => 100, 'position_sum' => 150,
        ]);
        $connection->insert('tx_analytics_gsc_query', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 301, 'query' => 'lesser query',
            'clicks' => 2, 'impressions' => 50, 'position_sum' => 400,
        ]);

        $queries = $this->subject->getTopSearchQueriesForPage(301, 7, 10);

        self::assertSame('top query', $queries[0]['query']);
        self::assertSame(10, $queries[0]['clicks']);
        self::assertSame(100, $queries[0]['impressions']);
        self::assertEqualsWithDelta(0.1, $queries[0]['ctr'], 0.001);
        self::assertEqualsWithDelta(1.5, $queries[0]['position'], 0.001);
        self::assertSame('lesser query', $queries[1]['query']);
    }

    #[Test]
    public function getTopSearchQueriesForPageReturnsEmptyArrayWhenNoData(): void
    {
        self::assertSame([], $this->subject->getTopSearchQueriesForPage(999999, 7, 10));
    }

    #[Test]
    public function getSearchConsoleDailySeriesForSitesSumsAcrossDeviceTypes(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_site');
        $connection->insert('tx_analytics_gsc_site', [
            'day' => $today, 'site_identifier' => 'main', 'device_type' => 'desktop',
            'clicks' => 3, 'impressions' => 30, 'position_sum' => 60,
        ]);
        $connection->insert('tx_analytics_gsc_site', [
            'day' => $today, 'site_identifier' => 'main', 'device_type' => 'mobile',
            'clicks' => 2, 'impressions' => 20, 'position_sum' => 40,
        ]);

        $series = $this->subject->getSearchConsoleDailySeriesForSites(['main'], 7);

        $key = (new \DateTimeImmutable('@' . $today))->format('Y-m-d');
        self::assertSame(['clicks' => 5, 'impressions' => 50], $series[$key]);
    }

    #[Test]
    public function getSearchConsoleDailySeriesForSitesReturnsEmptyArrayWithoutSites(): void
    {
        self::assertSame([], $this->subject->getSearchConsoleDailySeriesForSites([], 7));
    }

    #[Test]
    public function getTopSearchQueriesSiteWideOnlyReadsPageIdZeroRows(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query');
        $connection->insert('tx_analytics_gsc_query', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 0, 'query' => 'site wide query',
            'clicks' => 10, 'impressions' => 100, 'position_sum' => 150,
        ]);
        // Per-page row for the same query text must not be counted here - it
        // belongs to getTopSearchQueriesForPage(), not the site-wide method.
        $connection->insert('tx_analytics_gsc_query', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 301, 'query' => 'site wide query',
            'clicks' => 999, 'impressions' => 999, 'position_sum' => 999,
        ]);

        $queries = $this->subject->getTopSearchQueriesSiteWide(['main'], 7, 10);

        self::assertCount(1, $queries);
        self::assertSame('site wide query', $queries[0]['query']);
        self::assertSame(10, $queries[0]['clicks']);
        self::assertSame(100, $queries[0]['impressions']);
        self::assertEqualsWithDelta(0.1, $queries[0]['ctr'], 0.001);
        self::assertEqualsWithDelta(1.5, $queries[0]['position'], 0.001);
    }

    #[Test]
    public function getTopSearchQueriesSiteWideReturnsEmptyArrayWithoutSites(): void
    {
        self::assertSame([], $this->subject->getTopSearchQueriesSiteWide([], 7, 10));
    }

    #[Test]
    public function getSearchConsolePageStatsSiteWideGroupsByPageIdAndComputesCtrAndPosition(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $yesterday = $today - 86400;
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        $connection->insert('tx_analytics_gsc_page', [
            'day' => $today, 'site_identifier' => 'main', 'page_id' => 400,
            'clicks' => 1, 'impressions' => 10, 'position_sum' => 20,
        ]);
        $connection->insert('tx_analytics_gsc_page', [
            'day' => $yesterday, 'site_identifier' => 'main', 'page_id' => 400,
            'clicks' => 3, 'impressions' => 30, 'position_sum' => 90,
        ]);

        $stats = $this->subject->getSearchConsolePageStatsSiteWide(['main'], 7);

        self::assertCount(1, $stats);
        self::assertSame(400, $stats[0]['page_id']);
        self::assertSame(4, $stats[0]['clicks']);
        self::assertSame(40, $stats[0]['impressions']);
        self::assertEqualsWithDelta(0.1, $stats[0]['ctr'], 0.001);
        self::assertEqualsWithDelta(2.75, $stats[0]['position'], 0.001);
    }

    #[Test]
    public function getSearchConsolePageStatsSiteWideReturnsEmptyArrayWithoutSites(): void
    {
        self::assertSame([], $this->subject->getSearchConsolePageStatsSiteWide([], 7));
    }

    private function insertEvent(string $site, int $time, int $pageId, string $visitor, ?int $engagedMs = null, ?int $maxScroll = null, int $isBot = 0, ?string $ns = null, ?string $ident = null, ?bool $beaconMatched = null): int
    {
        // Rows with engagement values always had a matched beacon.
        $beaconMatched ??= $engagedMs !== null;
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_event');
        $connection->insert('tx_analytics_event', [
            'request_time' => $time, 'site_identifier' => $site, 'page_id' => $pageId, 'language_uid' => 0,
            'url_path' => '/p', 'visitor_hash' => $visitor, 'referrer_type' => 'direct', 'device_type' => 'desktop',
            'is_bot' => $isBot, 'engaged_ms' => $engagedMs, 'max_scroll' => $maxScroll,
            'content_namespace' => $ns, 'content_identifier' => $ident, 'beacon_matched' => (int)$beaconMatched,
        ]);

        return (int)$connection->lastInsertId();
    }

    private function insertCustomEvent(string $site, int $eventUid, string $category, string $name, int $created): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_custom_event')->insert('tx_analytics_custom_event', [
            'event_uid' => $eventUid, 'site_identifier' => $site, 'category' => $category, 'name' => $name, 'created' => $created,
        ]);
    }

    #[Test]
    public function rebuildDayAggregatesEngagementPerPage(): void
    {
        $day = intdiv(time(), 86400) * 86400;
        $this->insertEvent('agg', $day + 10, 7, 'a', 10000, 20);
        $this->insertEvent('agg', $day + 20, 7, 'b', 20000, 25);
        $this->insertEvent('agg', $day + 30, 7, 'c', 40000, 100);
        $this->insertEvent('agg', $day + 40, 7, 'd');
        // other group on the same page (news record) must get its own row and median
        $this->insertEvent('agg', $day + 50, 7, 'e', 1000, 50, 0, 'tx_news_pi1', 'news:1');
        $this->insertEvent('agg', $day + 60, 7, 'f', 3000, 75, 0, 'tx_news_pi1', 'news:1');
        // bot never counts
        $this->insertEvent('agg', $day + 70, 7, 'bot', 99000, 100, 1);

        $this->subject->rebuildDay($day, 'agg');

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')
            ->select(['*'], 'tx_analytics_summary_page', ['site_identifier' => 'agg', 'day' => $day])->fetchAllAssociative();
        self::assertCount(2, $rows);
        $byIdent = [];
        foreach ($rows as $row) {
            $byIdent[(string)$row['content_identifier']] = $row;
        }
        $plain = $byIdent[''];
        self::assertSame(4, (int)$plain['pageviews']);
        self::assertSame(3, (int)$plain['engaged_views']);
        self::assertSame(70000, (int)$plain['engaged_ms_sum']);
        self::assertSame(20000, (int)$plain['engaged_ms_median']);
        self::assertSame(2, (int)$plain['scroll_25']);
        self::assertSame(1, (int)$plain['scroll_50']);
        self::assertSame(1, (int)$plain['scroll_75']);
        self::assertSame(1, (int)$plain['scroll_100']);
        self::assertSame(3, (int)$plain['measured_visitors']);
        $news = $byIdent['news:1'];
        self::assertSame(2, (int)$news['engaged_views']);
        self::assertSame(2000, (int)$news['engaged_ms_median']);

        $site = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site')
            ->select(['*'], 'tx_analytics_summary_site', ['site_identifier' => 'agg', 'day' => $day])->fetchAssociative();
        self::assertSame(5, (int)$site['measured_visitors']);
        self::assertSame(5, (int)$site['engaged_views']);
    }

    #[Test]
    public function rebuildDayAggregatesCustomEventsPerPage(): void
    {
        $day = intdiv(time(), 86400) * 86400;
        $e1 = $this->insertEvent('agg', $day + 10, 7, 'a');
        $e2 = $this->insertEvent('agg', $day + 20, 7, 'a');
        $e3 = $this->insertEvent('agg', $day + 30, 7, 'b');
        $e4 = $this->insertEvent('agg', $day + 40, 8, 'b');
        $e5 = $this->insertEvent('agg', $day + 50, 8, 'c');
        $bot = $this->insertEvent('agg', $day + 60, 8, 'bot', null, null, 1);
        $this->insertCustomEvent('agg', $e1, 'cta', 'click', $day + 10);
        $this->insertCustomEvent('agg', $e1, 'cta', 'click', $day + 10);
        $this->insertCustomEvent('agg', $e2, 'cta', 'click', $day + 20);
        $this->insertCustomEvent('agg', $e3, 'cta', 'click', $day + 30);
        $this->insertCustomEvent('agg', $e4, 'cta', 'click', $day + 40);
        $this->insertCustomEvent('agg', $e5, 'form', 'submit', $day + 50);
        $this->insertCustomEvent('agg', $bot, 'cta', 'click', $day + 60);
        // belongs to another day -> not counted
        $old = $this->insertEvent('agg', $day - 100, 7, 'z');
        $this->insertCustomEvent('agg', $old, 'cta', 'click', $day - 100);

        $this->subject->rebuildDay($day, 'agg');

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_custom_event')
            ->select(['*'], 'tx_analytics_summary_custom_event', ['site_identifier' => 'agg', 'day' => $day], [], ['page_id' => 'ASC', 'category' => 'ASC'])->fetchAllAssociative();
        self::assertCount(3, $rows);
        self::assertSame([7, 'cta', 'click', 4, 2], [(int)$rows[0]['page_id'], $rows[0]['category'], $rows[0]['name'], (int)$rows[0]['hits'], (int)$rows[0]['unique_visitors']]);
        self::assertSame([8, 'cta', 'click', 1, 1], [(int)$rows[1]['page_id'], $rows[1]['category'], $rows[1]['name'], (int)$rows[1]['hits'], (int)$rows[1]['unique_visitors']]);
        self::assertSame([8, 'form', 'submit', 1, 1], [(int)$rows[2]['page_id'], $rows[2]['category'], $rows[2]['name'], (int)$rows[2]['hits'], (int)$rows[2]['unique_visitors']]);

        $site = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site')
            ->select(['*'], 'tx_analytics_summary_site', ['site_identifier' => 'agg', 'day' => $day])->fetchAssociative();
        self::assertSame(3, (int)$site['event_visitors']);
    }

    #[Test]
    public function measuredVisitorsCountMatchedBeaconsEvenWithoutEngagementValues(): void
    {
        $day = intdiv(time(), 86400) * 86400;
        // events-only site: beacons matched, engagement never measured
        $a = $this->insertEvent('agg', $day + 10, 7, 'a', null, null, 0, null, null, true);
        $this->insertEvent('agg', $day + 20, 7, 'b', null, null, 0, null, null, true);
        $this->insertEvent('agg', $day + 30, 8, 'b', null, null, 0, null, null, true);
        // no beacon at all (no consent)
        $this->insertEvent('agg', $day + 40, 7, 'c');
        $this->insertCustomEvent('agg', $a, 'cta', 'click', $day + 10);

        $this->subject->rebuildDay($day, 'agg');

        $site = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site')
            ->select(['*'], 'tx_analytics_summary_site', ['site_identifier' => 'agg', 'day' => $day])->fetchAssociative();
        self::assertSame(2, (int)$site['measured_visitors']);
        self::assertSame(1, (int)$site['event_visitors']);
        self::assertSame(0, (int)$site['engaged_views']);
        self::assertLessThanOrEqual((int)$site['measured_visitors'], (int)$site['event_visitors'], 'event share must not exceed 100 %');

        $page = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')
            ->select(['*'], 'tx_analytics_summary_page', ['site_identifier' => 'agg', 'day' => $day, 'page_id' => 7])->fetchAssociative();
        self::assertSame(2, (int)$page['measured_visitors']);
        self::assertSame(0, (int)$page['engaged_views']);
        self::assertSame(3, (int)$page['pageviews']);
    }

    #[Test]
    public function rebuildDayIsIdempotentForNewTables(): void
    {
        $day = intdiv(time(), 86400) * 86400;
        $e1 = $this->insertEvent('agg', $day + 10, 7, 'a', 40000, 80);
        $this->insertEvent('agg', $day + 20, 7, 'b', 1000, 10);
        $this->insertCustomEvent('agg', $e1, 'cta', 'click', $day + 10);

        $snapshot = function () use ($day): array {
            $result = [];
            foreach (['tx_analytics_summary_page', 'tx_analytics_summary_site', 'tx_analytics_summary_custom_event', 'tx_analytics_summary_bounce'] as $table) {
                $rows = $this->getConnectionPool()->getConnectionForTable($table)
                    ->select(['*'], $table, ['site_identifier' => 'agg', 'day' => $day])->fetchAllAssociative();
                $result[$table] = array_map(static function (array $row): array {
                    unset($row['uid']);
                    return $row;
                }, $rows);
            }
            return $result;
        };

        $this->subject->rebuildDay($day, 'agg');
        $first = $snapshot();
        $this->subject->rebuildDay($day, 'agg');

        self::assertSame($first, $snapshot());
        self::assertCount(1, $first['tx_analytics_summary_custom_event']);
        self::assertSame(2, (int)$first['tx_analytics_summary_bounce'][0]['sessions_measured']);
    }

    #[Test]
    public function purgeRemovesOldCustomEvents(): void
    {
        $now = time();
        $old = $now - 40 * 86400;
        $this->insertCustomEvent('agg', 999, 'cta', 'click', $old);
        $this->insertCustomEvent('agg', 998, 'cta', 'click', $now);
        $this->insertCustomEvent('other', 997, 'cta', 'click', $old);

        $this->subject->purgeCustomEventsOlderThan('agg', 30);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_custom_event');
        self::assertSame(1, (int)$connection->count('*', 'tx_analytics_custom_event', ['site_identifier' => 'agg']));
        self::assertSame(1, (int)$connection->count('*', 'tx_analytics_custom_event', ['site_identifier' => 'other']));
    }

    #[Test]
    public function getEngagementForPageComputesRates(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $yesterday = (new \DateTimeImmutable('today -1 day'))->getTimestamp();
        $old = (new \DateTimeImmutable('today -20 days'))->getTimestamp();
        $page = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page');
        $row = static fn (int $day, int $lang, int $engaged, int $sum, int $median): array => [
            'day' => $day, 'site_identifier' => 'eng', 'page_id' => 70, 'language_uid' => $lang,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 20,
            'engaged_views' => $engaged, 'engaged_ms_sum' => $sum, 'engaged_ms_median' => $median,
            'scroll_25' => $engaged, 'scroll_50' => 5, 'scroll_75' => 3, 'scroll_100' => 1,
        ];
        $page->insert('tx_analytics_summary_page', $row($today, 0, 10, 100000, 8000));
        $page->insert('tx_analytics_summary_page', $row($yesterday, 0, 30, 450000, 12000));
        $page->insert('tx_analytics_summary_page', $row($old, 0, 99, 999999, 1));
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_bounce')->insert('tx_analytics_summary_bounce', [
            'day' => $today, 'site_identifier' => 'eng', 'page_id' => 70, 'sessions' => 20, 'bounces' => 8,
            'sessions_measured' => 10, 'bounces_measured' => 4, 'bounces_engaged' => 1,
        ]);

        $result = $this->subject->getEngagementForPage(70, 7);

        self::assertSame(40, $result['pageviews']);
        self::assertSame(40, $result['engaged_views']);
        // (100000 + 450000) / 40
        self::assertSame(13750, $result['engaged_ms_avg']);
        // (10 * 8000 + 30 * 12000) / 40
        self::assertSame(11000, $result['engaged_ms_median']);
        self::assertSame(['25' => 40, '50' => 10, '75' => 6, '100' => 2], array_map('intval', $result['scroll']));
        self::assertSame(10, $result['sessions_measured']);
        self::assertSame(4, $result['bounces_measured']);
        self::assertSame(1, $result['bounces_engaged']);

        $previous = $this->subject->getEngagementForPage(70, 7, 8 + 12);
        self::assertSame(99, $previous['engaged_views']);
    }

    #[Test]
    public function getEngagementForPageReturnsNullAveragesWithoutData(): void
    {
        $result = $this->subject->getEngagementForPage(71, 7);

        self::assertSame(0, $result['engaged_views']);
        self::assertNull($result['engaged_ms_avg']);
        self::assertNull($result['engaged_ms_median']);
        self::assertSame(0, $result['sessions_measured']);
    }

    #[Test]
    public function getCustomEventsForPageComputesShare(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $old = (new \DateTimeImmutable('today -20 days'))->getTimestamp();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $today, 'site_identifier' => 'ev', 'page_id' => 72, 'language_uid' => 0,
            'pageviews' => 10, 'measured_visitors' => 8,
        ]);
        $events = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_custom_event');
        $events->insert('tx_analytics_summary_custom_event', [
            'day' => $today, 'site_identifier' => 'ev', 'page_id' => 72, 'category' => 'cta', 'name' => 'click', 'hits' => 9, 'unique_visitors' => 2,
        ]);
        $events->insert('tx_analytics_summary_custom_event', [
            'day' => $today, 'site_identifier' => 'ev', 'page_id' => 72, 'category' => 'download', 'name' => 'pdf', 'hits' => 3, 'unique_visitors' => 4,
        ]);
        $events->insert('tx_analytics_summary_custom_event', [
            'day' => $old, 'site_identifier' => 'ev', 'page_id' => 72, 'category' => 'cta', 'name' => 'click', 'hits' => 100, 'unique_visitors' => 50,
        ]);

        $result = $this->subject->getCustomEventsForPage(72, 7);

        self::assertCount(2, $result);
        self::assertSame('cta', $result[0]['category']);
        self::assertSame(9, $result[0]['hits']);
        self::assertSame(2, $result[0]['unique_visitors']);
        self::assertEqualsWithDelta(0.25, $result[0]['share'], 0.0001);
        self::assertSame('pdf', $result[1]['name']);
        self::assertEqualsWithDelta(0.5, $result[1]['share'], 0.0001);
    }

    #[Test]
    public function getCustomEventsForPageReturnsNullShareWithoutMeasuredVisitors(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_custom_event')->insert('tx_analytics_summary_custom_event', [
            'day' => $today, 'site_identifier' => 'ev', 'page_id' => 73, 'category' => 'cta', 'name' => 'click', 'hits' => 2, 'unique_visitors' => 1,
        ]);

        $result = $this->subject->getCustomEventsForPage(73, 7);

        self::assertCount(1, $result);
        self::assertNull($result[0]['share']);
    }
    private function insertSummaryCustomEvent(string $site, int $day, int $pageId, string $category, string $name, int $hits, int $visitors): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_custom_event')->insert('tx_analytics_summary_custom_event', [
            'day' => $day, 'site_identifier' => $site, 'page_id' => $pageId, 'category' => $category, 'name' => $name,
            'hits' => $hits, 'unique_visitors' => $visitors,
        ]);
    }

    #[Test]
    public function getCustomEventTotalsForSiteKeepsSitesApartAndSupportsOffset(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $previous = (new \DateTimeImmutable('today -9 days'))->getTimestamp();
        $this->insertSummaryCustomEvent('site-a', $today, 1, 'cta', 'click', 5, 3);
        $this->insertSummaryCustomEvent('site-a', $today, 2, 'cta', 'click', 2, 2);
        $this->insertSummaryCustomEvent('site-b', $today, 1, 'cta', 'click', 100, 50);
        $this->insertSummaryCustomEvent('site-a', $today, 1, 'download', 'pdf', 9, 4);
        $this->insertSummaryCustomEvent('site-a', $previous, 1, 'cta', 'click', 40, 20);

        $current = $this->subject->getCustomEventTotalsForSite('site-a', 7);
        $before = $this->subject->getCustomEventTotalsForSite('site-a', 7, 8);

        self::assertSame([
            ['category' => 'download', 'name' => 'pdf', 'hits' => 9, 'unique_visitors' => 4],
            ['category' => 'cta', 'name' => 'click', 'hits' => 7, 'unique_visitors' => 5],
        ], $current);
        self::assertSame([['category' => 'cta', 'name' => 'click', 'hits' => 40, 'unique_visitors' => 20]], $before);
    }

    #[Test]
    public function getVisitorsWithEventAndMeasuredVisitorsForSiteSumDailyValuesPerSite(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $yesterday = (new \DateTimeImmutable('today -1 day'))->getTimestamp();
        $old = (new \DateTimeImmutable('today -30 days'))->getTimestamp();
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_site');
        foreach ([['site-a', $today, 10, 4], ['site-a', $yesterday, 6, 1], ['site-a', $old, 99, 99], ['site-b', $today, 1000, 500]] as [$site, $day, $measured, $withEvent]) {
            $connection->insert('tx_analytics_summary_site', [
                'day' => $day, 'site_identifier' => $site, 'measured_visitors' => $measured, 'event_visitors' => $withEvent,
            ]);
        }

        self::assertSame(16, $this->subject->getMeasuredVisitorsForSite('site-a', 7));
        self::assertSame(5, $this->subject->getVisitorsWithEventForSite('site-a', 7));
        self::assertSame(99, $this->subject->getMeasuredVisitorsForSite('site-a', 7, 29));
        self::assertSame(0, $this->subject->getVisitorsWithEventForSite('unknown', 7));
    }

    #[Test]
    public function getDailyCustomEventSeriesByCategoryGroupsByCategoryAndDay(): void
    {
        // Summary rows are UTC day buckets, independent of the server timezone.
        $today = $this->utcDay(0);
        $yesterday = $this->utcDay(1);
        $this->insertSummaryCustomEvent('site-a', $today, 1, 'cta', 'click', 5, 3);
        $this->insertSummaryCustomEvent('site-a', $today, 2, 'cta', 'other', 2, 2);
        $this->insertSummaryCustomEvent('site-a', $yesterday, 1, 'download', 'pdf', 9, 4);
        $this->insertSummaryCustomEvent('site-b', $today, 1, 'cta', 'click', 100, 50);

        $series = $this->subject->getDailyCustomEventSeriesByCategory('site-a', 7);

        self::assertSame(['cta' => [gmdate('Y-m-d', $today) => 7], 'download' => [gmdate('Y-m-d', $yesterday) => 9]], $series);
    }

    #[Test]
    public function getPagesForCustomEventRanksPagesWithShareOfPageVisitors(): void
    {
        $today = (new \DateTimeImmutable('today'))->getTimestamp();
        $pages = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page');
        $pages->insert('tx_analytics_summary_page', ['day' => $today, 'site_identifier' => 'site-a', 'page_id' => 1, 'language_uid' => 0, 'measured_visitors' => 8]);
        $this->insertSummaryCustomEvent('site-a', $today, 1, 'cta', 'click', 5, 2);
        $this->insertSummaryCustomEvent('site-a', $today, 2, 'cta', 'click', 9, 3);
        $this->insertSummaryCustomEvent('site-a', $today, 1, 'cta', 'other', 50, 40);
        $this->insertSummaryCustomEvent('site-b', $today, 3, 'cta', 'click', 70, 30);

        $result = $this->subject->getPagesForCustomEvent('site-a', 'cta', 'click', 7);

        self::assertCount(2, $result);
        self::assertSame(2, $result[0]['page_id']);
        self::assertSame(9, $result[0]['hits']);
        self::assertNull($result[0]['share']);
        self::assertSame(1, $result[1]['page_id']);
        self::assertEqualsWithDelta(0.25, $result[1]['share'], 0.0001);
    }

    private function utcDay(int $daysAgo): int
    {
        return (intdiv(time(), 86400) - $daysAgo) * 86400;
    }

    #[Test]
    public function getDailySeriesForPageFillsMissingDaysWithZero(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page');
        foreach ([[0, 10, 8], [2, 4, 3], [10, 999, 99]] as [$daysAgo, $pageviews, $visitors]) {
            $connection->insert('tx_analytics_summary_page', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => 'main', 'page_id' => 500, 'language_uid' => 0,
                'content_namespace' => null, 'content_identifier' => null, 'pageviews' => $pageviews, 'unique_visitors' => $visitors,
            ]);
        }

        $series = $this->subject->getDailySeriesForPage(500, 6);

        self::assertCount(7, $series['labels']);
        self::assertSame([0, 0, 0, 0, 4, 0, 10], $series['pageviews']);
        self::assertSame([0, 0, 0, 0, 3, 0, 8], $series['visitors']);
        self::assertSame(gmdate('Y-m-d', $this->utcDay(0)), $series['labels'][6]);
    }

    #[Test]
    public function getDailySeriesForPageReturnsZerosForPageWithoutData(): void
    {
        $series = $this->subject->getDailySeriesForPage(999, 6);

        self::assertSame(array_fill(0, 7, 0), $series['pageviews']);
        self::assertSame(array_fill(0, 7, 0), $series['visitors']);
    }

    #[Test]
    public function getSearchConsoleSummaryForPageWithOffsetUsesPreviousWindow(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        foreach ([[0, 5], [10, 7]] as [$daysAgo, $clicks]) {
            $connection->insert('tx_analytics_gsc_page', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => 'main', 'page_id' => 501,
                'clicks' => $clicks, 'impressions' => 100, 'position_sum' => 500,
            ]);
        }

        self::assertSame(5, $this->subject->getSearchConsoleSummaryForPage(501, 6)['clicks']);
        self::assertSame(7, $this->subject->getSearchConsoleSummaryForPage(501, 6, 7)['clicks']);
    }

    #[Test]
    public function getLatestSearchConsoleDayForPageReturnsLatestDayOfThePagesSite(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        foreach ([['main', 502, 5], ['main', 503, 2], ['other', 504, 0]] as [$site, $page, $daysAgo]) {
            $connection->insert('tx_analytics_gsc_page', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => $site, 'page_id' => $page,
                'clicks' => 1, 'impressions' => 10, 'position_sum' => 30,
            ]);
        }

        // Page 502 has no rows in the last days, but the site has: Google's data reaches 2 days ago.
        self::assertSame($this->utcDay(2), $this->subject->getLatestSearchConsoleDayForPage(502));
        self::assertNull($this->subject->getLatestSearchConsoleDayForPage(505));
    }

    #[Test]
    public function getSearchConsoleSummaryForPageInRangeExcludesTheEndDay(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        foreach ([[3, 5], [4, 7], [10, 100]] as [$daysAgo, $clicks]) {
            $connection->insert('tx_analytics_gsc_page', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => 'main', 'page_id' => 506,
                'clicks' => $clicks, 'impressions' => 100, 'position_sum' => 400,
            ]);
        }

        $summary = $this->subject->getSearchConsoleSummaryForPageInRange(506, $this->utcDay(9), $this->utcDay(3));

        self::assertSame(7, $summary['clicks']);
        self::assertSame(4.0, $summary['position']);
    }

    /**
     * Indexes the backend views rely on, measured with one year of data for 2,000 pages
     * (up to 3.2 million rows per table): without them, the per-page views took up to 5 s
     * and the dashboard up to 4 s.
     *
     * - (page_id, day): everything shown for one page over a period
     * - (site_identifier, day, ...): site-wide breakdowns, including the summed columns so
     *   the rows of a whole year can be read from the index alone
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function requiredIndexes(): array
    {
        return [
            'page: per page' => ['tx_analytics_summary_page', ['page_id', 'day']],
            'page: site-wide' => ['tx_analytics_summary_page', ['site_identifier', 'day', 'page_id', 'pageviews', 'measured_visitors']],
            'bounce: per page' => ['tx_analytics_summary_bounce', ['page_id', 'day']],
            'referrer: per page' => ['tx_analytics_summary_referrer', ['page_id', 'day']],
            'referrer: search landing pages' => ['tx_analytics_summary_referrer', ['site_identifier', 'referrer_type', 'day', 'page_id', 'hits']],
            'device: per page' => ['tx_analytics_summary_device', ['page_id', 'day']],
            'device: site-wide' => ['tx_analytics_summary_device', ['site_identifier', 'day', 'device_type', 'hits']],
            'browser: per page' => ['tx_analytics_summary_browser', ['page_id', 'day']],
            'browser: site-wide' => ['tx_analytics_summary_browser', ['site_identifier', 'day', 'browser', 'hits']],
            'language: per page' => ['tx_analytics_summary_language', ['page_id', 'day']],
            'visitor type: per page' => ['tx_analytics_summary_visitor_type', ['page_id', 'day']],
            'traffic: per page' => ['tx_analytics_summary_traffic', ['page_id', 'day']],
            'traffic: site-wide' => ['tx_analytics_summary_traffic', ['site_identifier', 'day', 'is_bot', 'hits']],
            'transition: next pages' => ['tx_analytics_summary_transition', ['from_page_id', 'day']],
            // One index for the totals and for the pages of one event: with a separate
            // (site, category, name, ...) index MariaDB chose that one for the totals and read
            // the whole history instead of the period.
            'custom events: site-wide and pages of one event' => ['tx_analytics_summary_custom_event', ['site_identifier', 'day', 'category', 'name', 'page_id', 'hits', 'unique_visitors']],
            'gsc page: per page' => ['tx_analytics_gsc_page', ['page_id', 'day']],
            'gsc page: site-wide and latest day' => ['tx_analytics_gsc_page', ['site_identifier', 'day', 'page_id', 'clicks', 'impressions', 'position_sum']],
            'gsc query: per page' => ['tx_analytics_gsc_query', ['page_id', 'day']],
        ];
    }

    /**
     * @param list<string> $columns
     */
    #[Test]
    #[DataProvider('requiredIndexes')]
    public function tableHasIndexForBackendQueries(string $table, array $columns): void
    {
        $indexes = $this->getConnectionPool()->getConnectionForTable($table)->createSchemaManager()->listTableIndexes($table);
        $indexColumns = array_values(array_map(static fn ($index): array => $index->getColumns(), $indexes));

        self::assertContains($columns, $indexColumns);
    }

    #[Test]
    public function getPagesForCustomEventReturnsTheTopPagesUpToTheLimit(): void
    {
        $today = $this->utcDay(0);
        foreach ([1 => 5, 2 => 9, 3 => 7] as $page => $hits) {
            $this->insertSummaryCustomEvent('site-a', $today, $page, 'cta', 'click', $hits, 1);
        }

        $result = $this->subject->getPagesForCustomEvent('site-a', 'cta', 'click', 7, 2);

        self::assertSame([2, 3], array_column($result, 'page_id'));
    }

    #[Test]
    public function getBounceStatsForPageWithOffsetExcludesToday(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_bounce');
        foreach ([[0, 10, 9], [1, 20, 5], [2, 40, 40]] as [$daysAgo, $sessions, $bounces]) {
            $connection->insert('tx_analytics_summary_bounce', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => 'main', 'page_id' => 507, 'sessions' => $sessions, 'bounces' => $bounces,
            ]);
        }

        self::assertSame(['sessions' => 20, 'bounces' => 5, 'rate' => 25.0], $this->subject->getBounceStatsForPage(507, 0, 1));
        self::assertSame(30, $this->subject->getBounceStatsForPage(507, 1)['sessions']);
    }

    #[Test]
    public function getPreviousPeriodKpisForPageWithOffsetPrecedesTheShiftedPeriod(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page');
        foreach ([[7, 100], [8, 5], [14, 3], [15, 1000]] as [$daysAgo, $pageviews]) {
            $connection->insert('tx_analytics_summary_page', [
                'day' => $this->utcDay($daysAgo), 'site_identifier' => 'main', 'page_id' => 508, 'language_uid' => 0,
                'pageviews' => $pageviews, 'unique_visitors' => 1,
            ]);
        }

        // Current period: the 7 complete days up to yesterday (7..1 days ago); previous: 14..8 days ago.
        $previous = $this->subject->getPreviousPeriodKpisForPage(508, 6, 1);

        self::assertSame(8, $previous['pageviews']);
        self::assertSame($this->utcDay(14), $previous['from']);
        self::assertSame($this->utcDay(8), $previous['to']);
    }
}
