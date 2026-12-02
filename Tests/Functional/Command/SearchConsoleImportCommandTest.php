<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Command;

use Datamints\Analytics\Command\SearchConsoleImportCommand;
use Datamints\Analytics\Domain\Repository\SearchConsoleRepository;
use Datamints\Analytics\SearchConsole\SearchConsoleImportService;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleImportCommandTest extends FunctionalTestCase
{
    protected $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private const SITE_IDENTIFIER = 'hut';

    private function writeSiteConfigurationWithSearchConsoleProperty(string $property = 'sc-domain:example.de'): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . self::SITE_IDENTIFIER;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => 'https://www.hut-weilheim.de/',
            'analytics' => [
                'enabled' => true,
                'searchConsole' => [
                    'property' => $property,
                ],
            ],
        ]));
    }

    private function writeSiteConfigurationWithoutSearchConsoleProperty(): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . self::SITE_IDENTIFIER;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => 'https://www.hut-weilheim.de/',
            'analytics' => [
                'enabled' => true,
            ],
        ]));
    }

    /**
     * Mirrors the production backfillStart() calculation exactly: the
     * number of importRange() calls needed to cover from $anchor to
     * "today" one calendar month at a time is the number of whole months
     * between the two dates, plus one more call for the trailing partial
     * month (unless $anchor already lands exactly on today's day-of-month,
     * in which case there is no partial remainder).
     */
    private function expectedMonthlyCallCount(\DateTimeImmutable $anchor): int
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $diff = $anchor->diff($today);
        $wholeMonths = $diff->y * 12 + $diff->m;

        return $diff->d > 0 ? $wholeMonths + 1 : $wholeMonths;
    }

    /**
     * @test
     */
    public function backfillImportsMonthByMonthAndPersistsProgressAfterEachMonth(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty();

        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $sixteenMonthsAgo = $today->modify('-16 months');
        $expectedMonths = $this->expectedMonthlyCallCount($sixteenMonthsAgo);

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::exactly($expectedMonths))->method('importRange');

        $repository = new SearchConsoleRepository();
        $tester = new CommandTester(new SearchConsoleImportCommand($importService, $repository));
        $tester->execute(['--backfill' => true, '--site' => self::SITE_IDENTIFIER]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertGreaterThan(0, $repository->getBackfillCompletedUntil(self::SITE_IDENTIFIER));
    }

    /**
     * @test
     */
    public function backfillResumesFromThePersistedProgressOnASecondRun(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty();

        $tenMonthsAgo = new \DateTimeImmutable('-10 months', new \DateTimeZone('UTC'));
        $repository = new SearchConsoleRepository();
        $repository->setBackfillCompletedUntil(self::SITE_IDENTIFIER, $tenMonthsAgo->getTimestamp());

        $expectedMonths = $this->expectedMonthlyCallCount($tenMonthsAgo);

        $importService = $this->createMock(SearchConsoleImportService::class);
        // Only the remaining months since the persisted progress, not all 16.
        $importService->expects(self::exactly($expectedMonths))->method('importRange');

        $tester = new CommandTester(new SearchConsoleImportCommand($importService, $repository));
        $tester->execute(['--backfill' => true, '--site' => self::SITE_IDENTIFIER]);

        self::assertSame(0, $tester->getStatusCode());
    }

    /**
     * @test
     */
    public function withoutBackfillFlagImportsOnlyTheLastSevenDays(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty();

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::once())->method('importRange');

        $repository = new SearchConsoleRepository();
        $tester = new CommandTester(new SearchConsoleImportCommand($importService, $repository));
        $tester->execute(['--site' => self::SITE_IDENTIFIER]);

        self::assertSame(0, $tester->getStatusCode());
        // The trailing-window path never touches backfill progress.
        self::assertSame(0, $repository->getBackfillCompletedUntil(self::SITE_IDENTIFIER));
    }

    /**
     * @test
     */
    public function siteOptionLimitsTheRunToOneSite(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty();
        $this->writeSiteConfiguration('other-site', 'sc-domain:other.de');

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::once())->method('importRange')
            ->with(self::anything(), 'sc-domain:example.de', self::anything(), self::anything());

        $repository = new SearchConsoleRepository();
        $tester = new CommandTester(new SearchConsoleImportCommand($importService, $repository));
        $tester->execute(['--site' => self::SITE_IDENTIFIER]);

        self::assertSame(0, $tester->getStatusCode());
    }

    private function writeSiteConfiguration(string $identifier, string $property): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => 'https://www.' . $identifier . '.de/',
            'analytics' => [
                'enabled' => true,
                'searchConsole' => [
                    'property' => $property,
                ],
            ],
        ]));
    }

    /**
     * @test
     */
    public function skipsSitesWithoutAConfiguredSearchConsoleProperty(): void
    {
        $this->writeSiteConfigurationWithoutSearchConsoleProperty();

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::never())->method('importRange');

        $repository = new SearchConsoleRepository();
        $tester = new CommandTester(new SearchConsoleImportCommand($importService, $repository));
        $tester->execute(['--site' => self::SITE_IDENTIFIER]);

        self::assertSame(0, $tester->getStatusCode());
    }
}
