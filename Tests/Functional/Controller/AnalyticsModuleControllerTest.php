<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Controller;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Controller\AnalyticsModuleController;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use Datamints\Analytics\Service\PeakDetector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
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

        $subject = GeneralUtility::makeInstance(AnalyticsModuleController::class);
        $request = $this->createBackendRequest()->withQueryParams(['id' => '8', 'days' => '7']);

        $body = (string)$subject->indexAction($request)->getBody();

        self::assertStringContainsString('Noch keine Engagement-Daten', $body);
        self::assertStringNotContainsString('Absprungrate (gemessen)', $body);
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
