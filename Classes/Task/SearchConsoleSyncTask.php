<?php

declare(strict_types=1);

namespace Datamints\Analytics\Task;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\SearchConsole\SearchConsoleImportService;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;

/**
 * Daily Scheduler task: re-imports a trailing window of Google Search
 * Console data for every site that has a searchConsole.property
 * configured.
 *
 * The window (not just "yesterday") exists because GSC data for a given
 * day is not final the moment it first appears - Google backfills and
 * corrects rows for 2-3 days after the fact. Re-importing the same
 * trailing days every run is how those corrections get picked up;
 * SearchConsoleImportService::importRange() already replaces (not
 * appends to) each day's rows, so repeating the same days is safe.
 */
class SearchConsoleSyncTask extends AbstractTask
{
    private const RESYNC_WINDOW_DAYS = 7;

    public function execute(): bool
    {
        $importService = GeneralUtility::makeInstance(SearchConsoleImportService::class);
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);

        $endDate = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $startDate = $endDate->modify('-' . self::RESYNC_WINDOW_DAYS . ' days');

        // $useCache=false: this is a once-a-day background task, not a
        // per-request hot path, so always re-reading site configuration
        // from disk (rather than SiteFinder's own in-process cache) is
        // cheap and guarantees newly added or newly configured sites are
        // picked up on the very next run.
        foreach ($siteFinder->getAllSites(false) as $site) {
            $settings = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration());

            if ($settings->searchConsoleProperty === null) {
                continue;
            }

            try {
                $importService->importRange(
                    $site,
                    $settings->searchConsoleProperty,
                    $startDate->format('Y-m-d'),
                    $endDate->format('Y-m-d')
                );
            } catch (\Throwable $exception) {
                // One site's failure (network error, 403, expired token, ...)
                // must never abort the run for the other sites.
                GeneralUtility::makeInstance(LogManager::class)
                    ->getLogger(static::class)
                    ->error(sprintf(
                        'Google Search Console sync failed for site "%s": %s',
                        $site->getIdentifier(),
                        $exception->getMessage()
                    ));
            }
        }

        return true;
    }
}
