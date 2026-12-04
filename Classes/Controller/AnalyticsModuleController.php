<?php

declare(strict_types=1);

namespace Datamints\Analytics\Controller;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use Datamints\Analytics\Dashboard\DimensionLabels;
use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\PageRankingBuilder;
use Datamints\Analytics\Service\PeakDetector;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsController]
class AnalyticsModuleController
{
    /** Selectable periods (days) of the overview. */
    private const DAYS_OPTIONS = [7, 30, 90, 365];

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
        ComponentFactory $componentFactory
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
    }

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $moduleTemplate->setTitle('Analytics');
        $pageId = (int)($request->getQueryParams()['id'] ?? 0);
        $currentView = (string)($request->getQueryParams()['view'] ?? 'overview');
        $this->addViewMenu($moduleTemplate, $pageId, $currentView);

        if ($currentView === 'yearly') {
            return $this->renderYearlyReport($request, $moduleTemplate);
        }

        $days = (int)($request->getQueryParams()['days'] ?? 7);
        if (!in_array($days, self::DAYS_OPTIONS, true)) {
            $days = 7;
        }

        if ($pageId === 0) {
            $contentPageIds = [];
            foreach ($this->accessibleSiteResolver->getAccessibleSiteRootPageIds() as $rootPageId) {
                $contentPageIds = array_merge(
                    $contentPageIds,
                    $this->pageRepository->getAllContentPageIds($rootPageId, $this->getExcludeDoktypes($rootPageId))
                );
            }
            $contentPageIds = array_values(array_unique($contentPageIds));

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

        $childPageIds = $this->pageRepository->getChildPageIds($pageId, $this->getExcludeDoktypes($pageId));
        // array union (not array_merge, which renumbers integer keys): real
        // pageview counts take precedence, missing child pages default to 0.
        $pageviewsByChildPageId = $this->summaryRepository->getPageviewsForPageIds($childPageIds, $days)
            + array_fill_keys($childPageIds, 0);
        $subpages = $this->pageRankingBuilder->build($pageviewsByChildPageId);
        $nextPages = $this->pageRankingBuilder->build($this->summaryRepository->getNextPageHitsForPage($pageId, $days), false, 10);

        $moduleTemplate->assignMultiple([
            'engagement' => $this->buildEngagementViewModel($pageId, $days),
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
                'pageviews' => $this->buildTrend(array_sum(array_column($rows, 'pageviews')), $previousKpis['pageviews']),
                'uniqueVisitors' => $this->buildTrend(array_sum(array_column($rows, 'unique_visitors')), $previousKpis['unique_visitors']),
                'sessions' => $this->buildTrend($bounceStats['sessions'], $previousKpis['sessions']),
                // Fewer bounces are better, and a rate is compared in percentage points.
                'bounceRate' => $previousKpis['sessions'] > 0 && $bounceStats['sessions'] > 0
                    ? $this->buildRateTrend($bounceStats['rate'], $previousKpis['rate'], false)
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
    private function buildEngagementViewModel(int $pageId, int $days): array
    {
        $current = $this->summaryRepository->getEngagementForPage($pageId, $days);
        if ($current['engaged_views'] === 0) {
            return ['hasData' => false];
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
            ? $this->buildRateTrend($currentRates[$key], $previousRates[$key], $higherIsBetter)
            : null;
        $trendOfNullable = fn (?int $current, ?int $previous): ?array => $current !== null && $previous !== null
            ? $this->buildTrend($current, $previous)
            : null;
        $percentLabel = static fn (?float $value): string => $value === null ? '–' : number_format($value, 1, ',', '.') . "\u{00A0}%";

        $events = array_map(
            static function (array $event): array {
                $event['shareLabel'] = $event['share'] === null ? '–' : number_format($event['share'] * 100, 1, ',', '.') . "\u{00A0}%";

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

    private function addViewMenu(ModuleTemplate $moduleTemplate, int $pageId, string $currentView): void
    {
        $menuRegistry = $moduleTemplate->getDocHeaderComponent()->getMenuRegistry();
        $menu = $this->componentFactory->createMenu();
        $menu->setIdentifier('AnalyticsModuleViewMenu');
        foreach (['overview' => 'Übersicht', 'yearly' => 'Jahresbericht'] as $key => $label) {
            $menuItem = $this->componentFactory->createMenuItem()
                ->setTitle($label)
                ->setHref((string)$this->uriBuilder->buildUriFromRoute('web_analytics', ['id' => $pageId, 'view' => $key]))
                ->setActive($currentView === $key);
            $menu->addMenuItem($menuItem);
        }
        $menuRegistry->addMenu($menu);
    }

    /**
     * Relative change of a count against the previous period, e.g. "+7 %".
     * Null when there is nothing to compare against (previous period empty).
     *
     * @return array{label: string, direction: string, sentiment: string}|null
     */
    private function buildTrend(int $current, int $previous, bool $higherIsBetter = true): ?array
    {
        if ($previous <= 0) {
            return null;
        }
        $change = (int)round(($current - $previous) / $previous * 100);

        return $this->trend($change, sprintf('%+d %%', $change), $higherIsBetter);
    }

    /**
     * Change of a percentage value in percentage points, e.g. "-2,3 Pp.".
     *
     * @return array{label: string, direction: string, sentiment: string}
     */
    private function buildRateTrend(float $current, float $previous, bool $higherIsBetter): array
    {
        $change = round($current - $previous, 1);
        $label = ($change > 0 ? '+' : ($change < 0 ? '−' : '±')) . number_format(abs($change), 1, ',', '.') . ' Pp.';

        return $this->trend($change, $label, $higherIsBetter);
    }

    /**
     * @return array{label: string, direction: string, sentiment: string}
     */
    private function trend(float $change, string $label, bool $higherIsBetter): array
    {
        if ($change == 0) {
            return ['label' => str_replace(['+0', '-0'], '±0', $label), 'direction' => 'flat', 'sentiment' => 'neutral'];
        }
        $up = $change > 0;
        // Use a real minus sign for the relative labels as well.
        $label = str_replace('-', '−', $label);

        return [
            'label' => $label,
            'direction' => $up ? 'up' : 'down',
            'sentiment' => $up === $higherIsBetter ? 'positive' : 'negative',
        ];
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
                'topPages' => $this->pageRankingBuilder->build(
                    $this->summaryRepository->getPageviewsByPageForRange($siteIdentifiers, $fromDay, $toDay),
                    false,
                    10
                ),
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
