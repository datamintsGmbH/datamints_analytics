<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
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
}
