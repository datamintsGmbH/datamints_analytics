<?php

declare(strict_types=1);

namespace Datamints\Analytics\ContentContext;

use TYPO3\CMS\Core\Routing\PageArguments;

class ContentContextResolverRegistry
{
    /**
     * @var iterable<ContentContextResolverInterface>
     */
    private iterable $resolvers;

    /**
     * @param iterable<ContentContextResolverInterface> $resolvers
     */
    public function __construct(iterable $resolvers)
    {
        $this->resolvers = $resolvers;
    }

    /**
     * Extbase's own routing keys - always present alongside the real
     * identifying argument for any Extbase-routed plugin, never the record
     * identifier itself.
     */
    private const NON_IDENTIFYING_ARGUMENT_NAMES = ['action', 'controller'];

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public function extractContext(PageArguments $pageArguments): array
    {
        // Not getDynamicArguments(): TYPO3's PersistedAliasMapper/PersistedPatternMapper
        // family (used by PersistedAliasMapper, PersistedPatternMapper, and this
        // project's CcPersistedPatternMapper) implement StaticMappableAspectInterface,
        // which PluginEnhancer::buildResult() puts into the STATIC argument bucket -
        // getDynamicArguments() is empty for these routes. getArguments() is the
        // full merged set regardless of that static/dynamic split. Verified against
        // a real request (see ContentContextResolverRegistryTest for the captured
        // real-world argument shape this depends on).
        foreach ($pageArguments->getArguments() as $pluginNamespace => $arguments) {
            if (!is_array($arguments)) {
                continue;
            }

            foreach ($arguments as $argumentName => $value) {
                if (in_array($argumentName, self::NON_IDENTIFYING_ARGUMENT_NAMES, true)) {
                    continue;
                }

                if (is_scalar($value)) {
                    return [$pluginNamespace, $argumentName . ':' . $value];
                }
            }
        }

        return [null, null];
    }

    public function resolveLabel(string $namespace, string $identifier): ?string
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($namespace)) {
                return $resolver->resolveLabel($namespace, $identifier);
            }
        }

        return null;
    }
}
