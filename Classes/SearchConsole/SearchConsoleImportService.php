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
 * cache immediately. A cached page_id = 0 ("no page found at the time")
 * is never trusted though - it is retried via the router on every import,
 * since that outcome can become stale (a deleted page restored, or
 * re-slugged to match) while a successful mapping to a real page cannot.
 * An in-memory map additionally memoizes this per URL for the lifetime of
 * one importRange() call, so a URL repeated across many rows (e.g. the
 * same page across the page-query call) is only resolved once per run
 * instead of hitting the cache table - let alone the router - on every
 * single row.
 *
 * Day-bucketed writes (replaceSiteDay/replacePageDay/replaceQueryDay) are
 * driven off the full enumerated [$startDate, $endDate] day list, not off
 * whatever dates happen to appear in the rows an API call returned - a
 * day with zero rows in some call must still clear that day's stale rows
 * via an empty-array replace*Day() call, or a day that drops out of one
 * call (while still present in another) would leave previously written
 * rows for it there forever.
 */
class SearchConsoleImportService
{
    private const DEFAULT_ROW_LIMIT = 25000;
    private const SITE_WIDE_QUERY_ROW_LIMIT = 100;
    private const SITE_WIDE_PAGE_ID = 0;

    /**
     * Per-run memo of URL -> resolved page ID, keyed on
     * "$siteIdentifier\0$url". Scoped to this service instance's
     * lifetime (one instance per importRange() call, per the existing
     * design) - no cross-call persistence needed, that's what
     * SearchConsoleRepository's DB-backed URL cache is for.
     *
     * @var array<string, int>
     */
    private array $resolvedUrls = [];

    public function __construct(
        private readonly SearchConsoleClientInterface $client,
        private readonly SearchConsoleUrlResolver $resolver,
        private readonly SearchConsoleRepository $repository
    ) {
    }

    public function importRange(SiteInterface $site, string $siteUrl, string $startDate, string $endDate): void
    {
        // Reset per call, not per instance: SearchConsoleImportCommand's backfill reuses one
        // service instance across many importRange() calls, and a page_id=0 cache entry must
        // stay retriable on every call (see resolveAndCachePageId()), not just the first one
        // this instance ever handles.
        $this->resolvedUrls = [];
        $siteIdentifier = $site->getIdentifier();
        $dates = $this->enumerateDates($startDate, $endDate);

        $this->importSiteDeviceRows($siteUrl, $startDate, $endDate, $siteIdentifier, $dates);
        $this->importPageRows($site, $siteUrl, $startDate, $endDate, $siteIdentifier, $dates);
        $this->importPageQueryRows($site, $siteUrl, $startDate, $endDate, $siteIdentifier, $dates);
        $this->importSiteWideQueryRows($siteUrl, $startDate, $endDate, $siteIdentifier, $dates);
    }

    /**
     * @param string[] $dates Y-m-d date strings, see enumerateDates().
     */
    private function importSiteDeviceRows(string $siteUrl, string $startDate, string $endDate, string $siteIdentifier, array $dates): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'device'], self::DEFAULT_ROW_LIMIT);

        $byDateAndDevice = $this->groupByDateAndKey(
            $rows,
            static fn (array $row): string => strtolower($row['keys'][1])
        );

        foreach ($dates as $date) {
            $this->repository->replaceSiteDay($this->dayFromDateString($date), $siteIdentifier, $byDateAndDevice[$date] ?? []);
        }
    }

    /**
     * @param string[] $dates Y-m-d date strings, see enumerateDates().
     */
    private function importPageRows(SiteInterface $site, string $siteUrl, string $startDate, string $endDate, string $siteIdentifier, array $dates): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'page'], self::DEFAULT_ROW_LIMIT);

        $byDateAndPageId = $this->groupByDateAndKey(
            $rows,
            fn (array $row): int => $this->resolvePageId($site, $siteIdentifier, $row['keys'][1])
        );

        foreach ($dates as $date) {
            $this->repository->replacePageDay($this->dayFromDateString($date), $siteIdentifier, $byDateAndPageId[$date] ?? []);
        }
    }

    /**
     * @param string[] $dates Y-m-d date strings, see enumerateDates().
     */
    private function importPageQueryRows(SiteInterface $site, string $siteUrl, string $startDate, string $endDate, string $siteIdentifier, array $dates): void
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

        foreach ($dates as $date) {
            $day = $this->dayFromDateString($date);

            // Clear EVERY page-scoped row for this day first, including
            // any stale page_id = 0 rows left over from a previous import
            // of this day - a page that drops out of this call entirely
            // (while still appearing in the plain ['date','page'] totals
            // call, since Google's privacy filter can omit rare queries)
            // would otherwise never have its old per-query rows cleared,
            // because the per-page loop below only touches pages that
            // actually have rows for this date. Any page_id = 0 rows this
            // clears are rewritten right after this method returns, by
            // importSiteWideQueryRows() - see importRange()'s call order.
            $this->repository->clearQueryDay($day, $siteIdentifier);

            foreach ($byDateAndPageAndQuery[$date] ?? [] as $pageId => $rowsByQuery) {
                $this->repository->replaceQueryDay($day, $siteIdentifier, (int)$pageId, $rowsByQuery);
            }
        }
    }

    /**
     * @param string[] $dates Y-m-d date strings, see enumerateDates().
     */
    private function importSiteWideQueryRows(string $siteUrl, string $startDate, string $endDate, string $siteIdentifier, array $dates): void
    {
        $rows = $this->fetchAllRows($siteUrl, $startDate, $endDate, ['date', 'query'], self::SITE_WIDE_QUERY_ROW_LIMIT);

        $byDateAndQuery = $this->groupByDateAndKey(
            $rows,
            static fn (array $row): string => $row['keys'][1]
        );

        foreach ($dates as $date) {
            $this->repository->replaceQueryDay($this->dayFromDateString($date), $siteIdentifier, self::SITE_WIDE_PAGE_ID, $byDateAndQuery[$date] ?? []);
        }
    }

    /**
     * Every day in [$startDate, $endDate], inclusive on both ends (the
     * GSC Search Analytics API's own startDate/endDate semantics).
     *
     * @return string[] Y-m-d date strings.
     */
    private function enumerateDates(string $startDate, string $endDate): array
    {
        $cursor = new \DateTimeImmutable($startDate, new \DateTimeZone('UTC'));
        $end = new \DateTimeImmutable($endDate, new \DateTimeZone('UTC'));

        $dates = [];
        while ($cursor <= $end) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        return $dates;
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
     * Resolves a URL to a page ID, consulting (in order) this run's
     * in-memory memo, then the repository's DB-backed cache, then - only
     * on a genuine miss - the real router. See the class docblock for why
     * each layer exists.
     */
    private function resolvePageId(SiteInterface $site, string $siteIdentifier, string $url): int
    {
        $memoKey = $siteIdentifier . "\0" . $url;

        if (isset($this->resolvedUrls[$memoKey])) {
            return $this->resolvedUrls[$memoKey];
        }

        $pageId = $this->resolveAndCachePageId($site, $siteIdentifier, $url);
        $this->resolvedUrls[$memoKey] = $pageId;

        return $pageId;
    }

    /**
     * Checks the repository's URL cache first; only falls back to a real
     * routing resolution on a cache miss, and immediately writes that
     * result back to the cache.
     *
     * A cached page_id = 0 does NOT count as a hit: it means "no page
     * found at the time", which can go stale (the page was deleted and
     * later restored, or re-slugged to match) in a way a cached mapping
     * to a real page never does - a real page's ID is stable. Re-checking
     * it on every import is cheap (the router runs regardless of the old
     * result) and is the only way a URL stuck at 0 ever has a chance to
     * reattach to a real page later.
     */
    private function resolveAndCachePageId(SiteInterface $site, string $siteIdentifier, string $url): int
    {
        $cached = $this->repository->findCachedUrlMapping($siteIdentifier, $url);
        if ($cached !== null && $cached['pageId'] !== self::SITE_WIDE_PAGE_ID) {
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
