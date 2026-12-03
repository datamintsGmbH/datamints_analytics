<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PageRepository
{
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
     * Direct child pages only (doktype "Ordner"/254 and "Trenner"/199 excluded,
     * deleted/hidden excluded), ordered like the page tree.
     *
     * @return int[]
     */
    public function getChildPageIds(int $parentPageId): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($parentPageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                $queryBuilder->expr()->notIn('doktype', [199, 254])
            )
            ->orderBy('sorting', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map('intval', $rows);
    }

    /**
     * The whole page tree under (and including) $rootPageId, excluding
     * doktype "Ordner"/254 and "Trenner"/199 from the RESULT - but, unlike
     * getChildPageIds(), still descending THROUGH folders to find real
     * content pages nested inside them (a common page tree layout has
     * top-level navigation folders with the actual content pages one level
     * further down). Deleted/hidden pages are excluded entirely (not
     * descended into either). Breadth-first, batched per level (not one
     * query per page); capped at 20 levels as a defensive guard against a
     * corrupted pid cycle.
     *
     * @return int[]
     */
    public function getAllContentPageIds(int $rootPageId): array
    {
        $contentPageIds = [];
        $currentLevelIds = [$rootPageId];
        $levelsRemaining = 20;

        while ($currentLevelIds !== [] && $levelsRemaining > 0) {
            $rows = $this->getPageRowsByIds($currentLevelIds);
            $existingUidsThisLevel = [];

            foreach ($rows as $row) {
                if (!in_array($row['doktype'], [199, 254], true)) {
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
                $queryBuilder->expr()->eq('hidden', 0)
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
                $queryBuilder->expr()->eq('hidden', 0)
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map('intval', $rows);
    }
}
