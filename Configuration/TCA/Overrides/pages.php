<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

$languageFile = 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang_db.xlf:';

ExtensionManagementUtility::addTCAcolumns('pages', [
    // Deliberately not an exclude field: every editor who may edit a page
    // should be able to name its topic, otherwise the field stays empty and the
    // check built on it never runs.
    'tx_uepagequality_focus_keyphrase' => [
        'label' => $languageFile . 'pages.tx_uepagequality_focus_keyphrase',
        'description' => $languageFile . 'pages.tx_uepagequality_focus_keyphrase.description',
        'config' => [
            'type' => 'input',
            'size' => 40,
            // 255, not less: the Yoast source column is a tinytext without a
            // length limit in its TCA. A shorter target would make MySQL
            // truncate silently during migration in non-strict mode.
            'max' => 255,
            'eval' => 'trim',
        ],
    ],
    // An exclude field on purpose: deciding which pages carry the site is an
    // editorial lead's call, not every author's. Shared across translations,
    // because a page is either central or it is not, whatever the language.
    'tx_uepagequality_cornerstone' => [
        'exclude' => true,
        'l10n_mode' => 'exclude',
        'label' => $languageFile . 'pages.tx_uepagequality_cornerstone',
        'description' => $languageFile . 'pages.tx_uepagequality_cornerstone.description',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'items' => [
                ['label' => ''],
            ],
        ],
    ],
]);

$GLOBALS['TCA']['pages']['palettes']['uePageQuality'] = [
    'label' => $languageFile . 'palette.uePageQuality',
    'showitem' => 'tx_uepagequality_focus_keyphrase, --linebreak--, tx_uepagequality_cornerstone',
];

// Placed next to the meta description in the SEO tab, where Yoast kept its own
// fields - editors find them where they are used to looking.
ExtensionManagementUtility::addToAllTCAtypes(
    'pages',
    '--palette--;;uePageQuality',
    '',
    'after:description',
);
