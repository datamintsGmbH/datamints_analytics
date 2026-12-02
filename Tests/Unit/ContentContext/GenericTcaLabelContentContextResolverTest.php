<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\ContentContext;

use Datamints\Analytics\ContentContext\GenericTcaLabelContentContextResolver;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

class GenericTcaLabelContentContextResolverTest extends TestCase
{
    private function buildResolverWithRouteEnhancers(array $routeEnhancers): GenericTcaLabelContentContextResolver
    {
        $site = new Site('main', 1, [
            'base' => '/',
            'routeEnhancers' => $routeEnhancers,
        ]);

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([$site]);

        return new GenericTcaLabelContentContextResolver($siteFinder);
    }

    /**
     * @test
     */
    public function supportsNamespaceWithTableNameAspect(): void
    {
        $subject = $this->buildResolverWithRouteEnhancers([
            'JobDetail' => [
                'type' => 'Extbase',
                'extension' => 'MyExtension',
                'plugin' => 'Job',
                'aspects' => [
                    'item-detail-title' => [
                        'type' => 'CcPersistedPatternMapper',
                        'tableName' => 'tx_myextension_domain_model_job',
                    ],
                ],
            ],
        ]);

        self::assertTrue($subject->supports('tx_myextension_job'));
        self::assertFalse($subject->supports('tx_unknown_pi1'));
    }

    /**
     * @test
     */
    public function doesNotSupportAspectsWithoutTableName(): void
    {
        $subject = $this->buildResolverWithRouteEnhancers([
            'PageTypeSuffix' => [
                'type' => 'PageType',
            ],
            'BlogPosts' => [
                'type' => 'Extbase',
                'extension' => 'Blog',
                'plugin' => 'Posts',
                'aspects' => [
                    'page' => [
                        'type' => 'StaticRangeMapper',
                        'start' => '1',
                        'end' => '99',
                    ],
                ],
            ],
        ]);

        self::assertFalse($subject->supports('tx_blog_posts'));
    }

    /**
     * @test
     */
    public function resolveLabelReturnsNullWhenNamespaceUnsupported(): void
    {
        $subject = $this->buildResolverWithRouteEnhancers([]);

        self::assertNull($subject->resolveLabel('tx_unknown_pi1', 'title:1'));
    }

    /**
     * @test
     */
    public function resolveLabelReturnsNullForNonNumericIdentifier(): void
    {
        $subject = $this->buildResolverWithRouteEnhancers([
            'JobDetail' => [
                'type' => 'Extbase',
                'extension' => 'MyExtension',
                'plugin' => 'Job',
                'aspects' => [
                    'item-detail-title' => [
                        'type' => 'CcPersistedPatternMapper',
                        'tableName' => 'tx_myextension_domain_model_job',
                    ],
                ],
            ],
        ]);

        self::assertNull($subject->resolveLabel('tx_myextension_job', 'item-detail-title:not-a-number'));
    }

    /**
     * Reproduces the REAL config of a typical production route
     * enhancer: the aspect key ("item-detail-title", a route-PATH variable
     * name) is remapped via the route's own "_arguments" to a DIFFERENT final
     * Extbase argument name ("location") - the one that actually ends up in
     * the identifier this resolver receives. Real-world route enhancers commonly
     * remap their aspect key this way; a resolver that
     * only ever looked up by the raw aspect key (as an earlier version of
     * this class did) would never find the table for ANY of them.
     *
     * @test
     */
    public function supportsUsesFinalArgumentNameAfterRouteArgumentsRemap(): void
    {
        $subject = $this->buildResolverWithRouteEnhancers([
            'ItemLocation' => [
                'type' => 'Extbase',
                'extension' => 'MyExtension',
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
                        'tableName' => 'tx_myextension_item_location',
                    ],
                ],
            ],
        ]);

        // The raw aspect key alone must NOT be treated as a match once a
        // remap exists - only the real final argument name should resolve.
        self::assertFalse($subject->supports('tx_unknown_pi1'));
        self::assertTrue($subject->supports('tx_myextension_profile'));
    }
}
