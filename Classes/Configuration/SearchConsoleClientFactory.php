<?php

declare(strict_types=1);

namespace Datamints\Analytics\Configuration;

use Datamints\Analytics\SearchConsole\SearchConsoleClient;
use Datamints\Analytics\SearchConsole\SearchConsoleClientInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SearchConsoleClientFactory
{
    public static function create(): SearchConsoleClientInterface
    {
        return new SearchConsoleClient(
            GeneralUtility::makeInstance(RequestFactory::class),
            (string)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['datamints_analytics']['searchConsoleServiceAccountKeyFile'] ?? '')
        );
    }
}
