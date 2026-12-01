<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\PageLanguageResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PageLanguageResolverTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: list<int>, 1: list<int>, 2: list<int>}>
     */
    public static function languageProvider(): array
    {
        return [
            'a monolingual site checks the default language' => [[0], [], [0]],
            // A translation that exists gets its own report - this is the case
            // that was missing: a bilingual site whose second language was
            // never analysed at all.
            'a translated page is checked in both languages' => [[0, 1], [1], [0, 1]],
            // Without a translation the page renders the default language
            // again. Storing that under a second language id would duplicate
            // the report and suggest the translation had been checked.
            'an untranslated page is checked once' => [[0, 1], [], [0]],
            'only existing translations are taken' => [[0, 1, 2], [2], [0, 2]],
            'a language the site does not offer is ignored' => [[0, 1], [1, 5], [0, 1]],
            'without any site language the default is assumed' => [[], [], [0]],
        ];
    }

    /**
     * @param list<int> $available
     * @param list<int> $existingTranslations
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('languageProvider')]
    public function onlyLanguagesThatExistAreAnalysed(array $available, array $existingTranslations, array $expected): void
    {
        $subject = (new \ReflectionClass(PageLanguageResolver::class))->newInstanceWithoutConstructor();
        $select = new \ReflectionMethod($subject, 'selectLanguages');

        self::assertSame($expected, $select->invoke($subject, $available, $existingTranslations));
    }
}
