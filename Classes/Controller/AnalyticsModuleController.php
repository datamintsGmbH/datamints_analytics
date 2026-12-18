<?php

declare(strict_types=1);

namespace Datamints\Analytics\Controller;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Configuration\EngagementSettings;
use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Dashboard\DimensionLabels;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\ExportApi\ExportApiAccess;
use Datamints\Analytics\Middleware\ExportApiMiddleware;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use Datamints\Analytics\Service\SiteLabelResolver;
use Datamints\Analytics\Service\PeakDetector;
use Datamints\Analytics\Service\TrendBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsController]
class AnalyticsModuleController
{
    /** Selectable periods (days) of the overview. */
    private const DAYS_OPTIONS = [7, 30, 90, 365];

    /** Pages listed for one custom event - an event can occur on every page of a site. */
    private const EVENT_PAGES_LIMIT = 50;

    /**
     * @var ModuleTemplateFactory
     */
    private $moduleTemplateFactory;

    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var ContentContextResolverRegistry
     */
    private $contentContextResolverRegistry;

    /**
     * @var PageRenderer
     */
    private $pageRenderer;

    /**
     * @var PageRepository
     */
    private $pageRepository;

    /**
     * @var PageRankingBuilder
     */
    private $pageRankingBuilder;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    /**
     * @var SiteFinder
     */
    private $siteFinder;

    /**
     * @var UriBuilder
     */
    private $uriBuilder;

    /**
     * @var PeakDetector
     */
    private $peakDetector;

    private ComponentFactory $componentFactory;

    private TrendBuilder $trendBuilder;

    private ExportApiAccess $exportApiAccess;

    private FormProtectionFactory $formProtectionFactory;

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        SummaryRepository $summaryRepository,
        ContentContextResolverRegistry $contentContextResolverRegistry,
        PageRenderer $pageRenderer,
        PageRepository $pageRepository,
        PageRankingBuilder $pageRankingBuilder,
        AccessibleSiteResolver $accessibleSiteResolver,
        SiteFinder $siteFinder,
        UriBuilder $uriBuilder,
        PeakDetector $peakDetector,
        ComponentFactory $componentFactory,
        ?TrendBuilder $trendBuilder = null,
        ?ExportApiAccess $exportApiAccess = null,
        ?FormProtectionFactory $formProtectionFactory = null
    ) {
        $this->moduleTemplateFactory = $moduleTemplateFactory;
        $this->summaryRepository = $summaryRepository;
        $this->contentContextResolverRegistry = $contentContextResolverRegistry;
        $this->pageRenderer = $pageRenderer;
        $this->pageRepository = $pageRepository;
        $this->pageRankingBuilder = $pageRankingBuilder;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
        $this->siteFinder = $siteFinder;
        $this->uriBuilder = $uriBuilder;
        $this->peakDetector = $peakDetector;
        $this->componentFactory = $componentFactory;
        $this->trendBuilder = $trendBuilder ?? new TrendBuilder();
        $this->exportApiAccess = $exportApiAccess ?? GeneralUtility::makeInstance(ExportApiAccess::class);
        $this->formProtectionFactory = $formProtectionFactory ?? GeneralUtility::makeInstance(FormProtectionFactory::class);
    }

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $moduleTemplate->setTitle('Analytics');
        $pageId = (int)($request->getQueryParams()['id'] ?? 0);
        $currentView = (string)($request->getQueryParams()['view'] ?? 'overview');
        if ($currentView === 'api' && !$this->isAdmin()) {
            // The export API is administered by admins only; others get no hint that the view exists.
            $currentView = 'overview';
        }
        $this->addViewMenu($moduleTemplate, $pageId, $currentView);

        if ($currentView === 'yearly') {
            return $this->renderYearlyReport($request, $moduleTemplate);
        }
        if ($currentView === 'api') {
            return $this->renderApiView($request, $moduleTemplate, $pageId);
        }
        if ($currentView === 'events') {
            return $this->renderEventsView($request, $moduleTemplate, $pageId);
        }

        $days = $this->parseDays($request);

        if ($pageId === 0) {
            $contentPageIds = [];
            foreach ($this->accessibleSiteResolver->getAccessibleSiteRootPageIds() as $rootPageId) {
                $contentPageIds = array_merge(
                    $contentPageIds,
                    $this->pageRepository->getAllContentPageIds($rootPageId, $this->getExcludeDoktypes($rootPageId))
                );
            }
            // Error pages (e.g. 404) are reached by errors, not by navigation - not a candidate for clean-up.
            $contentPageIds = array_values(array_diff(array_unique($contentPageIds), $this->getErrorPageIds()));

            // array union (not array_merge, which renumbers integer keys): real
            // pageview counts take precedence, pages with no traffic default to 0.
            $pageviewsByPageId = $this->summaryRepository->getPageviewsForPageIds($contentPageIds, 30)
                + array_fill_keys($contentPageIds, 0);
            $lowTrafficPages = $this->pageRankingBuilder->build($pageviewsByPageId, true, 15);

            $moduleTemplate->assignMultiple([
                'noPageSelected' => true,
                'lowTrafficPages' => $lowTrafficPages,
            ]);
            $this->addModuleAssets(false);

            return $moduleTemplate->renderResponse('AnalyticsModule/Index');
        }

        $rows = array_map(
            function (array $row): array {
                $label = $row['content_namespace'] !== null
                    ? $this->contentContextResolverRegistry->resolveLabel($row['content_namespace'], (string)$row['content_identifier'])
                    : null;
                $row['label'] = $label ?? ($row['content_namespace'] !== null ? $row['content_namespace'] . ' / ' . $row['content_identifier'] : null);

                return $row;
            },
            $this->summaryRepository->getPageSummary($pageId, $days)
        );

        $deviceBreakdown = $this->summaryRepository->getDeviceBreakdownForPage($pageId, $days);
        $browserBreakdown = $this->summaryRepository->getBrowserBreakdownForPage($pageId, $days);
        $trafficTypeBreakdown = $this->summaryRepository->getTrafficTypeBreakdownForPage($pageId, $days);
        $referrerTypeBreakdown = $this->summaryRepository->getReferrerTypeBreakdownForPage($pageId, $days);
        $topReferrerHosts = $this->summaryRepository->getTopReferrerHostsForPage($pageId, $days, 5);
        $pageviewsSeries = $this->summaryRepository->getDailyPageviewsSeriesForPage($pageId, $days);
        $languageBreakdown = $this->resolveLanguageLabels(
            $this->summaryRepository->getLanguageBreakdownForPage($pageId, $days),
            $pageId
        );
        $visitorTypeBreakdown = $this->summaryRepository->getVisitorTypeBreakdownForPage($pageId, $days);
        $bounceStats = $this->summaryRepository->getBounceStatsForPage($pageId, $days);
        $previousKpis = $this->summaryRepository->getPreviousPeriodKpisForPage($pageId, $days);
        $searchConsoleSummary = $this->summaryRepository->getSearchConsoleSummaryForPage($pageId, $days);
        $topSearchQueries = $this->summaryRepository->getTopSearchQueriesForPage($pageId, $days, 10);

        $childPageIds = array_values(array_diff(
            $this->pageRepository->getChildPageIds($pageId, $this->getExcludeDoktypes($pageId)),
            $this->getErrorPageIds()
        ));
        // array union (not array_merge, which renumbers integer keys): real
        // pageview counts take precedence, missing child pages default to 0.
        $pageviewsByChildPageId = $this->summaryRepository->getPageviewsForPageIds($childPageIds, $days)
            + array_fill_keys($childPageIds, 0);
        $subpages = $this->pageRankingBuilder->build($pageviewsByChildPageId, false, null, false);
        $nextPages = $this->pageRankingBuilder->build($this->summaryRepository->getNextPageHitsForPage($pageId, $days), false, 10, false);

        $moduleTemplate->assignMultiple([
            'engagement' => $this->buildEngagementViewModel($pageId, $days, $this->isEngagementEnabledForPage($pageId)),
            'noPageSelected' => false,
            'pageId' => $pageId,
            'pageTitle' => $this->pageRepository->getTitleAndSlug($pageId)['title'] ?? '',
            'days' => $days,
            'daysOptions' => array_map(
                fn (int $option): array => [
                    'days' => $option,
                    'active' => $option === $days,
                    'url' => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId, 'view' => 'overview', 'days' => $option]),
                ],
                self::DAYS_OPTIONS
            ),
            'chartLabels' => [
                'device' => DimensionLabels::DEVICE,
                'browser' => DimensionLabels::BROWSER,
                'referrer' => DimensionLabels::REFERRER,
                'traffic' => DimensionLabels::TRAFFIC,
                'visitorType' => DimensionLabels::VISITOR_TYPE,
            ],
            'rows' => $rows,
            'totalPageviews' => array_sum(array_column($rows, 'pageviews')),
            'totalUniqueVisitors' => array_sum(array_column($rows, 'unique_visitors')),
            'deviceBreakdown' => $deviceBreakdown,
            'browserBreakdown' => $browserBreakdown,
            'trafficTypeBreakdown' => $trafficTypeBreakdown,
            'referrerTypeBreakdown' => $referrerTypeBreakdown,
            'topReferrerHosts' => $topReferrerHosts,
            'pageviewsSeries' => $pageviewsSeries,
            'languageBreakdown' => $languageBreakdown,
            'visitorTypeBreakdown' => [
                'Neu' => $visitorTypeBreakdown['new'],
                'Wiederkehrend' => $visitorTypeBreakdown['returning'],
            ],
            'bounceStats' => $bounceStats,
            'trends' => [
                'pageviews' => $this->trendBuilder->relative(array_sum(array_column($rows, 'pageviews')), $previousKpis['pageviews']),
                'uniqueVisitors' => $this->trendBuilder->relative(array_sum(array_column($rows, 'unique_visitors')), $previousKpis['unique_visitors']),
                'sessions' => $this->trendBuilder->relative($bounceStats['sessions'], $previousKpis['sessions']),
                // Fewer bounces are better, and a rate is compared in percentage points.
                'bounceRate' => $previousKpis['sessions'] > 0 && $bounceStats['sessions'] > 0
                    ? $this->trendBuilder->points($bounceStats['rate'], $previousKpis['rate'], false)
                    : null,
            ],
            'previousKpis' => $previousKpis,
            'previousBounceRateLabel' => number_format($previousKpis['rate'], 1, ',', '.') . ' %',
            'previousPeriodLabel' => sprintf(
                '%s – %s',
                (new \DateTimeImmutable('@' . $previousKpis['from']))->format('d.m.Y'),
                (new \DateTimeImmutable('@' . $previousKpis['to']))->format('d.m.Y')
            ),
            'subpages' => $subpages,
            'nextPages' => $nextPages,
            'searchConsoleSummary' => $searchConsoleSummary,
            'topSearchQueries' => $topSearchQueries,
            // "organic" here means search-engine referrals, which is what ReferrerClassifier
            // labels 'search' (not 'organic') in referrerTypeBreakdown - see Classes/Service/ReferrerClassifier.php.
            'organicPageviews' => $referrerTypeBreakdown['search'] ?? 0,
        ]);
        $this->addModuleAssets(true);

        return $moduleTemplate->renderResponse('AnalyticsModule/Index');
    }

    /**
     * @return array<string,mixed>
     */
    private function buildEngagementViewModel(int $pageId, int $days, bool $enabled): array
    {
        $current = $this->summaryRepository->getEngagementForPage($pageId, $days);
        if ($current['engaged_views'] === 0) {
            // The "no data yet" hint only makes sense where the script is enabled.
            return ['visible' => $enabled, 'hasData' => false];
        }
        // The current period spans $days + 1 day buckets, the previous one the same number.
        $previous = $this->summaryRepository->getEngagementForPage($pageId, $days, $days + 1);

        $rates = static fn (array $e): array => [
            'bounceRate' => $e['sessions_measured'] > 0 ? round($e['bounces_measured'] / $e['sessions_measured'] * 100, 1) : null,
            'readRate' => $e['bounces_measured'] > 0 ? round($e['bounces_engaged'] / $e['bounces_measured'] * 100, 1) : null,
        ];
        $currentRates = $rates($current);
        $previousRates = $rates($previous);
        $rateTrend = fn (string $key, bool $higherIsBetter): ?array => $currentRates[$key] !== null && $previousRates[$key] !== null
            ? $this->trendBuilder->points($currentRates[$key], $previousRates[$key], $higherIsBetter)
            : null;
        $trendOfNullable = fn (?int $current, ?int $previous): ?array => $this->trendBuilder->relativeOfNullable($current, $previous);
        $percentLabel = fn (?float $value): string => $this->percentLabel($value);

        $events = array_map(
            function (array $event): array {
                $event['shareLabel'] = $this->percentLabel($event['share'] === null ? null : $event['share'] * 100);

                return $event;
            },
            $this->summaryRepository->getCustomEventsForPage($pageId, $days)
        );

        $scroll = [];
        foreach ($current['scroll'] as $depth => $count) {
            $scroll[] = [
                'depth' => $depth,
                'percent' => min(100, round($count / $current['engaged_views'] * 100, 1)),
            ];
        }

        return [
            'visible' => true,
            'hasData' => true,
            'basisPercent' => $current['pageviews'] > 0 ? (int)round($current['engaged_views'] / $current['pageviews'] * 100) : 0,
            'avgLabel' => $this->formatDuration($current['engaged_ms_avg']),
            'medianLabel' => $this->formatDuration($current['engaged_ms_median']),
            'bounceRateLabel' => $percentLabel($currentRates['bounceRate']),
            'readRateLabel' => $percentLabel($currentRates['readRate']),
            'trends' => [
                'avg' => $trendOfNullable($current['engaged_ms_avg'], $previous['engaged_ms_avg']),
                'median' => $trendOfNullable($current['engaged_ms_median'], $previous['engaged_ms_median']),
                'bounceRate' => $rateTrend('bounceRate', false),
                'readRate' => $rateTrend('readRate', true),
            ],
            'previous' => [
                'avgLabel' => $this->formatDuration($previous['engaged_ms_avg']),
                'medianLabel' => $this->formatDuration($previous['engaged_ms_median']),
                'bounceRateLabel' => $percentLabel($previousRates['bounceRate']),
                'readRateLabel' => $percentLabel($previousRates['readRate']),
            ],
            'scroll' => $scroll,
            'events' => $events,
        ];
    }

    /**
     * @return string e.g. "12,5 %" (non-breaking space), or an en dash without a value
     */
    private function percentLabel(?float $value): string
    {
        return $value === null ? '–' : number_format($value, 1, ',', '.') . "\u{00A0}%";
    }

    /**
     * @return string m:ss, or an en dash without a value
     */
    private function formatDuration(?int $milliseconds): string
    {
        if ($milliseconds === null) {
            return '–';
        }
        $seconds = (int)round($milliseconds / 1000);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * @param array<int,int> $breakdown language_uid => hits
     * @return array<string,int> resolved label => hits
     */
    private function resolveLanguageLabels(array $breakdown, int $pageId): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException $exception) {
            $site = null;
        }

        $labeled = [];
        foreach ($breakdown as $languageUid => $hits) {
            $label = 'Sprache ' . $languageUid;
            if ($site !== null) {
                try {
                    $label = $site->getLanguageById((int)$languageUid)->getTitle();
                } catch (\InvalidArgumentException $exception) {
                    // language no longer configured on the site - keep the fallback label
                }
            }
            $labeled[$label] = $hits;
        }

        return $labeled;
    }

    /**
     * Pages configured as error content ("errorHandler: Page") in any site.
     *
     * @return int[]
     */
    private function getErrorPageIds(): array
    {
        $errorPageIds = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $configuration = $site->getConfiguration();
            $errorHandlers = $configuration['errorHandling'] ?? [];
            foreach ($configuration['languages'] ?? [] as $language) {
                // Error handling can also be configured per language.
                array_push($errorHandlers, ...($language['errorHandling'] ?? []));
            }
            foreach ($errorHandlers as $errorHandling) {
                if (($errorHandling['errorHandler'] ?? '') === 'Page'
                    && preg_match('/^t3:\/\/page\?uid=(\d+)/', (string)($errorHandling['errorContentSource'] ?? ''), $match)
                ) {
                    $errorPageIds[] = (int)$match[1];
                }
            }
        }

        return $errorPageIds;
    }

    /**
     * The site's analytics.excludeDoktypes (default: folder, spacer, shortcut,
     * mount point) - the same doktypes the TrackingMiddleware never records,
     * so they must not show up in the rankings as pages with 0 pageviews.
     *
     * @return int[]
     */
    private function getExcludeDoktypes(int $pageId): array
    {
        try {
            $siteConfiguration = $this->siteFinder->getSiteByPageId($pageId)->getConfiguration();
        } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException $exception) {
            $siteConfiguration = [];
        }

        return AnalyticsSiteSettings::fromSiteConfiguration($siteConfiguration)->excludeDoktypes;
    }

    private function isEngagementEnabledForPage(int $pageId): bool
    {
        try {
            return EngagementSettings::fromSite($this->siteFinder->getSiteByPageId($pageId))->enabled;
        } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException $exception) {
            return false;
        }
    }

    /**
     * The events view only appears where it can show something: a site with engagement
     * tracking enabled or already collected custom events.
     */
    private function hasEventsView(): bool
    {
        $sites = $this->accessibleSiteResolver->getAccessibleSites();
        foreach ($sites as $site) {
            if (EngagementSettings::fromSite($site)->enabled) {
                return true;
            }
        }

        return $this->summaryRepository->hasCustomEventData(
            array_values(array_map(static fn ($site): string => $site->getIdentifier(), $sites))
        );
    }

    private function isAdmin(): bool
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;

        return $beUser !== null && $beUser->isAdmin();
    }

    /**
     * Administration of the token protected export API (admins only). A POST carries one of the
     * actions activate|rotate|deactivate|ips and is CSRF protected. A freshly generated clear
     * text token only goes into the response of that very request - not into flash messages,
     * the session, logs or URLs.
     */
    private function renderApiView(ServerRequestInterface $request, ModuleTemplate $moduleTemplate, int $pageId): ResponseInterface
    {
        $formProtection = $this->formProtectionFactory->createFromRequest($request);
        $errors = [];
        $messages = [];
        $newToken = null;
        $tokenSite = '';

        if ($request->getMethod() === 'POST') {
            $body = $request->getParsedBody();
            $body = is_array($body) ? $body : [];
            $action = (string)($body['action'] ?? '');
            $siteIdentifier = (string)($body['site'] ?? '');
            $knownSites = array_map(static fn ($site): string => $site->getIdentifier(), $this->siteFinder->getAllSites());

            if (!in_array($action, ['activate', 'rotate', 'deactivate', 'ips'], true)
                || !$formProtection->validateToken((string)($body['formToken'] ?? ''), 'datamints_analytics_api', $action)
            ) {
                $errors[] = 'Ungültiges Formular-Token. Bitte die Seite neu laden und es erneut versuchen.';
            } elseif (!in_array($siteIdentifier, $knownSites, true)) {
                $errors[] = 'Unbekannte Site.';
            } else {
                $user = (string)($GLOBALS['BE_USER']->user['username'] ?? '');
                $current = $this->exportApiAccess->get($siteIdentifier);
                try {
                    switch ($action) {
                        case 'activate':
                            // The form token is a stateless HMAC and not consumed: a replayed or stale
                            // POST must not silently replace a live token.
                            if ($current !== null) {
                                $errors[] = 'Die Schnittstelle ist bereits aktiv.';
                                break;
                            }
                            $newToken = $this->exportApiAccess->enable($siteIdentifier, $user);
                            $tokenSite = $siteIdentifier;
                            break;
                        case 'rotate':
                            // Only rotate the state the admin was looking at (replay / second tab protection).
                            if ($current === null || (string)$current->createdAt !== (string)($body['stateVersion'] ?? '')) {
                                $errors[] = 'Der Zugang wurde inzwischen geändert. Bitte die Seite neu laden.';
                                break;
                            }
                            $newToken = $this->exportApiAccess->rotate($siteIdentifier, $user);
                            $tokenSite = $siteIdentifier;
                            break;
                        case 'deactivate':
                            $this->exportApiAccess->disable($siteIdentifier);
                            $messages[] = 'Die Schnittstelle wurde deaktiviert.';
                            break;
                        case 'ips':
                            $this->exportApiAccess->setAllowedIps($siteIdentifier, (string)($body['allowedIps'] ?? ''));
                            $messages[] = 'Die IP-Liste wurde gespeichert.';
                            break;
                    }
                } catch (\InvalidArgumentException | \RuntimeException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
        }

        $labels = (new SiteLabelResolver($this->siteFinder))->getLabels(
            array_map(static fn ($site): string => $site->getIdentifier(), $this->siteFinder->getAllSites())
        );
        $sites = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $identifier = $site->getIdentifier();
            $base = $site->getBase();
            $origin = $base->getHost() !== ''
                ? ($base->getScheme() !== '' ? $base->getScheme() : 'https') . '://' . $base->getHost() . ($base->getPort() ? ':' . $base->getPort() : '')
                : rtrim((string)$request->getUri()->withPath('')->withQuery('')->withFragment(''), '/');
            $state = $this->exportApiAccess->get($identifier);
            $sites[] = [
                'identifier' => $identifier,
                'label' => $labels[$identifier] ?? $identifier,
                'endpoint' => $origin . ExportApiMiddleware::endpointPath($site),
                'state' => $state,
                'newToken' => $tokenSite === $identifier ? $newToken : null,
                'formTokens' => [
                    'activate' => $formProtection->generateToken('datamints_analytics_api', 'activate'),
                    'rotate' => $formProtection->generateToken('datamints_analytics_api', 'rotate'),
                    'deactivate' => $formProtection->generateToken('datamints_analytics_api', 'deactivate'),
                    'ips' => $formProtection->generateToken('datamints_analytics_api', 'ips'),
                ],
            ];
        }

        $moduleTemplate->assignMultiple([
            'sites' => $sites,
            'errors' => $errors,
            'messages' => $messages,
            'formAction' => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId, 'view' => 'api']),
        ]);
        $this->addModuleAssets(false);

        return $moduleTemplate->renderResponse('AnalyticsModule/Api');
    }

    private function addViewMenu(ModuleTemplate $moduleTemplate, int $pageId, string $currentView): void
    {
        $menuRegistry = $moduleTemplate->getDocHeaderComponent()->getMenuRegistry();
        $menu = $this->componentFactory->createMenu();
        $menu->setIdentifier('AnalyticsModuleViewMenu');
        $views = ['overview' => 'Übersicht', 'yearly' => 'Jahresbericht'];
        if ($currentView === 'events' || $this->hasEventsView()) {
            $views['events'] = 'Events';
        }
        if ($this->isAdmin()) {
            $views['api'] = 'Export API';
        }
        foreach ($views as $key => $label) {
            $menuItem = $this->componentFactory->createMenuItem()
                ->setTitle($label)
                ->setHref((string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId, 'view' => $key]))
                ->setActive($currentView === $key);
            $menu->addMenuItem($menuItem);
        }
        $menuRegistry->addMenu($menu);
    }

    private function addModuleAssets(bool $withCharts): void
    {
        if ($withCharts) {
            $this->pageRenderer->loadJavaScriptModule('@datamints/analytics/analytics-charts.js');
        }
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/Analytics.css');
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/TopPagesList.css');
    }

    private function dayBucket(\DateTimeImmutable $date): int
    {
        return intdiv($date->getTimestamp(), 86400) * 86400;
    }

    private function parseDays(ServerRequestInterface $request): int
    {
        $days = (int)($request->getQueryParams()['days'] ?? 7);

        return in_array($days, self::DAYS_OPTIONS, true) ? $days : 7;
    }

    /**
     * The one site the events view shows: the site of the selected page, else the requested
     * site, else the first one - always restricted to the sites the user may access.
     *
     * @param string[] $accessibleSites
     */
    private function resolveEventsSite(ServerRequestInterface $request, int $pageId, array $accessibleSites): string
    {
        if ($pageId > 0) {
            try {
                $identifier = $this->siteFinder->getSiteByPageId($pageId)->getIdentifier();
                if (in_array($identifier, $accessibleSites, true)) {
                    return $identifier;
                }
            } catch (\TYPO3\CMS\Core\Exception\SiteNotFoundException $exception) {
                // fall through to the first accessible site
            }

            return $accessibleSites[0] ?? '';
        }
        $requested = $request->getQueryParams()['site'] ?? null;
        if (is_string($requested) && in_array($requested, $accessibleSites, true)) {
            return $requested;
        }

        return $accessibleSites[0] ?? '';
    }

    /**
     * @return array{0: string, 1: string}|null category and name of a valid "category:name" value
     */
    private function parseEventParameter(mixed $value): ?array
    {
        if (!is_string($value) || substr_count($value, ':') !== 1) {
            return null;
        }
        [$category, $name] = explode(':', $value);
        foreach ([$category, $name] as $part) {
            if (preg_match('/^[a-z0-9-]{1,40}\z/', $part) !== 1) {
                return null;
            }
        }

        return [$category, $name];
    }

    private function renderEventsView(ServerRequestInterface $request, ModuleTemplate $moduleTemplate, int $pageId): ResponseInterface
    {
        $days = $this->parseDays($request);
        $accessibleSites = $this->accessibleSiteResolver->getAccessibleSiteIdentifiers();
        $site = $this->resolveEventsSite($request, $pageId, $accessibleSites);
        $selectedEvent = $this->parseEventParameter($request->getQueryParams()['event'] ?? null);

        // The current period spans $days + 1 day buckets, the previous one the same number.
        $current = $this->summaryRepository->getCustomEventTotalsForSite($site, $days);
        $previous = $this->summaryRepository->getCustomEventTotalsForSite($site, $days, $days + 1);
        $measured = $this->summaryRepository->getMeasuredVisitorsForSite($site, $days);
        $measuredPrevious = $this->summaryRepository->getMeasuredVisitorsForSite($site, $days, $days + 1);
        $withEvent = $this->summaryRepository->getVisitorsWithEventForSite($site, $days);
        $withEventPrevious = $this->summaryRepository->getVisitorsWithEventForSite($site, $days, $days + 1);

        $baseArguments = ['view' => 'events', 'days' => $days] + ($pageId > 0 ? ['id' => $pageId] : ($site !== '' ? ['site' => $site] : []));
        $buildUrl = fn (array $arguments): string => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', $arguments);

        $previousByEvent = [];
        $previousByCategory = [];
        foreach ($previous as $row) {
            $previousByEvent[$row['category'] . ':' . $row['name']] = $row;
            $previousByCategory[$row['category']] = ($previousByCategory[$row['category']] ?? 0) + $row['hits'];
        }

        // Categories, biggest first; this order also decides the chart colours.
        $categories = [];
        foreach ($current as $row) {
            $category = $row['category'];
            $categories[$category] ??= ['name' => $category, 'hits' => 0, 'events' => []];
            $categories[$category]['hits'] += $row['hits'];
            $key = $category . ':' . $row['name'];
            $previousRow = $previousByEvent[$key] ?? null;
            $categories[$category]['events'][] = [
                'name' => $row['name'],
                'hits' => $row['hits'],
                'unique_visitors' => $row['unique_visitors'],
                'trend' => $this->trendBuilder->relativeOfNullable($row['hits'], $previousRow['hits'] ?? null),
                'previousHits' => $previousRow['hits'] ?? 0,
                'selected' => $selectedEvent === [$category, $row['name']],
                'url' => $buildUrl($baseArguments + ['event' => $key]),
            ];
        }
        uasort($categories, static fn (array $a, array $b): int => [$b['hits'], $a['name']] <=> [$a['hits'], $b['name']]);
        foreach ($categories as $category => &$categoryRow) {
            $categoryRow['trend'] = $this->trendBuilder->relativeOfNullable($categoryRow['hits'], $previousByCategory[$category] ?? null);
            $categoryRow['previousHits'] = $previousByCategory[$category] ?? 0;
            $categoryRow['open'] = array_filter($categoryRow['events'], static fn (array $event): bool => $event['selected']) !== [];
        }
        unset($categoryRow);
        $categories = array_values($categories);

        $totalHits = array_sum(array_column($current, 'hits'));
        $previousTotalHits = array_sum(array_column($previous, 'hits'));
        $visitorShare = $measured > 0 ? round($withEvent / $measured * 100, 1) : null;
        $visitorSharePrevious = $measuredPrevious > 0 ? round($withEventPrevious / $measuredPrevious * 100, 1) : null;

        $topCategories = [];
        foreach (array_slice($categories, 0, 2) as $categoryRow) {
            $topCategories[] = [
                'name' => $categoryRow['name'],
                'hits' => $categoryRow['hits'],
                'trend' => $categoryRow['trend'],
                'previousHits' => $categoryRow['previousHits'],
            ];
        }

        $pageRanking = null;
        if ($selectedEvent !== null && $site !== '') {
            // One more than shown, to know whether there are further pages.
            $eventPages = $this->summaryRepository->getPagesForCustomEvent($site, $selectedEvent[0], $selectedEvent[1], $days, self::EVENT_PAGES_LIMIT + 1);
            $pageRanking = [
                'limit' => self::EVENT_PAGES_LIMIT,
                'hasMore' => count($eventPages) > self::EVENT_PAGES_LIMIT,
                'category' => $selectedEvent[0],
                'name' => $selectedEvent[1],
                'pages' => array_map(
                    fn (array $row): array => [
                        'title' => $this->pageRepository->getTitleAndSlug($row['page_id'])['title'],
                        'pageId' => $row['page_id'],
                        'hits' => $row['hits'],
                        'shareLabel' => $this->percentLabel($row['share'] === null ? null : $row['share'] * 100),
                        'url' => $buildUrl(['id' => $row['page_id'], 'view' => 'overview', 'days' => $days]),
                    ],
                    array_slice($eventPages, 0, self::EVENT_PAGES_LIMIT)
                ),
            ];
        }

        $previousFrom = (intdiv(time(), 86400) - $days - ($days + 1)) * 86400;
        $previousPeriodLabel = sprintf(
            '%s – %s',
            (new \DateTimeImmutable('@' . $previousFrom))->format('d.m.Y'),
            (new \DateTimeImmutable('@' . ($previousFrom + $days * 86400)))->format('d.m.Y')
        );

        $siteLabels = (new SiteLabelResolver($this->siteFinder))->getLabels(array_values(array_unique([...$accessibleSites, $site])));
        $siteOptions = [];
        if ($pageId === 0 && count($accessibleSites) > 1) {
            foreach ($accessibleSites as $identifier) {
                $siteOptions[] = [
                    'identifier' => $identifier,
                    'label' => $siteLabels[$identifier] ?? $identifier,
                    'active' => $identifier === $site,
                    'url' => $buildUrl(['view' => 'events', 'days' => $days, 'site' => $identifier]),
                ];
            }
        }

        $moduleTemplate->assignMultiple([
            'site' => $site,
            'siteLabel' => $siteLabels[$site] ?? $site,
            'days' => $days,
            'daysOptions' => array_map(
                fn (int $option): array => [
                    'days' => $option,
                    'active' => $option === $days,
                    'url' => $buildUrl(['days' => $option] + $baseArguments),
                ],
                self::DAYS_OPTIONS
            ),
            'siteOptions' => $siteOptions,
            'hasData' => $current !== [],
            'totalHits' => $totalHits,
            'totalHitsTrend' => $this->trendBuilder->relative($totalHits, $previousTotalHits),
            'previousTotalHits' => $previousTotalHits,
            'visitorShareLabel' => $this->percentLabel($visitorShare),
            'visitorShareTrend' => $visitorShare !== null && $visitorSharePrevious !== null
                ? $this->trendBuilder->points($visitorShare, $visitorSharePrevious, true)
                : null,
            'previousVisitorShareLabel' => $this->percentLabel($visitorSharePrevious),
            'topCategories' => $topCategories,
            'categories' => $categories,
            'chartJson' => json_encode($this->buildEventChartData($site, $days, array_column($categories, 'name')), JSON_THROW_ON_ERROR),
            'pageRanking' => $pageRanking,
            'previousPeriodLabel' => $previousPeriodLabel,
        ]);
        $this->addModuleAssets(true);

        return $moduleTemplate->renderResponse('AnalyticsModule/Events');
    }

    /**
     * Stacked-bar data: one value per day for each category in the given (colour) order. More
     * categories than palette slots are folded into a neutral "Sonstige" series.
     *
     * @param string[] $categoryOrder
     * @return array{labels: string[], series: list<array{name: string, data: int[], neutral: bool}>}
     */
    private function buildEventChartData(string $site, int $days, array $categoryOrder): array
    {
        $byCategory = $this->summaryRepository->getDailyCustomEventSeriesByCategory($site, $days);
        $labels = [];
        $firstDay = (intdiv(time(), 86400) - $days) * 86400;
        for ($day = $firstDay; $day <= $firstDay + $days * 86400; $day += 86400) {
            $labels[] = (new \DateTimeImmutable('@' . $day))->format('Y-m-d');
        }
        $dataFor = static fn (array $categories) => array_map(
            static function (string $label) use ($byCategory, $categories): int {
                $sum = 0;
                foreach ($categories as $category) {
                    $sum += $byCategory[$category][$label] ?? 0;
                }

                return $sum;
            },
            $labels
        );

        $maxSeries = 8;
        $kept = count($categoryOrder) > $maxSeries ? array_slice($categoryOrder, 0, $maxSeries - 1) : $categoryOrder;
        $series = array_map(
            static fn (string $category): array => ['name' => $category, 'data' => $dataFor([$category]), 'neutral' => false],
            $kept
        );
        if (count($kept) < count($categoryOrder)) {
            $series[] = ['name' => 'Sonstige', 'data' => $dataFor(array_slice($categoryOrder, $maxSeries - 1)), 'neutral' => true];
        }

        return ['labels' => $labels, 'series' => $series];
    }

    private function renderYearlyReport(ServerRequestInterface $request, ModuleTemplate $moduleTemplate): ResponseInterface
    {
        $siteIdentifiers = $this->accessibleSiteResolver->getAccessibleSiteIdentifiers();
        $utc = new \DateTimeZone('UTC');
        $currentYear = (int)(new \DateTimeImmutable('now', $utc))->format('Y');
        // Clamped, not just cast: an out-of-range year (reachable via the "<- {year-1}"
        // nav link, a bookmarked URL, or a blank/non-numeric ?year=) would otherwise feed
        // straight into new \DateTimeImmutable("$year-01-01"), which throws outright for
        // a negative year ("Double timezone specification").
        $requestedYear = (int)($request->getQueryParams()['year'] ?? $currentYear);
        $year = max(2000, min($currentYear, $requestedYear));

        $desiredFrom = $this->dayBucket(new \DateTimeImmutable("$year-01-01", $utc));
        $desiredTo = $this->dayBucket(new \DateTimeImmutable("$year-12-31", $utc));
        $today = $this->dayBucket(new \DateTimeImmutable('today', $utc));
        $toDay = min($desiredTo, $today);

        $earliestDay = $this->summaryRepository->getEarliestAggregatedDay($siteIdentifiers);
        $fromDay = $earliestDay !== null ? max($desiredFrom, $earliestDay) : $desiredFrom;
        $hasData = $earliestDay !== null && $fromDay <= $toDay;

        $templateVars = [
            'year' => $year,
            'hasData' => $hasData,
            'dataSinceClamped' => $earliestDay !== null && $fromDay > $desiredFrom,
            'fromDate' => (new \DateTimeImmutable('@' . $fromDay))->format('d.m.Y'),
            'toDate' => (new \DateTimeImmutable('@' . $toDay))->format('d.m.Y'),
            'previousYearUrl' => (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['view' => 'yearly', 'year' => $year - 1]),
            'nextYearUrl' => $year < $currentYear
                ? (string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['view' => 'yearly', 'year' => $year + 1])
                : null,
        ];

        if ($hasData) {
            $rawDailySeries = $this->summaryRepository->getDailyPageviewsSeriesForRange($siteIdentifiers, $fromDay, $toDay);
            // rebuildDay() never writes a tx_analytics_summary_site row for a day with
            // zero human pageviews, so days without any traffic are simply absent from
            // $rawDailySeries - fill them with 0 so the chart's x-axis is a uniform
            // daily series and the peak detector's mean/stddev reflect quiet days too.
            $dailySeries = [];
            for ($day = $fromDay; $day <= $toDay; $day += 86400) {
                $dailySeries[(new \DateTimeImmutable('@' . $day))->format('Y-m-d')] = 0;
            }
            foreach ($rawDailySeries as $date => $pageviews) {
                $dailySeries[$date] = $pageviews;
            }
            $totalDays = intdiv($toDay - $fromDay, 86400) + 1;
            $midDay = $fromDay + intdiv($totalDays, 2) * 86400;

            $firstHalf = $this->summaryRepository->getPageviewsByPageForRange($siteIdentifiers, $fromDay, $midDay - 86400);
            $secondHalf = $this->summaryRepository->getPageviewsByPageForRange($siteIdentifiers, $midDay, $toDay);
            // The two halves cover the whole year: summing them saves a third pass over all
            // pages of the year (the most expensive query of the report on large sites).
            $wholeYear = $firstHalf;
            foreach ($secondHalf as $pageId => $pageviews) {
                $wholeYear[$pageId] = ($wholeYear[$pageId] ?? 0) + $pageviews;
            }

            $peaks = [];
            foreach ($this->peakDetector->findPeaks($dailySeries) as $date => $pageviews) {
                $dayTimestamp = $this->dayBucket(\DateTimeImmutable::createFromFormat('Y-m-d', $date, $utc));
                $topPage = $this->summaryRepository->getTopPagesForRange($siteIdentifiers, $dayTimestamp, $dayTimestamp, 1);
                $peaks[] = [
                    'date' => $date,
                    'pageviews' => $pageviews,
                    'reason' => $topPage !== [] ? $this->pageRepository->getTitleAndSlug($topPage[0]['page_id'])['title'] : null,
                ];
            }

            $templateVars += [
                'totalPageviews' => array_sum($dailySeries),
                'totalUniqueVisitors' => $this->summaryRepository->getTotalUniqueVisitorsForRange($siteIdentifiers, $fromDay, $toDay),
                'dailySeries' => $dailySeries,
                'topPages' => $this->pageRankingBuilder->build($wholeYear, false, 10),
                'growthRanking' => $this->pageRankingBuilder->buildGrowthRanking($firstHalf, $secondHalf, 10),
                'peaks' => $peaks,
            ];
        }

        $moduleTemplate->assignMultiple($templateVars);
        $this->addModuleAssets(true);
        $this->pageRenderer->addCssFile('EXT:datamints_analytics/Resources/Public/Css/YearlyReport.css');

        return $moduleTemplate->renderResponse('AnalyticsModule/Yearly');
    }
}
