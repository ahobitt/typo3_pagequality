<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Functional\Upgrades;

use Ahobitt\PageQuality\Upgrades\YoastMigrationWizard;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The migration is where a mistake costs real editorial work, so it is tested
 * against a real pages table rather than assumed.
 *
 * Yoast is not installed in the test instance; its two columns are added by
 * hand so the wizard finds exactly what it would find on a live system.
 */
final class YoastMigrationWizardTest extends FunctionalTestCase
{
    /**
     * EXT:seo is a hard requirement in composer.json; the testing framework
     * refuses to set up the instance without it.
     */
    protected array $coreExtensionsToLoad = ['typo3/cms-seo'];

    protected array $testExtensionsToLoad = ['ahobitt/pagequality'];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');

        // The framework may reuse the database between tests instead of
        // recreating it, so the columns are only added when missing.
        $existing = array_map(
            static fn(int|string $column): string => strtolower((string)$column),
            array_keys($connection->createSchemaManager()->listTableColumns('pages')),
        );
        if (!in_array('tx_yoastseo_focuskeyword', $existing, true)) {
            $connection->executeStatement("ALTER TABLE pages ADD COLUMN tx_yoastseo_focuskeyword varchar(255) DEFAULT '' NOT NULL");
        }
        if (!in_array('tx_yoastseo_cornerstone', $existing, true)) {
            $connection->executeStatement('ALTER TABLE pages ADD COLUMN tx_yoastseo_cornerstone smallint DEFAULT 0 NOT NULL');
        }

        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
    }

    #[Test]
    public function aMigrationIsDetectedAsNecessary(): void
    {
        self::assertTrue($this->get(YoastMigrationWizard::class)->updateNecessary());
    }

    #[Test]
    public function keyphrasesAndCornerstonesAreTakenOver(): void
    {
        $this->runWizard();

        self::assertSame('Studium in Erfurt', $this->field(1, 'tx_uepagequality_focus_keyphrase'));
        self::assertSame(1, (int)$this->field(1, 'tx_uepagequality_cornerstone'));
        self::assertSame('Lehramt studieren', $this->field(2, 'tx_uepagequality_focus_keyphrase'));
    }

    /**
     * The keyphrase is translatable: a translation keeps its own, in its own
     * language.
     */
    #[Test]
    public function translationsKeepTheirOwnKeyphrase(): void
    {
        $this->runWizard();

        self::assertSame('study teacher training', $this->field(3, 'tx_uepagequality_focus_keyphrase'));
    }

    /**
     * A shorter target column would let MySQL truncate silently in non-strict
     * mode - data loss without an error, in the one step promising none.
     */
    #[Test]
    public function aLongKeyphraseArrivesComplete(): void
    {
        $this->runWizard();

        self::assertSame(
            $this->field(7, 'tx_yoastseo_focuskeyword'),
            $this->field(7, 'tx_uepagequality_focus_keyphrase'),
        );
    }

    /**
     * The key page flag is shared across languages, so the default record
     * decides - in both directions.
     */
    #[Test]
    public function aTranslationFollowsItsDefaultRecord(): void
    {
        $this->runWizard();

        // Yoast had the flag on the English translation only: it goes.
        self::assertSame(0, (int)$this->field(3, 'tx_uepagequality_cornerstone'));
        // Yoast had the flag on the default record only: the translation gets it.
        self::assertSame(1, (int)$this->field(5, 'tx_uepagequality_cornerstone'));
    }

    #[Test]
    public function disagreeingTranslationsAreReported(): void
    {
        $output = $this->runWizard();

        self::assertStringContainsString('2 translation(s) had a different cornerstone flag', $output);
    }

    /**
     * The one property that must never break: what an editor already set here
     * wins over whatever Yoast holds.
     */
    #[Test]
    public function existingValuesAreNeverOverwritten(): void
    {
        $this->runWizard();

        self::assertSame('Eigener Wert', $this->field(4, 'tx_uepagequality_focus_keyphrase'));
        // Flagged here although Yoast had nothing: the flag is never lowered.
        self::assertSame(1, (int)$this->field(6, 'tx_uepagequality_cornerstone'));
    }

    #[Test]
    public function theYoastDataIsLeftUntouched(): void
    {
        $this->runWizard();

        self::assertSame('Yoast-Wert', $this->field(4, 'tx_yoastseo_focuskeyword'));
        self::assertSame(1, (int)$this->field(3, 'tx_yoastseo_cornerstone'));
    }

    #[Test]
    public function runningItTwiceChangesNothing(): void
    {
        $this->runWizard();

        self::assertFalse($this->get(YoastMigrationWizard::class)->updateNecessary());

        $this->runWizard();

        self::assertSame('Eigener Wert', $this->field(4, 'tx_uepagequality_focus_keyphrase'));
        self::assertSame(0, (int)$this->field(3, 'tx_uepagequality_cornerstone'));
        self::assertSame(1, (int)$this->field(5, 'tx_uepagequality_cornerstone'));
    }

    private function runWizard(): string
    {
        $output = new BufferedOutput();
        $wizard = $this->get(YoastMigrationWizard::class);
        $wizard->setOutput($output);
        $wizard->executeUpdate();

        return $output->fetch();
    }

    private function field(int $uid, string $field): mixed
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select($field)
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $uid))
            ->executeQuery()
            ->fetchOne();
    }
}
