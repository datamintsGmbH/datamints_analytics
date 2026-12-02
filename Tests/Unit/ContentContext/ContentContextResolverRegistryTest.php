<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\ContentContext;

use Datamints\Analytics\ContentContext\ContentContextResolverInterface;
use Datamints\Analytics\ContentContext\ContentContextResolverRegistry;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Routing\PageArguments;

class ContentContextResolverRegistryTest extends TestCase
{
    /**
     * @test
     */
    public function extractContextReturnsFirstScalarDynamicArgument(): void
    {
        $pageArguments = new PageArguments(8, '0', ['tx_news_pi1' => ['news' => 42]]);
        $subject = new ContentContextResolverRegistry([]);

        self::assertSame(['tx_news_pi1', 'news:42'], $subject->extractContext($pageArguments));
    }

    /**
     * @test
     */
    public function extractContextReturnsNullsWhenNoDynamicArguments(): void
    {
        $pageArguments = new PageArguments(8, '0', []);
        $subject = new ContentContextResolverRegistry([]);

        self::assertSame([null, null], $subject->extractContext($pageArguments));
    }

    /**
     * Reproduces a REAL request shape captured from a live site
     * (detail page resolved via a location lookup route enhancer, e.g.
     * /locations/example-34580): PersistedPatternMapper-family aspects put their resolved
     * argument into the STATIC bucket, not the dynamic one - getDynamicArguments()
     * is empty here. The arguments array also always carries Extbase's own
     * "action"/"controller" routing keys alongside the real identifying argument.
     *
     * @test
     */
    public function extractContextFindsIdentifierInStaticArgumentsAndSkipsActionController(): void
    {
        $matchedArguments = [
            'tx_myextension_profile' => [
                'action' => 'show',
                'controller' => 'Item',
                'location' => '34580',
            ],
        ];
        // Mirrors PluginEnhancer::buildResult(): PersistedPatternMapper-family
        // aspects end up in BOTH $routeArguments and $staticArguments, leaving
        // dynamicArguments (routeArguments minus staticArguments) empty.
        $pageArguments = new PageArguments(105, '0', $matchedArguments, $matchedArguments);
        $subject = new ContentContextResolverRegistry([]);

        self::assertSame([], $pageArguments->getDynamicArguments());
        self::assertSame(
            ['tx_myextension_profile', 'location:34580'],
            $subject->extractContext($pageArguments)
        );
    }

    /**
     * @test
     */
    public function resolveLabelDelegatesToSupportingResolver(): void
    {
        $resolver = new class implements ContentContextResolverInterface {
            public function supports(string $pluginNamespace): bool
            {
                return $pluginNamespace === 'tx_news_pi1';
            }

            public function resolveLabel(string $pluginNamespace, string $identifier): ?string
            {
                return 'News: Example';
            }
        };

        $subject = new ContentContextResolverRegistry([$resolver]);

        self::assertSame('News: Example', $subject->resolveLabel('tx_news_pi1', 'news:42'));
        self::assertNull($subject->resolveLabel('tx_unknown_pi1', 'foo:1'));
    }
}
