<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\Command;

use Datamints\Analytics\Command\ApiDisableCommand;
use Datamints\Analytics\Command\ApiStatusCommand;
use Datamints\Analytics\ExportApi\ExportApiAccess;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ApiCommandsTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard', 'scheduler'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/datamints_analytics'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['main' => 1, 'shop' => 2] as $identifier => $root) {
            $path = Environment::getConfigPath() . '/sites/' . $identifier;
            GeneralUtility::mkdir_deep($path);
            file_put_contents($path . '/config.yaml', Yaml::dump([
                'rootPageId' => $root,
                'base' => 'https://' . $identifier . '.example.test/',
            ]));
        }
    }

    private function access(): ExportApiAccess
    {
        return $this->get(ExportApiAccess::class);
    }

    private function tester(string $class): CommandTester
    {
        return new CommandTester(new $class($this->access(), $this->get(SiteFinder::class)));
    }

    #[Test]
    public function statusListsAllSitesWithoutLeakingTheHash(): void
    {
        $token = $this->access()->enable('main', 'admin');
        $hash = $this->access()->get('main')->tokenHash;
        $this->access()->recordAccess('main', $token, '203.0.113.9');

        $tester = $this->tester(ApiStatusCommand::class);
        self::assertSame(0, $tester->execute([]));
        $display = $tester->getDisplay();

        self::assertMatchesRegularExpression('/main\s+on since \d{4}-\d\d-\d\d \d\d:\d\d:\d\d [A-Z0-9+:-]+\s+last access \d{4}-\d\d-\d\d \d\d:\d\d:\d\d [A-Z0-9+:-]+ from 203\.0\.113\.9/', $display);
        self::assertMatchesRegularExpression('/shop\s+off/', $display);
        self::assertStringNotContainsString($hash, $display);
        self::assertStringNotContainsString($token, $display);
    }

    #[Test]
    public function statusShowsNeverWhenNotAccessedYet(): void
    {
        $this->access()->enable('main', 'admin');
        $tester = $this->tester(ApiStatusCommand::class);
        $tester->execute(['site' => 'main']);

        self::assertMatchesRegularExpression('/main\s+on since .*never/', $tester->getDisplay());
        self::assertStringNotContainsString('shop', $tester->getDisplay());
    }

    #[Test]
    public function disableWithSiteOnlyAffectsThatSite(): void
    {
        $this->access()->enable('main', 'admin');
        $this->access()->enable('shop', 'admin');

        self::assertSame(0, $this->tester(ApiDisableCommand::class)->execute(['site' => 'main']));

        self::assertNull($this->access()->get('main'));
        self::assertNotNull($this->access()->get('shop'));
    }

    #[Test]
    public function disableWithoutArgumentDisablesAll(): void
    {
        $this->access()->enable('main', 'admin');
        $this->access()->enable('shop', 'admin');

        self::assertSame(0, $this->tester(ApiDisableCommand::class)->execute([]));

        self::assertNull($this->access()->get('main'));
        self::assertNull($this->access()->get('shop'));
    }

    #[Test]
    public function unknownSiteFailsWithExitCodeOne(): void
    {
        foreach ([ApiStatusCommand::class, ApiDisableCommand::class] as $class) {
            $tester = $this->tester($class);
            self::assertSame(1, $tester->execute(['site' => 'nope']));
            self::assertStringContainsString('Unknown site', $tester->getDisplay());
        }
    }
}
