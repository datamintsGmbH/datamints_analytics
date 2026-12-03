<?php

declare(strict_types=1);

use Datamints\Analytics\Task\AggregationTask;
use Datamints\Analytics\Task\SearchConsoleSyncTask;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// TYPO3 v14: scheduler tasks are registered as native record types of
// tx_scheduler_task (registration via SC_OPTIONS is deprecated, #98453).
// Neither task has own options, so the showitem only lists the core fields.
if (isset($GLOBALS['TCA']['tx_scheduler_task'])) {
    $showItem = '
        --div--;core.form.tabs:general,
            tasktype,
            task_group,
            description,
        --div--;core.form.tabs:timing,
            --palette--;;execution,
        --div--;core.form.tabs:access,
            disable,
        --div--;core.form.tabs:extended,';

    ExtensionManagementUtility::addRecordType(
        [
            'label' => 'Analytics: Aggregation',
            'description' => 'Aggregiert rohe Analytics-Events zu Tages-Kennzahlen und bereinigt abgelaufene Rohdaten.',
            'value' => AggregationTask::class,
            'icon' => 'module-web-analytics',
            'group' => 'datamints_analytics',
        ],
        $showItem,
        [],
        '',
        'tx_scheduler_task'
    );

    ExtensionManagementUtility::addRecordType(
        [
            'label' => 'Analytics: Google Search Console Sync',
            'description' => 'Importiert taeglich die Google Search Console Daten der letzten Tage fuer alle Sites mit konfigurierter searchConsole.property.',
            'value' => SearchConsoleSyncTask::class,
            'icon' => 'module-web-analytics',
            'group' => 'datamints_analytics',
        ],
        $showItem,
        [],
        '',
        'tx_scheduler_task'
    );
}
