<?php

declare(strict_types=1);

namespace Datamints\Analytics\Command;

use Datamints\Analytics\Domain\Repository\SummaryRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Generates realistic-looking fake tx_analytics_event rows for local testing
 * (Dashboard widgets, the Analytics backend module) and aggregates them
 * immediately, so results are visible without waiting for the Scheduler task.
 */
class GenerateFakeDataCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setDescription('Generates fake analytics events for local testing and aggregates them.')
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Site identifier to generate data for', 'main')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'How many past days (including today) to generate data for', '30')
            ->addOption('page', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Page UID(s) to generate data for (repeatable). If omitted, real pages are auto-detected from the "pages" table.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = (string)$input->getOption('site');
        $days = (int)$input->getOption('days');
        $pageIds = array_map('intval', (array)$input->getOption('page'));

        $pages = $pageIds !== [] ? $this->loadPagesByIds($pageIds) : $this->findRealPages();

        if ($pages === []) {
            $io->error('No pages found to generate fake data for. Pass --page explicitly if the "pages" table is empty.');

            return Command::FAILURE;
        }

        $io->writeln(sprintf('Generating fake events for %d page(s) over %d day(s) on site "%s"...', count($pages), $days, $siteIdentifier));

        $eventCount = $this->insertFakeEvents($pages, $siteIdentifier, $days);
        $io->writeln(sprintf('Inserted %d fake events.', $eventCount));

        $this->aggregate($siteIdentifier, $days);
        $io->success('Aggregation complete. Dashboard widgets and the Analytics module should now show data.');

        return Command::SUCCESS;
    }

    /**
     * @param int[] $pageIds
     * @return array<int, array{uid: int, slug: string}>
     */
    private function loadPagesByIds(array $pageIds): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid', 'slug')
            ->from('pages')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['uid' => (int)$row['uid'], 'slug' => (string)($row['slug'] ?? '/')];
            },
            $rows
        );
    }

    /**
     * @return array<int, array{uid: int, slug: string}>
     */
    private function findRealPages(): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $queryBuilder = $connection->createQueryBuilder();

        $rows = $queryBuilder
            ->select('uid', 'slug')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('deleted', 0),
                $queryBuilder->expr()->eq('hidden', 0),
                $queryBuilder->expr()->eq('doktype', 1)
            )
            ->orderBy('uid', 'ASC')
            ->setMaxResults(30)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static function (array $row): array {
                return ['uid' => (int)$row['uid'], 'slug' => (string)($row['slug'] ?? '/')];
            },
            $rows
        );
    }

    /**
     * Simulates visits instead of isolated hits: a visitor lands on an entry
     * page (earlier pages in the list are more popular), roughly half of them
     * leave right away (bounce), the others click through 1-4 further pages
     * with an internal referrer. Traffic follows a weekly rhythm (quieter
     * weekends), grows slowly over the period and has occasional peak days,
     * so trends, outlier markers, bounce rate, follow-up pages and the yearly
     * report all have something to show. About 8 % of the hits are bots.
     *
     * @param array<int, array{uid: int, slug: string}> $pages
     */
    private function insertFakeEvents(array $pages, string $siteIdentifier, int $days): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $userAgentPool = $this->userAgentPool();
        $referrerPool = $this->referrerPool();
        $returningVisitorPool = $this->stableVisitorHashPool(max(20, count($pages) * 15));
        $internalHost = $this->resolveSiteHost($siteIdentifier);
        $columns = [
            'request_time', 'site_identifier', 'page_id', 'language_uid', 'url_path', 'visitor_hash',
            'stable_visitor_hash', 'referrer_host', 'referrer_type', 'device_type', 'browser',
            'content_namespace', 'content_identifier', 'is_bot',
        ];

        // Popularity weight per page: the first pages get most of the entries.
        $weights = [];
        foreach (array_keys($pages) as $index) {
            $weights[$index] = 1 / ($index + 1);
        }
        $baseVisitorsPerDay = 40 + count($pages) * 8;
        $eventCount = 0;

        for ($dayOffset = $days - 1; $dayOffset >= 0; $dayOffset--) {
            $dayStart = (intdiv(time(), 86400) - $dayOffset) * 86400;
            $weekday = (int)gmdate('N', $dayStart);
            $factor = ($weekday >= 6 ? 0.6 : 1.0)
                * (1 + 0.4 * (1 - $dayOffset / max(1, $days)))
                * (random_int(85, 115) / 100);
            if (random_int(1, 100) <= 2) {
                $factor *= 2.5;
            }
            $visitorCount = (int)round($baseVisitorsPerDay * $factor);
            $rows = [];

            for ($visitor = 0; $visitor < $visitorCount; $visitor++) {
                $userAgent = $userAgentPool[array_rand($userAgentPool)];
                $referrer = $referrerPool[array_rand($referrerPool)];
                $visitorHash = bin2hex(random_bytes(8));
                $stableVisitorHash = random_int(1, 100) <= 30
                    ? $returningVisitorPool[array_rand($returningVisitorPool)]
                    : bin2hex(random_bytes(8));
                $pageviews = random_int(1, 100) <= 45 ? 1 : random_int(2, 5);
                $time = $dayStart + random_int(0, 86399 - 600);
                $pageIndex = $this->pickWeighted($weights);

                for ($view = 0; $view < $pageviews; $view++) {
                    if ($view > 0) {
                        $previous = $pageIndex;
                        do {
                            $pageIndex = $this->pickWeighted($weights);
                        } while ($pageIndex === $previous && count($pages) > 1);
                        $referrer = ['type' => 'internal', 'host' => $internalHost];
                        $time += random_int(10, 120);
                    }
                    $rows[] = [
                        $time, $siteIdentifier, $pages[$pageIndex]['uid'], 0, $pages[$pageIndex]['slug'], $visitorHash,
                        $stableVisitorHash, $referrer['host'], $referrer['type'], $userAgent['device'], $userAgent['browser'],
                        null, null, 0,
                    ];
                }
            }

            // Crawlers: stored, but reported separately from human traffic.
            $botHits = (int)round(count($rows) * 0.08);
            for ($hit = 0; $hit < $botHits; $hit++) {
                $pageIndex = array_rand($pages);
                $rows[] = [
                    $dayStart + random_int(0, 86399), $siteIdentifier, $pages[$pageIndex]['uid'], 0, $pages[$pageIndex]['slug'],
                    bin2hex(random_bytes(8)), bin2hex(random_bytes(8)), null, 'direct', 'desktop', 'other', null, null, 1,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                $connection->bulkInsert('tx_analytics_event', $chunk, $columns);
            }
            $eventCount += count($rows);
        }

        return $eventCount;
    }

    /**
     * @param array<int, float> $weights
     */
    private function pickWeighted(array $weights): int
    {
        $random = mt_rand() / mt_getrandmax() * array_sum($weights);
        foreach ($weights as $index => $weight) {
            $random -= $weight;
            if ($random <= 0) {
                return $index;
            }
        }

        return array_key_last($weights);
    }

    private function resolveSiteHost(string $siteIdentifier): ?string
    {
        try {
            $host = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier($siteIdentifier)->getBase()->getHost();
        } catch (\Throwable) {
            return null;
        }

        return $host !== '' ? $host : null;
    }

    /**
     * @return string[]
     */
    private function stableVisitorHashPool(int $size): array
    {
        $pool = [];
        for ($i = 0; $i < $size; $i++) {
            $pool[] = bin2hex(random_bytes(8));
        }

        return $pool;
    }

    private function aggregate(string $siteIdentifier, int $days): void
    {
        $summaryRepository = GeneralUtility::makeInstance(SummaryRepository::class);

        for ($dayOffset = $days - 1; $dayOffset >= 0; $dayOffset--) {
            $dayStart = (intdiv(time(), 86400) - $dayOffset) * 86400;
            $summaryRepository->rebuildDay($dayStart, $siteIdentifier);
        }
    }

    /**
     * @return array<int, array{device: string, browser: string}>
     */
    private function userAgentPool(): array
    {
        return [
            ['device' => 'desktop', 'browser' => 'chrome'],
            ['device' => 'desktop', 'browser' => 'chrome'],
            ['device' => 'desktop', 'browser' => 'firefox'],
            ['device' => 'desktop', 'browser' => 'edge'],
            ['device' => 'desktop', 'browser' => 'safari'],
            ['device' => 'mobile', 'browser' => 'chrome'],
            ['device' => 'mobile', 'browser' => 'safari'],
            ['device' => 'mobile', 'browser' => 'firefox'],
            ['device' => 'mobile', 'browser' => 'samsung'],
            ['device' => 'mobile', 'browser' => 'instagram'],
            ['device' => 'mobile', 'browser' => 'instagram'],
            ['device' => 'mobile', 'browser' => 'facebook'],
            ['device' => 'mobile', 'browser' => 'tiktok'],
            ['device' => 'tablet', 'browser' => 'safari'],
            ['device' => 'tablet', 'browser' => 'chrome'],
        ];
    }

    /**
     * @return array<int, array{type: string, host: ?string}>
     */
    private function referrerPool(): array
    {
        return [
            ['type' => 'direct', 'host' => null],
            ['type' => 'direct', 'host' => null],
            ['type' => 'search', 'host' => 'www.google.de'],
            ['type' => 'search', 'host' => 'www.bing.com'],
            ['type' => 'social', 'host' => 'www.facebook.com'],
            ['type' => 'social', 'host' => 'www.instagram.com'],
            ['type' => 'external', 'host' => 'www.example.org'],
            ['type' => 'external', 'host' => 'www.arbeitsagentur.de'],
        ];
    }
}
