<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Pure data-access layer for the Google Search Console integration:
 *
 * - replace*Day(): delete-then-insert writers for the three day-bucketed
 *   GSC metrics tables (site/device, page, query), following the same
 *   shape as SummaryRepository::rebuildDay().
 * - clearQueryDay(): a wider, unconditional delete for the query table -
 *   see its own docblock for why it exists alongside replaceQueryDay().
 * - cacheUrlMapping()/findCachedUrlMapping(): a URL -> page_id cache so the
 *   (expensive) URL resolver doesn't have to re-resolve every GSC row on
 *   every import run.
 * - getBackfillCompletedUntil()/setBackfillCompletedUntil(): per-site
 *   progress marker for the historical backfill.
 *
 * This class performs no API calls and no URL resolution itself - it only
 * writes/reads rows that a caller (the import orchestrator, not built
 * here) produces.
 */
class SearchConsoleRepository
{
    public function replaceSiteDay(int $day, string $siteIdentifier, array $rowsByDevice): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_site');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_site WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );

        foreach ($rowsByDevice as $deviceType => $row) {
            $connection->insert('tx_analytics_gsc_site', [
                'day' => $day,
                'site_identifier' => $siteIdentifier,
                'device_type' => (string)$deviceType,
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'position_sum' => $row['positionSum'],
            ]);
        }
    }

    public function replacePageDay(int $day, string $siteIdentifier, array $rowsByPageId): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_page');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_page WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );

        foreach ($rowsByPageId as $pageId => $row) {
            $connection->insert('tx_analytics_gsc_page', [
                'day' => $day,
                'site_identifier' => $siteIdentifier,
                'page_id' => (int)$pageId,
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'position_sum' => $row['positionSum'],
            ]);
        }
    }

    public function replaceQueryDay(int $day, string $siteIdentifier, int $pageId, array $rowsByQuery): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_query');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_query WHERE day = :day AND site_identifier = :site AND page_id = :pageId',
            ['day' => $day, 'site' => $siteIdentifier, 'pageId' => $pageId]
        );

        foreach ($rowsByQuery as $query => $row) {
            $connection->insert('tx_analytics_gsc_query', [
                'day' => $day,
                'site_identifier' => $siteIdentifier,
                'page_id' => $pageId,
                'query' => (string)$query,
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'position_sum' => $row['positionSum'],
            ]);
        }
    }

    /**
     * Deletes every row for one site+day across ALL page_ids, including
     * the site-wide (page_id = 0) bucket - unlike replaceQueryDay(), which
     * is scoped to a single page_id.
     *
     * Used by the import orchestrator to clear stale per-page query rows
     * for a page that drops out of the ['date','page','query'] API call
     * entirely (e.g. Google's privacy filter omits it that day) while
     * still appearing in the plain ['date','page'] totals call - without
     * this, replaceQueryDay()'s per-page delete would never run for that
     * page/day and its old query rows would persist forever.
     *
     * Safe to call even though it also clears page_id = 0 rows: the
     * caller always calls this before re-writing the site-wide bucket for
     * the same day in the same import run, so those rows are rewritten
     * immediately afterwards rather than left missing.
     */
    public function clearQueryDay(int $day, string $siteIdentifier): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_query');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_query WHERE day = :day AND site_identifier = :site',
            ['day' => $day, 'site' => $siteIdentifier]
        );
    }

    /**
     * @return array{pageId:int, contentNamespace:?string, contentIdentifier:?string}|null
     */
    public function findCachedUrlMapping(string $siteIdentifier, string $url): ?array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_url_map');

        $row = $connection->select(
            ['page_id', 'content_namespace', 'content_identifier'],
            'tx_analytics_gsc_url_map',
            ['site_identifier' => $siteIdentifier, 'url_hash' => md5($url)]
        )->fetchAssociative();

        if ($row === false) {
            return null;
        }

        return [
            'pageId' => (int)$row['page_id'],
            'contentNamespace' => $row['content_namespace'],
            'contentIdentifier' => $row['content_identifier'],
        ];
    }

    public function cacheUrlMapping(
        string $siteIdentifier,
        string $url,
        int $pageId,
        ?string $contentNamespace,
        ?string $contentIdentifier
    ): void {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_url_map');
        $urlHash = md5($url);

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_url_map WHERE site_identifier = :site AND url_hash = :urlHash',
            ['site' => $siteIdentifier, 'urlHash' => $urlHash]
        );

        $connection->insert('tx_analytics_gsc_url_map', [
            'site_identifier' => $siteIdentifier,
            'url' => $url,
            'url_hash' => $urlHash,
            'page_id' => $pageId,
            'content_namespace' => $contentNamespace,
            'content_identifier' => $contentIdentifier,
            'resolved_at' => time(),
        ]);
    }

    public function getBackfillCompletedUntil(string $siteIdentifier): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_import_state');

        $value = $connection->select(
            ['backfill_completed_until'],
            'tx_analytics_gsc_import_state',
            ['site_identifier' => $siteIdentifier]
        )->fetchOne();

        return $value === false ? 0 : (int)$value;
    }

    public function setBackfillCompletedUntil(string $siteIdentifier, int $day): void
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_gsc_import_state');

        $connection->executeStatement(
            'DELETE FROM tx_analytics_gsc_import_state WHERE site_identifier = :site',
            ['site' => $siteIdentifier]
        );

        $connection->insert('tx_analytics_gsc_import_state', [
            'site_identifier' => $siteIdentifier,
            'backfill_completed_until' => $day,
        ]);
    }
}
