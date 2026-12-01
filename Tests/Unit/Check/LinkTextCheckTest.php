<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Check;

use Ahobitt\PageQuality\Check\Accessibility\LinkTextCheck;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\HtmlDocument;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class LinkTextCheckTest extends UnitTestCase
{
    #[Test]
    public function aPageWithoutLinksIsNotRated(): void
    {
        $result = (new LinkTextCheck())->run($this->context('<main><p>Nur Text.</p></main>'));

        self::assertSame(Severity::NotApplicable, $result->severity);
    }

    #[Test]
    public function genericLinkTextIsReported(): void
    {
        $result = (new LinkTextCheck())->run(
            $this->context('<main><p><a href="/a">Hier</a></p></main>'),
        );

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame('check.a11y.linkText.generic', $result->messageKey);
    }

    #[Test]
    public function meaningfulLinkTextPasses(): void
    {
        $result = (new LinkTextCheck())->run(
            $this->context('<main><p><a href="/a">Modulhandbuch Staatswissenschaften</a></p></main>'),
        );

        self::assertSame(Severity::Ok, $result->severity);
    }

    #[Test]
    public function anImageLinkWithAlternativeTextPasses(): void
    {
        $result = (new LinkTextCheck())->run(
            $this->context('<main><p><a href="/a"><img src="i.png" alt="Zur Startseite"></a></p></main>'),
        );

        self::assertSame(Severity::Ok, $result->severity);
    }

    #[Test]
    public function anEmptyLinkIsAProblem(): void
    {
        $result = (new LinkTextCheck())->run(
            $this->context('<main><p><a href="/a"><img src="i.png"></a></p></main>'),
        );

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame('check.a11y.linkText.empty', $result->messageKey);
    }

    /**
     * Links outside the content area belong to the page template, not to the
     * editor, and must not show up in an editorial report.
     */
    #[Test]
    public function linksInTheNavigationAreIgnored(): void
    {
        $result = (new LinkTextCheck())->run(
            $this->context('<header><nav><a href="/">hier</a></nav></header><main><p><a href="/a">Prüfungsordnung Bachelor</a></p></main>'),
        );

        self::assertSame(Severity::Ok, $result->severity);
    }

    private function context(string $bodyMarkup): AnalysisContext
    {
        $html = '<!DOCTYPE html><html lang="de"><head><title>T</title></head><body>' . $bodyMarkup . '</body></html>';

        return new AnalysisContext(
            pageUid: 1,
            languageId: 0,
            pageRecord: ['uid' => 1, 'tstamp' => 0],
            document: HtmlDocument::fromHtml($html),
            url: 'https://example.org/',
        );
    }
}
