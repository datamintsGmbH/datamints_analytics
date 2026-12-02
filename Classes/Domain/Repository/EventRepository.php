<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class EventRepository
{
    private const TABLE = 'tx_analytics_event';

    public function insertEvent(array $event): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable(self::TABLE)
            ->insert(self::TABLE, $event);
    }
}
