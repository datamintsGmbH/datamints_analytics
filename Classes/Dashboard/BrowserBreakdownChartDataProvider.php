<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface;

class BrowserBreakdownChartDataProvider implements ChartDataProviderInterface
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
        $breakdown = $this->summaryRepository->getBrowserBreakdownForSites(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            30
        );

        // More browsers than palette hues: the smallest ones become "Sonstige".
        $chart = DimensionLabels::apply(
            DimensionLabels::foldSmallest($breakdown, count(ChartColors::CATEGORICAL)),
            DimensionLabels::BROWSER
        );

        return [
            'labels' => $chart['labels'],
            'datasets' => [
                [
                    'label' => 'Browser',
                    'data' => $chart['data'],
                    'backgroundColor' => ChartColors::forKeys($chart['keys']),
                ],
            ],
        ];
    }
}
