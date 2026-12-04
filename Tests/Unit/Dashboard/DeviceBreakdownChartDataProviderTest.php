<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Dashboard;

use Datamints\Analytics\Dashboard\DeviceBreakdownChartDataProvider;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DeviceBreakdownChartDataProviderTest extends TestCase
{
    #[Test]
    public function getChartDataBuildsLabelsAndDataset(): void
    {
        $siteResolver = $this->createStub(AccessibleSiteResolver::class);
        $siteResolver->method('getAccessibleSiteIdentifiers')->willReturn(['main']);

        $summaryRepository = $this->createMock(SummaryRepository::class);
        $summaryRepository->expects(self::once())->method('getDeviceBreakdownForSites')
            ->with(['main'], 30)
            ->willReturn(['desktop' => 12, 'mobile' => 5]);

        $subject = new DeviceBreakdownChartDataProvider($summaryRepository, $siteResolver);

        $chartData = $subject->getChartData();

        self::assertSame(['Desktop', 'Mobil'], $chartData['labels']);
        self::assertSame([12, 5], $chartData['datasets'][0]['data']);
    }
}
