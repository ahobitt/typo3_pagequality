<?php

declare(strict_types=1);

defined('TYPO3') or die();

// The preview parameter is internal and must not take part in cache hash
// validation. The middleware strips it as well; this is the belt to that
// braces, for the case where the middleware runs later than intended.
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][]
    = \Ahobitt\PageQuality\Analysis\PreviewTokenService::QUERY_PARAMETER;

// Cache used for rate limiting AI requests and for memoising rendered page documents.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['ue_pagequality'] ??= [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend::class,
    'options' => [
        'defaultLifetime' => 3600,
    ],
    'groups' => ['system'],
];
