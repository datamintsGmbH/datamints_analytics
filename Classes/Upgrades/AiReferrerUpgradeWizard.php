<?php

declare(strict_types=1);

namespace Datamints\Analytics\Upgrades;

use Datamints\Analytics\Service\ReferrerClassifier;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Reclassifies historic referrers of AI assistants from "external" to "ai"
 * in raw events and in the referrer summary. Visitor-type data stays untouched.
 */
#[UpgradeWizard('datamintsAnalytics_aiReferrer')]
final class AiReferrerUpgradeWizard implements UpgradeWizardInterface
{
    private const TABLES = [
        'tx_analytics_summary_referrer',
        'tx_analytics_event',
    ];

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function getTitle(): string
    {
        return 'Analytics: classify AI assistant referrers';
    }

    public function getDescription(): string
    {
        return 'Reclassifies existing referrers of AI assistants (e.g. chatgpt.com, perplexity.ai) from "external" to "ai" in the raw events and the referrer summary.';
    }

    public function executeUpdate(): bool
    {
        foreach (self::TABLES as $table) {
            $hosts = $this->findAiHosts($table);
            if ($hosts === []) {
                continue;
            }
            $connection = $this->connectionPool->getConnectionForTable($table);
            foreach (array_chunk($hosts, 500) as $chunk) {
                $queryBuilder = $connection->createQueryBuilder();
                $queryBuilder
                    ->update($table)
                    ->set('referrer_type', 'ai')
                    ->where(
                        $queryBuilder->expr()->eq('referrer_type', $queryBuilder->createNamedParameter('external')),
                        $queryBuilder->expr()->in('referrer_host', $queryBuilder->createNamedParameter($chunk, Connection::PARAM_STR_ARRAY)),
                    )
                    ->executeStatement();
            }
        }

        return true;
    }

    public function updateNecessary(): bool
    {
        foreach (self::TABLES as $table) {
            if ($this->findAiHosts($table) !== []) {
                return true;
            }
        }

        return false;
    }

    public function getPrerequisites(): array
    {
        return [DatabaseUpdatedPrerequisite::class];
    }

    /**
     * @return list<string>
     */
    private function findAiHosts(string $table): array
    {
        $queryBuilder = $this->connectionPool->getConnectionForTable($table)->createQueryBuilder();
        $hosts = $queryBuilder
            ->select('referrer_host')
            ->distinct()
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('referrer_type', $queryBuilder->createNamedParameter('external')),
                $queryBuilder->expr()->isNotNull('referrer_host'),
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_filter(
            array_map('strval', $hosts),
            static fn(string $host): bool => ReferrerClassifier::isAiHost($host),
        ));
    }
}
