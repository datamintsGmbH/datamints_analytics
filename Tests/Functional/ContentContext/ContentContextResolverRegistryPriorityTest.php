<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\ContentContext;

use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Verifies the real, DI-container-wired ContentContextResolverRegistry (both
 * NewsContentContextResolver and GenericTcaLabelContentContextResolver
 * registered via Services.yaml `datamints.analytics.content_context_resolver`
 * tags) actually respects the configured tag priority - not just that both
 * classes individually work in isolation (already covered elsewhere).
 *
 * A real site config is written into this test's isolated instance so that
 * BOTH resolvers genuinely claim support for the same "tx_news_pi1" namespace
 * (the generic resolver only supports a namespace if a real routeEnhancer
 * config maps it to a tableName - without this file, it would never collide
 * with News in the isolated test environment, and the test would pass
 * regardless of whether priority ordering worked).
 */
class ContentContextResolverRegistryPriorityTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/news',
        'typo3conf/ext/datamints_analytics',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $siteConfig = [
            'rootPageId' => 1,
            'base' => '/',
            'routeEnhancers' => [
                'NewsPluginDetail' => [
                    'type' => 'Extbase',
                    'extension' => 'News',
                    'plugin' => 'Pi1',
                    'aspects' => [
                        'news' => [
                            'type' => 'PersistedAliasMapper',
                            'tableName' => 'tx_news_domain_model_news',
                        ],
                    ],
                ],
            ],
        ];

        $siteConfigDirectory = $this->instancePath . '/typo3conf/sites/prioritytest';
        GeneralUtility::mkdir_deep($siteConfigDirectory);
        file_put_contents($siteConfigDirectory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump($siteConfig, 99, 2));
    }

    #[Test]
    public function newsResolverTakesPriorityOverGenericFallbackOnGenuineCollision(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_news_domain_model_news.csv');

        $registry = $this->getContainer()->get(ContentContextResolverRegistry::class);

        self::assertSame('News: Beispiel-Veranstaltung 2026', $registry->resolveLabel('tx_news_pi1', 'news:42'));
    }
}
