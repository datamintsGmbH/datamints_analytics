<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PageRepository
{
    private const DOKTYPE_SYSFOLDER = 254;
    private const MAX_FOLDER_DEPTH = 10;

    public function getDoktype(int $pageId): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $doktype = $connection->select(['doktype'], 'pages', ['uid' => $pageId])->fetchOne();

        return $doktype !== false ? (int)$doktype : 0;
    }

    /**
     * @return array{title: string, slug: string}
     */
    public function getTitleAndSlug(int $pageId): array
    {
        if ($pageId === 0) {
            // Sentinel used by tx_analytics_summary_transition.to_page_id
            // for "this was the visitor's last pageview of the day" - not a
            // missing page, so it gets its own label instead of the
            // "Geloeschte Seite" fallback below.
            return ['title' => 'Sitzung endet hier', 'slug' => ''];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $row = $connection->select(['title', 'slug'], 'pages', ['uid' => $pageId])->fetchAssociative();

        if ($row === false) {
            // Tracked page_ids always came from TYPO3's own routing at
            // request time, so a missing row here means the page has since
            // been permanently deleted (not just hidden - the query above
            // has no enable-fields restriction) or its uid was purged
            // entirely. Label it as such instead of a bare "Seite <id>" so
            // it doesn't read as a normal page that merely lacks a slug.
            return ['title' => 'Gelöschte Seite (ID ' . $pageId . ')', 'slug' => ''];
        }

        return ['title' => (string)$row['title'], 'slug' => (string)($row['slug'] ?? '')];
    }

    /**
     * Direct child pages plus the pages inside child folders (recursively through
     * nested folders, not below normal pages; only if folders are excluded, which
     * is the default), ordered like the page tree. Doktypes
     * in $excludeDoktypes are left out - callers pass the site's
     * analytics.excludeDoktypes, so spacers, shortcuts and mount points don't show
     * up as "pages without traffic"; deleted/hidden pages are excluded.
     *
     * @param int[] $excludeDoktypes
     * @param int $folderDepth internal recursion depth
     * @return int[]
     */
    public function getChildPageIds(int $parentPageId, array $excludeDoktypes = [199, 254], int $folderDepth = 0): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid', 'doktype')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($parentPageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                // Tracking stores the default-language uid; translations and workspace
                // versions never have pageviews of their own.
                $queryBuilder->expr()->eq('sys_language_uid', 0),
                $queryBuilder->expr()->eq('t3ver_wsid', 0)
            )
            ->orderBy('sorting', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $excludeDoktypes = array_map('intval', $excludeDoktypes);
        $childPageIds = [];
        foreach ($rows as $row) {
            $doktype = (int)$row['doktype'];
            if ($doktype === self::DOKTYPE_SYSFOLDER && in_array($doktype, $excludeDoktypes, true)) {
                // Pages inside excluded folders count as subpages (e.g. navigation folders
                // below the root page); they take the folder's place in page tree order.
                if ($folderDepth < self::MAX_FOLDER_DEPTH) {
                    array_push($childPageIds, ...$this->getChildPageIds((int)$row['uid'], $excludeDoktypes, $folderDepth + 1));
                }
                continue;
            }
            if (!in_array($doktype, $excludeDoktypes, true)) {
                $childPageIds[] = (int)$row['uid'];
            }
        }

        return $childPageIds;
    }

    /**
     * The whole page tree under (and including) $rootPageId, excluding the
     * doktypes in $excludeDoktypes (the site's analytics.excludeDoktypes:
     * folders, spacers, shortcuts, mount points) from the RESULT - but, unlike
     * getChildPageIds(), still descending THROUGH folders to find real
     * content pages nested inside them (a common page tree layout has
     * top-level navigation folders with the actual content pages one level
     * further down). Deleted/hidden pages are excluded entirely (not
     * descended into either). Breadth-first, batched per level (not one
     * query per page); capped at 20 levels as a defensive guard against a
     * corrupted pid cycle.
     *
     * @param int[] $excludeDoktypes
     * @return int[]
     */
    public function getAllContentPageIds(int $rootPageId, array $excludeDoktypes = [199, 254]): array
    {
        $excludeDoktypes = array_map('intval', $excludeDoktypes);
        $contentPageIds = [];
        $currentLevelIds = [$rootPageId];
        $levelsRemaining = 20;

        while ($currentLevelIds !== [] && $levelsRemaining > 0) {
            $rows = $this->getPageRowsByIds($currentLevelIds);
            $existingUidsThisLevel = [];

            foreach ($rows as $row) {
                if (!in_array($row['doktype'], $excludeDoktypes, true)) {
                    $contentPageIds[] = $row['uid'];
                }
                $existingUidsThisLevel[] = $row['uid'];
            }

            $currentLevelIds = $this->getChildUidsOf($existingUidsThisLevel);
            $levelsRemaining--;
        }

        return $contentPageIds;
    }

    /**
     * @param int[] $pageIds
     * @return array<int, array{uid: int, doktype: int}>
     */
    private function getPageRowsByIds(array $pageIds): array
    {
        if ($pageIds === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid', 'doktype')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                // Tracking stores the default-language uid; translations and workspace
                // versions never have pageviews of their own.
                $queryBuilder->expr()->eq('sys_language_uid', 0),
                $queryBuilder->expr()->eq('t3ver_wsid', 0)
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['uid' => (int)$row['uid'], 'doktype' => (int)$row['doktype']];
            },
            $rows
        );
    }

    /**
     * All direct children of ANY of the given parent page IDs, no doktype
     * filter (used internally to keep descending through folders).
     *
     * @param int[] $parentPageIds
     * @return int[]
     */
    private function getChildUidsOf(array $parentPageIds): array
    {
        if ($parentPageIds === []) {
            return [];
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($parentPageIds, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                // Tracking stores the default-language uid; translations and workspace
                // versions never have pageviews of their own.
                $queryBuilder->expr()->eq('sys_language_uid', 0),
                $queryBuilder->expr()->eq('t3ver_wsid', 0)
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map('intval', $rows);
    }
}
