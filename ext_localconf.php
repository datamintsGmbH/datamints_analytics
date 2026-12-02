<?php

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][\Datamints\Analytics\Task\AggregationTask::class] = [
    'extension' => 'datamints_analytics',
    'title' => 'Analytics: Aggregation',
    'description' => 'Aggregiert rohe Analytics-Events zu Tages-Kennzahlen und bereinigt abgelaufene Rohdaten.',
];

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][\Datamints\Analytics\Task\SearchConsoleSyncTask::class] = [
    'extension' => 'datamints_analytics',
    'title' => 'Analytics: Google Search Console Sync',
    'description' => 'Importiert taeglich die Google Search Console Daten der letzten Tage fuer alle Sites mit konfigurierter searchConsole.property.',
];

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['cms/layout/db_layout.php']['drawHeaderHook'][\Datamints\Analytics\Hook\PageModuleAnalyticsHeaderHook::class]
    = \Datamints\Analytics\Hook\PageModuleAnalyticsHeaderHook::class . '->render';
