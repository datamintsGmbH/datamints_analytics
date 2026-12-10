<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

/**
 * Builds the trend badges (change against the previous period) shown next to KPIs
 * in the Analytics module and the page module header.
 */
final class TrendBuilder
{
    /**
     * Relative change of a count against the previous period, e.g. "+7 %".
     * Null when there is nothing to compare against (previous period empty).
     *
     * @return array{label: string, direction: string, sentiment: string}|null
     */
    public function relative(int $current, int $previous, bool $higherIsBetter = true): ?array
    {
        if ($previous <= 0) {
            return null;
        }
        $change = (int)round(($current - $previous) / $previous * 100);

        return $this->trend($change, sprintf('%+d %%', $change), $higherIsBetter);
    }

    /**
     * @return array{label: string, direction: string, sentiment: string}|null
     */
    public function relativeOfNullable(?int $current, ?int $previous, bool $higherIsBetter = true): ?array
    {
        return $current !== null && $previous !== null ? $this->relative($current, $previous, $higherIsBetter) : null;
    }

    /**
     * Change of a percentage value in percentage points, e.g. "-2,3 Pp.".
     *
     * @return array{label: string, direction: string, sentiment: string}
     */
    public function points(float $current, float $previous, bool $higherIsBetter): array
    {
        $change = round($current - $previous, 1);
        $label = ($change > 0 ? '+' : ($change < 0 ? '−' : '±')) . number_format(abs($change), 1, ',', '.') . ' Pp.';

        return $this->trend($change, $label, $higherIsBetter);
    }

    /**
     * @return array{label: string, direction: string, sentiment: string}
     */
    private function trend(float $change, string $label, bool $higherIsBetter): array
    {
        if ($change == 0) {
            return ['label' => str_replace(['+0', '-0'], '±0', $label), 'direction' => 'flat', 'sentiment' => 'neutral'];
        }
        $up = $change > 0;
        // Use a real minus sign for the relative labels as well.
        $label = str_replace('-', '−', $label);

        return [
            'label' => $label,
            'direction' => $up ? 'up' : 'down',
            'sentiment' => $up === $higherIsBetter ? 'positive' : 'negative',
        ];
    }
}
