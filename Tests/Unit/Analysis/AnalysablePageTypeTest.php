<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\AnalysablePageType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Which page types the analysis looks at.
 *
 * The regression: after the analysis was restricted to standard pages, a
 * site's own page types - study programmes rendered exactly like standard
 * pages - were no longer analysed and got no metrics, with no way to add them.
 */
final class AnalysablePageTypeTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function settingProvider(): array
    {
        return [
            'nothing configured' => ['', [1]],
            'one custom type' => ['50', [1, 50]],
            'several, with spaces and semicolons' => ['50, 137;  138', [1, 50, 137, 138]],
            'types without content of their own stay out' => ['3,4,7,199,254,255,50', [1, 50]],
            'anything that is not a whole number is ignored' => ['abc, 50x, -5, 5.5, 50', [1, 50]],
            'duplicates count once' => ['1, 1, 50, 50', [1, 50]],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('settingProvider')]
    public function theSettingIsResolvedToPageTypes(string $setting, array $expected): void
    {
        self::assertSame($expected, AnalysablePageType::resolve($setting));
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function pageTypeProvider(): array
    {
        return [
            'standard page' => [1, true],
            'configured custom type' => [50, true],
            'custom type that is not configured' => [77, false],
            'link to external URL' => [3, false],
            'shortcut' => [4, false],
            'mount point' => [7, false],
            'spacer' => [199, false],
            'folder' => [254, false],
        ];
    }

    #[Test]
    #[DataProvider('pageTypeProvider')]
    public function theConfiguredTypesAreAnalysed(int $doktype, bool $expected): void
    {
        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn('50');

        self::assertSame($expected, (new AnalysablePageType($configuration))->isAnalysable($doktype));
    }

    /**
     * Right after an update the new setting may not exist yet; reading it
     * then throws. That must not stop the analysis of standard pages.
     */
    #[Test]
    public function withoutTheSettingStandardPagesAreStillAnalysed(): void
    {
        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willThrowException(new \RuntimeException('Path does not exist'));

        self::assertSame([1], (new AnalysablePageType($configuration))->getAnalysablePageTypes());
    }
}
