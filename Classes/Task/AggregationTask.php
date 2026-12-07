<?php

declare(strict_types=1);

namespace Datamints\Analytics\Task;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;

class AggregationTask extends AbstractTask
{
    /**
     * A failing day or site never blocks the remaining days, other sites or the
     * retention purge. Returns false (scheduler shows a failure) if anything
     * failed - but only after every site was processed and purged.
     */
    public function execute(): bool
    {
        $summaryRepository = GeneralUtility::makeInstance(SummaryRepository::class);
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $retentionDays = (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['retentionDays'] ?? 30);
        $success = true;

        foreach ($siteFinder->getAllSites() as $site) {
            $siteIdentifier = $site->getIdentifier();

            try {
                foreach ($summaryRepository->getDaysNeedingAggregation($siteIdentifier) as $day) {
                    try {
                        $summaryRepository->rebuildDay($day, $siteIdentifier);
                    } catch (\Throwable $e) {
                        $success = false;
                        $this->logger?->error(
                            sprintf('Analytics aggregation of day %d for site "%s" failed: %s', $day, $siteIdentifier, $e->getMessage()),
                            ['exception' => $e]
                        );
                    }
                }
            } catch (\Throwable $e) {
                $success = false;
                $this->logger?->error(
                    sprintf('Analytics aggregation for site "%s" failed: %s', $siteIdentifier, $e->getMessage()),
                    ['exception' => $e]
                );
            }

            foreach (['purgeEventsOlderThan', 'purgeCustomEventsOlderThan', 'purgeVisitorSeenOlderThan'] as $purge) {
                try {
                    $summaryRepository->$purge($siteIdentifier, $retentionDays);
                } catch (\Throwable $e) {
                    $success = false;
                    $this->logger?->error(
                        sprintf('Analytics %s for site "%s" failed: %s', $purge, $siteIdentifier, $e->getMessage()),
                        ['exception' => $e]
                    );
                }
            }
        }

        return $success;
    }
}
