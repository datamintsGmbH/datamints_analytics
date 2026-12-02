<?php

declare(strict_types=1);

use Datamints\Analytics\Controller\AnalyticsModuleController;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Registers the "Web > Analytics" backend module for TYPO3 11.5.
// (See Configuration/Backend/Modules.php for why that file alone is not sufficient here.)
ExtensionManagementUtility::addModule(
    'web',
    'analytics',
    '',
    '',
    [
        'routeTarget' => AnalyticsModuleController::class . '::indexAction',
        'access' => 'user',
        'workspaces' => 'online',
        'name' => 'web_analytics',
        'iconIdentifier' => 'module-web-analytics',
        'labels' => 'LLL:EXT:datamints_analytics/Resources/Private/Language/locallang_mod.xlf',
    ]
);
