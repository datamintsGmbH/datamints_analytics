<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Controller;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Controller\AnalyticsModuleController;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\ExportApi\ExportApiAccess;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use Datamints\Analytics\Service\SiteLabelResolver;
use Datamints\Analytics\Service\PeakDetector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class AnalyticsModuleControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    #[Test]
    public function indexActionRendersWithoutErrorWhenNoPageSelected(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams([]);

        $response = $subject->indexAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Bitte eine Seite', (string)$response->getBody());
    }

    #[Test]
    public function indexActionListsLowTrafficPagesAcrossAllAccessibleSitesWhenNoPageSelected(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 8, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'slug' => '/',
        ]);
        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 20, 'pid' => 8, 'doktype' => 1, 'title' => 'Vielbesuchte Seite', 'slug' => '/viel',
        ]);
        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 21, 'pid' => 8, 'doktype' => 1, 'title' => 'Wenig besuchte Seite', 'slug' => '/wenig',
        ]);

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'test-site', 'page_id' => 20, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 42, 'unique_visitors' => 30,
        ]);

        $site = new Site('test-site', 8, ['base' => 'https://example.com/']);
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);
        $accessibleSiteResolver = new AccessibleSiteResolver($siteFinder);

        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        $subject = new AnalyticsModuleController(
            GeneralUtility::makeInstance(ModuleTemplateFactory::class),
            GeneralUtility::makeInstance(SummaryRepository::class),
            GeneralUtility::makeInstance(ContentContextResolverRegistry::class),
            GeneralUtility::makeInstance(PageRenderer::class),
            $pageRepository,
            new PageRankingBuilder($pageRepository),
            $accessibleSiteResolver,
            $siteFinder,
            GeneralUtility::makeInstance(UriBuilder::class),
            new PeakDetector(),
            GeneralUtility::makeInstance(ComponentFactory::class)
        );
        $request = $this->createBackendRequest()->withQueryParams([]);

        $response = $subject->indexAction($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Wenig besuchte Seite', $body);
        self::assertStringContainsString('Vielbesuchte Seite', $body);
    }

    #[Test]
    public function indexActionRendersSummaryForSelectedPage(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert(
            'tx_analytics_summary_page',
            [
                'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
                'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 12, 'unique_visitors' => 9,
            ]
        );

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('12', (string)$response->getBody());
    }

    #[Test]
    public function indexActionIncludesDeviceBrowserAndReferrerBreakdowns(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_device')->insert('tx_analytics_summary_device', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'device_type' => 'mobile', 'hits' => 7,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_browser')->insert('tx_analytics_summary_browser', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'browser' => 'firefox', 'hits' => 3,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_referrer')->insert('tx_analytics_summary_referrer', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'referrer_type' => 'search', 'referrer_host' => 'www.google.de', 'hits' => 6,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('mobile', $body);
        self::assertStringContainsString('firefox', $body);
        self::assertStringContainsString('www.google.de', $body);
    }

    #[Test]
    public function indexActionIncludesTrafficTypeBreakdown(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_traffic')->insert('tx_analytics_summary_traffic', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'is_bot' => 0, 'hits' => 12,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_traffic')->insert('tx_analytics_summary_traffic', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'is_bot' => 1, 'hits' => 5,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        $normalized = str_replace([' ', '&quot;'], ['', '"'], $body);
        self::assertStringContainsString('"human":12', $normalized);
        self::assertStringContainsString('"bot":5', $normalized);
    }

    #[Test]
    public function indexActionListsSubpagesIncludingOnesWithoutTraffic(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 8, 'pid' => 0, 'doktype' => 1, 'title' => 'Parent', 'slug' => '/parent',
        ]);
        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 20, 'pid' => 8, 'doktype' => 1, 'title' => 'Beliebte Unterseite', 'slug' => '/parent/beliebt',
        ]);
        $pool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 21, 'pid' => 8, 'doktype' => 1, 'title' => 'Unbesuchte Unterseite', 'slug' => '/parent/unbesucht',
        ]);

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 20, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 9, 'unique_visitors' => 6,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Beliebte Unterseite', $body);
        self::assertStringContainsString('Unbesuchte Unterseite', $body);
    }

    #[Test]
    public function indexActionIncludesLanguageBounceAndVisitorTypeBreakdowns(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_language')->insert('tx_analytics_summary_language', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0, 'hits' => 12,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_bounce')->insert('tx_analytics_summary_bounce', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'sessions' => 4, 'bounces' => 1,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_visitor_type')->insert('tx_analytics_summary_visitor_type', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'visitor_type' => 'new', 'hits' => 7,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_visitor_type')->insert('tx_analytics_summary_visitor_type', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'visitor_type' => 'returning', 'hits' => 2,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);
        $body = (string)$response->getBody();

        self::assertSame(200, $response->getStatusCode());
        $normalized = str_replace([' ', '&quot;'], ['', '"'], $body);
        // No site configured for page 8 in this minimal test fixture, so the
        // language label falls back to "Sprache <uid>" instead of a real title.
        self::assertStringContainsString('"Sprache0":12', $normalized);
        self::assertStringContainsString('"Neu":7', $normalized);
        self::assertStringContainsString('"Wiederkehrend":2', $normalized);
        self::assertStringContainsString('Bounces: 1 von 4 Sessions', $body);
        // The bounce-rate KPI tile renders "{rate}&nbsp;%" with a German decimal
        // separator - matching the full "25,0&nbsp;%" keeps a broken rate
        // calculation from passing on some other "25" in the markup.
        self::assertStringContainsString('25,0&nbsp;%', $body);
    }

    #[Test]
    public function indexActionAssignsSearchConsoleDataForASelectedPage(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();

        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'content_namespace' => null, 'content_identifier' => null, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        $pool->getConnectionForTable('tx_analytics_gsc_page')->insert('tx_analytics_gsc_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8,
            'clicks' => 4, 'impressions' => 40, 'position_sum' => 110,
        ]);
        $pool->getConnectionForTable('tx_analytics_gsc_query')->insert('tx_analytics_gsc_query', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'query' => 'top query',
            'clicks' => 4, 'impressions' => 40, 'position_sum' => 110,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $response = $subject->indexAction($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('top query', (string)$response->getBody());
    }

    #[Test]
    public function indexActionRendersEngagementSectionWithData(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();
        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'pageviews' => 20, 'unique_visitors' => 9, 'engaged_views' => 10, 'engaged_ms_sum' => 150000,
            'engaged_ms_median' => 9000, 'scroll_25' => 10, 'scroll_50' => 6, 'scroll_75' => 3, 'scroll_100' => 1,
            'measured_visitors' => 8,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_bounce')->insert('tx_analytics_summary_bounce', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'sessions' => 4, 'bounces' => 1,
            'sessions_measured' => 4, 'bounces_measured' => 2, 'bounces_engaged' => 1,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_custom_event')->insert('tx_analytics_summary_custom_event', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'category' => 'cta', 'name' => 'hero-click',
            'hits' => 5, 'unique_visitors' => 4,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Absprungrate (gemessen)', $body);
        self::assertStringContainsString('0:15', $body);
        self::assertStringContainsString("50,0\u{00A0}%", $body);
        self::assertStringContainsString('hero-click', $body);
        self::assertStringContainsString('Basis: 50 % der Aufrufe', $body);
        self::assertStringNotContainsString('Noch keine Engagement-Daten', $body);
    }

    #[Test]
    public function indexActionShowsDashForNullRatesAndShare(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();
        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'pageviews' => 20, 'engaged_views' => 10, 'engaged_ms_sum' => 150000, 'engaged_ms_median' => 9000,
            'scroll_25' => 10, 'measured_visitors' => 0,
        ]);
        $pool->getConnectionForTable('tx_analytics_summary_custom_event')->insert('tx_analytics_summary_custom_event', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'category' => 'cta', 'name' => 'hero-click',
            'hits' => 5, 'unique_visitors' => 4,
        ]);

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Absprungrate (gemessen)', $body);
        self::assertStringNotContainsString("0,0\u{00A0}%", $body);
        self::assertMatchesRegularExpression('/analytics-kpi-value">–<\/span>\s*<span class="analytics-kpi-label">Absprungrate \(gemessen\)/u', $body);
        self::assertMatchesRegularExpression('/analytics-kpi-value">–<\/span>\s*<span class="analytics-kpi-label"[^>]*>davon gelesen/u', $body);
        self::assertMatchesRegularExpression('/hero-click<\/td>.*?<td class="analytics-number">–<\/td>/su', $body);
    }

    #[Test]
    public function indexActionShowsHintWithoutEngagementData(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
            'pageviews' => 12, 'unique_visitors' => 9,
        ]);

        $subject = $this->createControllerWithSites(['main' => 1], [8 => 'main'], ['main']);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Noch keine Engagement-Daten', $body);
        self::assertStringNotContainsString('Absprungrate (gemessen)', $body);
    }

    #[Test]
    public function indexActionHidesEngagementSectionForDisabledSiteWithoutData(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => (new \DateTimeImmutable('today'))->getTimestamp(), 'site_identifier' => 'main', 'page_id' => 8,
            'language_uid' => 0, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        $subject = $this->createControllerWithSites(['main' => 1], [8 => 'main']);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('analytics-kpis', $body);
        self::assertStringNotContainsString('analytics-engagement', $body);
        self::assertStringNotContainsString('Noch keine Engagement-Daten', $body);
    }

    #[Test]
    public function indexActionShowsEngagementDataOfDisabledSite(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => (new \DateTimeImmutable('today'))->getTimestamp(), 'site_identifier' => 'main', 'page_id' => 8,
            'language_uid' => 0, 'pageviews' => 20, 'engaged_views' => 10, 'engaged_ms_sum' => 150000,
        ]);
        $subject = $this->createControllerWithSites(['main' => 1], [8 => 'main']);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Absprungrate (gemessen)', $body);
    }

    #[Test]
    public function viewMenuHidesEventsWithoutEnabledSiteAndWithoutEventData(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Jahresbericht', $body);
        self::assertStringNotContainsString('view=events', $body);
    }

    #[Test]
    public function viewMenuShowsEventsForEnabledSite(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8], [], ['site-a']);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8']);

        self::assertStringContainsString('view=events', (string)$subject->indexAction($request)->getBody());
    }

    #[Test]
    public function viewMenuShowsEventsWhenEventDataExist(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->insertSummaryCustomEvent('site-a', 20, 'cta', 'click', 1, 1);
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8']);

        self::assertStringContainsString('view=events', (string)$subject->indexAction($request)->getBody());
    }

    /**
     * @param array<string,int> $sites identifier => root page id
     * @param array<int,string> $siteByPageId page id => identifier
     * @param string[] $engagementSites identifiers of sites with engagement tracking enabled
     */
    #[Test]
    public function yearlyReportRanksTopPagesByTheWholeYear(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $pool = $this->getConnectionPool();
        $pool->getConnectionForTable('pages')->insert('pages', ['uid' => 8, 'pid' => 0, 'doktype' => 1, 'title' => 'Root', 'slug' => '/']);
        $pool->getConnectionForTable('pages')->insert('pages', ['uid' => 30, 'pid' => 8, 'doktype' => 1, 'title' => 'Ganzjahresseite', 'slug' => '/ganzjahr']);
        $pool->getConnectionForTable('pages')->insert('pages', ['uid' => 31, 'pid' => 8, 'doktype' => 1, 'title' => 'Herbstseite', 'slug' => '/herbst']);
        $year = (int)gmdate('Y') - 1;
        $january = gmmktime(0, 0, 0, 1, 15, $year);
        $november = gmmktime(0, 0, 0, 11, 15, $year);
        // Page 30: 100 in the first and 50 in the second half of the year = 150; page 31: 120 in the second half only.
        foreach ([[$january, 30, 100], [$november, 30, 50], [$november, 31, 120]] as [$day, $pageId, $pageviews]) {
            $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
                'day' => $day, 'site_identifier' => 'test-site', 'page_id' => $pageId, 'language_uid' => 0, 'pageviews' => $pageviews, 'unique_visitors' => 1,
            ]);
        }
        foreach ([[$january, 100], [$november, 170]] as [$day, $pageviews]) {
            $pool->getConnectionForTable('tx_analytics_summary_site')->insert('tx_analytics_summary_site', [
                'day' => $day, 'site_identifier' => 'test-site', 'pageviews' => $pageviews, 'unique_visitors' => 1,
            ]);
        }
        $subject = $this->createControllerWithSites(['test-site' => 8]);

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'yearly', 'year' => $year]))->getBody();
        $topPages = substr($body, (int)strpos($body, 'analytics-yearly-report-top'), 4000);

        self::assertMatchesRegularExpression('/Ganzjahresseite.*?150.*?Herbstseite.*?120/s', $topPages);
    }

    #[Test]
    public function yearlyReportNamesTheSiteWhenTopPagesComeFromSeveralSites(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $pool = $this->getConnectionPool();
        foreach ([[8, 0, 'Root A', '/'], [30, 0, 'Root B', '/'], [20, 8, 'Kontakt', '/kontakt'], [31, 30, 'Kontakt', '/kontakt']] as [$uid, $pid, $title, $slug]) {
            $pool->getConnectionForTable('pages')->insert('pages', ['uid' => $uid, 'pid' => $pid, 'doktype' => 1, 'title' => $title, 'slug' => $slug]);
        }
        $year = (int)gmdate('Y') - 1;
        $day = gmmktime(0, 0, 0, 3, 1, $year);
        foreach ([['site-a', 20, 50], ['site-b', 31, 40]] as [$site, $pageId, $pageviews]) {
            $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
                'day' => $day, 'site_identifier' => $site, 'page_id' => $pageId, 'language_uid' => 0, 'pageviews' => $pageviews, 'unique_visitors' => 1,
            ]);
            $pool->getConnectionForTable('tx_analytics_summary_site')->insert('tx_analytics_summary_site', [
                'day' => $day, 'site_identifier' => $site, 'pageviews' => $pageviews, 'unique_visitors' => 1,
            ]);
        }
        $subject = $this->createControllerWithSites(['site-a' => 8, 'site-b' => 30], [20 => 'site-a', 31 => 'site-b']);

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'yearly', 'year' => $year]))->getBody();
        $topPages = substr($body, (int)strpos($body, 'analytics-yearly-report-top'), 4000);

        self::assertMatchesRegularExpression('/Kontakt.*?Titel site-a.*?Kontakt.*?Titel site-b/s', $topPages);
    }

    #[Test]
    public function eventsViewNamesSitesByTheirTitle(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->insertSummaryCustomEvent('site-b', 31, 'cta', 'event-of-b', 7, 4);
        $subject = $this->createControllerWithSites(['site-a' => 8, 'site-b' => 30]);

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'events', 'site' => 'site-b']))->getBody();

        self::assertStringContainsString('Site: <strong>Titel site-b</strong>', $body);
        self::assertMatchesRegularExpression('/dropdown-item[^>]*>Titel site-a</', $body);
    }

    #[Test]
    public function lowTrafficAndSubpageListsLeaveOutTheErrorPagesOfTheSite(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $pool = $this->getConnectionPool();
        foreach ([[8, 0, 'Root'], [20, 8, 'Normale Seite'], [21, 8, 'Seite nicht gefunden'], [22, 8, 'Not found (EN)']] as [$uid, $pid, $title]) {
            $pool->getConnectionForTable('pages')->insert('pages', ['uid' => $uid, 'pid' => $pid, 'doktype' => 1, 'title' => $title, 'slug' => '/' . $uid]);
        }
        $site = new Site('test-site', 8, [
            'base' => 'https://example.com/',
            'errorHandling' => [['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=21']],
            'languages' => [
                ['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE', 'base' => '/'],
                ['languageId' => 1, 'title' => 'English', 'locale' => 'en_US', 'base' => '/en/', 'errorHandling' => [['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=22']]],
            ],
        ]);
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);
        $siteFinder->method('getSiteByPageId')->willReturn($site);
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        $subject = new AnalyticsModuleController(
            GeneralUtility::makeInstance(ModuleTemplateFactory::class),
            GeneralUtility::makeInstance(SummaryRepository::class),
            GeneralUtility::makeInstance(ContentContextResolverRegistry::class),
            GeneralUtility::makeInstance(PageRenderer::class),
            $pageRepository,
            new PageRankingBuilder($pageRepository),
            new AccessibleSiteResolver($siteFinder),
            $siteFinder,
            GeneralUtility::makeInstance(UriBuilder::class),
            new PeakDetector(),
            GeneralUtility::makeInstance(ComponentFactory::class)
        );

        $overview = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams([]))->getBody();
        $subpages = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['id' => '8']))->getBody();

        foreach ([$overview, $subpages] as $body) {
            self::assertStringContainsString('Normale Seite', $body);
            self::assertStringNotContainsString('Seite nicht gefunden', $body);
            self::assertStringNotContainsString('Not found (EN)', $body);
        }
    }

    #[Test]
    public function pageViewNamesInternalTrafficAndKeepsTheOwnDomainOutOfTheReferrerDomains(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $day = (new \DateTimeImmutable('today'))->getTimestamp();
        $pool = $this->getConnectionPool();
        $pool->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0, 'pageviews' => 12, 'unique_visitors' => 9,
        ]);
        foreach ([['internal', 'own-site.example', 9], ['search', 'www.google.de', 3]] as [$type, $host, $hits]) {
            $pool->getConnectionForTable('tx_analytics_summary_referrer')->insert('tx_analytics_summary_referrer', [
                'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'referrer_type' => $type, 'referrer_host' => $host, 'hits' => $hits,
            ]);
        }
        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']))->getBody();

        self::assertStringContainsString('Interne Seite', html_entity_decode($body));
        self::assertStringContainsString('www.google.de', $body);
        self::assertStringNotContainsString('own-site.example', $body);
    }

    #[Test]
    public function apiViewShowsOffStatusAndMenuEntryForAdmin(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'api']))->getBody();

        self::assertStringContainsString('Export API', $body);
        self::assertStringContainsString('aus', $body);
        self::assertStringContainsString('view=api', $body);
        self::assertStringContainsString('/_analytics/api/v1/days', $body);
    }

    #[Test]
    public function apiDestructiveButtonsAskForConfirmation(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        GeneralUtility::makeInstance(ExportApiAccess::class)->enable('site-a', 'admin');

        $body = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'api']))->getBody();

        self::assertSame(1, preg_match('/<button[^>]*t3js-modal-trigger[^>]*data-content=[^>]*>\s*Neues Token erzeugen/s', $body));
        self::assertSame(1, preg_match('/<button[^>]*t3js-modal-trigger[^>]*data-content=[^>]*>\s*Deaktivieren/s', $body));
        self::assertSame(2, substr_count($body, 'data-button-ok-text='));
        self::assertContains('@typo3/backend/modal.js', GeneralUtility::makeInstance(\TYPO3\CMS\Core\Page\AssetCollector::class)->getJavaScriptModules());
    }

    #[Test]
    public function apiActivateWithValidFormTokenShowsTokenOnceAndPersistsAccess(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);

        $body = (string)$subject->indexAction($this->createApiPostRequest('activate', 'site-a'))->getBody();

        self::assertSame(1, preg_match('/analytics-api-token">([0-9a-f]{64})</', $body, $matches));
        $state = GeneralUtility::makeInstance(ExportApiAccess::class)->get('site-a');
        self::assertNotNull($state);
        self::assertSame(hash('sha256', $matches[1]), $state->tokenHash);
        self::assertStringNotContainsString($matches[1], $this->indexApiViewBody($subject));
        self::assertStringNotContainsString($state->tokenHash, $this->indexApiViewBody($subject));
    }

    #[Test]
    public function apiRotateShowsNewTokenAndInvalidatesOldOne(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        preg_match('/analytics-api-token">([0-9a-f]{64})</', (string)$subject->indexAction($this->createApiPostRequest('activate', 'site-a'))->getBody(), $first);
        $created = (string)GeneralUtility::makeInstance(ExportApiAccess::class)->get('site-a')?->createdAt;
        preg_match('/analytics-api-token">([0-9a-f]{64})</', (string)$subject->indexAction($this->createApiPostRequest('rotate', 'site-a', ['stateVersion' => $created]))->getBody(), $second);

        self::assertNotSame($first[1], $second[1]);
        self::assertSame(hash('sha256', $second[1]), GeneralUtility::makeInstance(ExportApiAccess::class)->get('site-a')?->tokenHash);
    }

    #[Test]
    public function apiDeactivateRemovesAccess(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        GeneralUtility::makeInstance(ExportApiAccess::class)->enable('site-a', 'admin');

        $subject->indexAction($this->createApiPostRequest('deactivate', 'site-a'));

        self::assertNull(GeneralUtility::makeInstance(ExportApiAccess::class)->get('site-a'));
    }

    #[Test]
    public function apiIpListIsSavedAndInvalidEntryShowsErrorWithoutChange(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $access = GeneralUtility::makeInstance(ExportApiAccess::class);
        $access->enable('site-a', 'admin');

        $subject->indexAction($this->createApiPostRequest('ips', 'site-a', ['allowedIps' => '203.0.113.5, 10.0.0.0/8']));
        self::assertSame('203.0.113.5, 10.0.0.0/8', $access->get('site-a')?->allowedIps);

        $response = $subject->indexAction($this->createApiPostRequest('ips', 'site-a', ['allowedIps' => 'not-an-ip']));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('not-an-ip', (string)$response->getBody());
        self::assertSame('203.0.113.5, 10.0.0.0/8', $access->get('site-a')?->allowedIps);
    }

    #[Test]
    public function apiPostWithoutOrWithWrongFormTokenChangesNothing(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $access = GeneralUtility::makeInstance(ExportApiAccess::class);

        $subject->indexAction($this->createApiPostRequest('activate', 'site-a', ['formToken' => '']));
        $subject->indexAction($this->createApiPostRequest('activate', 'site-a', ['formToken' => 'wrong']));
        // a valid token for another action must not be accepted either
        $otherToken = GeneralUtility::makeInstance(FormProtectionFactory::class)
            ->createFromRequest($this->createBackendRequest())->generateToken('datamints_analytics_api', 'deactivate');
        $subject->indexAction($this->createApiPostRequest('activate', 'site-a', ['formToken' => $otherToken]));

        self::assertNull($access->get('site-a'));
    }

    #[Test]
    public function apiPostForUnknownSiteChangesNothing(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);

        $subject->indexAction($this->createApiPostRequest('activate', 'does-not-exist'));

        self::assertNull(GeneralUtility::makeInstance(ExportApiAccess::class)->get('does-not-exist'));
    }

    #[Test]
    public function apiViewAndPostAreNotAvailableForNonAdmins(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(2);
        $GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $subject = $this->createControllerWithSites(['site-a' => 8]);

        $getBody = (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'api']))->getBody();
        $postBody = (string)$subject->indexAction($this->createApiPostRequest('activate', 'site-a'))->getBody();

        self::assertStringNotContainsString('Export API', $getBody);
        self::assertStringNotContainsString('view=api', $getBody);
        self::assertStringNotContainsString('Export API', $postBody);
        self::assertNull(GeneralUtility::makeInstance(ExportApiAccess::class)->get('site-a'));
    }

    #[Test]
    public function apiReplayedRotateChangesNothing(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $oldClock = new class implements \Psr\Clock\ClockInterface {
            public function now(): \DateTimeImmutable { return new \DateTimeImmutable('@1000000'); }
        };
        // enabled in the past, so a rotation really changes the version (createdAt)
        (new ExportApiAccess(GeneralUtility::makeInstance(\TYPO3\CMS\Core\Registry::class), $this->getConnectionPool(), $oldClock))->enable('site-a', 'admin');
        $access = GeneralUtility::makeInstance(ExportApiAccess::class);
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $version = (string)$access->get('site-a')?->createdAt;
        $request = $this->createApiPostRequest('rotate', 'site-a', ['stateVersion' => $version]);

        $first = (string)$subject->indexAction($request)->getBody();
        $hashAfterFirst = $access->get('site-a')?->tokenHash;
        $second = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('analytics-api-token', $first);
        self::assertSame($hashAfterFirst, $access->get('site-a')?->tokenHash);
        self::assertStringContainsString('inzwischen geändert', $second);
        self::assertStringNotContainsString('analytics-api-token', $second);
    }

    #[Test]
    public function apiActivateOnActiveSiteIsRefused(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $access = GeneralUtility::makeInstance(ExportApiAccess::class);
        $access->enable('site-a', 'admin');
        $hash = $access->get('site-a')?->tokenHash;
        $subject = $this->createControllerWithSites(['site-a' => 8]);

        $body = (string)$subject->indexAction($this->createApiPostRequest('activate', 'site-a'))->getBody();

        self::assertStringContainsString('bereits aktiv', $body);
        self::assertStringNotContainsString('analytics-api-token', $body);
        self::assertSame($hash, $access->get('site-a')?->tokenHash);
    }

    private function indexApiViewBody(AnalyticsModuleController $subject): string
    {
        return (string)$subject->indexAction($this->createBackendRequest()->withQueryParams(['view' => 'api']))->getBody();
    }

    /**
     * @param array<string,string> $overrides
     */
    private function createApiPostRequest(string $action, string $site, array $overrides = []): ServerRequest
    {
        $request = $this->createBackendRequest();
        $formToken = GeneralUtility::makeInstance(FormProtectionFactory::class)
            ->createFromRequest($request)->generateToken('datamints_analytics_api', $action);

        return $request->withMethod('POST')->withQueryParams(['view' => 'api'])->withParsedBody(
            array_merge(['action' => $action, 'site' => $site, 'formToken' => $formToken], $overrides)
        );
    }

    private function createControllerWithSites(array $sites, array $siteByPageId = [], array $engagementSites = []): AnalyticsModuleController
    {
        $siteObjects = [];
        foreach ($sites as $identifier => $rootPageId) {
            $siteObjects[$identifier] = new Site($identifier, $rootPageId, [
                'base' => 'https://' . $identifier . '.example.com/',
                'websiteTitle' => 'Titel ' . $identifier,
                'analytics' => ['enabled' => true],
            ], SiteSettings::create(new Settings([
                'analytics.engagement.enabled' => in_array($identifier, $engagementSites, true),
            ])));
        }
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn(array_values($siteObjects));
        $siteFinder->method('getSiteByIdentifier')->willReturnCallback(
            static fn (string $identifier): Site => $siteObjects[$identifier] ?? throw new \TYPO3\CMS\Core\Exception\SiteNotFoundException('none', 1)
        );
        $siteFinder->method('getSiteByPageId')->willReturnCallback(
            static function (int $pageId) use ($siteByPageId, $siteObjects): Site {
                if (!isset($siteByPageId[$pageId])) {
                    throw new \TYPO3\CMS\Core\Exception\SiteNotFoundException('none', 1);
                }

                return $siteObjects[$siteByPageId[$pageId]];
            }
        );
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);

        return new AnalyticsModuleController(
            GeneralUtility::makeInstance(ModuleTemplateFactory::class),
            GeneralUtility::makeInstance(SummaryRepository::class),
            GeneralUtility::makeInstance(ContentContextResolverRegistry::class),
            GeneralUtility::makeInstance(PageRenderer::class),
            $pageRepository,
            new PageRankingBuilder($pageRepository, new SiteLabelResolver($siteFinder)),
            new AccessibleSiteResolver($siteFinder),
            $siteFinder,
            GeneralUtility::makeInstance(UriBuilder::class),
            new PeakDetector(),
            GeneralUtility::makeInstance(ComponentFactory::class)
        );
    }

    private function insertSummaryCustomEvent(string $site, int $pageId, string $category, string $name, int $hits, int $visitors): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_custom_event')->insert('tx_analytics_summary_custom_event', [
            'day' => (new \DateTimeImmutable('today'))->getTimestamp(), 'site_identifier' => $site, 'page_id' => $pageId,
            'category' => $category, 'name' => $name, 'hits' => $hits, 'unique_visitors' => $visitors,
        ]);
    }

    #[Test]
    public function eventsViewUsesSiteOfSelectedPage(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->insertSummaryCustomEvent('site-a', 20, 'cta', 'event-of-a', 5, 3);
        $this->insertSummaryCustomEvent('site-b', 31, 'cta', 'event-of-b', 7, 4);
        $subject = $this->createControllerWithSites(['site-a' => 8, 'site-b' => 30], [31 => 'site-b']);
        $request = $this->createBackendRequest()->withQueryParams(['view' => 'events', 'id' => '31', 'site' => 'site-a']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('event-of-b', $body);
        self::assertStringNotContainsString('event-of-a', $body);
    }

    #[Test]
    public function eventsViewIgnoresInaccessibleSiteParameter(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->insertSummaryCustomEvent('site-a', 20, 'cta', 'event-of-a', 5, 3);
        $this->insertSummaryCustomEvent('secret', 40, 'cta', 'event-of-secret', 7, 4);
        $subject = $this->createControllerWithSites(['site-a' => 8, 'site-b' => 30]);
        $request = $this->createBackendRequest()->withQueryParams(['view' => 'events', 'site' => 'secret']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('event-of-a', $body);
        self::assertStringNotContainsString('event-of-secret', $body);
    }

    #[Test]
    public function eventsViewShowsPageRankingForSelectedEvent(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->insert('pages', ['uid' => 20, 'pid' => 8, 'doktype' => 1, 'title' => 'Kontakt <b>Seite</b>', 'slug' => '/kontakt']);
        $this->getConnectionPool()->getConnectionForTable('tx_analytics_summary_page')->insert('tx_analytics_summary_page', [
            'day' => (new \DateTimeImmutable('today'))->getTimestamp(), 'site_identifier' => 'site-a', 'page_id' => 20,
            'language_uid' => 0, 'measured_visitors' => 8,
        ]);
        $this->insertSummaryCustomEvent('site-a', 20, 'cta', 'hero-click', 5, 2);
        $this->insertSummaryCustomEvent('site-a', 21, 'cta', 'other-click', 5, 2);
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $request = $this->createBackendRequest()->withQueryParams(['view' => 'events', 'event' => 'cta:hero-click']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Seiten mit diesem Event', $body);
        self::assertStringContainsString('Kontakt &lt;b&gt;Seite&lt;/b&gt;', $body);
        self::assertStringNotContainsString('Kontakt <b>', $body);
        self::assertStringContainsString("25,0\u{00A0}%", $body);
        self::assertMatchesRegularExpression('/view=overview/', $body);
    }

    #[Test]
    public function eventsViewIgnoresInvalidEventParameter(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $this->insertSummaryCustomEvent('site-a', 20, 'cta', 'hero-click', 5, 2);
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $request = $this->createBackendRequest()->withQueryParams(['view' => 'events', 'event' => 'cta:<script>']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringNotContainsString('Seiten mit diesem Event', $body);
        self::assertStringNotContainsString('&lt;script&gt;', $body);
    }

    #[Test]
    public function eventsViewShowsEmptyState(): void
    {
        $this->setUpBackendUserAndLanguageService();
        $subject = $this->createControllerWithSites(['site-a' => 8]);
        $request = $this->createBackendRequest()->withQueryParams(['view' => 'events']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Noch keine Events erfasst.', $body);
        self::assertStringContainsString('data-analytics-event', $body);
        self::assertStringContainsString('data-analytics-category', $body);
    }

    /**
     * ModuleTemplateFactory::create() requires both an authenticated backend user (BE_USER)
     * and an initialized LanguageService (LANG) in $GLOBALS - both are normally set up by the
     * BackendUserAuthenticator PSR-15 middleware during a real Backend request, which does not
     * run here since the controller is invoked directly.
     */
    private function setUpBackendUserAndLanguageService(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)
            ->createFromUserPreferences($backendUser);
    }

    /**
     * Builds a request flagged as a Backend application request and registers it as
     * $GLOBALS['TYPO3_REQUEST'], as the real BackendRequestHandler does. PageRenderer::render()
     * (invoked by ModuleTemplate::renderContent()) reads this global to decide how to emit
     * RequireJS/module loader markup, which is not available when the controller is invoked
     * directly without going through the Backend application/middleware stack.
     */
    private function createBackendRequest(): ServerRequest
    {
        $request = (new ServerRequest('https://typo3-testing.local/typo3/module/web/analytics', 'GET', 'php://input', [], ['HTTP_HOST' => 'typo3-testing.local', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/typo3/index.php']))
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'typo3-testing.local', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/typo3/index.php']))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/web/analytics', ['packageName' => 'datamints/analytics']));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }
}
