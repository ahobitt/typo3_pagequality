<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Domain\Repository;

use Ahobitt\PageQuality\Model\BrokenLink;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads the findings of EXT:linkvalidator instead of checking links again.
 *
 * Re-crawling every link from the quality module would hammer external servers
 * and duplicate a solved problem. Linkvalidator already runs as a scheduler
 * task; this only surfaces its results where editors look.
 *
 * Every access is defensive: the extension may be absent, and the table layout
 * belongs to somebody else.
 */
final class BrokenLinkRepository implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const TABLE = 'tx_linkvalidator_link';

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function isAvailable(): bool
    {
        if (!ExtensionManagementUtility::isLoaded('linkvalidator')) {
            return false;
        }

        try {
            return $this->connectionPool
                ->getConnectionForTable(self::TABLE)
                ->createSchemaManager()
                ->tablesExist([self::TABLE]);
        } catch (\Throwable $exception) {
            $this->logger?->notice('Could not inspect the linkvalidator table', ['exception' => $exception]);

            return false;
        }
    }

    /**
     * Whether linkvalidator has ever produced a finding anywhere.
     *
     * This is a weak signal and deliberately labelled as such: the table holds
     * only broken links, so it cannot say whether this particular page was
     * ever part of a run. An empty table definitely means "not checked yet";
     * a non-empty one only means the task has run at some point, which is why
     * the passing message says "no broken links reported" rather than "all
     * links are fine".
     */
    public function hasAnyEntries(): bool
    {
        try {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

            return (int)$queryBuilder
                ->count('uid')
                ->from(self::TABLE)
                ->executeQuery()
                ->fetchOne() > 0;
        } catch (\Throwable $exception) {
            $this->logger?->notice('Could not count linkvalidator entries', ['exception' => $exception]);

            return false;
        }
    }

    /**
     * @return list<BrokenLink>|null Null when the table could not be queried
     */
    public function findByPage(int $pageUid, int $languageId = 0): ?array
    {
        try {
            $pageRecordUids = [$pageUid];
            if ($languageId > 0) {
                $translationUid = $this->findTranslationUid($pageUid, $languageId);
                if ($translationUid !== null) {
                    $pageRecordUids[] = $translationUid;
                }
            }

            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

            // Linkvalidator stores the parent page in record_pid for every
            // record - for a page record that is the page above it. A link in
            // the page properties therefore has to be found by record_uid,
            // the way the core's own report does, or it would show up on the
            // parent page instead.
            $records = $queryBuilder
                ->select('*')
                ->from(self::TABLE)
                ->where(
                    $queryBuilder->expr()->or(
                        $queryBuilder->expr()->and(
                            $queryBuilder->expr()->eq('table_name', $queryBuilder->createNamedParameter('pages')),
                            $queryBuilder->expr()->in(
                                'record_uid',
                                $queryBuilder->createNamedParameter($pageRecordUids, Connection::PARAM_INT_ARRAY),
                            ),
                        ),
                        $queryBuilder->expr()->and(
                            $queryBuilder->expr()->neq('table_name', $queryBuilder->createNamedParameter('pages')),
                            $queryBuilder->expr()->eq(
                                'record_pid',
                                $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT),
                            ),
                        ),
                    ),
                )
                ->setMaxResults(100)
                ->executeQuery()
                ->fetchAllAssociative();
        } catch (\Throwable $exception) {
            $this->logger?->notice('Could not read linkvalidator findings', ['exception' => $exception]);

            return null;
        }

        $links = [];
        foreach ($records as $record) {
            // Filtered in PHP rather than in SQL: the language column belongs
            // to another extension and may not exist in every version.
            // A negative value marks a language neutral finding, which stays
            // relevant for every language.
            if (array_key_exists('language', $record) && is_numeric($record['language'])) {
                $recordLanguage = (int)$record['language'];
                if ($recordLanguage >= 0 && $recordLanguage !== $languageId) {
                    continue;
                }
            }

            $links[] = new BrokenLink(
                url: $this->asString($record, 'url'),
                linkTitle: $this->asString($record, 'link_title'),
                linkType: $this->asString($record, 'link_type'),
                tableName: $this->asString($record, 'table_name'),
                recordUid: (int)($record['record_uid'] ?? 0),
            );
        }

        return $links;
    }

    /**
     * Uid of the page record that translates the given page, if any.
     */
    private function findTranslationUid(int $pageUid, int $languageId): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $uid = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int)$uid : null;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function asString(array $record, string $field): string
    {
        $value = $record[$field] ?? '';

        return is_scalar($value) ? trim((string)$value) : '';
    }
}
