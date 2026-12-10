<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads when a page was edited, from the core record history (sys_history): changes to the
 * page itself, its translations and its content elements (also deleted ones). Workspace
 * changes are ignored - they are not live yet.
 */
class ChangeHistoryRepository
{
    /**
     * @return array<string,int> Y-m-d (UTC) => number of changes, ascending by day
     */
    public function getChangeCountsByDay(int $pageId, int $fromTimestamp): array
    {
        $pool = GeneralUtility::makeInstance(ConnectionPool::class);
        $pageUids = array_merge([$pageId], $this->fetchUids('pages', 'l10n_parent', $pageId));
        $contentUids = $this->fetchUids('tt_content', 'pid', $pageId);

        $queryBuilder = $pool->getConnectionForTable('sys_history')->createQueryBuilder();
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();
        $recordConstraints = [
            $expr->and(
                $expr->eq('tablename', $queryBuilder->createNamedParameter('pages')),
                $expr->in('recuid', $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY))
            ),
        ];
        if ($contentUids !== []) {
            $recordConstraints[] = $expr->and(
                $expr->eq('tablename', $queryBuilder->createNamedParameter('tt_content')),
                $expr->in('recuid', $queryBuilder->createNamedParameter($contentUids, Connection::PARAM_INT_ARRAY))
            );
        }

        $timestamps = $queryBuilder
            ->select('tstamp')
            ->from('sys_history')
            ->where(
                $expr->gte('tstamp', $queryBuilder->createNamedParameter($fromTimestamp, Connection::PARAM_INT)),
                $expr->eq('workspace', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $expr->or(...$recordConstraints)
            )
            ->executeQuery()
            ->fetchFirstColumn();

        $counts = [];
        foreach ($timestamps as $timestamp) {
            $day = gmdate('Y-m-d', (int)$timestamp);
            $counts[$day] = ($counts[$day] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @return list<int>
     */
    private function fetchUids(string $table, string $field, int $value): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)->createQueryBuilder();
        // Deleted records count as well: removing a content element is a change of the page.
        $queryBuilder->getRestrictions()->removeAll();

        return array_map('intval', $queryBuilder
            ->select('uid')
            ->from($table)
            ->where($queryBuilder->expr()->eq($field, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchFirstColumn());
    }
}
