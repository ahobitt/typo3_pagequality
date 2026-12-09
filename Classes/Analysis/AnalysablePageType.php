<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Which page types the analysis looks at.
 *
 * Standard pages always. Custom page types that render like a standard page -
 * a study programme, a blog post - are added in the extension configuration
 * (analysis.additionalPageTypes), because only the site knows which of its
 * own types carry content.
 *
 * The core types without content of their own are never analysed, whatever
 * the configuration says: shortcuts, mount points and links to external URLs
 * answer with a redirect, folders and spacers render nothing. Analysing a
 * redirecting page would report on its target under the wrong page - and for
 * a link to an external URL that target can be any address, including one
 * inside the server's own network.
 *
 * One place for the rule, shared by the page tree walk, the fetch and the page
 * module panel, so the three cannot drift apart.
 */
final readonly class AnalysablePageType
{
    public const STANDARD = 1;

    /**
     * Link to external URL, shortcut, mount point, spacer, folder, recycler.
     *
     * @var list<int>
     */
    public const NEVER_ANALYSED = [3, 4, 7, 199, 254, 255];

    public function __construct(private ExtensionConfiguration $extensionConfiguration) {}

    public function isAnalysable(int $doktype): bool
    {
        return in_array($doktype, $this->getAnalysablePageTypes(), true);
    }

    /**
     * @return list<int>
     */
    public function getAnalysablePageTypes(): array
    {
        return self::resolve($this->readAdditionalPageTypes());
    }

    /**
     * Standard pages plus the configured page types, minus the ones that are
     * never analysed. Anything that is not a whole number is ignored, so a
     * typo cannot switch the analysis off.
     *
     * @return list<int>
     */
    public static function resolve(string $additionalPageTypes): array
    {
        $pageTypes = [self::STANDARD];

        foreach (preg_split('/[\s,;]+/', $additionalPageTypes, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $value) {
            if (ctype_digit($value)) {
                $pageTypes[] = (int)$value;
            }
        }

        return array_values(array_unique(array_diff($pageTypes, self::NEVER_ANALYSED)));
    }

    private function readAdditionalPageTypes(): string
    {
        try {
            $value = $this->extensionConfiguration->get('ue_pagequality', 'analysis/additionalPageTypes');
        } catch (\Throwable) {
            // Not configured yet, e.g. right after an update: standard pages only.
            return '';
        }

        return is_scalar($value) ? (string)$value : '';
    }
}
