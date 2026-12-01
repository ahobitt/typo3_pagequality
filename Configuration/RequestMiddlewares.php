<?php

declare(strict_types=1);

use Ahobitt\PageQuality\Middleware\PreviewMiddleware;

return [
    'frontend' => [
        /**
         * Must run after the frontend and backend user authentication, which
         * set the frontend.user aspect themselves - otherwise the group
         * simulation below could be overwritten again - and before the page is
         * resolved, because that is when visibility is evaluated.
         */
        'ahobitt/pagequality/preview' => [
            'target' => PreviewMiddleware::class,
            'after' => [
                'typo3/cms-frontend/authentication',
                'typo3/cms-frontend/backend-user-authentication',
                'typo3/cms-frontend/site',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
