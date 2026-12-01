<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Guards every entry point that takes a page uid from the outside.
 *
 * Three conditions are checked: the backend language, the page permission bits
 * and the web mount.
 *
 * The latter two are both needed: the page permission bits decide what a user may
 * read, the web mount decides what is part of their world at all. Checking only
 * the former would let a chair account pull reports - and, through the AI
 * endpoint, page content - from other faculties.
 */
final readonly class PageAccessService
{
    public function __construct(private ConnectionPool $connectionPool) {}

    public function isAccessible(
        BackendUserAuthentication $backendUser,
        int $pageUid,
        ?int $languageId = null,
    ): bool {
        if ($pageUid <= 0) {
            return false;
        }

        if ($backendUser->isAdmin()) {
            return true;
        }

        // The language arrives from the request, so a user restricted to one
        // backend language could otherwise ask for a translation they may not
        // see - which matters most for a hidden translation that the preview
        // mechanism would happily render.
        if ($languageId !== null && !$backendUser->checkLanguageAccess($languageId)) {
            return false;
        }

        if ($backendUser->isInWebMount($pageUid) === null) {
            return false;
        }

        $pageRecord = $this->fetchPage($pageUid);

        return $pageRecord !== null
            && $backendUser->doesUserHaveAccess($pageRecord, Permission::PAGE_SHOW);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchPage(int $pageUid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $record = $queryBuilder
            ->select('*')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $record;
    }
}
