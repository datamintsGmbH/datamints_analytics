<?php

declare(strict_types=1);

namespace Datamints\Analytics\Dashboard;

/**
 * Chart colors for the Dashboard widgets.
 *
 * Dashboard charts are rendered by EXT:dashboard's ChartInitializer with the
 * colors given here, so they cannot switch per color scheme. These are the
 * dark-mode steps of the module palette (Resources/Public/JavaScript/analytics-charts.js),
 * which are validated to work on both the light and the dark TYPO3 surface
 * (CVD-separated, >= 3:1 on dark; the legend carries identity on light).
 *
 * The slot order is part of the colorblind-safety - do not reorder or cycle.
 */
final class ChartColors
{
    public const CATEGORICAL = ['#9887ef', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#338ced', '#eb6263'];

    /** "Sonstige"/bot share - never a series hue. */
    public const NEUTRAL = '#8c8c96';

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
