<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Domain\Repository;

use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\PageReport;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Persists one report per page and language.
 *
 * Reports are not invalidated when a page changes. Instead the stored page
 * timestamp is compared with the current one, which makes a stale report
 * visible as stale instead of silently disappearing.
 */
final readonly class AnalysisResultRepository
{
    private const TABLE = 'tx_uepagequality_result';

    public function __construct(private ConnectionPool $connectionPool) {}

    public function save(PageReport $report): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $now = time();

        $values = [
            'page_uid' => $report->pageUid,
            'sys_language_uid' => $report->languageId,
            'page_tstamp' => $report->pageTimestamp,
            'score_seo' => $report->scores['seo'] ?? 0,
            'score_geo' => $report->scores['geo'] ?? 0,
            'score_accessibility' => $report->scores['accessibility'] ?? 0,
            'problem_count' => $report->countBySeverity(Severity::Problem),
            'notice_count' => $report->countBySeverity(Severity::Notice),
            'error_count' => $report->countBySeverity(Severity::Error),
            'rendered_from_preview' => $report->renderedFromPreview ? 1 : 0,
            'resolved_url' => $report->resolvedUrl,
            'canonical_url' => $report->canonicalUrl,
            'timings' => $report->timings === [] ? '' : (string)json_encode($report->timings),
            'results' => json_encode($report->toArray(), JSON_UNESCAPED_UNICODE),
            'snippet' => $report->snippet === null
                ? ''
                : (string)json_encode($report->snippet->toArray(), JSON_UNESCAPED_UNICODE),
            'tstamp' => $now,
        ];

        $existingUid = $this->findUid($report->pageUid, $report->languageId);

        if ($existingUid !== null) {
            $connection->update(self::TABLE, $values, ['uid' => $existingUid]);

            return;
        }

        try {
            $connection->insert(self::TABLE, $values + ['pid' => 0, 'crdate' => $now]);
        } catch (UniqueConstraintViolationException) {
            // The scheduler and a manual run can analyse the same page for the
            // first time at the same moment: both see no row, both insert, one
            // loses against the unique key. Writing its result is the right
            // outcome, not an error.
            $connection->update(self::TABLE, $values, [
                'page_uid' => $report->pageUid,
                'sys_language_uid' => $report->languageId,
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPage(int $pageUid, int $languageId): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        $record = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('page_uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $record;
    }

    /**
     * Pages with the most findings first - the work list for the central web team.
     *
     * @param list<int> $pageUids
     * @return list<array<string, mixed>>
     */
    public function findWorstPages(array $pageUids, int $limit = 50): array
    {
        if ($pageUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        /** @var list<array<string, mixed>> $records */
        $records = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->in(
                    'page_uid',
                    $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY),
                ),
            )
            ->orderBy('problem_count', 'DESC')
            ->addOrderBy('notice_count', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return $records;
    }

    private function findUid(int $pageUid, int $languageId): ?int
    {
        $record = $this->findByPage($pageUid, $languageId);
        $uid = $record['uid'] ?? null;

        return is_numeric($uid) ? (int)$uid : null;
    }
}
