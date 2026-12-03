<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Implemented by data providers feeding SearchConsoleOpportunitiesWidget.
 * Multi-metric opportunity rows (impressions/clicks/ctr/position alongside
 * title/slug) don't fit PageRankingDataProviderInterface's single-metric
 * page_id/title/slug/pageviews/sharePercent shape, so this is its own small
 * interface rather than a forced reuse.
 */
interface SearchConsoleOpportunityListDataProviderInterface
{
    /**
     * @return array<int, array{pageId: int, title: string, slug: string, impressions: int, clicks: int, ctr: float, position: float}>
     */
    public function getOpportunities(): array;
}
