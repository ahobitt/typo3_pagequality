<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Per backend user budget for AI requests.
 *
 * TYPO3 v14.2 ships a RateLimiterFactory and an Extbase #[RateLimit] attribute.
 * The attribute only applies to Extbase actions, which this AJAX endpoint is
 * not, and the factory limits per client IP - inside a university network that
 * would throttle a whole building. Hence the per user counter here.
 *
 * Counting happens inside single UPDATE statements rather than as a read
 * followed by a write: two parallel requests from the same user would
 * otherwise read the same value and both be admitted.
 */
final readonly class RateLimiter
{
    private const TABLE = 'tx_uepagequality_ratelimit';
    private const WINDOW_IN_SECONDS = 3600;

    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * Consumes one unit of the budget.
     *
     * @return bool True when the request is allowed to proceed
     */
    public function consume(int $backendUserId, int $limit): bool
    {
        $identifier = $this->buildIdentifier($backendUserId);
        $now = time();

        // Atomic: the condition and the increment are evaluated under the same
        // row lock, so the limit cannot be exceeded by parallel requests.
        if ($this->increment($identifier, $limit, $now) > 0) {
            return true;
        }

        try {
            $this->connectionPool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
                'pid' => 0,
                'identifier' => $identifier,
                'hits' => 1,
                'expires' => $now + self::WINDOW_IN_SECONDS,
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            // A row exists: either it has expired and the window restarts, or a
            // parallel request created it a moment ago and we take a slot from
            // it. Anything else means the budget is used up.
            return $this->restartWindow($identifier, $now) > 0
                || $this->increment($identifier, $limit, $now) > 0;
        }
    }

    public function getRemaining(int $backendUserId, int $limit): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        $hits = $queryBuilder
            ->select('hits')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'identifier',
                    $queryBuilder->createNamedParameter($this->buildIdentifier($backendUserId)),
                ),
                $queryBuilder->expr()->gt(
                    'expires',
                    $queryBuilder->createNamedParameter(time(), Connection::PARAM_INT),
                ),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($hits) ? max(0, $limit - (int)$hits) : $limit;
    }

    /**
     * Removes windows that have run out. Called from the batch command so the
     * table cannot grow without bound.
     */
    public function removeExpiredWindows(): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return (int)$queryBuilder
            ->delete(self::TABLE)
            ->where(
                $queryBuilder->expr()->lt(
                    'expires',
                    $queryBuilder->createNamedParameter(time(), Connection::PARAM_INT),
                ),
            )
            ->executeStatement();
    }

    /**
     * Writes to the database: a second call can succeed where the first did
     * not, e.g. after a parallel request created the row in between.
     *
     * @phpstan-impure
     */
    private function increment(string $identifier, int $limit, int $now): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return (int)$queryBuilder
            ->update(self::TABLE)
            ->set('hits', $queryBuilder->quoteIdentifier('hits') . ' + 1', false)
            ->where(
                $queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)),
                $queryBuilder->expr()->gt('expires', $queryBuilder->createNamedParameter($now, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('hits', $queryBuilder->createNamedParameter($limit, Connection::PARAM_INT)),
            )
            ->executeStatement();
    }

    /**
     * Writes to the database.
     *
     * @phpstan-impure
     */
    private function restartWindow(string $identifier, int $now): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return (int)$queryBuilder
            ->update(self::TABLE)
            ->set('hits', 1)
            ->set('expires', $now + self::WINDOW_IN_SECONDS)
            ->where(
                $queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)),
                $queryBuilder->expr()->lte('expires', $queryBuilder->createNamedParameter($now, Connection::PARAM_INT)),
            )
            ->executeStatement();
    }

    private function buildIdentifier(int $backendUserId): string
    {
        return 'metadesc_' . $backendUserId;
    }
}
