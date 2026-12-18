<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

use TYPO3\CMS\Core\Registry;

/**
 * Progress of the daily aggregation per site (TYPO3 Registry).
 */
class AggregationState
{
    public const REGISTRY_NAMESPACE = 'datamints_analytics';

    /**
     * Raise this when a release adds a summary statistic or changes how one is calculated
     * (also for bug fixes in rebuildDay(), otherwise final days keep the old values): the next run then
     * rebuilds every day for which raw data still exists, as before the first run.
     */
    public const AGGREGATION_VERSION = 1;

    public function __construct(private readonly Registry $registry) {}

    public static function registryKey(string $site): string
    {
        return 'aggregatedUntil:v' . self::AGGREGATION_VERSION . ':' . $site;
    }

    /**
     * Day start (UTC timestamp) of the last completely aggregated day, null if none yet.
     * The Registry stores the start of the following day.
     */
    public function lastCompleteDay(string $site): ?int
    {
        $value = (int)$this->registry->get(self::REGISTRY_NAMESPACE, self::registryKey($site), 0);

        return $value > 0 ? $value - 86400 : null;
    }
}
