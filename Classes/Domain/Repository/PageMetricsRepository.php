<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Domain\Repository;

use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * One row per page, language and period. Older periods stay as history until
 * the retention removes them (analytics.retentionDays).
 *
 * Only the columns of the providers that took part in a run are written. A run
 * for Matomo alone must not wipe the Search Console figures stored in the same
 * row by an earlier run.
 */
final readonly class PageMetricsRepository
{
    private const TABLE = 'tx_uepagequality_metrics';

    /**
     * Provider identifier => column prefix, status column, error column, and
     * the metric keys mapped onto their columns.
     */
    private const COLUMNS = [
        'matomo' => [
            'status' => 'matomo_status',
            'error' => 'matomo_error',
            'fetchedAt' => 'matomo_fetched_at',
            'hasPrevious' => 'matomo_has_previous',
            'metrics' => [
                'pageviews' => ['matomo_pageviews', 'matomo_previous_pageviews', 'int'],
                'entries' => ['matomo_entries', 'matomo_previous_entries', 'int'],
                'avgTime' => ['matomo_avg_time', 'matomo_previous_avg_time', 'int'],
            ],
            'extra' => null,
        ],
        'search-console' => [
            'status' => 'search_console_status',
            'error' => 'search_console_error',
            'fetchedAt' => 'search_console_fetched_at',
            'hasPrevious' => 'search_has_previous',
            'metrics' => [
                'clicks' => ['search_clicks', 'search_previous_clicks', 'int'],
                'impressions' => ['search_impressions', 'search_previous_impressions', 'int'],
                'ctr' => ['search_ctr', 'search_previous_ctr', 'float'],
                'position' => ['search_position', 'search_previous_position', 'float'],
            ],
            'extra' => 'search_queries_json',
        ],
    ];

    private const ERROR_LENGTH = 500;

    public function __construct(private ConnectionPool $connectionPool) {}

    public function save(PageMetrics $metrics): void
    {
        $values = [
            'url' => mb_substr($metrics->url, 0, 2048),
            'fetched_at' => $metrics->fetchedAt,
            'canonical_elsewhere' => $metrics->canonicalPointsElsewhere ? 1 : 0,
            'tstamp' => time(),
        ];

        foreach ($metrics->providers as $identifier => $providerMetrics) {
            $values += $this->columnsFor($identifier, $providerMetrics);
        }

        $key = [
            'page_uid' => $metrics->pageUid,
            'sys_language_uid' => $metrics->languageId,
            'period_start' => $metrics->period->getStart(),
            'period_end' => $metrics->period->getEnd(),
        ];

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);

        if ($connection->update(self::TABLE, $values, $key) > 0) {
            return;
        }

        try {
            $connection->insert(self::TABLE, $values + $key + ['pid' => 0, 'crdate' => time()]);
        } catch (UniqueConstraintViolationException) {
            // A parallel run inserted the row a moment ago; update it instead.
            $connection->update(self::TABLE, $values, $key);
        }
    }

    public function findLatest(int $pageUid, int $languageId): ?PageMetrics
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        $record = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('page_uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->orderBy('period_end', 'DESC')
            ->addOrderBy('fetched_at', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $this->hydrate($record);
    }

    public function findForPeriod(int $pageUid, int $languageId, Period $period): ?PageMetrics
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        $record = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('page_uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('period_start', $queryBuilder->createNamedParameter($period->getStart())),
                $queryBuilder->expr()->eq('period_end', $queryBuilder->createNamedParameter($period->getEnd())),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $this->hydrate($record);
    }

    /**
     * Deletes periods that ended before the given day.
     *
     * The period moves on daily, so every page version gains a row per day -
     * close to two million a year on a large site. Only the latest row is
     * shown, and it already carries the comparison period, so old rows are
     * history, not working data.
     */
    public function deleteEndedBefore(string $date): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return (int)$queryBuilder
            ->delete(self::TABLE)
            ->where($queryBuilder->expr()->lt('period_end', $queryBuilder->createNamedParameter($date)))
            ->executeStatement();
    }

    /**
     * @return array<string, int|float|string>
     */
    public function columnsFor(string $identifier, ProviderMetrics $metrics): array
    {
        $map = self::COLUMNS[$identifier] ?? null;
        if ($map === null) {
            return [];
        }

        $columns = [
            $map['status'] => $metrics->status->value,
            $map['error'] => mb_substr($metrics->error, 0, self::ERROR_LENGTH),
            $map['hasPrevious'] => $metrics->hasPrevious ? 1 : 0,
            $map['fetchedAt'] => $metrics->fetchedAt,
        ];

        foreach ($map['metrics'] as $key => [$currentColumn, $previousColumn, $type]) {
            $columns[$currentColumn] = $this->cast($metrics->value($key), $type);
            $columns[$previousColumn] = $this->cast($metrics->previousValue($key), $type);
        }

        if ($map['extra'] !== null) {
            $columns[$map['extra']] = $metrics->extra === []
                ? ''
                : (string)json_encode($metrics->extra, JSON_UNESCAPED_UNICODE);
        }

        return $columns;
    }

    /**
     * @param array<string, mixed> $record
     */
    public function hydrate(array $record): PageMetrics
    {
        $providers = [];

        foreach (self::COLUMNS as $identifier => $map) {
            $status = ProviderStatus::tryFrom((string)($record[$map['status']] ?? ''));
            if ($status === null) {
                // Never fetched for this provider.
                continue;
            }

            $current = [];
            $previous = [];
            foreach ($map['metrics'] as $key => [$currentColumn, $previousColumn, $type]) {
                $current[$key] = $this->cast($record[$currentColumn] ?? 0, $type);
                $previous[$key] = $this->cast($record[$previousColumn] ?? 0, $type);
            }

            $extra = [];
            if ($map['extra'] !== null && is_string($record[$map['extra']] ?? null) && $record[$map['extra']] !== '') {
                $decoded = json_decode($record[$map['extra']], true);
                $extra = is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
            }

            $providers[$identifier] = new ProviderMetrics(
                status: $status,
                current: $status === ProviderStatus::Ok ? $current : [],
                previous: $status === ProviderStatus::Ok ? $previous : [],
                hasPrevious: (int)($record[$map['hasPrevious']] ?? 0) === 1,
                error: is_string($record[$map['error']] ?? null) ? $record[$map['error']] : '',
                extra: $extra,
                fetchedAt: (int)($record[$map['fetchedAt']] ?? 0),
            );
        }

        return new PageMetrics(
            pageUid: (int)($record['page_uid'] ?? 0),
            languageId: (int)($record['sys_language_uid'] ?? 0),
            url: is_string($record['url'] ?? null) ? $record['url'] : '',
            period: new Period(
                new \DateTimeImmutable((string)($record['period_start'] ?? 'today')),
                new \DateTimeImmutable((string)($record['period_end'] ?? 'today')),
            ),
            providers: $providers,
            fetchedAt: (int)($record['fetched_at'] ?? 0),
            canonicalPointsElsewhere: (int)($record['canonical_elsewhere'] ?? 0) === 1,
        );
    }

    private function cast(mixed $value, string $type): int|float
    {
        if (!is_numeric($value)) {
            return $type === 'float' ? 0.0 : 0;
        }

        return $type === 'float' ? (float)$value : (int)$value;
    }
}
