<?php

return [
    'frontend' => [
        'datamints/analytics/tracking' => [
            'target' => \Datamints\Analytics\Middleware\TrackingMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
