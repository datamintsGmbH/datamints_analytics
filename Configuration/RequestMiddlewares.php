<?php

return [
    'frontend' => [
        'datamints/analytics/tracking' => [
            'target' => \Datamints\Analytics\Middleware\TrackingMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-resolver',
            ],
            'before' => [
                'typo3/cms-frontend/tsfe',
            ],
        ],
    ],
];
