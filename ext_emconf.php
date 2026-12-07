<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Cookieless Request Analytics',
    'description' => 'Cookielose Erfassung und Auswertung von Frontend-Seitenaufrufen inkl. RouteEnhancer-Interpretation, Backend-Modul und Dashboard-Widgets. Optional: Verweildauer, Scrolltiefe und eigene Events per Script nach Consent.',
    'category' => 'misc',
    'author' => 'Klaus-Peter Seher',
    'author_email' => 'k.seher@datamints.com',
    'state' => 'stable',
    'version' => '2.2.0',
    'constraints' => [
        'depends' => [
            'typo3' => '14.1.0-14.99.99',
            'backend' => '14.1.0-14.99.99',
            'dashboard' => '14.1.0-14.99.99',
            'scheduler' => '14.1.0-14.99.99',
        ],
        'suggests' => [
            'news' => '',
        ],
    ],
];
