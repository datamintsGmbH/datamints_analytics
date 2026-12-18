<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Upgrades;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Datamints\Analytics\Upgrades\SummaryUrlPathUpgradeWizard;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SummaryUrlPathUpgradeWizardTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private function insert(string $table, array $data): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)->insert($table, $data);
    }

    private function dump(string $table): array
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)
            ->executeQuery('SELECT * FROM ' . $table . ' ORDER BY 1')
            ->fetchAllAssociative();
    }

    private function wizard(): SummaryUrlPathUpgradeWizard
    {
        return new SummaryUrlPathUpgradeWizard(GeneralUtility::makeInstance(ConnectionPool::class), new SummaryRepository());
    }

    #[Test]
    public function executeUpdateFillsOnlyDaysWithRawData(): void
    {
        $day1 = 86400 * 20000;
        $day2 = $day1 + 86400;
        foreach ([$day1, $day2] as $day) {
            $this->insert('tx_analytics_summary_page', [
                'day' => $day, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0, 'pageviews' => 3, 'url_path' => '',
            ]);
        }
        // Raw data only exists for day 2.
        foreach (['/news/a', '/news/a', '/news/b'] as $i => $path) {
            $this->insert('tx_analytics_event', [
                'request_time' => $day2 + 10 + $i, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0,
                'url_path' => $path, 'visitor_hash' => 'h' . $i,
            ]);
        }
        $this->insert('tx_analytics_summary_visitor_type', [
            'day' => $day2, 'site_identifier' => 'main', 'page_id' => 8, 'visitor_type' => 'new', 'hits' => 2,
        ]);
        $this->insert('tx_analytics_summary_bounce', [
            'day' => $day2, 'site_identifier' => 'main', 'page_id' => 8, 'sessions' => 2,
        ]);
        $this->insert('sys_registry', [
            'entry_namespace' => 'tx_datamintsanalytics', 'entry_key' => 'aggregatedUntil:main', 'entry_value' => serialize($day2),
        ]);
        $visitorTypeBefore = $this->dump('tx_analytics_summary_visitor_type');
        $bounceBefore = $this->dump('tx_analytics_summary_bounce');
        $registryBefore = $this->dump('sys_registry');

        $wizard = $this->wizard();
        self::assertTrue($wizard->updateNecessary());
        self::assertTrue($wizard->executeUpdate());
        self::assertFalse($wizard->updateNecessary());

        $paths = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_summary_page')
            ->executeQuery('SELECT day, url_path FROM tx_analytics_summary_page ORDER BY day')
            ->fetchAllKeyValue();
        self::assertSame('', $paths[$day1]);
        self::assertSame('/news/a', $paths[$day2]);
        self::assertSame($visitorTypeBefore, $this->dump('tx_analytics_summary_visitor_type'));
        self::assertSame($bounceBefore, $this->dump('tx_analytics_summary_bounce'));
        self::assertSame($registryBefore, $this->dump('sys_registry'));
    }

    #[Test]
    public function updateNotNecessaryWithoutRawDataForEmptyPaths(): void
    {
        $this->insert('tx_analytics_summary_page', [
            'day' => 86400 * 20000, 'site_identifier' => 'main', 'page_id' => 8, 'language_uid' => 0, 'pageviews' => 3, 'url_path' => '',
        ]);

        self::assertFalse($this->wizard()->updateNecessary());
    }
}
