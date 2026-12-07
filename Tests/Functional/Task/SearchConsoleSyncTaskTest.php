<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Task;

use Datamints\Analytics\SearchConsole\SearchConsoleImportService;
use Datamints\Analytics\Task\SearchConsoleSyncTask;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Scheduler;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SearchConsoleSyncTaskTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    private const SITE_IDENTIFIER = 'hut';

    protected function setUp(): void
    {
        parent::setUp();

        // AbstractTask::__construct() resolves TYPO3\CMS\Scheduler\Scheduler via
        // GeneralUtility::makeInstance(), which requires a LoggerInterface
        // constructor argument the container does not autowire for this
        // non-public service in the functional test environment. Pre-seed the
        // singleton with a constructor-less instance so AbstractTask::__construct()
        // can proceed; SearchConsoleSyncTask::execute() never touches $this->scheduler.
        GeneralUtility::setSingletonInstance(
            Scheduler::class,
            (new \ReflectionClass(Scheduler::class))->newInstanceWithoutConstructor()
        );
    }

    /**
     * Mirrors the 'hut' site fixture's real config.yaml as it stands today:
     * analytics is enabled, but no searchConsole.property has been configured.
     */
    private function writeSiteConfigurationWithoutSearchConsoleProperty(): void
    {
        $this->writeSiteConfiguration(self::SITE_IDENTIFIER, [
            'rootPageId' => 1,
            'base' => 'https://www.hut-weilheim.de/',
            'analytics' => [
                'enabled' => true,
            ],
        ]);
    }

    private function writeSiteConfigurationWithSearchConsoleProperty(string $property): void
    {
        $this->writeSiteConfiguration(self::SITE_IDENTIFIER, [
            'rootPageId' => 1,
            'base' => 'https://www.hut-weilheim.de/',
            'analytics' => [
                'enabled' => true,
                'searchConsole' => [
                    'property' => $property,
                ],
            ],
        ]);
    }

    private function writeSiteConfiguration(string $identifier, array $configuration): void
    {
        $configPath = Environment::getConfigPath() . '/sites/' . $identifier;
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump($configuration));
    }

    #[Test]
    public function executeSkipsTheSiteWhenNoSearchConsolePropertyIsConfigured(): void
    {
        // 'hut' site config.yaml has analytics.enabled=true but no searchConsole.property yet.
        $this->writeSiteConfigurationWithoutSearchConsoleProperty();

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::never())->method('importRange');
        GeneralUtility::addInstance(SearchConsoleImportService::class, $importService);

        self::assertTrue((new SearchConsoleSyncTask())->execute());
    }

    #[Test]
    public function executeImportsTheTrailingWindowWhenAPropertyIsConfigured(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty('sc-domain:example.de');

        $importService = $this->createMock(SearchConsoleImportService::class);
        $importService->expects(self::once())->method('importRange')
            ->with(self::anything(), 'sc-domain:example.de', self::anything(), self::anything());
        GeneralUtility::addInstance(SearchConsoleImportService::class, $importService);

        self::assertTrue((new SearchConsoleSyncTask())->execute());
    }

    #[Test]
    public function executeReturnsTrueAndDoesNotPropagateWhenImportRangeThrows(): void
    {
        $this->writeSiteConfigurationWithSearchConsoleProperty('sc-domain:example.de');

        $importService = $this->createMock(SearchConsoleImportService::class);
        // expects(once()) rather than a plain method() stub - proves this test
        // actually exercises the catch path (importRange was really called and
        // really threw), not just that execute() happened to return true
        // because no site was found at all.
        $importService->expects(self::once())->method('importRange')->willThrowException(new \RuntimeException('403 from Google'));
        GeneralUtility::addInstance(SearchConsoleImportService::class, $importService);

        // Must not propagate - a failing site must not fail the whole task.
        self::assertTrue((new SearchConsoleSyncTask())->execute());
    }
}
