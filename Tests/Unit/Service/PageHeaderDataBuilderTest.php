<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Service;

use Datamints\Analytics\Domain\Repository\ChangeHistoryRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\PageHeaderDataBuilder;
use Datamints\Analytics\Service\TrendBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PageHeaderDataBuilderTest extends TestCase
{
    private const LABELS = ['2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'];

    /**
     * @param array<string, mixed> $overrides
     */
    private function buildSubject(array $overrides = []): PageHeaderDataBuilder
    {
        $data = array_replace([
            'series' => ['labels' => self::LABELS, 'pageviews' => [100, 200, 300, 0, 134, 200, 300], 'visitors' => [50, 100, 150, 0, 62, 100, 350]],
            'previous' => ['pageviews' => 1000, 'unique_visitors' => 800, 'sessions' => 50, 'bounces' => 20, 'rate' => 40.0, 'from' => 0, 'to' => 0],
            'bounce' => ['sessions' => 60, 'bounces' => 25, 'rate' => 41.2],
            'engagement' => ['engaged_ms_median' => null],
            'engagementPrevious' => ['engaged_ms_median' => null],
            'search' => ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0],
            'searchPrevious' => ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0],
            'changes' => [],
        ], $overrides);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getDailySeriesForPage')->willReturn($data['series']);
        $summaryRepository->method('getPreviousPeriodKpisForPage')->willReturn($data['previous']);
        $summaryRepository->method('getBounceStatsForPage')->willReturn($data['bounce']);
        $summaryRepository->method('getEngagementForPage')->willReturnCallback(
            static fn (int $pageId, int $days, int $offsetDays = 0): array => $offsetDays === 0 ? $data['engagement'] : $data['engagementPrevious']
        );
        $summaryRepository->method('getSearchConsoleSummaryForPage')->willReturnCallback(
            static fn (int $pageId, int $days, int $offsetDays = 0): array => $offsetDays === 0 ? $data['search'] : $data['searchPrevious']
        );

        $changeHistoryRepository = $this->createStub(ChangeHistoryRepository::class);
        $changeHistoryRepository->method('getChangeCountsByDay')->willReturn($data['changes']);

        return new PageHeaderDataBuilder($summaryRepository, $changeHistoryRepository, new TrendBuilder());
    }

    /**
     * @return array<string, array{key: string, label: string, value: string, note: ?string, trend: ?array}>
     */
    private function kpisByKey(array $result): array
    {
        return array_column($result['kpis'], null, 'key');
    }

    #[Test]
    public function buildOmitsEngagementAndSearchKpisWithoutData(): void
    {
        $result = $this->buildSubject()->build(8, 6);

        self::assertSame(['pageviews', 'visitors', 'bounceRate'], array_column($result['kpis'], 'key'));
    }

    #[Test]
    public function buildFormatsValuesInGerman(): void
    {
        $kpis = $this->kpisByKey($this->buildSubject([
            'engagement' => ['engaged_ms_median' => 52000],
            'search' => ['clicks' => 38, 'impressions' => 900, 'ctr' => 0.04, 'position' => 7.43],
        ])->build(8, 6));

        self::assertSame('1.234', $kpis['pageviews']['value']);
        self::assertSame('41,2 %', $kpis['bounceRate']['value']);
        self::assertSame('0:52', $kpis['engagedTime']['value']);
        self::assertSame('38', $kpis['searchClicks']['value']);
        self::assertSame('Ø Pos. 7,4', $kpis['searchClicks']['note']);
    }

    #[Test]
    public function buildFormatsMinutesAndSecondsOfLongerMedians(): void
    {
        $kpis = $this->kpisByKey($this->buildSubject(['engagement' => ['engaged_ms_median' => 125000]])->build(8, 6));

        self::assertSame('2:05', $kpis['engagedTime']['value']);
    }

    #[Test]
    public function buildHasNoTrendWhenPreviousPeriodIsEmpty(): void
    {
        $result = $this->buildSubject([
            'previous' => ['pageviews' => 0, 'unique_visitors' => 0, 'sessions' => 0, 'bounces' => 0, 'rate' => 0.0, 'from' => 0, 'to' => 0],
            'engagement' => ['engaged_ms_median' => 52000],
            'search' => ['clicks' => 38, 'impressions' => 900, 'ctr' => 0.04, 'position' => 7.43],
        ])->build(8, 6);

        self::assertSame([null, null, null, null, null], array_column($result['kpis'], 'trend'));
    }

    #[Test]
    public function buildComparesWithPreviousPeriod(): void
    {
        $kpis = $this->kpisByKey($this->buildSubject()->build(8, 6));

        self::assertSame('+23 %', $kpis['pageviews']['trend']['label']);
        self::assertSame('+1,2 Pp.', $kpis['bounceRate']['trend']['label']);
        self::assertSame('negative', $kpis['bounceRate']['trend']['sentiment']);
    }

    #[Test]
    public function buildMapsChangeDaysToLabelIndexes(): void
    {
        $result = $this->buildSubject(['changes' => [self::LABELS[2] => 3, '1999-01-01' => 1]])->build(8, 6);

        self::assertSame([['index' => 2, 'count' => 3]], $result['chart']['markers']);
    }

    #[Test]
    public function buildProvidesBothSeriesForTheChart(): void
    {
        $result = $this->buildSubject()->build(8, 6);

        self::assertSame(self::LABELS, $result['chart']['labels']);
        self::assertSame(['Pageviews', 'Besucher'], array_column($result['chart']['series'], 'name'));
        self::assertSame([100, 200, 300, 0, 134, 200, 300], $result['chart']['series'][0]['data']);
        self::assertTrue($result['hasData']);
    }

    #[Test]
    public function buildReportsNoDataForEmptyPage(): void
    {
        $result = $this->buildSubject([
            'series' => ['labels' => self::LABELS, 'pageviews' => array_fill(0, 7, 0), 'visitors' => array_fill(0, 7, 0)],
            'bounce' => ['sessions' => 0, 'bounces' => 0, 'rate' => 0.0],
        ])->build(8, 6);

        self::assertFalse($result['hasData']);
        self::assertSame(['pageviews', 'visitors'], array_column($result['kpis'], 'key'));
        self::assertSame(['0', '0'], array_column($result['kpis'], 'value'));
    }
}
