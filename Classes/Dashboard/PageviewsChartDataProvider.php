<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface;

class PageviewsChartDataProvider implements ChartDataProviderInterface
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
        $series = $this->summaryRepository->getDailyPageviewsSeriesForSites(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            30
        );

        return [
            'labels' => array_keys($series),
            'datasets' => [
                [
                    'label' => 'Pageviews',
                    'data' => array_values($series),
                    'backgroundColor' => ChartColors::PRIMARY,
                    'borderRadius' => 2,
                ],
            ],
        ];
    }
}
