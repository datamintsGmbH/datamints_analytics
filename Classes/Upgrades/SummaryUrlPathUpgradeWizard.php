<?php

declare(strict_types=1);

namespace Datamints\Analytics\Upgrades;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Fills the address (url_path) of existing daily page rows from the raw events
 * that are still within the retention period. Other summaries stay untouched.
 */
#[UpgradeWizard('datamintsAnalytics_summaryUrlPath')]
final class SummaryUrlPathUpgradeWizard implements UpgradeWizardInterface
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SummaryRepository $summaryRepository,
    ) {}

    public function getTitle(): string
    {
        return 'Analytics: fill page addresses of daily figures';
    }

    public function getDescription(): string
    {
        return 'Stores the most frequent URL path in existing daily page rows, as far as the raw events of that day are still available.';
    }

    public function executeUpdate(): bool
    {
        foreach ($this->findDaysToFill() as $row) {
            $this->summaryRepository->fillUrlPaths((int)$row['day'], (string)$row['site_identifier']);
        }

        return true;
    }

    public function updateNecessary(): bool
    {
        return $this->findDaysToFill() !== [];
    }

    public function getPrerequisites(): array
    {
        return [DatabaseUpdatedPrerequisite::class];
    }

    /**
     * Days with empty paths in the page summary for which raw events still exist.
     *
     * @return list<array{day: int|string, site_identifier: string}>
     */
    private function findDaysToFill(): array
    {
        return array_values($this->connectionPool->getConnectionForTable('tx_analytics_summary_page')->executeQuery(
            "SELECT DISTINCT s.day, s.site_identifier FROM tx_analytics_summary_page s
             WHERE s.url_path = '' AND EXISTS (
                SELECT 1 FROM tx_analytics_event e
                WHERE e.site_identifier = s.site_identifier AND e.is_bot = 0
                    AND e.request_time BETWEEN s.day AND s.day + 86399
             )
             ORDER BY s.day ASC"
        )->fetchAllAssociative());
    }
}
