<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Check;

use Ahobitt\PageQuality\Check\Accessibility\HeadingHierarchyCheck;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\HtmlDocument;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class HeadingHierarchyCheckTest extends UnitTestCase
{
    #[Test]
    public function aCompleteOutlinePasses(): void
    {
        $result = (new HeadingHierarchyCheck())->run(
            $this->context('<h1>A</h1><h2>B</h2><h3>C</h3><h2>D</h2>'),
        );

        self::assertSame(Severity::Ok, $result->severity);
    }

    #[Test]
    public function aSkippedLevelIsReportedWithBothLevels(): void
    {
        $result = (new HeadingHierarchyCheck())->run(
            $this->context('<h1>A</h1><h3>C</h3>'),
        );

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame(['h1', 'h3', 'C'], $result->messageArguments);
    }

    #[Test]
    public function goingBackUpSeveralLevelsIsAllowed(): void
    {
        $result = (new HeadingHierarchyCheck())->run(
            $this->context('<h1>A</h1><h2>B</h2><h3>C</h3><h2>D</h2>'),
        );

        self::assertSame(Severity::Ok, $result->severity);
    }

    #[Test]
    public function aPageWithoutHeadingsIsAProblem(): void
    {
        $result = (new HeadingHierarchyCheck())->run($this->context('<p>Nur Text.</p>'));

        self::assertSame(Severity::Problem, $result->severity);
    }

    private function context(string $bodyMarkup): AnalysisContext
    {
        $html = '<!DOCTYPE html><html lang="de"><head><title>T</title></head><body><main>'
            . $bodyMarkup . '</main></body></html>';

        return new AnalysisContext(
            pageUid: 1,
            languageId: 0,
            pageRecord: ['uid' => 1, 'tstamp' => 0],
            document: HtmlDocument::fromHtml($html),
            url: 'https://example.org/',
        );
    }
}
