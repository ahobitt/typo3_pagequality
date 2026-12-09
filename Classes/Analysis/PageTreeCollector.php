<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Walks the page tree for the command line jobs.
 *
 * Shared by the quality analysis and the metrics update, so both look at
 * exactly the same pages. The traversal used to live privately inside one
 * command; a second copy would sooner or later have drifted apart.
 *
 * The walk descends through every page type, but only analysable ones are
 * collected (see AnalysablePageType). An earlier version descended through
 * standard pages only, so a whole section below a shortcut ("first subpage" -
 * a common menu item), a folder or a spacer silently never got a report.
 */
final readonly class PageTreeCollector
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private AnalysablePageType $analysablePageType,
    ) {}

    /**
     * Default language uids of the analysable pages from the start page down
     * to the given depth, breadth first.
     *
     * @return list<int>
     */
    public function collect(int $startPage, int $depth): array
    {
        if ($startPage <= 0) {
            return [];
        }

        // Read once per walk rather than once per page.
        $analysable = $this->analysablePageType->getAnalysablePageTypes();

        $collected = [];
        $currentLevel = $this->findPages('uid', [$startPage]);

        for ($level = 0; $level <= $depth && $currentLevel !== []; ++$level) {
            foreach ($currentLevel as $uid => $doktype) {
                if (in_array($doktype, $analysable, true)) {
                    $collected[] = $uid;
                }
            }

            $currentLevel = $this->findPages('pid', array_keys($currentLevel));
        }

        return array_values(array_unique($collected));
    }

    /**
     * Default language pages whose uid or pid is in the given list.
     *
     * @param 'uid'|'pid' $field
     * @param list<int> $values
     * @return array<int, int> Page uid => doktype
     */
    private function findPages(string $field, array $values): array
    {
        if ($values === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $records = $queryBuilder
            ->select('uid', 'doktype')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in(
                    $field,
                    $queryBuilder->createNamedParameter($values, Connection::PARAM_INT_ARRAY),
                ),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter(0, Connection::PARAM_INT),
                ),
            )
            ->orderBy('pid')
            ->addOrderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        $pages = [];
        foreach ($records as $record) {
            $pages[(int)$record['uid']] = (int)$record['doktype'];
        }

        return $pages;
    }
}
