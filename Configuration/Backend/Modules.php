<?php

declare(strict_types=1);

use Ahobitt\PageQuality\Backend\Controller\PageQualityModuleController;

/**
 * Backend module registration.
 *
 * Note for TYPO3 v14: the top level module formerly known as "web" is now
 * "content", and "web_info" has become "content_status".
 */
return [
    'content_pagequality' => [
        'parent' => 'content',
        'position' => ['after' => 'content_status'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/content/pagequality',
        'iconIdentifier' => 'module-pagequality',
        // Without this the module gets no page tree, so no "id" ever reaches
        // the controller and every page looks like "none selected".
        'navigationComponent' => '@typo3/backend/tree/page-tree-element',
        'labels' => 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => PageQualityModuleController::class . '::handleRequest',
            ],
        ],
    ],
];
