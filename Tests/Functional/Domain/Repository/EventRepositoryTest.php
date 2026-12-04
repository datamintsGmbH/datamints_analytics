<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Domain\Repository;

use Datamints\Analytics\Domain\Repository\EventRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class EventRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    #[Test]
    public function insertEventWritesARow(): void
    {
        $subject = new EventRepository();

        $subject->insertEvent([
            'request_time' => 1700000000,
            'site_identifier' => 'main',
            'page_id' => 8,
            'language_uid' => 0,
            'url_path' => '/news/example',
            'visitor_hash' => str_repeat('a', 64),
            'referrer_host' => null,
            'referrer_type' => 'direct',
            'device_type' => 'desktop',
            'content_namespace' => 'tx_news_pi1',
            'content_identifier' => 'news:42',
        ]);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $row = $connection->select(['*'], 'tx_analytics_event')->fetchAssociative();

        self::assertSame('main', $row['site_identifier']);
        self::assertSame(8, (int)$row['page_id']);
        self::assertSame('tx_news_pi1', $row['content_namespace']);
    }
}
