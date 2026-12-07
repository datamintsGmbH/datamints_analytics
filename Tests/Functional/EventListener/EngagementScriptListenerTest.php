<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

class EngagementScriptListenerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/datamints_analytics',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => ['backend' => Typo3DatabaseBackend::class],
                ],
            ],
        ],
    ];

    private function setUpSite(bool $engagement, string $consentMode = 'manual', array $analytics = []): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/engagement_pages.csv');
        $this->setUpFrontendRootPage(1, [], ['config' => "page = PAGE\npage.10 = TEXT\npage.10.value = hello\n"]);
        $configPath = Environment::getConfigPath() . '/sites/main-' . $this->name();
        GeneralUtility::mkdir_deep($configPath);
        file_put_contents($configPath . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => 'https://www.example.com/',
            'languages' => [[
                'languageId' => 0,
                'title' => 'English',
                'locale' => 'en_US.UTF-8',
                'base' => '/',
            ]],
            'analytics' => ['enabled' => true] + $analytics,
        ]));
        file_put_contents($configPath . '/settings.yaml', Yaml::dump([
            'analytics' => ['engagement' => [
                'enabled' => $engagement,
                'consentMode' => $consentMode,
            ]],
        ]));
    }

    private function fetch(string $path): ResponseInterface
    {
        return $this->executeFrontendSubRequest(new InternalRequest('https://www.example.com' . $path));
    }

    #[Test]
    public function scriptTagIsRendered(): void
    {
        $this->setUpSite(true);

        $html = (string)$this->fetch('/')->getBody();

        self::assertStringContainsString('hello', $html);
        self::assertMatchesRegularExpression('#<script[^>]*id="dm-analytics"[^>]*>#', $html);
        self::assertStringContainsString('engagement.js', $html);
        self::assertStringContainsString('data-page-id="1"', $html);
        self::assertStringContainsString('data-language-id="0"', $html);
        self::assertStringContainsString('data-endpoint="/_analytics/collect"', $html);
        self::assertStringContainsString('data-consent="manual"', $html);
    }

    #[Test]
    public function scriptTagIsRenderedFromPageCache(): void
    {
        $this->setUpSite(true, 'cookiebot');

        $first = (string)$this->fetch('/')->getBody();
        $second = (string)$this->fetch('/')->getBody();

        self::assertGreaterThan(0, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []), 'page cache must be populated');
        self::assertStringContainsString('data-page-id="1"', $first);
        self::assertStringContainsString('data-page-id="1"', $second);
        self::assertStringContainsString('data-cookieconsent="statistics"', $second);
        self::assertStringContainsString('type="text/plain"', $second);
    }

    #[Test]
    public function noScriptWhenDisabled(): void
    {
        $this->setUpSite(false);

        $html = (string)$this->fetch('/')->getBody();

        self::assertStringContainsString('hello', $html);
        self::assertStringNotContainsString('dm-analytics', $html);
        self::assertStringNotContainsString('engagement.js', $html);
    }

    #[Test]
    public function noScriptOnExcludedPageId(): void
    {
        $this->setUpSite(true, 'manual', ['excludePageIds' => [1]]);

        $html = (string)$this->fetch('/')->getBody();

        self::assertStringContainsString('hello', $html);
        self::assertStringNotContainsString('engagement.js', $html);
    }

    #[Test]
    public function noScriptOnExcludedDoktype(): void
    {
        $this->setUpSite(true, 'manual', ['excludeDoktypes' => [1]]);

        $html = (string)$this->fetch('/')->getBody();

        self::assertStringContainsString('hello', $html);
        self::assertStringNotContainsString('engagement.js', $html);
    }
}
