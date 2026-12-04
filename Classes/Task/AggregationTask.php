<?php

declare(strict_types=1);

namespace Datamints\Analytics\Task;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;

class AggregationTask extends AbstractTask
{
    public function execute(): bool
    {
        $summaryRepository = GeneralUtility::makeInstance(SummaryRepository::class);
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $retentionDays = (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['retentionDays'] ?? 30);

        foreach ($siteFinder->getAllSites() as $site) {
            $siteIdentifier = $site->getIdentifier();

            foreach ($summaryRepository->getDaysNeedingAggregation($siteIdentifier) as $day) {
                $summaryRepository->rebuildDay($day, $siteIdentifier);
            }

            $summaryRepository->purgeEventsOlderThan($siteIdentifier, $retentionDays);
            $summaryRepository->purgeCustomEventsOlderThan($siteIdentifier, $retentionDays);
            $summaryRepository->purgeVisitorSeenOlderThan($siteIdentifier, $retentionDays);
        }

        return true;
    }
}
