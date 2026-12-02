<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SummaryRepositoryTest extends FunctionalTestCase
{
    protected $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private SummaryRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new SummaryRepository();

        $today = (new \DateTimeImmutable('today'))->getTimestamp();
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

    /**
     * @test
     */
    public function getPageSummaryGroupsByContentIdentifier(): void
    {
        $rows = $this->subject->getPageSummary(8, 30);

        self::assertCount(2, $rows);
        $newsRow = current(array_filter($rows, fn (array $row) => $row['content_identifier'] === 'news:42'));
        self::assertSame(3, (int)$newsRow['pageviews']);
    }

    /**
     * @test
     */
    public function getDeviceBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getDeviceBreakdownForSites(['main'], 7);

        self::assertSame(15, $breakdown['desktop']);
        self::assertSame(4, $breakdown['mobile']);
    }

    /**
     * @test
     */
    public function getDeviceBreakdownForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getDeviceBreakdownForSites([], 7));
    }

    /**
     * @test
     */
    public function getBrowserBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getBrowserBreakdownForSites(['main'], 7);

        self::assertSame(7, $breakdown['chrome']);
        self::assertSame(3, $breakdown['firefox']);
    }

    /**
     * @test
     */
    public function getTopPagesForSitesReturnsDescendingLimitedList(): void
    {
        $top = $this->subject->getTopPagesForSites(['main'], 7, 1);

        self::assertCount(1, $top);
        self::assertSame(8, $top[0]['page_id']);
        self::assertSame(10, $top[0]['pageviews']);
    }

    /**
     * @test
     */
    public function getDeviceBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getDeviceBreakdownForPage(8, 7);

        self::assertSame(['desktop' => 6, 'mobile' => 4], $breakdown);
    }

    /**
     * @test
     */
    public function getBrowserBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getBrowserBreakdownForPage(8, 7);

        self::assertSame(['chrome' => 7, 'firefox' => 3], $breakdown);
    }

    /**
     * @test
     */
    public function getReferrerTypeBreakdownForPageGroupsByType(): void
    {
        $breakdown = $this->subject->getReferrerTypeBreakdownForPage(8, 7);

        self::assertSame(5, $breakdown['direct']);
        self::assertSame(5, $breakdown['search']);
    }

    /**
     * @test
     */
    public function getTopReferrerHostsForPageReturnsDescendingList(): void
    {
        $top = $this->subject->getTopReferrerHostsForPage(8, 7, 5);

        self::assertSame('www.google.de', $top[0]['referrer_host']);
        self::assertSame(4, $top[0]['hits']);
    }

    /**
     * @test
     */
    public function getPageviewsForPageIdsSumsAcrossContentItems(): void
    {
        $map = $this->subject->getPageviewsForPageIds([8, 5], 7);

        self::assertSame(10, $map[8]);
        self::assertSame(5, $map[5]);
    }

    /**
     * @test
     */
    public function getPageviewsForPageIdsOmitsPageIdsWithoutData(): void
    {
        $map = $this->subject->getPageviewsForPageIds([8, 999999], 7);

        self::assertSame([8 => 10], $map);
    }

    /**
     * @test
     */
    public function getPageviewsForPageIdsReturnsEmptyArrayForEmptyInput(): void
    {
        self::assertSame([], $this->subject->getPageviewsForPageIds([], 7));
    }

    /**
     * @test
     */
    public function getSearchLandingPageviewsForSitesOnlyCountsSearchReferrers(): void
    {
        $map = $this->subject->getSearchLandingPageviewsForSites(['main'], 7);

        // 4 (google.de) + 1 (bing.com) from the fixture, the "direct" row (hits: 5) excluded.
        self::assertSame([8 => 5], $map);
    }

    /**
     * @test
     */
    public function getSearchLandingPageviewsForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getSearchLandingPageviewsForSites([], 7));
    }

    /**
     * @test
     */
    public function getNextPageHitsForPageOnlyIncludesTransitionsFromThatPage(): void
    {
        $map = $this->subject->getNextPageHitsForPage(8, 7);

        self::assertSame(6, $map[5]);
        self::assertSame(4, $map[0]);
        self::assertCount(2, $map);
    }

    /**
     * @test
     */
    public function getNextPageHitsForPageReturnsEmptyArrayWhenNoTransitionsExist(): void
    {
        self::assertSame([], $this->subject->getNextPageHitsForPage(999999, 7));
    }

    /**
     * @test
     */
    public function getTrafficTypeBreakdownForSitesSumsAcrossPages(): void
    {
        $breakdown = $this->subject->getTrafficTypeBreakdownForSites(['main'], 7);

        self::assertSame(13, $breakdown['human']);
        self::assertSame(2, $breakdown['bot']);
    }

    /**
     * @test
     */
    public function getTrafficTypeBreakdownForSitesReturnsEmptyArrayForNoSites(): void
    {
        self::assertSame([], $this->subject->getTrafficTypeBreakdownForSites([], 7));
    }

    /**
     * @test
     */
    public function getTrafficTypeBreakdownForPageOnlyIncludesThatPage(): void
    {
        $breakdown = $this->subject->getTrafficTypeBreakdownForPage(8, 7);

        self::assertSame(['human' => 8, 'bot' => 2], $breakdown);
    }
}
