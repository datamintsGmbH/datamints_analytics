<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Cookieless Request Analytics',
    'description' => 'Cookielose Erfassung und Auswertung von Frontend-Seitenaufrufen inkl. RouteEnhancer-Interpretation, Backend-Modul und Dashboard-Widgets.',
    'category' => 'misc',
    'author' => 'Klaus Seher',
    'author_email' => 'k.seher@datamints.com',
    'state' => 'stable',
    'clearCacheOnLoad' => true,
    'version' => '1.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '11.5.0-11.5.99',
            'dashboard' => '11.5.0-11.5.99',
            'scheduler' => '11.5.0-11.5.99',
        ],
    ],
];
