<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Chart colors for the Dashboard widgets - the light steps of the module
 * palette (Resources/Public/JavaScript/AnalyticsCharts.js). The TYPO3 11
 * backend has no dark mode; the legend carries identity for the lighter hues.
 *
 * The slot order is part of the colorblind-safety - do not reorder or cycle.
 */
final class ChartColors
{
    public const CATEGORICAL = ['#6a4ce2', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#257de0', '#ec4647'];

    /** "Sonstige"/bot share - never a series hue. */
    public const NEUTRAL = '#a3a3ad';

    public const PRIMARY = self::CATEGORICAL[0];

    public const SECONDARY = self::CATEGORICAL[1];

    /**
     * One color per key, fixed by the key's position in $order (so an entity
     * keeps its color regardless of its rank); keys outside $order get the
     * following free slots, neutral keys the neutral color.
     *
     * @param list<string> $keys
     * @param list<string> $order
     * @return list<string>
     */
    public static function forKeys(array $keys, array $order = []): array
    {
        $colors = [];
        $nextFreeSlot = count($order);
        foreach ($keys as $key) {
            if (in_array($key, DimensionLabels::NEUTRAL_KEYS, true)) {
                $colors[] = self::NEUTRAL;
                continue;
            }
            $slot = array_search($key, $order, true);
            if ($slot === false) {
                $slot = $nextFreeSlot++;
            }
            $colors[] = self::CATEGORICAL[$slot % count(self::CATEGORICAL)];
        }

        return $colors;
    }
}
