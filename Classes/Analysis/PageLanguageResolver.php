<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Which language versions of a page are worth analysing.
 *
 * The default language always is. Every other language only when a translation
 * record actually exists: with a fallback chain a missing translation still
 * renders, but it renders the default language again - storing that under a
 * second language id would duplicate the report and, worse, suggest the
 * translation had been checked.
 */
final readonly class PageLanguageResolver
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * @param list<int> $pageUids
     * @return array<int, list<int>> Language ids per page uid, default first
     */
    public function resolveForPages(array $pageUids): array
    {
        if ($pageUids === []) {
            return [];
        }

        $translations = $this->findTranslations($pageUids);
        $resolved = [];

        foreach ($pageUids as $pageUid) {
            $available = $this->findSiteLanguages($pageUid);
            $existing = $translations[$pageUid] ?? [];

            $resolved[$pageUid] = $this->selectLanguages($available, $existing);
        }

        return $resolved;
    }

    /**
     * Intersection of what the site offers and what the page actually has.
     *
     * Kept free of database access so the rule can be tested directly.
     *
     * @param list<int> $available
     * @param list<int> $existingTranslations
     * @return list<int>
     */
    private function selectLanguages(array $available, array $existingTranslations): array
    {
        $languages = [];

        foreach ($available as $languageId) {
            if ($languageId === 0 || in_array($languageId, $existingTranslations, true)) {
                $languages[] = $languageId;
            }
        }

        return $languages === [] ? [0] : $languages;
    }

    /**
     * Enabled languages of the site the page belongs to, default language first.
     *
     * @return list<int>
     */
    private function findSiteLanguages(int $pageUid): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            return [0];
        }

        $languageIds = [];
        foreach ($site->getLanguages() as $language) {
            $languageIds[] = $language->getLanguageId();
        }

        sort($languageIds);

        return $languageIds === [] ? [0] : array_values(array_unique($languageIds));
    }

    /**
     * @param list<int> $pageUids
     * @return array<int, list<int>>
     */
    private function findTranslations(array $pageUids): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $records = $queryBuilder
            ->select('l10n_parent', 'sys_language_uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in(
                    'l10n_parent',
                    $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY),
                ),
                $queryBuilder->expr()->gt(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter(0, Connection::PARAM_INT),
                ),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $translations = [];
        foreach ($records as $record) {
            $translations[(int)$record['l10n_parent']][] = (int)$record['sys_language_uid'];
        }

        return $translations;
    }

    /**
     * Page and language pairs to process, for "--language=all" or one id.
     *
     * Shared by the quality analysis and the metrics update, so both cover
     * exactly the same page versions.
     *
     * @param list<int> $pageUids
     * @return list<array{0: int, 1: int}>
     */
    public function targetsFor(array $pageUids, string $language): array
    {
        if ($language !== 'all') {
            $languageId = (int)$language;

            return array_map(static fn(int $pageUid): array => [$pageUid, $languageId], $pageUids);
        }

        $targets = [];
        foreach ($this->resolveForPages($pageUids) as $pageUid => $languageIds) {
            foreach ($languageIds as $languageId) {
                $targets[] = [$pageUid, $languageId];
            }
        }

        return $targets;
    }
}
