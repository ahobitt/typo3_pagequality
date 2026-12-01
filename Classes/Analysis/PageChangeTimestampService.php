<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * When was this page last changed, from an editor's point of view?
 *
 * Not simply pages.tstamp: editing a content element does not touch the page
 * record, so a report would keep claiming to be current while the page it
 * describes has moved on. The answer is the latest change across the page
 * record, its translation and its content elements.
 *
 * A hash of the rendered HTML would be more reliable still, but computing it
 * requires rendering the page - which is the work the stored report exists to
 * avoid.
 */
final readonly class PageChangeTimestampService
{
    public function __construct(private ConnectionPool $connectionPool) {}

    public function resolve(int $pageUid, int $languageId): int
    {
        return max(
            $this->latestPageTimestamp($pageUid, $languageId),
            $this->latestContentTimestamp($pageUid, $languageId),
            // Alt texts live in sys_file_reference. Changing one moves neither
            // the page nor the content element timestamp, so an accessibility
            // report would keep claiming to be current after exactly the kind
            // of edit this tool asks for.
            $this->latestFileReferenceTimestamp($pageUid),
        );
    }

    private function latestPageTimestamp(int $pageUid, int $languageId): int
    {
        $queryBuilder = $this->createQueryBuilder('pages');

        $constraints = [
            $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
        ];

        if ($languageId > 0) {
            $constraints[] = $queryBuilder->expr()->and(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            );
        }

        return $this->fetchMaximum($queryBuilder, 'pages', $queryBuilder->expr()->or(...$constraints));
    }

    private function latestContentTimestamp(int $pageUid, int $languageId): int
    {
        $queryBuilder = $this->createQueryBuilder('tt_content');

        // Language 0 is included because a translated page usually still shows
        // content elements inherited from the default language, and -1 marks
        // elements shown in every language.
        $languages = $languageId > 0 ? [-1, 0, $languageId] : [-1, 0];

        $constraint = $queryBuilder->expr()->and(
            $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
            $queryBuilder->expr()->in(
                'sys_language_uid',
                $queryBuilder->createNamedParameter($languages, Connection::PARAM_INT_ARRAY),
            ),
        );

        return $this->fetchMaximum($queryBuilder, 'tt_content', $constraint);
    }

    private function latestFileReferenceTimestamp(int $pageUid): int
    {
        $queryBuilder = $this->createQueryBuilder('sys_file_reference');

        return $this->fetchMaximum(
            $queryBuilder,
            'sys_file_reference',
            $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
        );
    }

    private function createQueryBuilder(string $table): \TYPO3\CMS\Core\Database\Query\QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        return $queryBuilder;
    }

    private function fetchMaximum(
        \TYPO3\CMS\Core\Database\Query\QueryBuilder $queryBuilder,
        string $table,
        mixed $constraint,
    ): int {
        $value = $queryBuilder
            ->selectLiteral('MAX(' . $queryBuilder->quoteIdentifier('tstamp') . ') AS latest')
            ->from($table)
            ->where($constraint)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($value) ? (int)$value : 0;
    }
}
