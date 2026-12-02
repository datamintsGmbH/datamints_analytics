<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Implemented by any data provider feeding TopPagesWidget - lets that one
 * widget class be reused for different rankings (e.g. "Top-Seiten",
 * "Top organische Landingpages") by swapping only the registered data
 * provider, the same way TYPO3 core reuses NumberWithIconWidget/
 * DoughnutChartWidget for multiple different widget registrations.
 */
interface PageRankingDataProviderInterface
{
    /**
     * @return array<int, array{page_id: int, title: string, slug: string, pageviews: int, sharePercent: int}>
     */
    public function getRankedPages(): array;
}
