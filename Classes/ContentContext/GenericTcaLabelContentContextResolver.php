<?php

declare(strict_types=1);

namespace Datamints\Analytics\ContentContext;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Generic fallback resolver: works for ANY Extbase RouteEnhancer whose aspect
 * config has a "tableName" (TYPO3 core's PersistedAliasMapper/PersistedPatternMapper,
 * third-party mappers like CcPersistedPatternMapper, and any other mapper
 * following the same convention) - no per-extension resolver class needed.
 *
 * These mappers all resolve their dynamic route argument to the matched
 * record's plain "uid" (confirmed by reading PersistedAliasMapper::resolve()
 * and CcRouting's PersistedPatternMapper::resolve(), both return/pass through
 * "data_uid"/"uid"). Combined with the tableName already required in the
 * site's own routeEnhancers config (TYPO3 could not route without it) and
 * TCA's per-table ctrl.label field (the same field TYPO3's own backend list
 * views use as a record's title), a human-readable label can be built without
 * knowing anything about the specific extension ahead of time.
 *
 * Registered with a lower `dashboard.widget`-tag-style priority than more
 * specific resolvers (e.g. NewsContentContextResolver) so those are tried
 * first and can still add their own formatting; this one only fills gaps.
 */
class GenericTcaLabelContentContextResolver implements ContentContextResolverInterface
{
    /**
     * @var SiteFinder
     */
    private $siteFinder;

    /**
     * @var array<string,string>|null "namespace::argumentName" => tableName, built lazily and cached per instance
     */
    private $tableNamesByArgument;

    public function __construct(SiteFinder $siteFinder)
    {
        $this->siteFinder = $siteFinder;
    }

    public function supports(string $pluginNamespace): bool
    {
        return $this->findTableNameFor($pluginNamespace, null) !== null;
    }

    public function resolveLabel(string $pluginNamespace, string $identifier): ?string
    {
        [$argumentName, $rawValue] = array_pad(explode(':', $identifier, 2), 2, null);
        if ($argumentName === null || $rawValue === null || !ctype_digit($rawValue)) {
            return null;
        }

        $tableName = $this->findTableNameFor($pluginNamespace, $argumentName);
        if ($tableName === null) {
            return null;
        }

        $labelField = $this->findLabelFieldFor($tableName);
        if ($labelField === null) {
            return null;
        }

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($tableName);
        $label = $connection->select([$labelField], $tableName, ['uid' => (int)$rawValue])->fetchOne();

        return $label !== false && $label !== null ? (string)$label : null;
    }

    /**
     * Confirmed with a real-world route enhancer pointing at a location lookup
     * table: not every table a
     * RouteEnhancer's aspect points at is a normal, TCA-registered TYPO3
     * record type - some are plain lookup/materialized tables built only for
     * routing (this one has just "uid" and "title" columns, no "pid", no TCA
     * entry at all). Falls back to a plain "title" column in that case, since
     * that's by far the most common column name for such tables' human-
     * readable value.
     */
    private function findLabelFieldFor(string $tableName): ?string
    {
        $tcaLabelField = $GLOBALS['TCA'][$tableName]['ctrl']['label'] ?? null;
        if (is_string($tcaLabelField) && $tcaLabelField !== '') {
            return $tcaLabelField;
        }

        if ($this->tableHasColumn($tableName, 'title')) {
            return 'title';
        }

        return null;
    }

    private function tableHasColumn(string $tableName, string $columnName): bool
    {
        try {
            $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($tableName);
            $columns = $connection->createSchemaManager()->listTableColumns($tableName);
        } catch (\Throwable $exception) {
            return false;
        }

        return isset($columns[strtolower($columnName)]);
    }

    private function findTableNameFor(string $pluginNamespace, ?string $argumentName): ?string
    {
        $map = $this->buildMapIfNeeded();

        if ($argumentName !== null) {
            return $map[$pluginNamespace . '::' . $argumentName] ?? null;
        }

        foreach ($map as $key => $tableName) {
            if (strpos($key, $pluginNamespace . '::') === 0) {
                return $tableName;
            }
        }

        return null;
    }

    /**
     * @return array<string,string>
     */
    private function buildMapIfNeeded(): array
    {
        if ($this->tableNamesByArgument === null) {
            $this->tableNamesByArgument = $this->buildTableNameMap();
        }

        return $this->tableNamesByArgument;
    }

    /**
     * @return array<string,string> "namespace::argumentName" => tableName
     */
    private function buildTableNameMap(): array
    {
        $map = [];

        foreach ($this->siteFinder->getAllSites() as $site) {
            $routeEnhancers = $site->getConfiguration()['routeEnhancers'] ?? [];
            if (!is_array($routeEnhancers)) {
                continue;
            }

            foreach ($routeEnhancers as $enhancerConfig) {
                if (!is_array($enhancerConfig) || ($enhancerConfig['type'] ?? '') !== 'Extbase') {
                    continue;
                }

                $extension = $enhancerConfig['extension'] ?? null;
                $plugin = $enhancerConfig['plugin'] ?? null;
                if (!is_string($extension) || $extension === '' || !is_string($plugin) || $plugin === '') {
                    continue;
                }

                $namespace = 'tx_' . strtolower($extension) . '_' . strtolower($plugin);

                // Aspect keys are route-PATH variable names (e.g. "item-detail-title"),
                // but the key actually ending up in PageArguments (and thus in the
                // identifier this resolver receives from ContentContextResolverRegistry)
                // is the FINAL Extbase argument name after each route's own `_arguments`
                // remapping (e.g. "_arguments: { item-detail-title: location }" - in real-world
                // setups route enhancers very commonly remap the aspect key to a
                // different argument name). Build that remap first; default to the
                // aspect key itself for routes that don't remap it.
                $argumentNameByAspectKey = [];
                $routes = $enhancerConfig['routes'] ?? [];
                if (is_array($routes)) {
                    foreach ($routes as $routeConfig) {
                        $routeArgumentsConfig = is_array($routeConfig) ? ($routeConfig['_arguments'] ?? null) : null;
                        if (!is_array($routeArgumentsConfig)) {
                            continue;
                        }
                        foreach ($routeArgumentsConfig as $aspectKey => $finalArgumentName) {
                            if (is_string($aspectKey) && is_string($finalArgumentName)) {
                                $argumentNameByAspectKey[$aspectKey] = $finalArgumentName;
                            }
                        }
                    }
                }

                $aspects = $enhancerConfig['aspects'] ?? [];
                if (!is_array($aspects)) {
                    continue;
                }

                foreach ($aspects as $aspectKey => $aspectConfig) {
                    if (
                        is_array($aspectConfig)
                        && isset($aspectConfig['tableName'])
                        && is_string($aspectConfig['tableName'])
                        && $aspectConfig['tableName'] !== ''
                    ) {
                        $finalArgumentName = $argumentNameByAspectKey[$aspectKey] ?? $aspectKey;
                        $map[$namespace . '::' . $finalArgumentName] = $aspectConfig['tableName'];
                    }
                }
            }
        }

        return $map;
    }
}
