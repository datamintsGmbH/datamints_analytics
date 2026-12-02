<?php

declare(strict_types=1);

namespace Datamints\Analytics\Configuration;

use Datamints\Analytics\Service\BotDetectionService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class BotDetectionServiceFactory
{
    public static function create(): BotDetectionService
    {
        return new BotDetectionService(
            GeneralUtility::getFileAbsFileName('EXT:datamints_analytics/Resources/Private/Data/crawler-user-agents.json')
        );
    }
}
