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

        return [
            'labels' => array_keys($breakdown),
            'datasets' => [
                [
                    'label' => 'Browser',
                    'data' => array_values($breakdown),
                    'backgroundColor' => ['#6a5acd', '#20b2aa', '#ff8c69', '#ffd700', '#a9a9a9', '#dc143c', '#4682b4', '#9370db', '#3cb371', '#cd853f'],
                ],
            ],
        ];
    }
}
