<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Upgrades;

use Datamints\Analytics\Upgrades\AiReferrerUpgradeWizard;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class AiReferrerUpgradeWizardTest extends FunctionalTestCase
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

    private function types(string $table): array
    {
        $rows = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)
            ->executeQuery('SELECT referrer_host, referrer_type FROM ' . $table . ' ORDER BY uid')
            ->fetchAllAssociative();

        return array_column($rows, 'referrer_type', 'referrer_host');
    }

    private function dump(string $table): array
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table)
            ->executeQuery('SELECT * FROM ' . $table . ' ORDER BY uid')
            ->fetchAllAssociative();
    }

    #[Test]
    public function executeUpdateReclassifiesAiHostsOnly(): void
    {
        foreach (['chatgpt.com', 'www.perplexity.ai', 'example.org'] as $host) {
            $this->insert('tx_analytics_summary_referrer', [
                'day' => 1, 'site_identifier' => 'main', 'page_id' => 1,
                'referrer_type' => 'external', 'referrer_host' => $host, 'hits' => 3,
            ]);
            $this->insert('tx_analytics_event', [
                'request_time' => 1, 'site_identifier' => 'main', 'page_id' => 1,
                'referrer_type' => 'external', 'referrer_host' => $host,
            ]);
        }
        $this->insert('tx_analytics_summary_visitor_type', [
            'day' => 1, 'site_identifier' => 'main', 'page_id' => 1, 'visitor_type' => 'new', 'hits' => 2,
        ]);
        $this->insert('tx_analytics_visitor_seen', [
            'site_identifier' => 'main', 'stable_visitor_hash' => str_repeat('a', 64), 'first_seen_day' => 1, 'last_seen_day' => 1,
        ]);
        $visitorTypeBefore = $this->dump('tx_analytics_summary_visitor_type');
        $seenBefore = $this->dump('tx_analytics_visitor_seen');

        $wizard = new AiReferrerUpgradeWizard(GeneralUtility::makeInstance(ConnectionPool::class));
        self::assertTrue($wizard->updateNecessary());
        self::assertTrue($wizard->executeUpdate());
        self::assertFalse($wizard->updateNecessary());

        $expected = ['chatgpt.com' => 'ai', 'www.perplexity.ai' => 'ai', 'example.org' => 'external'];
        self::assertSame($expected, $this->types('tx_analytics_summary_referrer'));
        self::assertSame($expected, $this->types('tx_analytics_event'));
        self::assertSame($visitorTypeBefore, $this->dump('tx_analytics_summary_visitor_type'));
        self::assertSame($seenBefore, $this->dump('tx_analytics_visitor_seen'));
    }

    #[Test]
    public function updateNotNecessaryWithoutAiHosts(): void
    {
        $this->insert('tx_analytics_summary_referrer', [
            'day' => 1, 'site_identifier' => 'main', 'page_id' => 1,
            'referrer_type' => 'external', 'referrer_host' => 'example.org', 'hits' => 1,
        ]);

        self::assertFalse((new AiReferrerUpgradeWizard(GeneralUtility::makeInstance(ConnectionPool::class)))->updateNecessary());
    }
}
