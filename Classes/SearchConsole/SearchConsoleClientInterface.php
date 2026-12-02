<?php

declare(strict_types=1);

namespace Datamints\Analytics\SearchConsole;

/**
 * Talks to the Google Search Console Search Analytics API on behalf of a
 * service account. Implementations handle authentication; callers only
 * care about the resulting rows.
 */
interface SearchConsoleClientInterface
{
    /**
     * @param string[] $dimensions e.g. ['date', 'page']
     * @return array<int, array{keys: string[], clicks: float, impressions: float, position: float}>
     */
    public function query(
        string $siteUrl,
        string $startDate,
        string $endDate,
        array $dimensions,
        int $rowLimit = 25000,
        int $startRow = 0
    ): array;
}
