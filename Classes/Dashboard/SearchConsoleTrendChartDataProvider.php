<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use TYPO3\CMS\Dashboard\Widgets\ChartDataProviderInterface;

class SearchConsoleTrendChartDataProvider implements ChartDataProviderInterface
{
    private const DAYS = 28;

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
        $series = $this->summaryRepository->getSearchConsoleDailySeriesForSites(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            self::DAYS
        );

        $clicks = [];
        $impressions = [];
        foreach ($series as $day) {
            $clicks[] = $day['clicks'];
            $impressions[] = $day['impressions'];
        }

        return [
            'labels' => array_keys($series),
            'datasets' => [
                [
                    'label' => 'Klicks',
                    'data' => $clicks,
                    'backgroundColor' => ChartColors::PRIMARY,
                ],
                [
                    'label' => 'Impressionen',
                    'data' => $impressions,
                    'backgroundColor' => ChartColors::SECONDARY,
                ],
            ],
        ];
    }
}
