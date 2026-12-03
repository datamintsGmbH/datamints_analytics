<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Implemented by data providers feeding SearchConsoleQueryListWidget. Query
 * rows (query/clicks/impressions/ctr/position) don't fit
 * PageRankingDataProviderInterface's page_id/title/slug/pageviews/sharePercent
 * shape, so this is its own small interface rather than a forced reuse.
 */
interface SearchConsoleQueryListDataProviderInterface
{
    /**
     * @return array<int, array{query: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    public function getQueries(): array;
}
