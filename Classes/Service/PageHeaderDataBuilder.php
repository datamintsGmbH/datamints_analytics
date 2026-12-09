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
        $series = $this->summaryRepository->getDailySeriesForPage($pageId, $days);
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

        $search = $this->summaryRepository->getSearchConsoleSummaryForPage($pageId, $days);
        if ($search['impressions'] > 0) {
            $previousSearch = $this->summaryRepository->getSearchConsoleSummaryForPage($pageId, $days, $previousOffset);
            $kpis[] = $this->kpi(
                'searchClicks',
                'Google-Klicks',
                $this->number($search['clicks']),
                $this->trendBuilder->relative($search['clicks'], $previousSearch['clicks']),
                'Ø Pos. ' . number_format($search['position'], 1, ',', '.')
            );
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
                'markers' => $this->markers($pageId, $series['labels']),
            ],
            'hasData' => $pageviews > 0,
        ];
    }

    /**
     * @param list<string> $labels
     * @return list<array{index: int, count: int}>
     */
    private function markers(int $pageId, array $labels): array
    {
        if ($labels === []) {
            return [];
        }
        $from = (int)strtotime($labels[0] . ' 00:00:00 UTC');
        $indexByDay = array_flip($labels);
        $markers = [];
        foreach ($this->changeHistoryRepository->getChangeCountsByDay($pageId, $from) as $day => $count) {
            if (isset($indexByDay[$day])) {
                $markers[] = ['index' => $indexByDay[$day], 'count' => $count];
            }
        }

        return $markers;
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
