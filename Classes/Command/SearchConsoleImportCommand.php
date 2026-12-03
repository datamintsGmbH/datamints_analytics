<?php

declare(strict_types=1);

namespace Datamints\Analytics\Command;

use Datamints\Analytics\Configuration\AnalyticsSiteSettings;
use Datamints\Analytics\Domain\Repository\SearchConsoleRepository;
use Datamints\Analytics\SearchConsole\SearchConsoleImportService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * CLI command: analytics:gsc:import [--backfill] [--site=<identifier>]
 *
 * Without --backfill, imports the same trailing 7-day window that
 * SearchConsoleSyncTask runs daily - useful for an ad-hoc manual re-sync.
 *
 * With --backfill, imports month-by-month starting from
 * max(16 months ago, this site's persisted progress), persisting progress
 * via SearchConsoleRepository::setBackfillCompletedUntil() immediately
 * after each month succeeds - not just at the end. That way a crash or
 * timeout mid-backfill resumes from the last completed month on the next
 * run instead of restarting from scratch, and never gets stuck.
 *
 * Month ranges deliberately share one boundary day with their neighbor
 * (e.g. ... -> 2025-09-02 and 2025-09-02 -> ...): SearchConsoleImportService
 * replaces (not appends to) each day's rows, so re-importing that shared
 * day twice is harmless - the same property SearchConsoleSyncTask relies on
 * for its trailing window.
 */
class SearchConsoleImportCommand extends Command
{
    private const BACKFILL_MONTHS = 16;
    private const RESYNC_WINDOW_DAYS = 7;

    public function __construct(
        private readonly SearchConsoleImportService $importService,
        private readonly SearchConsoleRepository $repository
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Importiert Google Search Console Daten (taeglich oder rueckwirkend mit --backfill).')
            ->addOption('backfill', null, InputOption::VALUE_NONE, 'Runs a full historical backfill (month by month, resumable) instead of the daily trailing 7-day window.')
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Limit the run to a single site identifier. Default: every site with a configured Search Console property.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $backfill = (bool)$input->getOption('backfill');
        $siteOption = $input->getOption('site');
        $hadFailure = false;

        foreach ($this->sitesToProcess($siteOption === null ? null : (string)$siteOption) as $site) {
            $settings = AnalyticsSiteSettings::fromSiteConfiguration($site->getConfiguration());

            if ($settings->searchConsoleProperty === null) {
                continue;
            }

            try {
                if ($backfill) {
                    $this->runBackfill($site, $settings->searchConsoleProperty);
                } else {
                    $this->runTrailingWindow($site, $settings->searchConsoleProperty);
                }
            } catch (\Throwable $exception) {
                // One site's failure (network error, 403, expired token, ...)
                // must never abort the run for the other sites - mirrors
                // SearchConsoleSyncTask::execute()'s per-site isolation.
                // Progress already persisted for this site's completed
                // months (backfill) stays intact either way.
                $hadFailure = true;
                GeneralUtility::makeInstance(LogManager::class)
                    ->getLogger(static::class)
                    ->error(sprintf(
                        'Google Search Console import failed for site "%s": %s',
                        $site->getIdentifier(),
                        $exception->getMessage()
                    ));
            }
        }

        if ($hadFailure) {
            $io->error('Google Search Console import finished with at least one site failing - see the log for details.');

            return Command::FAILURE;
        }

        $io->success('Google Search Console import finished.');

        return Command::SUCCESS;
    }

    /**
     * @return SiteInterface[]
     */
    private function sitesToProcess(?string $siteOption): array
    {
        $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
        $sites = $siteFinder->getAllSites(false);

        if ($siteOption === null) {
            return $sites;
        }

        return array_filter($sites, static fn (SiteInterface $site): bool => $site->getIdentifier() === $siteOption);
    }

    private function runTrailingWindow(SiteInterface $site, string $property): void
    {
        $endDate = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $startDate = $endDate->modify('-' . self::RESYNC_WINDOW_DAYS . ' days');

        $this->importService->importRange($site, $property, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'));
    }

    private function runBackfill(SiteInterface $site, string $property): void
    {
        $siteIdentifier = $site->getIdentifier();
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $cursor = $this->backfillStart($siteIdentifier, $today);

        while ($cursor < $today) {
            $monthEnd = $cursor->modify('+1 month');
            if ($monthEnd > $today) {
                $monthEnd = $today;
            }

            $this->importService->importRange($site, $property, $cursor->format('Y-m-d'), $monthEnd->format('Y-m-d'));
            // Persist immediately - see class docblock for why.
            $this->repository->setBackfillCompletedUntil($siteIdentifier, $monthEnd->getTimestamp());

            $cursor = $monthEnd;
        }
    }

    /**
     * Resumes from the later of "16 months ago" and whatever progress was
     * already persisted for this site, so a partially completed backfill
     * never redoes completed months and a fresh backfill never starts
     * later than 16 months back.
     */
    private function backfillStart(string $siteIdentifier, \DateTimeImmutable $today): \DateTimeImmutable
    {
        $earliestStart = $today->modify('-' . self::BACKFILL_MONTHS . ' months');
        $completedUntil = $this->repository->getBackfillCompletedUntil($siteIdentifier);

        if ($completedUntil > $earliestStart->getTimestamp()) {
            return new \DateTimeImmutable('@' . $completedUntil);
        }

        return $earliestStart;
    }
}
