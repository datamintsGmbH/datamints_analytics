<?php

use Datamints\Analytics\Controller\AnalyticsModuleController;

return [
    'web_analytics' => [
        'parent' => 'content',
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/web/analytics',
        'iconIdentifier' => 'module-web-analytics',
        'labels' => 'LLL:EXT:datamints_analytics/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => AnalyticsModuleController::class . '::indexAction',
            ],
        ],
    ],
];
