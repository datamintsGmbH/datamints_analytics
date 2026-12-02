<?php

/**
 * NOTE: This file uses the TYPO3 v12+ declarative backend-module registration format.
 * TYPO3 11.5 (the version this extension targets, see ext_emconf.php) does NOT read
 * Configuration/Backend/Modules.php at all - it is silently ignored by TYPO3 11.5 core.
 *
 * The module is actually registered for TYPO3 11.5 via ext_tables.php using
 * TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addModule(), which is the correct
 * mechanism for this TYPO3 version. This file is kept only so the module definition is
 * already in place, ready to be picked up automatically if/when this extension is
 * upgraded to TYPO3 v12, at which point ext_tables.php's addModule() call should be removed.
 */
return [
    'web_analytics' => [
        'parent' => 'web',
        'position' => [],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/web/analytics',
        'iconIdentifier' => 'module-web-analytics',
        'labels' => 'LLL:EXT:datamints_analytics/Resources/Private/Language/locallang_mod.xlf',
        'extensionName' => 'DatamintsAnalytics',
        'controllerActions' => [
            \Datamints\Analytics\Controller\AnalyticsModuleController::class => [
                'index',
            ],
        ],
    ],
];
