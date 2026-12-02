<?php

declare(strict_types=1);

namespace Datamints\Analytics\SearchConsole;

use Datamints\Analytics\Domain\Repository\SearchConsoleRepository;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Orchestrates one Google Search Console import for a date range.
 *
 * Issues four API calls per range, not three:
 * - ['date', 'device']       -> site/device totals  -> replaceSiteDay()
 * - ['date', 'page']         -> per-page totals      -> replacePageDay()
 * - ['date', 'page', 'query'] -> per-page queries      -> replaceQueryDay(pageId: n)
 * - ['date', 'query']        -> site-wide queries    -> replaceQueryDay(pageId: 0)
 *
 * Site and page totals each get their own query-dimension-free call
 * because Google privacy-filters rare queries out of query-scoped
 * results; summing the (possibly truncated) ['date', 'page', 'query']
 * rows would under-count the real totals.
 *
 * URLs are resolved to TYPO3 page IDs through SearchConsoleRepository's
 * cache first; SearchConsoleUrlResolver (an expensive, real routing match)
 * is only invoked on a cache miss, and the result is written back to the
 * cache immediately.
 */
class SearchConsoleImportService
{
    private const DEFAULT_ROW_LIMIT = 25000;
    private const SITE_WIDE_QUERY_ROW_LIMIT = 100;
    private const SITE_WIDE_PAGE_ID = 0;

    public function __construct(
        private readonly SearchConsoleClientInterface $client,
        private readonly SearchConsoleUrlResolver $resolver,
        private readonly SearchConsoleRepository $repository
    ) {
    }

    public function importRange(SiteInterface $site, string $siteUrl, string $startDate, string $endDate): void
    {
        $siteIdentifier = $site->getIdentifier();

        $this->importSiteDeviceRows($siteUrl, $startDate, $endDate, $siteIdentifier);
        $this->importPageRows($site, $siteUrl, $startDate, $endDate, $siteIdentifier);
        $this->importPageQueryRows($site, $siteUrl, $startDate, $endDate, $siteIdentifier);
        $this->importSiteWideQueryRows($siteUrl, $startDate, $endDate, $siteIdentifier);
    }

    private function importSiteDeviceRows(string $siteUrl, string $startDate, string $endDate, string $siteIdentifier): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'device'], self::DEFAULT_ROW_LIMIT);

        $byDateAndDevice = $this->groupByDateAndKey(
            $rows,
            static fn (array $row): string => strtolower($row['keys'][1])
        );

        foreach ($byDateAndDevice as $date => $rowsByDevice) {
            $this->repository->replaceSiteDay($this->dayFromDateString($date), $siteIdentifier, $rowsByDevice);
        }
    }

    private function importPageRows(SiteInterface $site, string $siteUrl, string $startDate, string $endDate, string $siteIdentifier): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'page'], self::DEFAULT_ROW_LIMIT);

        $byDateAndPageId = $this->groupByDateAndKey(
            $rows,
            fn (array $row): int => $this->resolvePageId($site, $siteIdentifier, $row['keys'][1])
        );

        foreach ($byDateAndPageId as $date => $rowsByPageId) {
            $this->repository->replacePageDay($this->dayFromDateString($date), $siteIdentifier, $rowsByPageId);
        }
    }

    private function importPageQueryRows(SiteInterface $site, string $siteUrl, string $startDate, string $endDate, string $siteIdentifier): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'page', 'query'], self::DEFAULT_ROW_LIMIT);

        $byDateAndPageAndQuery = [];
        foreach ($rows as $row) {
            [$date, $url, $query] = $row['keys'];
            $pageId = $this->resolvePageId($site, $siteIdentifier, $url);

            if (!isset($byDateAndPageAndQuery[$date][$pageId][$query])) {
                $byDateAndPageAndQuery[$date][$pageId][$query] = $this->emptyMetrics();
            }
            $this->accumulate($byDateAndPageAndQuery[$date][$pageId][$query], $row);
        }

        foreach ($byDateAndPageAndQuery as $date => $rowsByPageId) {
            foreach ($rowsByPageId as $pageId => $rowsByQuery) {
                $this->repository->replaceQueryDay($this->dayFromDateString($date), $siteIdentifier, (int)$pageId, $rowsByQuery);
            }
        }
    }

    private function importSiteWideQueryRows(string $siteUrl, string $startDate, string $endDate, string $siteIdentifier): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'query'], self::SITE_WIDE_QUERY_ROW_LIMIT);

        $byDateAndQuery = $this->groupByDateAndKey(
            $rows,
            static fn (array $row): string => $row['keys'][1]
        );

        foreach ($byDateAndQuery as $date => $rowsByQuery) {
            $this->repository->replaceQueryDay($this->dayFromDateString($date), $siteIdentifier, self::SITE_WIDE_PAGE_ID, $rowsByQuery);
        }
    }

    /**
     * Issues repeated calls with startRow advanced by $rowLimit for as
     * long as the previous call returned a full page of rows - the only
     * signal the API gives that more rows might follow. A short page
     * (including an empty one) means that call was the last page.
     *
     * @param string[] $dimensions
     * @return array<int, array{keys: string[], clicks: float, impressions: float, position: float}>
     */
    private function fetchAllRows(string $siteUrl, string $startDate, string $endDate, array $dimensions, int $rowLimit): array
    {
        $allRows = [];
        $startRow = 0;

        do {
            $rows = $this->client->query($siteUrl, $startDate, $endDate, $dimensions, $rowLimit, $startRow);
            $allRows = array_merge($allRows, $rows);
            $startRow += $rowLimit;
        } while (count($rows) === $rowLimit);

        return $allRows;
    }

    /**
     * Groups rows by their date (keys[0]) and a caller-supplied secondary
     * key (e.g. a lower-cased device type, or a resolved page ID),
     * accumulating clicks/impressions/position across rows that land in
     * the same bucket.
     *
     * @param array<int, array{keys: string[], clicks: float, impressions: float, position: float}> $rows
     * @return array<string, array<int|string, array{clicks: float, impressions: float, positionSum: float}>>
     */
    private function groupByDateAndKey(array $rows, callable $keyExtractor): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $date = $row['keys'][0];
            $key = $keyExtractor($row);

            if (!isset($grouped[$date][$key])) {
                $grouped[$date][$key] = $this->emptyMetrics();
            }
            $this->accumulate($grouped[$date][$key], $row);
        }

        return $grouped;
    }

    /**
     * @return array{clicks: float, impressions: float, positionSum: float}
     */
    private function emptyMetrics(): array
    {
        return ['clicks' => 0.0, 'impressions' => 0.0, 'positionSum' => 0.0];
    }

    /**
     * @param array{clicks: float, impressions: float, positionSum: float} $metrics
     * @param array{keys: string[], clicks: float, impressions: float, position: float} $row
     */
    private function accumulate(array &$metrics, array $row): void
    {
        $metrics['clicks'] += $row['clicks'];
        $metrics['impressions'] += $row['impressions'];
        // Weighted by impressions, not a plain sum of position values, so
        // that SUM(position_sum) / SUM(impressions) over any later date
        // range yields a correct impressions-weighted average position.
        // A row with 10,000 impressions must outweigh one with 1.
        $metrics['positionSum'] += $row['position'] * $row['impressions'];
    }

    /**
     * Checks the repository's URL cache first; only falls back to a real
     * routing resolution on a cache miss, and immediately writes that
     * result back to the cache.
     */
    private function resolvePageId(SiteInterface $site, string $siteIdentifier, string $url): int
    {
        $cached = $this->repository->findCachedUrlMapping($siteIdentifier, $url);
        if ($cached !== null) {
            return $cached['pageId'];
        }

        $resolved = $this->resolver->resolve($site, $url);
        $this->repository->cacheUrlMapping(
            $siteIdentifier,
            $url,
            $resolved['pageId'],
            $resolved['contentNamespace'],
            $resolved['contentIdentifier']
        );

        return $resolved['pageId'];
    }

    private function dayFromDateString(string $date): int
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp();
    }
}
