<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Model;

use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\HtmlDocument;
use Ahobitt\PageQuality\Model\PageReport;
use Ahobitt\PageQuality\Model\SearchSnippet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SearchSnippetTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function urlProvider(): array
    {
        return [
            'nested page' => ['https://www.uni-erfurt.de/studium/lehramt', 'www.uni-erfurt.de › studium › lehramt'],
            'trailing slash' => ['https://www.uni-erfurt.de/studium/', 'www.uni-erfurt.de › studium'],
            'site root' => ['https://www.uni-erfurt.de/', 'www.uni-erfurt.de'],
            'encoded segment' => ['https://www.uni-erfurt.de/studium/pr%C3%BCfung', 'www.uni-erfurt.de › studium › prüfung'],
        ];
    }

    #[Test]
    #[DataProvider('urlProvider')]
    public function theAddressIsShownAsBreadcrumb(string $url, string $expected): void
    {
        self::assertSame($expected, (new SearchSnippet('T', 'D', $url, 'S', ''))->getDisplayUrl());
    }

    /**
     * Taken from the rendered page: the template's title suffix is part of
     * what the search engine shows, so it has to be part of the preview.
     */
    #[Test]
    public function theRenderedTitleIsUsedIncludingTheSiteSuffix(): void
    {
        $snippet = SearchSnippet::fromContext($this->context(
            '<title>Lehramt studieren | Universität Erfurt</title>'
            . '<meta property="og:site_name" content="Universität Erfurt">',
        ));

        self::assertSame('Lehramt studieren | Universität Erfurt', $snippet->title);
        self::assertSame('Universität Erfurt', $snippet->siteName);
    }

    #[Test]
    public function theHostStandsInForAMissingSiteName(): void
    {
        self::assertSame('www.uni-erfurt.de', SearchSnippet::fromContext($this->context('<title>T</title>'))->siteName);
    }

    /**
     * Without a meta description the search engine picks a passage itself;
     * the introduction is the likeliest candidate.
     */
    #[Test]
    public function theIntroductionIsKeptForAMissingDescription(): void
    {
        $snippet = SearchSnippet::fromContext($this->context('<title>T</title>'));

        self::assertFalse($snippet->hasDescription());
        self::assertStringContainsString('Wer Lehramt studieren will', $snippet->fallbackDescription);
    }

    #[Test]
    public function aSnippetSurvivesStorage(): void
    {
        $original = new SearchSnippet('Titel', 'Beschreibung', 'https://example.org/a', 'Site', 'Fallback');

        self::assertEquals($original, SearchSnippet::fromArray($original->toArray()));
    }

    /**
     * Reports stored before the preview existed carry no snippet and must not
     * break - they show none until the page is analysed again.
     */
    #[Test]
    public function anOldReportWithoutSnippetIsReadable(): void
    {
        self::assertNull(PageReport::fromStoredRecord(['page_uid' => 1, 'results' => '[]'])->snippet);
    }

    private function context(string $head): AnalysisContext
    {
        $html = '<html lang="de"><head>' . $head . '</head><body><main><h1>Lehramt</h1>'
            . '<p>Wer Lehramt studieren will, findet hier alle Informationen.</p></main></body></html>';

        return new AnalysisContext(
            pageUid: 1,
            languageId: 0,
            pageRecord: ['uid' => 1, 'tstamp' => 0],
            document: HtmlDocument::fromHtml($html),
            url: 'https://www.uni-erfurt.de/studium/lehramt',
        );
    }
}
