<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

class PeakDetector
{
    /**
     * @param array<string,int> $dailySeries 'Y-m-d' => pageviews
     * @return array<string,int> only the entries that count as a peak, same shape
     */
    public function findPeaks(array $dailySeries, float $thresholdFactor = 2.0): array
    {
        if ($dailySeries === []) {
            return [];
        }

        $values = array_values($dailySeries);
        $count = count($values);
        $mean = array_sum($values) / $count;

        $variance = 0.0;
        foreach ($values as $value) {
            $variance += ($value - $mean) ** 2;
        }
        $variance /= $count;
        $stddev = sqrt($variance);

        $threshold = $mean + $thresholdFactor * $stddev;

        return array_filter($dailySeries, static fn (int $pageviews): bool => $pageviews > $threshold);
    }
}
