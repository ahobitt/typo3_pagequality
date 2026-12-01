<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Upgrades;

use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Upgrades\ChattyInterface;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\RepeatableInterface;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * Takes over focus keyphrase and cornerstone flag from EXT:yoast_seo.
 *
 * The two fields follow different translation rules, and the wizard honours
 * that rather than copying both row by row:
 *
 * - The keyphrase is translatable. Every row keeps its own value; an English
 *   page keeps its English keyphrase.
 * - The key page flag is shared across languages (l10n_mode = exclude): a page
 *   carries the site or it does not. The default language decides. Yoast kept
 *   the flag per row, so a translation may disagree with its default record -
 *   those cases are counted and reported, and the translation follows the
 *   default. Writing through SQL bypasses the DataHandler, which would
 *   otherwise do that synchronisation, so the wizard does it explicitly.
 *
 * Beyond that, three promises:
 *
 * - Nothing set here is overwritten. The keyphrase is only filled where empty;
 *   the flag is only raised on default records, never lowered.
 * - Nothing is deleted. The Yoast columns stay untouched, so the result can be
 *   compared side by side and rolled back by simply keeping Yoast.
 * - It is repeatable. A later run picks up keyphrases for pages whose field
 *   here is still empty - pages created meanwhile, or given a Yoast keyphrase
 *   only now. A keyphrase changed in Yoast after it was taken over is not
 *   carried across: once set, the value here wins. That follows from the
 *   first promise, and is why Yoast should be switched off soon after.
 */
#[UpgradeWizard('uePageQuality_yoastMigration')]
final class YoastMigrationWizard implements UpgradeWizardInterface, RepeatableInterface, ChattyInterface
{
    private const TABLE = 'pages';

    private const KEYPHRASE_SOURCE = 'tx_yoastseo_focuskeyword';
    private const KEYPHRASE_TARGET = 'tx_uepagequality_focus_keyphrase';
    private const CORNERSTONE_SOURCE = 'tx_yoastseo_cornerstone';
    private const CORNERSTONE_TARGET = 'tx_uepagequality_cornerstone';

    private const CHUNK_SIZE = 1000;

    private ?OutputInterface $output = null;

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function setOutput(OutputInterface $output): void
    {
        $this->output = $output;
    }

    public function getTitle(): string
    {
        return 'Page Quality: take over focus keyphrase and cornerstone from Yoast SEO';
    }

    public function getDescription(): string
    {
        return 'Copies the Yoast focus keyphrase into "Main topic" and the cornerstone flag into "Key page". '
            . 'Values already set in Page Quality are never overwritten, and the Yoast data is left untouched. '
            . 'The key page flag is taken from the default language and applied to all translations.';
    }

    /**
     * @return list<class-string>
     */
    public function getPrerequisites(): array
    {
        // The target columns have to exist before anything can be copied into them.
        return [DatabaseUpdatedPrerequisite::class];
    }

    public function updateNecessary(): bool
    {
        $columns = $this->getExistingColumns();

        if ($this->hasColumns($columns, self::KEYPHRASE_SOURCE, self::KEYPHRASE_TARGET)
            && $this->countPendingKeyphrases() > 0
        ) {
            return true;
        }

        if ($this->hasColumns($columns, self::CORNERSTONE_SOURCE, self::CORNERSTONE_TARGET)
            && ($this->countPendingCornerstones() > 0 || $this->countUnsynchronisedTranslations() > 0)
        ) {
            return true;
        }

        return false;
    }

    public function executeUpdate(): bool
    {
        $columns = $this->getExistingColumns();
        $didSomething = false;

        if ($this->hasColumns($columns, self::KEYPHRASE_SOURCE, self::KEYPHRASE_TARGET)) {
            $this->output?->writeln(sprintf('Main topic: %d row(s) taken over.', $this->migrateKeyphrases()));
            $didSomething = true;
        }

        if ($this->hasColumns($columns, self::CORNERSTONE_SOURCE, self::CORNERSTONE_TARGET)) {
            // Counted before synchronising, so the report describes what Yoast
            // actually held rather than the corrected state.
            $conflicts = $this->countConflictingYoastTranslations();

            $this->output?->writeln(sprintf('Key page: %d page(s) taken over.', $this->migrateCornerstones()));
            $this->output?->writeln(sprintf(
                'Key page: %d translation(s) aligned with their default language.',
                $this->synchroniseTranslations(),
            ));

            if ($conflicts > 0) {
                $this->output?->writeln(sprintf(
                    '<comment>Note: %d translation(s) had a different cornerstone flag in Yoast than their default '
                    . 'language. The default language value was applied, because a key page is one page in every '
                    . 'language.</comment>',
                    $conflicts,
                ));
            }

            $didSomething = true;
        }

        if (!$didSomething) {
            $this->output?->writeln('No Yoast SEO columns found, nothing to migrate.');
        }

        return true;
    }

    /**
     * Every row, translations included; only empty targets are filled.
     */
    private function migrateKeyphrases(): int
    {
        $queryBuilder = $this->createQueryBuilder();

        return (int)$queryBuilder
            ->update(self::TABLE)
            ->set(self::KEYPHRASE_TARGET, $queryBuilder->quoteIdentifier(self::KEYPHRASE_SOURCE), false)
            ->where(...$this->pendingKeyphraseConstraints($queryBuilder))
            ->executeStatement();
    }

    private function countPendingKeyphrases(): int
    {
        $queryBuilder = $this->createQueryBuilder();

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(...$this->pendingKeyphraseConstraints($queryBuilder))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @return list<string>
     */
    private function pendingKeyphraseConstraints(QueryBuilder $queryBuilder): array
    {
        return [
            (string)$queryBuilder->expr()->neq(self::KEYPHRASE_SOURCE, $queryBuilder->createNamedParameter('')),
            (string)$queryBuilder->expr()->eq(self::KEYPHRASE_TARGET, $queryBuilder->createNamedParameter('')),
        ];
    }

    /**
     * Default language records only; the flag is raised, never lowered.
     */
    private function migrateCornerstones(): int
    {
        $queryBuilder = $this->createQueryBuilder();

        return (int)$queryBuilder
            ->update(self::TABLE)
            ->set(self::CORNERSTONE_TARGET, 1)
            ->where(...$this->pendingCornerstoneConstraints($queryBuilder))
            ->executeStatement();
    }

    private function countPendingCornerstones(): int
    {
        $queryBuilder = $this->createQueryBuilder();

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(...$this->pendingCornerstoneConstraints($queryBuilder))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @return list<string>
     */
    private function pendingCornerstoneConstraints(QueryBuilder $queryBuilder): array
    {
        return [
            (string)$queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            (string)$queryBuilder->expr()->eq(self::CORNERSTONE_SOURCE, $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
            (string)$queryBuilder->expr()->eq(self::CORNERSTONE_TARGET, $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
        ];
    }

    /**
     * Makes every translation carry the flag of its default record.
     *
     * Two steps because MySQL refuses an UPDATE on pages that reads from pages
     * in a subquery. Clearing all translations first and raising those below a
     * key page second is safe here: a shared field has no translation-specific
     * value an editor could have set, so there is nothing to preserve.
     */
    private function synchroniseTranslations(): int
    {
        $changed = 0;

        $queryBuilder = $this->createQueryBuilder();
        $changed += (int)$queryBuilder
            ->update(self::TABLE)
            ->set(self::CORNERSTONE_TARGET, 0)
            ->where(
                $queryBuilder->expr()->gt('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->neq(self::CORNERSTONE_TARGET, $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->executeStatement();

        foreach (array_chunk($this->findKeyPageUids(), self::CHUNK_SIZE) as $chunk) {
            $queryBuilder = $this->createQueryBuilder();
            $changed += (int)$queryBuilder
                ->update(self::TABLE)
                ->set(self::CORNERSTONE_TARGET, 1)
                ->where(
                    $queryBuilder->expr()->gt('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                    $queryBuilder->expr()->in(
                        'l10n_parent',
                        $queryBuilder->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY),
                    ),
                )
                ->executeStatement();
        }

        return $changed;
    }

    /**
     * @return list<int>
     */
    private function findKeyPageUids(): array
    {
        $queryBuilder = $this->createQueryBuilder();

        $uids = $queryBuilder
            ->select('uid')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(self::CORNERSTONE_TARGET, $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_map('intval', $uids));
    }

    /**
     * Translations whose flag here differs from their default record.
     */
    private function countUnsynchronisedTranslations(): int
    {
        return $this->countTranslationsDifferingIn(self::CORNERSTONE_TARGET);
    }

    /**
     * Translations whose Yoast flag differed from their default record - the
     * cases where applying the default changes what Yoast showed.
     */
    private function countConflictingYoastTranslations(): int
    {
        return $this->countTranslationsDifferingIn(self::CORNERSTONE_SOURCE);
    }

    private function countTranslationsDifferingIn(string $column): int
    {
        $queryBuilder = $this->createQueryBuilder();

        return (int)$queryBuilder
            ->count('translation.uid')
            ->from(self::TABLE, 'translation')
            ->join(
                'translation',
                self::TABLE,
                'original',
                (string)$queryBuilder->expr()->eq('translation.l10n_parent', $queryBuilder->quoteIdentifier('original.uid')),
            )
            ->where(
                $queryBuilder->expr()->gt('translation.sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->neq('translation.' . $column, $queryBuilder->quoteIdentifier('original.' . $column)),
            )
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @return list<string>
     */
    private function getExistingColumns(): array
    {
        return array_map(
            'strtolower',
            array_keys(
                $this->connectionPool
                    ->getConnectionForTable(self::TABLE)
                    ->createSchemaManager()
                    ->listTableColumns(self::TABLE),
            ),
        );
    }

    /**
     * Yoast may already be uninstalled, or an older version may lack a column.
     *
     * @param list<string> $existing
     */
    private function hasColumns(array $existing, string $source, string $target): bool
    {
        return in_array($source, $existing, true) && in_array($target, $existing, true);
    }

    private function createQueryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        // Deleted and hidden pages included: a page restored from the recycler
        // should come back with its topic.
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }
}
