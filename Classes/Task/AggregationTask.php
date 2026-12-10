<?php

declare(strict_types=1);

namespace Datamints\Analytics\Task;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;

class AggregationTask extends AbstractTask
{
    private const REGISTRY_NAMESPACE = 'datamints_analytics';

    /**
     * A day is final once no more data can arrive for it: the engagement beacon
     * (time, scroll depth, custom events) is accepted up to 4 hours after the page
     * load (CollectPayload::MAX_MS), plus one hour of margin. Final days are
     * rebuilt only once instead of on every run.
     */
    private const FINAL_AFTER_SECONDS = 5 * 3600;

    /**
     * Raise this when a release adds a summary statistic or changes how one is calculated
     * (also for bug fixes in rebuildDay(), otherwise final days keep the old values): the next run then
     * rebuilds every day for which raw data still exists, as before the first run.
     */
    private const AGGREGATION_VERSION = 1;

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
        $registry = GeneralUtility::makeInstance(Registry::class);
        $now = time();
        $success = true;

        foreach ($siteFinder->getAllSites() as $site) {
            $siteIdentifier = $site->getIdentifier();
            $registryKey = 'aggregatedUntil:v' . self::AGGREGATION_VERSION . ':' . $siteIdentifier;

            try {
                // All days before $aggregatedUntil were rebuilt successfully after they became final.
                $aggregatedUntil = (int)$registry->get(self::REGISTRY_NAMESPACE, $registryKey, 0);
                $advancing = true;
                foreach ($summaryRepository->getDaysNeedingAggregation($siteIdentifier) as $day) {
                    if ($day < $aggregatedUntil) {
                        continue;
                    }
                    try {
                        $summaryRepository->rebuildDay($day, $siteIdentifier);
                        if ($advancing && $day + 86400 + self::FINAL_AFTER_SECONDS <= $now) {
                            $aggregatedUntil = $day + 86400;
                        } else {
                            $advancing = false;
                        }
                    } catch (\Throwable $e) {
                        // A failed day and every day after it are retried on the next run.
                        $advancing = false;
                        $success = false;
                        $this->logger?->error(
                            sprintf('Analytics aggregation of day %d for site "%s" failed: %s', $day, $siteIdentifier, $e->getMessage()),
                            ['exception' => $e]
                        );
                    }
                }
                $registry->set(self::REGISTRY_NAMESPACE, $registryKey, $aggregatedUntil);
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
