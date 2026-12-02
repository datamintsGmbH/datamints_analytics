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

        return [
            'labels' => array_keys($breakdown),
            'datasets' => [
                [
                    'label' => 'Geraete',
                    'data' => array_values($breakdown),
                    'backgroundColor' => ['#6a5acd', '#20b2aa', '#ff8c69'],
                ],
            ],
        ];
    }
}
