<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\PageviewsChartDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PageviewsChartDataProviderTest extends TestCase
{
    #[Test]
    public function getChartDataBuildsLabelsAndDataset(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getDailyPageviewsSeriesForSites')
            ->with(['main'], 30)
            ->willReturn(['2026-09-14' => 5, '2026-09-15' => 8]);

        $subject = new PageviewsChartDataProvider($summaryRepository, $siteResolver);

        $chartData = $subject->getChartData();

        self::assertSame(['2026-09-14', '2026-09-15'], $chartData['labels']);
        self::assertSame([5, 8], $chartData['datasets'][0]['data']);
    }
}
