<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface;

class DeviceBreakdownChartDataProvider implements ChartDataProviderInterface
{
    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    public function __construct(SummaryRepository $summaryRepository, AccessibleSiteResolver $accessibleSiteResolver)
    {
        $this->summaryRepository = $summaryRepository;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
    }

    public function getChartData(): array
    {
        $breakdown = $this->summaryRepository->getDeviceBreakdownForSites(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            30
        );

        $chart = DimensionLabels::apply($breakdown, DimensionLabels::DEVICE);

        return [
            'labels' => $chart['labels'],
            'datasets' => [
                [
                    'label' => 'Geräte',
                    'data' => $chart['data'],
                    'backgroundColor' => ChartColors::forKeys($chart['keys'], array_keys(DimensionLabels::DEVICE)),
                ],
            ],
        ];
    }
}
