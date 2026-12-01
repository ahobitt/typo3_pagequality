<?php

declare(strict_types=1);

use Ahobitt\PageQuality\Backend\Controller\AnalysisController;
use Ahobitt\PageQuality\Backend\Controller\SuggestionController;

/**
 * Backend AJAX routes are reachable for any authenticated backend user by
 * default. Inheriting the module permission narrows that to users who may open
 * the module at all; the per page checks inside the controllers stay in place
 * as the second layer.
 */
return [
    'ue_pagequality_analyse' => [
        'path' => '/ue-pagequality/analyse',
        'methods' => ['POST'],
        'target' => AnalysisController::class . '::analyseAction',
        'inheritAccessFromModule' => 'content_pagequality',
    ],
    /**
     * The panel lives in the ordinary page module, so its endpoint must not
     * require permission for the separate quality module: an editor who may
     * edit the page would otherwise get a 403 from a button they can see.
     *
     * No module is inherited here on purpose. The controller checks backend
     * user, web mount, PAGE_SHOW and backend language access itself, which is
     * the guard that actually matters - and it avoids tying the endpoint to a
     * module identifier that core has renamed once already.
     */
    'ue_pagequality_analyse_page' => [
        'path' => '/ue-pagequality/page/analyse',
        // All three endpoints change state or cost GPU time, so none of them
        // should be reachable by simply opening a URL.
        'methods' => ['POST'],
        'target' => AnalysisController::class . '::analyseAction',
    ],
    'ue_pagequality_suggest_description' => [
        'path' => '/ue-pagequality/suggest-description',
        'methods' => ['POST'],
        'target' => SuggestionController::class . '::metaDescriptionAction',
        'inheritAccessFromModule' => 'content_pagequality',
    ],
];
