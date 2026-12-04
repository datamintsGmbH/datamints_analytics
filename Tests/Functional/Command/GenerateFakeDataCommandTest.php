<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Command;

use Datamints\Analytics\Command\GenerateFakeDataCommand;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class GenerateFakeDataCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1,
            'pid' => 0,
            'title' => 'Home',
            'slug' => '/',
            'doktype' => 1,
        ]);
    }

    private function countRows(string $table, string $where = '1=1'): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);

        return (int)$connection->executeQuery('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where)->fetchOne();
    }

    private function sum(string $table, string $column): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);

        return (int)$connection->executeQuery('SELECT COALESCE(SUM(' . $column . '), 0) FROM ' . $table)->fetchOne();
    }

    #[Test]
    public function generateFakeDataWithEngagementFillsColumns(): void
    {
        $tester = new CommandTester(new GenerateFakeDataCommand());
        $tester->execute(['--site' => 'main', '--days' => '3', '--page' => ['1'], '--with-engagement' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        // Raw data: measured views carry engagement, bots never do.
        self::assertGreaterThan(0, $this->countRows('tx_analytics_event', 'engaged_ms IS NOT NULL AND is_bot = 0'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'is_bot = 1 AND engaged_ms IS NOT NULL'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'engaged_ms > 900000'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'engaged_ms IS NOT NULL AND beacon_matched = 0'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'engaged_ms IS NULL AND beacon_matched = 1'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'max_scroll IS NOT NULL AND max_scroll NOT IN (25, 50, 75, 100)'));
        self::assertGreaterThan(0, $this->countRows('tx_analytics_custom_event'));

        // Aggregation: every new summary column is filled.
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'engaged_views'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'engaged_ms_sum'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'engaged_ms_median'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'scroll_25'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'scroll_50'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'scroll_75'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'scroll_100'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_page', 'measured_visitors'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_site', 'measured_visitors'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_site', 'engaged_views'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_site', 'event_visitors'));
        self::assertGreaterThan(0, $this->sum('tx_analytics_summary_bounce', 'sessions_measured'));
        self::assertGreaterThan(0, $this->countRows('tx_analytics_summary_custom_event'));
    }

    #[Test]
    public function withoutTheOptionNoEngagementDataIsGenerated(): void
    {
        $tester = new CommandTester(new GenerateFakeDataCommand());
        $tester->execute(['--site' => 'main', '--days' => '1', '--page' => ['1']]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertGreaterThan(0, $this->countRows('tx_analytics_event'));
        self::assertSame(0, $this->countRows('tx_analytics_event', 'engaged_ms IS NOT NULL OR max_scroll IS NOT NULL'));
        self::assertSame(0, $this->countRows('tx_analytics_custom_event'));
    }
}
