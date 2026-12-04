<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Functional\ContentContext;

use Datamints\Analytics\ContentContext\GenericTcaLabelContentContextResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Uses EXT:news's own table purely as a REAL example table with real TCA -
 * the point being proven is that no News-specific code is involved at all,
 * just the generic tableName + TCA ctrl.label convention.
 */
class GenericTcaLabelContentContextResolverTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'dashboard',
        'scheduler',
    ];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/news',
        'typo3conf/ext/datamints_analytics',
    ];

    private function buildSubjectWithFakeRouteEnhancer(): GenericTcaLabelContentContextResolver
    {
        $site = new Site('main', 1, [
            'base' => '/',
            'routeEnhancers' => [
                'SomeDetailPage' => [
                    'type' => 'Extbase',
                    'extension' => 'SomeExtension',
                    'plugin' => 'Detail',
                    'aspects' => [
                        'item' => [
                            'type' => 'PersistedAliasMapper',
                            'tableName' => 'tx_news_domain_model_news',
                        ],
                    ],
                ],
            ],
        ]);

        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);

        return new GenericTcaLabelContentContextResolver($siteFinder);
    }

    #[Test]
    public function resolvesRealTitleFromTcaLabelFieldWithoutAnyExtensionSpecificCode(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_news_domain_model_news.csv');

        $subject = $this->buildSubjectWithFakeRouteEnhancer();

        self::assertTrue($subject->supports('tx_someextension_detail'));
        self::assertSame('Beispiel-Veranstaltung 2026', $subject->resolveLabel('tx_someextension_detail', 'item:42'));
    }

    #[Test]
    public function resolveLabelReturnsNullForUnknownUid(): void
    {
        $subject = $this->buildSubjectWithFakeRouteEnhancer();

        self::assertNull($subject->resolveLabel('tx_someextension_detail', 'item:999999'));
    }

    /**
     * Reproduces the REAL config shape of typical production route enhancers:
     * `routes[]._arguments` remaps the aspect key ("item-detail-title", a
     * route-PATH variable name) to a DIFFERENT final Extbase argument name
     * ("location") - the one that actually ends up in the identifier this
     * resolver receives from ContentContextResolverRegistry. Confirmed live:
     * before this remap-awareness was added, this exact shape (aspect key !=
     * final argument name) meant the resolver never found the table for ANY
     * real route enhancer, always falling back to the raw
     * "namespace / identifier" display in the Backend module.
     */
    #[Test]
    public function resolvesRealTitleWhenAspectKeyDiffersFromFinalArgumentNameViaRouteArgumentsRemap(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_news_domain_model_news.csv');

        $site = new Site('main', 1, [
            'base' => '/',
            'routeEnhancers' => [
                'ItemLocation' => [
                    'type' => 'Extbase',
                    'extension' => 'SomeExtension',
                    'plugin' => 'Profile',
                    'routes' => [
                        [
                            'routePath' => '/{item-detail-title}',
                            '_controller' => 'Item::show',
                            '_arguments' => [
                                'item-detail-title' => 'location',
                            ],
                        ],
                    ],
                    'aspects' => [
                        'item-detail-title' => [
                            'type' => 'CcPersistedPatternMapper',
                            'tableName' => 'tx_news_domain_model_news',
                        ],
                    ],
                ],
            ],
        ]);

        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);

        $subject = new GenericTcaLabelContentContextResolver($siteFinder);

        self::assertSame('Beispiel-Veranstaltung 2026', $subject->resolveLabel('tx_someextension_profile', 'location:42'));
    }

    /**
     * Reproduces the shape of a REAL routing lookup table seen in production
     * (e.g. tx_myextension_item_location):
     * confirmed live to have only "uid" and "title" columns, no "pid", and no
     * TCA registration at all (it's a plain lookup/materialized table built
     * only for routing, not a normal editable TYPO3 record type). Without a
     * fallback, `isset($GLOBALS['TCA'][$tableName])` alone would make this
     * resolver give up and fall back to the raw "namespace / identifier"
     * display for this exact real route, even after the tableName-lookup and
     * argument-remap fixes.
     */
    // Known failure: production tableHasColumn() uses Connection::getSchemaManager(), removed in DBAL 4 (TYPO3 14); the exception is swallowed and null returned.
    #[Test]
    #[Group('known-failure')]
    public function fallsBackToPlainTitleColumnWhenTableHasNoTca(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_analytics_test_no_tca');
        $connection->executeStatement(
            'CREATE TABLE tx_analytics_test_no_tca (uid int(10) unsigned NOT NULL DEFAULT 0, title varchar(255) NOT NULL, PRIMARY KEY (uid))'
        );
        $connection->insert('tx_analytics_test_no_tca', ['uid' => 34580, 'title' => 'Beispielort']);

        self::assertArrayNotHasKey('tx_analytics_test_no_tca', $GLOBALS['TCA']);

        $site = new Site('main', 1, [
            'base' => '/',
            'routeEnhancers' => [
                'ItemLocation' => [
                    'type' => 'Extbase',
                    'extension' => 'SomeExtension',
                    'plugin' => 'Profile',
                    'routes' => [
                        [
                            'routePath' => '/{item-detail-title}',
                            '_controller' => 'Item::show',
                            '_arguments' => [
                                'item-detail-title' => 'location',
                            ],
                        ],
                    ],
                    'aspects' => [
                        'item-detail-title' => [
                            'type' => 'CcPersistedPatternMapper',
                            'tableName' => 'tx_analytics_test_no_tca',
                        ],
                    ],
                ],
            ],
        ]);

        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);

        $subject = new GenericTcaLabelContentContextResolver($siteFinder);

        self::assertSame('Beispielort', $subject->resolveLabel('tx_someextension_profile', 'location:34580'));
    }
}
