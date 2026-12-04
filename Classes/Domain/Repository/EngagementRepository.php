<?php

declare(strict_types=1);

namespace Datamints\Analytics\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class EngagementRepository
{
    public function findMatchingEventUid(
        string $siteIdentifier,
        int $pageId,
        int $languageUid,
        string $visitorHash,
        int $fromTime,
        int $toTime
    ): ?int {
        $result = $this->connection('tx_analytics_event')->executeQuery(
            'SELECT uid FROM tx_analytics_event
             WHERE site_identifier = :site AND page_id = :page AND language_uid = :lang
               AND visitor_hash = :hash AND is_bot = 0
               AND request_time >= :from AND request_time <= :to
             ORDER BY request_time DESC, uid DESC LIMIT 1',
            [
                'site' => $siteIdentifier,
                'page' => $pageId,
                'lang' => $languageUid,
                'hash' => $visitorHash,
                'from' => $fromTime,
                'to' => $toTime,
            ],
            [
                'page' => Connection::PARAM_INT,
                'lang' => Connection::PARAM_INT,
                'from' => Connection::PARAM_INT,
                'to' => Connection::PARAM_INT,
            ]
        )->fetchOne();

        return $result === false ? null : (int)$result;
    }

    /**
     * Marks the pageview as measured (a beacon was matched) without engagement values.
     */
    public function markBeaconMatched(int $eventUid): void
    {
        $this->connection('tx_analytics_event')->executeStatement(
            'UPDATE tx_analytics_event SET beacon_matched = 1 WHERE uid = :uid',
            ['uid' => $eventUid],
            ['uid' => Connection::PARAM_INT]
        );
    }

    /**
     * Stores engagement values (never decreasing) and marks the beacon as matched.
     * 0 is a real measurement and replaces NULL.
     */
    public function applyEngagement(int $eventUid, int $engagedMs, int $maxScroll): void
    {
        $this->connection('tx_analytics_event')->executeStatement(
            'UPDATE tx_analytics_event
             SET engaged_ms = GREATEST(COALESCE(engaged_ms, 0), :ms),
                 max_scroll = GREATEST(COALESCE(max_scroll, 0), :scroll),
                 beacon_matched = 1
             WHERE uid = :uid',
            ['ms' => $engagedMs, 'scroll' => $maxScroll, 'uid' => $eventUid],
            ['ms' => Connection::PARAM_INT, 'scroll' => Connection::PARAM_INT, 'uid' => Connection::PARAM_INT]
        );
    }

    public function countCustomEventsForEvent(int $eventUid): int
    {
        return (int)$this->connection('tx_analytics_custom_event')->executeQuery(
            'SELECT COUNT(*) FROM tx_analytics_custom_event WHERE event_uid = :uid',
            ['uid' => $eventUid],
            ['uid' => Connection::PARAM_INT]
        )->fetchOne();
    }

    public function countDistinctEventTypesSince(string $siteIdentifier, int $since): int
    {
        return (int)$this->connection('tx_analytics_custom_event')->executeQuery(
            'SELECT COUNT(*) FROM (
                SELECT 1 FROM tx_analytics_custom_event
                WHERE site_identifier = :site AND created >= :since
                GROUP BY category, name
             ) AS types',
            ['site' => $siteIdentifier, 'since' => $since],
            ['since' => Connection::PARAM_INT]
        )->fetchOne();
    }

    public function isKnownEventTypeSince(string $siteIdentifier, int $since, string $category, string $name): bool
    {
        return $this->connection('tx_analytics_custom_event')->executeQuery(
            'SELECT 1 FROM tx_analytics_custom_event
             WHERE site_identifier = :site AND created >= :since AND category = :category AND name = :name
             LIMIT 1',
            ['site' => $siteIdentifier, 'since' => $since, 'category' => $category, 'name' => $name],
            ['since' => Connection::PARAM_INT]
        )->fetchOne() !== false;
    }

    public function insertCustomEvent(int $eventUid, string $siteIdentifier, string $category, string $name, int $created): void
    {
        $this->connection('tx_analytics_custom_event')->insert('tx_analytics_custom_event', [
            'event_uid' => $eventUid,
            'site_identifier' => $siteIdentifier,
            'category' => $category,
            'name' => $name,
            'created' => $created,
        ], [
            'event_uid' => Connection::PARAM_INT,
            'created' => Connection::PARAM_INT,
        ]);
    }

    private function connection(string $table): Connection
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
    }
}
