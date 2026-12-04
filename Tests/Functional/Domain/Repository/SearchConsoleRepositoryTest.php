<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\SearchConsoleRepository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private const DAY = 19500 * 86400;

    public function testReplaceSiteDayDeletesBeforeInserting(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replaceSiteDay(self::DAY, 'hut', ['desktop' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replaceSiteDay(self::DAY, 'hut', ['desktop' => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 90.0]]);

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_site')
            ->select(['*'], 'tx_analytics_gsc_site', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative();

        self::assertCount(1, $rows);
        self::assertSame(2, (int)$rows[0]['clicks']);
        self::assertSame(20, (int)$rows[0]['impressions']);
        self::assertSame('desktop', $rows[0]['device_type']);
        self::assertEqualsWithDelta(90.0, (float)$rows[0]['position_sum'], 0.001);
    }

    public function testReplaceSiteDayWritesOneRowPerDeviceType(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replaceSiteDay(self::DAY, 'hut', [
            'desktop' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0],
            'mobile' => ['clicks' => 3, 'impressions' => 30, 'positionSum' => 60.0],
        ]);

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_site')
            ->select(['*'], 'tx_analytics_gsc_site', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative();

        self::assertCount(2, $rows);
    }

    public function testReplacePageDayDeletesBeforeInserting(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replacePageDay(self::DAY, 'hut', [5 => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replacePageDay(self::DAY, 'hut', [5 => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 90.0]]);

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page')
            ->select(['*'], 'tx_analytics_gsc_page', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative();

        self::assertCount(1, $rows);
        self::assertSame(2, (int)$rows[0]['clicks']);
        self::assertSame(20, (int)$rows[0]['impressions']);
        self::assertSame(5, (int)$rows[0]['page_id']);
        self::assertEqualsWithDelta(90.0, (float)$rows[0]['position_sum'], 0.001);
    }

    public function testReplacePageDayDoesNotTouchOtherSitesOrDays(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replacePageDay(self::DAY, 'hut', [5 => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replacePageDay(self::DAY, 'other-site', [5 => ['clicks' => 9, 'impressions' => 90, 'positionSum' => 9.0]]);
        $repo->replacePageDay(self::DAY + 86400, 'hut', [5 => ['clicks' => 7, 'impressions' => 70, 'positionSum' => 7.0]]);

        $repo->replacePageDay(self::DAY, 'hut', [5 => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 90.0]]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page');
        self::assertCount(1, $connection->select(['*'], 'tx_analytics_gsc_page', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative());
        self::assertCount(1, $connection->select(['*'], 'tx_analytics_gsc_page', ['day' => self::DAY, 'site_identifier' => 'other-site'])->fetchAllAssociative());
        self::assertCount(1, $connection->select(['*'], 'tx_analytics_gsc_page', ['day' => self::DAY + 86400, 'site_identifier' => 'hut'])->fetchAllAssociative());
    }

    public function testReplaceQueryDayDeletesBeforeInserting(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 90.0]]);

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query')
            ->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'hut', 'page_id' => 5])->fetchAllAssociative();

        self::assertCount(1, $rows);
        self::assertSame(2, (int)$rows[0]['clicks']);
        self::assertSame('trachtenmarkt', $rows[0]['query']);
    }

    public function testReplaceQueryDayKeepsPageScopedAndSiteWideRowsSeparate(): void
    {
        $repo = new SearchConsoleRepository();
        // page_id = 0 denotes the site-wide rows; must not be clobbered by a page-scoped replace for the same day/site.
        $repo->replaceQueryDay(self::DAY, 'hut', 0, ['trachtenmarkt' => ['clicks' => 5, 'impressions' => 50, 'positionSum' => 25.0]]);
        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);

        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 90.0]]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query');
        $siteWideRows = $connection->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'hut', 'page_id' => 0])->fetchAllAssociative();
        $pageRows = $connection->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'hut', 'page_id' => 5])->fetchAllAssociative();

        self::assertCount(1, $siteWideRows);
        self::assertSame(5, (int)$siteWideRows[0]['clicks']);
        self::assertCount(1, $pageRows);
        self::assertSame(2, (int)$pageRows[0]['clicks']);
    }

    public function testClearQueryDayDeletesAllRowsForDayRegardlessOfPageId(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replaceQueryDay(self::DAY, 'hut', 0, ['trachtenmarkt' => ['clicks' => 5, 'impressions' => 50, 'positionSum' => 25.0]]);
        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replaceQueryDay(self::DAY, 'hut', 7, ['other' => ['clicks' => 2, 'impressions' => 20, 'positionSum' => 20.0]]);

        $repo->clearQueryDay(self::DAY, 'hut');

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query')
            ->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative();
        self::assertCount(0, $rows, 'clearQueryDay must delete page-scoped AND page_id = 0 rows alike - it has no page_id predicate');
    }

    public function testClearQueryDayDoesNotTouchOtherSitesOrDays(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->replaceQueryDay(self::DAY, 'hut', 5, ['trachtenmarkt' => ['clicks' => 1, 'impressions' => 10, 'positionSum' => 45.0]]);
        $repo->replaceQueryDay(self::DAY, 'other-site', 5, ['trachtenmarkt' => ['clicks' => 9, 'impressions' => 90, 'positionSum' => 9.0]]);
        $repo->replaceQueryDay(self::DAY + 86400, 'hut', 5, ['trachtenmarkt' => ['clicks' => 7, 'impressions' => 70, 'positionSum' => 7.0]]);

        $repo->clearQueryDay(self::DAY, 'hut');

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query');
        self::assertCount(0, $connection->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'hut'])->fetchAllAssociative());
        self::assertCount(1, $connection->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY, 'site_identifier' => 'other-site'])->fetchAllAssociative());
        self::assertCount(1, $connection->select(['*'], 'tx_analytics_gsc_query', ['day' => self::DAY + 86400, 'site_identifier' => 'hut'])->fetchAllAssociative());
    }

    public function testCacheUrlMappingRoundTripsThroughFindCachedUrlMapping(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->cacheUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns', 5, null, null);

        self::assertSame(
            ['pageId' => 5, 'contentNamespace' => null, 'contentIdentifier' => null],
            $repo->findCachedUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns')
        );
        self::assertNull($repo->findCachedUrlMapping('hut', 'https://www.hut-weilheim.de/unknown'));
    }

    public function testCacheUrlMappingRoundTripsContentNamespaceAndIdentifier(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->cacheUrlMapping('hut', 'https://www.hut-weilheim.de/news/42', 8, 'tx_news_pi1', 'news:42');

        self::assertSame(
            ['pageId' => 8, 'contentNamespace' => 'tx_news_pi1', 'contentIdentifier' => 'news:42'],
            $repo->findCachedUrlMapping('hut', 'https://www.hut-weilheim.de/news/42')
        );
    }

    public function testCacheUrlMappingOverwritesPreviousMappingForSameUrl(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->cacheUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns', 5, null, null);
        $repo->cacheUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns', 9, 'tx_news_pi1', 'news:1');

        self::assertSame(
            ['pageId' => 9, 'contentNamespace' => 'tx_news_pi1', 'contentIdentifier' => 'news:1'],
            $repo->findCachedUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns')
        );

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_url_map')
            ->select(['*'], 'tx_analytics_gsc_url_map', ['site_identifier' => 'hut'])->fetchAllAssociative();
        self::assertCount(1, $rows);
    }

    public function testCacheUrlMappingIsScopedBySiteIdentifier(): void
    {
        $repo = new SearchConsoleRepository();
        $repo->cacheUrlMapping('hut', 'https://www.hut-weilheim.de/ueber-uns', 5, null, null);

        self::assertNull($repo->findCachedUrlMapping('other-site', 'https://www.hut-weilheim.de/ueber-uns'));
    }

    public function testBackfillCompletedUntilDefaultsToZeroThenPersists(): void
    {
        $repo = new SearchConsoleRepository();

        self::assertSame(0, $repo->getBackfillCompletedUntil('hut'));

        $repo->setBackfillCompletedUntil('hut', self::DAY);
        self::assertSame(self::DAY, $repo->getBackfillCompletedUntil('hut'));
    }

    public function testSetBackfillCompletedUntilOverwritesPreviousValue(): void
    {
        $repo = new SearchConsoleRepository();

        $repo->setBackfillCompletedUntil('hut', self::DAY);
        $repo->setBackfillCompletedUntil('hut', self::DAY + 86400);

        self::assertSame(self::DAY + 86400, $repo->getBackfillCompletedUntil('hut'));

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_import_state')
            ->select(['*'], 'tx_analytics_gsc_import_state', ['site_identifier' => 'hut'])->fetchAllAssociative();
        self::assertCount(1, $rows);
    }

    public function testBackfillCompletedUntilIsScopedBySiteIdentifier(): void
    {
        $repo = new SearchConsoleRepository();

        $repo->setBackfillCompletedUntil('hut', self::DAY);

        self::assertSame(0, $repo->getBackfillCompletedUntil('other-site'));
    }
}
