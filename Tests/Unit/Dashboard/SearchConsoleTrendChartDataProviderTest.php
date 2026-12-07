<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\SearchConsoleTrendChartDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SearchConsoleTrendChartDataProviderTest extends TestCase
{
    #[Test]
    public function getChartDataReturnsClicksAndImpressionsDatasetsFor28Days(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getSearchConsoleDailySeriesForSites')
            ->with(['main'], 28)
            ->willReturn([
                '2026-11-01' => ['clicks' => 3, 'impressions' => 30],
            ]);

        $provider = new SearchConsoleTrendChartDataProvider($summaryRepository, $siteResolver);
        $data = $provider->getChartData();

        self::assertSame(['2026-11-01'], $data['labels']);
        self::assertSame([3], $data['datasets'][0]['data']);
        self::assertSame([30], $data['datasets'][1]['data']);
    }

    #[Test]
    public function getChartDataReturnsEmptyLabelsAndDatasetsWhenNoData(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createStub(SummaryRepository::class);
        $summaryRepository->method('getSearchConsoleDailySeriesForSites')->willReturn([]);

        $provider = new SearchConsoleTrendChartDataProvider($summaryRepository, $siteResolver);
        $data = $provider->getChartData();

        self::assertSame([], $data['labels']);
        self::assertSame([], $data['datasets'][0]['data']);
        self::assertSame([], $data['datasets'][1]['data']);
    }
}
