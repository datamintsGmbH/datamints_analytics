<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\SearchConsole;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Domain\Repository\SearchConsoleRepository;
use Datamints\Analytics\SearchConsole\SearchConsoleClientInterface;
use Datamints\Analytics\SearchConsole\SearchConsoleImportService;
use Datamints\Analytics\SearchConsole\SearchConsoleUrlResolver;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\Features;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Routing\RequestContextFactory;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleImportServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private const SITE_IDENTIFIER = 'hut';
    private const ROOT_PAGE_ID = 1;
    private const UEBER_UNS_PAGE_ID = 2;
    private const SITE_URL = 'sc-domain:example.de';

    protected function setUp(): void
    {
        parent::setUp();

        $this->writeSiteConfiguration(self::SITE_IDENTIFIER, [
            'rootPageId' => self::ROOT_PAGE_ID,
            'base' => 'https://www.hut-weilheim.de/',
        ]);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => self::ROOT_PAGE_ID,
            'pid' => 0,
            'doktype' => 1,
            'is_siteroot' => 1,
            'title' => 'Root',
            'slug' => '/',
        ]);
        $connection->insert('pages', [
            'uid' => self::UEBER_UNS_PAGE_ID,
            'pid' => self::ROOT_PAGE_ID,
            'doktype' => 1,
            'title' => 'Ueber uns',
            'slug' => '/ueber-uns',
        ]);
    }

    private function writeSiteConfiguration(string $identifier, array $configuration): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump($configuration));
    }

    /**
     * Fetches a fresh SiteFinder rather than the DI container's shared
     * instance - the container's SiteFinder is constructed once at kernel
     * boot (before this test's setUp() writes config.yaml) and never
     * re-reads the filesystem afterwards.
     */
    private function getSite(string $identifier = self::SITE_IDENTIFIER): SiteInterface
    {
        return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($identifier);
    }

    private function buildResolver(): SearchConsoleUrlResolver
    {
        return new SearchConsoleUrlResolver(
            new SiteMatcher(
                GeneralUtility::makeInstance(Features::class),
                GeneralUtility::makeInstance(SiteFinder::class),
                GeneralUtility::makeInstance(RequestContextFactory::class)
            ),
            $this->get(ContentContextResolverRegistry::class)
        );
    }

    #[Test]
    public function importRangeWritesSiteDeviceAndQueryRowsFromFourApiCalls(): void
    {
        $site = $this->getSite();

        $client = $this->createStub(SearchConsoleClientInterface::class);
        $client->method('query')->willReturnMap([
            // Two rows for the SAME date+device bucket, with deliberately
            // different impression counts, so that an impressions-weighted
            // position_sum (3.2*50 + 5.0*10 = 210.0) is distinguishable
            // from a plain sum of raw position values (3.2+5.0 = 8.2) -
            // the latter would be what a buggy accumulate() produces.
            [self::SITE_URL, '2026-11-01', '2026-11-01', ['date', 'device'], 25000, 0,
                [
                    ['keys' => ['2026-11-01', 'DESKTOP'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2],
                    ['keys' => ['2026-11-01', 'DESKTOP'], 'clicks' => 2.0, 'impressions' => 10.0, 'position' => 5.0],
                ]],
            [self::SITE_URL, '2026-11-01', '2026-11-01', ['date', 'page'], 25000, 0,
                [['keys' => ['2026-11-01', 'https://www.hut-weilheim.de/ueber-uns'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
            [self::SITE_URL, '2026-11-01', '2026-11-01', ['date', 'page', 'query'], 25000, 0,
                [['keys' => ['2026-11-01', 'https://www.hut-weilheim.de/ueber-uns', 'hut weilheim'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
            [self::SITE_URL, '2026-11-01', '2026-11-01', ['date', 'query'], 100, 0,
                [['keys' => ['2026-11-01', 'hut weilheim'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
        ]);

        $service = new SearchConsoleImportService($client, $this->buildResolver(), new SearchConsoleRepository());

        $service->importRange($site, self::SITE_URL, '2026-11-01', '2026-11-01');

        $siteRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_site')->select(['*'], 'tx_analytics_gsc_site')->fetchAllAssociative();
        self::assertCount(1, $siteRows);
        self::assertSame('desktop', $siteRows[0]['device_type']);
        self::assertSame(7, (int)$siteRows[0]['clicks']);
        self::assertSame(60, (int)$siteRows[0]['impressions']);
        // Impressions-weighted: 3.2*50 + 5.0*10 = 210.0. A plain sum of
        // raw position values (3.2 + 5.0 = 8.2) would fail this assertion.
        self::assertEqualsWithDelta(210.0, (float)$siteRows[0]['position_sum'], 0.001);

        $pageRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page')->select(['*'], 'tx_analytics_gsc_page')->fetchAllAssociative();
        self::assertCount(1, $pageRows);
        self::assertSame(self::UEBER_UNS_PAGE_ID, (int)$pageRows[0]['page_id']);
        self::assertEqualsWithDelta(160.0, (float)$pageRows[0]['position_sum'], 0.001); // 3.2*50

        $queryRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query')->select(['*'], 'tx_analytics_gsc_query')->fetchAllAssociative();
        self::assertCount(2, $queryRows); // one page-scoped, one site-wide (page_id = 0)
        $pageScopedQueryRows = array_values(array_filter($queryRows, static fn (array $row): bool => (int)$row['page_id'] !== 0));
        $siteWideQueryRows = array_values(array_filter($queryRows, static fn (array $row): bool => (int)$row['page_id'] === 0));
        self::assertCount(1, $pageScopedQueryRows);
        self::assertSame(self::UEBER_UNS_PAGE_ID, (int)$pageScopedQueryRows[0]['page_id']);
        self::assertSame('hut weilheim', $pageScopedQueryRows[0]['query']);
        self::assertEqualsWithDelta(160.0, (float)$pageScopedQueryRows[0]['position_sum'], 0.001); // 3.2*50
        self::assertCount(1, $siteWideQueryRows);
        self::assertSame('hut weilheim', $siteWideQueryRows[0]['query']);
        self::assertEqualsWithDelta(160.0, (float)$siteWideQueryRows[0]['position_sum'], 0.001); // 3.2*50

        // The URL was resolved once (by the ['date','page'] call) and cached;
        // the ['date','page','query'] call for the same URL must hit that
        // cache rather than writing a second mapping row.
        $urlMapRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_url_map')->select(['*'], 'tx_analytics_gsc_url_map')->fetchAllAssociative();
        self::assertCount(1, $urlMapRows);
        self::assertSame(self::UEBER_UNS_PAGE_ID, (int)$urlMapRows[0]['page_id']);
    }

    /**
     * Note: this does NOT use $mock->expects(self::exactly(2))->method('query')->with(...)
     * as one might first reach for. PHPUnit's InvokedCount::matches() always returns true
     * regardless of invocation count (confirmed by reading
     * vendor/phpunit/phpunit/src/Framework/MockObject/Rule/InvokedCount.php), so an
     * expects()->with(...) parameter constraint is enforced on EVERY call to that method
     * for the lifetime of the mock - including the three other dimension combinations
     * importRange() also calls query() with (['date','device'], ['date','page'],
     * ['date','query']), which would then fail that constraint immediately. Recording
     * every call's (dimensions, startRow) and asserting on the recorded list afterwards
     * verifies the same thing (pagination behaviour for ['date','page','query']) without
     * tripping over that mock-matcher quirk.
     */
    #[Test]
    public function importRangePaginatesWhenAFullPageOfRowsIsReturned(): void
    {
        $site = $this->getSite();

        $fullPage = array_fill(0, 25000, ['keys' => ['2026-11-01', 'https://www.hut-weilheim.de/ueber-uns', 'q'], 'clicks' => 1.0, 'impressions' => 1.0, 'position' => 1.0]);
        $calls = [];
        $client = $this->createStub(SearchConsoleClientInterface::class);
        $client->method('query')->willReturnCallback(
            function (string $siteUrl, string $start, string $end, array $dimensions, int $rowLimit, int $startRow) use ($fullPage, &$calls) {
                $calls[] = [$dimensions, $startRow];
                if ($dimensions === ['date', 'page', 'query']) {
                    return $startRow === 0 ? $fullPage : []; // second page is empty -> loop must stop
                }
                return [];
            }
        );

        $service = new SearchConsoleImportService($client, $this->buildResolver(), new SearchConsoleRepository());
        $service->importRange($site, self::SITE_URL, '2026-11-01', '2026-11-01');

        $pageQueryStartRows = array_values(array_map(
            static fn (array $call): int => $call[1],
            array_filter($calls, static fn (array $call): bool => $call[0] === ['date', 'page', 'query'])
        ));

        // A full 25000-row page must trigger exactly one more call with startRow=25000;
        // the (empty) second page must stop the loop instead of looping forever. If the
        // stop condition were wrong, this list would either be missing the second call,
        // or (on a genuinely broken stop condition) keep growing - either way this
        // assertion, not a hang, is what catches it, since the stub always eventually
        // returns [] here regardless of how many times it's called.
        self::assertSame([0, 25000], $pageQueryStartRows);

        // The other three dimension combinations must each be called exactly once with
        // startRow=0 - they return 0 rows (less than their rowLimit), so they must not
        // paginate at all.
        self::assertSame([0], array_values(array_map(
            static fn (array $call): int => $call[1],
            array_filter($calls, static fn (array $call): bool => $call[0] === ['date', 'device'])
        )));
        self::assertSame([0], array_values(array_map(
            static fn (array $call): int => $call[1],
            array_filter($calls, static fn (array $call): bool => $call[0] === ['date', 'page'])
        )));
        self::assertSame([0], array_values(array_map(
            static fn (array $call): int => $call[1],
            array_filter($calls, static fn (array $call): bool => $call[0] === ['date', 'query'])
        )));
    }

    /**
     * Final-whole-branch-review finding 1: a page that still appears in
     * the ['date','page'] totals call but drops out of the
     * ['date','page','query'] call entirely (Google's privacy filter can
     * omit rare queries) must have its stale per-page query rows from a
     * PREVIOUS import of that same day cleared - not left behind forever.
     */
    #[Test]
    public function importRangeClearsStalePageQueryRowsWhenAPageDropsOutOfThePageQueryCall(): void
    {
        $site = $this->getSite();
        $date = '2026-11-02';

        $firstClient = $this->createStub(SearchConsoleClientInterface::class);
        $firstClient->method('query')->willReturnMap([
            [self::SITE_URL, $date, $date, ['date', 'device'], 25000, 0, []],
            [self::SITE_URL, $date, $date, ['date', 'page'], 25000, 0,
                [['keys' => [$date, 'https://www.hut-weilheim.de/ueber-uns'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
            [self::SITE_URL, $date, $date, ['date', 'page', 'query'], 25000, 0,
                [['keys' => [$date, 'https://www.hut-weilheim.de/ueber-uns', 'hut weilheim'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
            [self::SITE_URL, $date, $date, ['date', 'query'], 100, 0, []],
        ]);

        $firstImport = new SearchConsoleImportService($firstClient, $this->buildResolver(), new SearchConsoleRepository());
        $firstImport->importRange($site, self::SITE_URL, $date, $date);

        $queryRowsAfterFirstImport = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query')
            ->select(['*'], 'tx_analytics_gsc_query', ['page_id' => self::UEBER_UNS_PAGE_ID])->fetchAllAssociative();
        self::assertCount(1, $queryRowsAfterFirstImport, 'precondition: the first import must have written the page-scoped query row');

        // Second import of the SAME day: the page still has totals, but
        // the page-query call now returns nothing for it at all.
        $secondClient = $this->createStub(SearchConsoleClientInterface::class);
        $secondClient->method('query')->willReturnMap([
            [self::SITE_URL, $date, $date, ['date', 'device'], 25000, 0, []],
            [self::SITE_URL, $date, $date, ['date', 'page'], 25000, 0,
                [['keys' => [$date, 'https://www.hut-weilheim.de/ueber-uns'], 'clicks' => 5.0, 'impressions' => 50.0, 'position' => 3.2]]],
            [self::SITE_URL, $date, $date, ['date', 'page', 'query'], 25000, 0, []],
            [self::SITE_URL, $date, $date, ['date', 'query'], 100, 0, []],
        ]);

        $secondImport = new SearchConsoleImportService($secondClient, $this->buildResolver(), new SearchConsoleRepository());
        $secondImport->importRange($site, self::SITE_URL, $date, $date);

        $queryRowsAfterSecondImport = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_query')
            ->select(['*'], 'tx_analytics_gsc_query', ['page_id' => self::UEBER_UNS_PAGE_ID])->fetchAllAssociative();
        self::assertCount(0, $queryRowsAfterSecondImport, 'stale query rows for the page that dropped out of the page-query call must be cleared');

        // The page's own totals must still reflect the second import -
        // this finding is about the query table only.
        $pageRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page')
            ->select(['*'], 'tx_analytics_gsc_page', ['page_id' => self::UEBER_UNS_PAGE_ID])->fetchAllAssociative();
        self::assertCount(1, $pageRows);
    }

    /**
     * Final-whole-branch-review finding 3: a URL cached with page_id = 0
     * (no page found at the time) must not stay stuck there forever - if
     * a matching page now exists, the next import must pick it up instead
     * of trusting the stale cached 0.
     */
    #[Test]
    public function importRangeRetriesACachedZeroPageIdMappingAndPicksUpANewlyCreatedPage(): void
    {
        $site = $this->getSite();
        $date = '2026-11-03';
        $url = 'https://www.hut-weilheim.de/neu';
        $newPageId = 3;

        $repository = new SearchConsoleRepository();
        // Simulate a previous import that ran before this page existed:
        // the URL resolved to "no page" and that got cached.
        $repository->cacheUrlMapping(self::SITE_IDENTIFIER, $url, 0, null, null);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->insert('pages', [
            'uid' => $newPageId,
            'pid' => self::ROOT_PAGE_ID,
            'doktype' => 1,
            'title' => 'Neu',
            'slug' => '/neu',
        ]);

        $client = $this->createStub(SearchConsoleClientInterface::class);
        $client->method('query')->willReturnMap([
            [self::SITE_URL, $date, $date, ['date', 'device'], 25000, 0, []],
            [self::SITE_URL, $date, $date, ['date', 'page'], 25000, 0,
                [['keys' => [$date, $url], 'clicks' => 3.0, 'impressions' => 30.0, 'position' => 2.0]]],
            [self::SITE_URL, $date, $date, ['date', 'page', 'query'], 25000, 0, []],
            [self::SITE_URL, $date, $date, ['date', 'query'], 100, 0, []],
        ]);

        $service = new SearchConsoleImportService($client, $this->buildResolver(), $repository);
        $service->importRange($site, self::SITE_URL, $date, $date);

        $pageRows = $this->getConnectionPool()->getConnectionForTable('tx_analytics_gsc_page')
            ->select(['*'], 'tx_analytics_gsc_page', ['day' => (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp()])
            ->fetchAllAssociative();
        self::assertCount(1, $pageRows);
        self::assertSame($newPageId, (int)$pageRows[0]['page_id'], 'the stale page_id = 0 cache entry must not have blocked the retry');

        self::assertSame(
            ['pageId' => $newPageId, 'contentNamespace' => null, 'contentIdentifier' => null],
            $repository->findCachedUrlMapping(self::SITE_IDENTIFIER, $url),
            'the cache itself must have been overwritten with the resolved page id'
        );
    }
}
