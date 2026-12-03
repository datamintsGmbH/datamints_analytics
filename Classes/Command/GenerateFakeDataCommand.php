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
                $queryBuilder->expr()->in('doktype', [1, 4])
            )
            ->orderBy('uid', 'ASC')
            ->setMaxResults(10)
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
     * @param array<int, array{uid: int, slug: string}> $pages
     */
    private function insertFakeEvents(array $pages, string $siteIdentifier, int $days): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_analytics_event');
        $userAgentPool = $this->userAgentPool();
        $referrerPool = $this->referrerPool();
        $returningVisitorPool = $this->stableVisitorHashPool(20);
        $eventCount = 0;

        foreach ($pages as $pageIndex => $page) {
            // Earlier pages in the list get noticeably more traffic, so the
            // Top-Pages ranking and share bars actually look meaningfully different.
            $baseVisits = max(4, 70 - $pageIndex * 12);

            for ($dayOffset = $days - 1; $dayOffset >= 0; $dayOffset--) {
                $dayStart = (intdiv(time(), 86400) - $dayOffset) * 86400;
                $visitorCount = random_int((int)($baseVisits * 0.5), $baseVisits);

                for ($visitor = 0; $visitor < $visitorCount; $visitor++) {
                    $userAgent = $userAgentPool[array_rand($userAgentPool)];
                    $referrer = $referrerPool[array_rand($referrerPool)];
                    $visitorHash = bin2hex(random_bytes(8));
                    $stableVisitorHash = random_int(1, 100) <= 30
                        ? $returningVisitorPool[array_rand($returningVisitorPool)]
                        : bin2hex(random_bytes(8));
                    $pageviewsForVisitor = random_int(1, 2);

                    for ($view = 0; $view < $pageviewsForVisitor; $view++) {
                        $connection->insert('tx_analytics_event', [
                            'request_time' => $dayStart + random_int(0, 86399),
                            'site_identifier' => $siteIdentifier,
                            'page_id' => $page['uid'],
                            'language_uid' => 0,
                            'url_path' => $page['slug'],
                            'visitor_hash' => $visitorHash,
                            'stable_visitor_hash' => $stableVisitorHash,
                            'referrer_host' => $referrer['host'],
                            'referrer_type' => $referrer['type'],
                            'device_type' => $userAgent['device'],
                            'browser' => $userAgent['browser'],
                            'content_namespace' => null,
                            'content_identifier' => null,
                        ]);
                        $eventCount++;
                    }
                }
            }
        }

        return $eventCount;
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
