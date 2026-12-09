<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

use Datamints\Analytics\Domain\Repository\ChangeHistoryRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;

/**
 * View model of the compact analytics header in the page module for one period:
 * KPI row with trends, the two chart series and the "page changed" markers.
 * Reads aggregated data only (summary tables, sys_history).
 */
final class PageHeaderDataBuilder
{
    public function __construct(
        private readonly SummaryRepository $summaryRepository,
        private readonly ChangeHistoryRepository $changeHistoryRepository,
        private readonly TrendBuilder $trendBuilder,
    ) {}

    /**
     * Several periods at once (e.g. [7, 30] day buckets, today included). The daily series and the
     * change history are loaded once for the longest period; shorter periods are its tail.
     *
     * @param list<int> $ranges number of day buckets per period
     * @return array<int, array> period => see build()
     */
    public function buildRanges(int $pageId, array $ranges): array
    {
        $series = $this->summaryRepository->getDailySeriesForPage($pageId, max($ranges) - 1);
        $changes = $this->changeCounts($pageId, $series['labels']);
        $latestSearchDay = $this->summaryRepository->getLatestSearchConsoleDayForPage($pageId);

        $result = [];
        foreach ($ranges as $range) {
            $result[$range] = $this->buildFromSeries($pageId, $range - 1, [
                'labels' => array_slice($series['labels'], -$range),
                'pageviews' => array_slice($series['pageviews'], -$range),
                'visitors' => array_slice($series['visitors'], -$range),
            ], $changes, $latestSearchDay);
        }

        return $result;
    }

    /**
     * @param int $days number of days before today; the period has $days + 1 day buckets (today included)
     * @return array{
     *     days: int,
     *     kpis: list<array{key: string, label: string, value: string, note: ?string, trend: ?array}>,
     *     chart: array{labels: list<string>, series: list<array{name: string, data: list<int>}>, markers: list<array{index: int, count: int}>},
     *     hasData: bool
     * }
     */
    public function build(int $pageId, int $days): array
    {
        return $this->buildRanges($pageId, [$days + 1])[$days + 1];
    }

    /**
     * @param array{labels: list<string>, pageviews: list<int>, visitors: list<int>} $series exactly $days + 1 entries
     * @param array<string,int> $changes Y-m-d => number of changes
     */
    private function buildFromSeries(int $pageId, int $days, array $series, array $changes, ?int $latestSearchDay): array
    {
        $previous = $this->summaryRepository->getPreviousPeriodKpisForPage($pageId, $days);
        $previousOffset = $days + 1;

        $pageviews = array_sum($series['pageviews']);
        $visitors = array_sum($series['visitors']);

        $kpis = [
            $this->kpi('pageviews', 'Pageviews', $this->number($pageviews), $this->trendBuilder->relative($pageviews, $previous['pageviews'])),
            $this->kpi('visitors', 'Besucher', $this->number($visitors), $this->trendBuilder->relative($visitors, $previous['unique_visitors'])),
        ];

        $bounce = $this->summaryRepository->getBounceStatsForPage($pageId, $days);
        if ($bounce['sessions'] > 0) {
            $kpis[] = $this->kpi(
                'bounceRate',
                'Absprung',
                number_format($bounce['rate'], 1, ',', '.') . ' %',
                $previous['sessions'] > 0 ? $this->trendBuilder->points($bounce['rate'], $previous['rate'], false) : null
            );
        }

        $median = $this->summaryRepository->getEngagementForPage($pageId, $days)['engaged_ms_median'];
        if ($median !== null) {
            $previousMedian = $this->summaryRepository->getEngagementForPage($pageId, $days, $previousOffset)['engaged_ms_median'];
            $kpis[] = $this->kpi('engagedTime', 'Ø Verweildauer', $this->duration($median), $this->trendBuilder->relativeOfNullable($median, $previousMedian));
        }

        if ($latestSearchDay !== null) {
            $searchKpi = $this->searchKpi($pageId, $days, $latestSearchDay);
            if ($searchKpi !== null) {
                $kpis[] = $searchKpi;
            }
        }

        $indexByDay = array_flip($series['labels']);
        $markers = [];
        foreach ($changes as $day => $count) {
            if (isset($indexByDay[$day])) {
                $markers[] = ['index' => $indexByDay[$day], 'count' => $count];
            }
        }

        return [
            'days' => $days,
            'kpis' => $kpis,
            'chart' => [
                'labels' => $series['labels'],
                'series' => [
                    ['name' => 'Pageviews', 'data' => $series['pageviews']],
                    ['name' => 'Besucher', 'data' => $series['visitors']],
                ],
                'markers' => $markers,
            ],
            'hasData' => $pageviews > 0,
        ];
    }

    /**
     * Google's data lags 2-3 days: both windows end with the latest day that has Search Console
     * data, otherwise the current window would always be incomplete and the trend always negative.
     */
    private function searchKpi(int $pageId, int $days, int $latestSearchDay): ?array
    {
        $length = ($days + 1) * 86400;
        $to = $latestSearchDay + 86400;
        $search = $this->summaryRepository->getSearchConsoleSummaryForPageInRange($pageId, $to - $length, $to);
        if ($search['impressions'] <= 0) {
            return null;
        }
        $previous = $this->summaryRepository->getSearchConsoleSummaryForPageInRange($pageId, $to - 2 * $length, $to - $length);

        return $this->kpi(
            'searchClicks',
            'Google-Klicks',
            $this->number($search['clicks']),
            $this->trendBuilder->relative($search['clicks'], $previous['clicks']),
            'Ø Pos. ' . number_format($search['position'], 1, ',', '.') . ' · bis ' . gmdate('d.m.', $latestSearchDay)
        );
    }

    /**
     * @param list<string> $labels
     * @return array<string,int>
     */
    private function changeCounts(int $pageId, array $labels): array
    {
        if ($labels === []) {
            return [];
        }

        return $this->changeHistoryRepository->getChangeCountsByDay($pageId, (int)strtotime($labels[0] . ' 00:00:00 UTC'));
    }

    /**
     * @return array{key: string, label: string, value: string, note: ?string, trend: ?array}
     */
    private function kpi(string $key, string $label, string $value, ?array $trend, ?string $note = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'note' => $note, 'trend' => $trend];
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    private function duration(int $milliseconds): string
    {
        $seconds = (int)round($milliseconds / 1000);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
