<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\EngagementRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class EngagementRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private function insertEvent(int $time, array $overrides = []): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_event')
            ->insert('tx_analytics_event', $overrides + [
                'request_time' => $time,
                'site_identifier' => 'main',
                'page_id' => 8,
                'language_uid' => 0,
                'visitor_hash' => str_repeat('a', 64),
                'is_bot' => 0,
            ]);
    }

    private function fetchEvent(int $uid): array
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_analytics_event')
            ->select(['*'], 'tx_analytics_event', ['uid' => $uid])
            ->fetchAssociative();
    }

    #[Test]
    public function findMatchingEventUidReturnsNewestEventInWindow(): void
    {
        $this->insertEvent(1000);
        $this->insertEvent(1060);
        $subject = new EngagementRepository();
        $hash = str_repeat('a', 64);

        self::assertSame(2, $subject->findMatchingEventUid('main', 8, 0, $hash, 1000, 1100));
        self::assertSame(1, $subject->findMatchingEventUid('main', 8, 0, $hash, 990, 1050));
    }

    #[Test]
    public function findMatchingEventUidIgnoresOtherPageLanguageHashAndBots(): void
    {
        $hash = str_repeat('a', 64);
        $this->insertEvent(1000, ['page_id' => 9]);
        $this->insertEvent(1000, ['language_uid' => 1]);
        $this->insertEvent(1000, ['visitor_hash' => str_repeat('b', 64)]);
        $this->insertEvent(1000, ['is_bot' => 1]);
        $this->insertEvent(1000, ['site_identifier' => 'other']);
        $subject = new EngagementRepository();

        self::assertNull($subject->findMatchingEventUid('main', 8, 0, $hash, 900, 1100));
    }

    #[Test]
    public function applyEngagementNeverDecreasesValues(): void
    {
        $this->insertEvent(1000);
        $subject = new EngagementRepository();

        $subject->applyEngagement(1, 5000, 50);
        $subject->applyEngagement(1, 3000, 75);

        $row = $this->fetchEvent(1);
        self::assertSame(5000, (int)$row['engaged_ms']);
        self::assertSame(75, (int)$row['max_scroll']);
        self::assertSame(1, (int)$row['beacon_matched']);
    }

    #[Test]
    public function markBeaconMatchedLeavesEngagementNull(): void
    {
        $this->insertEvent(1000);
        (new EngagementRepository())->markBeaconMatched(1);

        $row = $this->fetchEvent(1);
        self::assertSame(1, (int)$row['beacon_matched']);
        self::assertNull($row['engaged_ms']);
        self::assertNull($row['max_scroll']);
    }

    #[Test]
    public function unmatchedEventsKeepNullEngagement(): void
    {
        $this->insertEvent(1000);

        $row = $this->fetchEvent(1);
        self::assertNull($row['engaged_ms']);
        self::assertNull($row['max_scroll']);
        self::assertSame(0, (int)$row['beacon_matched']);
    }

    #[Test]
    public function countsDistinctEventTypesAndKnownTypes(): void
    {
        $this->insertEvent(1000);
        $subject = new EngagementRepository();

        $subject->insertCustomEvent(1, 'main', 'cta', 'a', 1000);
        $subject->insertCustomEvent(1, 'main', 'cta', 'a', 1001);
        $subject->insertCustomEvent(1, 'main', 'cta', 'b', 1002);

        self::assertSame(2, $subject->countDistinctEventTypesSince('main', 500));
        self::assertTrue($subject->isKnownEventTypeSince('main', 500, 'cta', 'b'));
        self::assertFalse($subject->isKnownEventTypeSince('main', 500, 'cta', 'c'));
        self::assertSame(3, $subject->countCustomEventsForEvent(1));
    }
}
