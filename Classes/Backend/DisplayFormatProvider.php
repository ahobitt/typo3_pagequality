<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use Ahobitt\PageQuality\Analytics\Model\DisplayFormat;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * The number and date format of the logged-in editor.
 *
 * Separators come from the translation files, so they follow the backend
 * language exactly like every label does - 12.430 in German, 12,430 in
 * English - without guessing a locale. The date format is TYPO3's own.
 */
final readonly class DisplayFormatProvider
{
    private const LANGUAGE_FILE = 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private BackendUserProvider $backendUserProvider,
    ) {}

    public function get(): DisplayFormat
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($this->backendUserProvider->resolve());

        $decimal = $languageService->sL(self::LANGUAGE_FILE . 'format.decimalSeparator');
        $thousands = $languageService->sL(self::LANGUAGE_FILE . 'format.thousandsSeparator');
        $date = $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] ?? 'd.m.Y';

        return new DisplayFormat(
            decimalSeparator: $decimal !== '' ? $decimal : '.',
            thousandsSeparator: $thousands !== '' ? $thousands : ',',
            dateFormat: is_string($date) && $date !== '' ? $date : 'd.m.Y',
        );
    }
}
