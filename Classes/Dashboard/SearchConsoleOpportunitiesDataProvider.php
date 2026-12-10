<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

use Datamints\Analytics\Domain\Repository\PageRepository;
use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Service\AccessibleSiteResolver;
use Datamints\Analytics\Service\SiteLabelResolver;

/**
 * "Opportunities": pages Search Console already shows to a lot of people
 * (impressions) but that convert to clicks far below a healthy CTR, while
 * still ranking close enough (mid position) that on-page/title/meta work has
 * a realistic chance of moving the needle - unlike a position 40+ page,
 * which needs more than snippet tweaks to climb.
 *
 * Thresholds are fixed, not configurable (no ext_conf option requested for
 * this): impressions >= 100, ctr < 0.02 (2%), position between 5 and 15
 * inclusive.
 */
class SearchConsoleOpportunitiesDataProvider implements SearchConsoleOpportunityListDataProviderInterface
{
    private const DAYS = 28;
    private const LIMIT = 10;
    private const MIN_IMPRESSIONS = 100;
    private const MAX_CTR = 0.02;
    private const MIN_POSITION = 5.0;
    private const MAX_POSITION = 15.0;

    /**
     * @var SummaryRepository
     */
    private $summaryRepository;

    /**
     * @var AccessibleSiteResolver
     */
    private $accessibleSiteResolver;

    /**
     * @var PageRepository
     */
    private $pageRepository;

    public function __construct(
        SummaryRepository $summaryRepository,
        AccessibleSiteResolver $accessibleSiteResolver,
        PageRepository $pageRepository,
        private readonly ?SiteLabelResolver $siteLabelResolver = null
    ) {
        $this->summaryRepository = $summaryRepository;
        $this->accessibleSiteResolver = $accessibleSiteResolver;
        $this->pageRepository = $pageRepository;
    }

    /**
     * @return array<int, array{pageId: int, title: string, slug: string, impressions: int, clicks: int, ctr: float, position: float}>
     */
    public function getOpportunities(): array
    {
        $stats = $this->summaryRepository->getSearchConsolePageStatsSiteWide(
            $this->accessibleSiteResolver->getAccessibleSiteIdentifiers(),
            self::DAYS
        );

        $opportunities = array_values(array_filter(
            $stats,
            static function (array $row): bool {
                return $row['impressions'] >= self::MIN_IMPRESSIONS
                    && $row['ctr'] < self::MAX_CTR
                    && $row['position'] >= self::MIN_POSITION
                    && $row['position'] <= self::MAX_POSITION;
            }
        ));

        usort($opportunities, static function (array $a, array $b): int {
            return $b['impressions'] <=> $a['impressions'];
        });

        $opportunities = array_slice($opportunities, 0, self::LIMIT);

        $rows = array_map(
            function (array $row): array {
                $titleAndSlug = $this->pageRepository->getTitleAndSlug($row['page_id']);

                return [
                    'pageId' => $row['page_id'],
                    'title' => $titleAndSlug['title'] ?? '',
                    'slug' => $titleAndSlug['slug'] ?? '',
                    'impressions' => $row['impressions'],
                    'clicks' => $row['clicks'],
                    'ctr' => $row['ctr'],
                    'position' => $row['position'],
                ];
            },
            $opportunities
        );

        return $this->siteLabelResolver?->labelPagesIfMixed($rows, 'pageId') ?? $rows;
    }
}
