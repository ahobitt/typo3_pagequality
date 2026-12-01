<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Check;

use Ahobitt\PageQuality\Analysis\TopicMatcher;
use Ahobitt\PageQuality\Check\Seo\FocusTopicCheck;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\HtmlDocument;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FocusTopicCheckTest extends UnitTestCase
{
    #[Test]
    public function aTopicPresentEverywherePasses(): void
    {
        $result = $this->runCheck('Lehramt studieren', '0', 'https://example.org/lehramt-studieren', [
            'title' => 'Lehramt studieren in Erfurt',
            'description' => 'Lehramt studieren an der Universität Erfurt.',
            'h1' => 'Lehramt studieren',
            'intro' => 'Wer Lehramt studieren will, findet hier alles.',
            'h2' => 'Lehramt studieren: Bewerbung',
        ]);

        self::assertSame(Severity::Ok, $result->severity);
    }

    /**
     * One line that says what to do: the missing places are named, and
     * translated later by the presenter into the editor's backend language.
     */
    #[Test]
    public function missingPlacesAreNamed(): void
    {
        $result = $this->runCheck('Lehramt studieren', '0', 'https://example.org/infos', [
            'title' => 'Lehramt studieren in Erfurt',
            'description' => 'Alle Infos zum Studium.',
            'h1' => 'Lehramt studieren',
            'intro' => 'Wer Lehramt studieren will, findet hier alles.',
            'h2' => 'Bewerbung',
        ]);

        self::assertSame(Severity::Notice, $result->severity);
        self::assertSame(['Lehramt studieren', 'places:description,subheadings,url'], $result->messageArguments);
    }

    /**
     * "Fix this" opens the topic together with the page fields that lack it.
     * Subheadings are content elements and have no page field, so they do not
     * appear.
     */
    #[Test]
    public function theFixLinkOpensTheFieldsThatLackTheTopic(): void
    {
        $result = $this->runCheck('Lehramt studieren', '0', 'https://example.org/infos', [
            'title' => 'Lehramt studieren in Erfurt',
            'description' => 'Alle Infos zum Studium.',
            'h1' => 'Lehramt studieren',
            'intro' => 'Wer Lehramt studieren will, findet hier alles.',
            'h2' => 'Bewerbung',
        ]);

        self::assertSame('tx_uepagequality_focus_keyphrase,description,slug', $result->editTarget?->field);
    }

    #[Test]
    public function aTopicMissingFromAllCorePlacesIsAProblem(): void
    {
        $result = $this->runCheck('Lehramt studieren', '0', 'https://example.org/kontakt', [
            'title' => 'Kontakt',
            'description' => 'Kontaktdaten.',
            'h1' => 'Kontakt',
            'intro' => 'Hier erreichen Sie uns.',
            'h2' => 'Adresse',
        ]);

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame('check.seo.focusTopic.missing', $result->messageKey);
    }

    /**
     * An empty topic on an ordinary page is a choice; reporting it everywhere
     * would bury the findings that matter.
     */
    #[Test]
    public function anOrdinaryPageWithoutTopicStaysQuiet(): void
    {
        self::assertSame(Severity::NotApplicable, $this->runCheck('', '0')->severity);
    }

    #[Test]
    public function aKeyPageWithoutTopicIsAProblem(): void
    {
        $result = $this->runCheck('', '1');

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame('check.seo.focusTopic.missingOnKeyPage', $result->messageKey);
    }

    /**
     * @param array{title?: string, description?: string, h1?: string, intro?: string, h2?: string} $content
     */
    private function runCheck(string $topic, string $cornerstone, string $url = 'https://example.org/', array $content = []): CheckResult
    {
        $html = sprintf(
            '<html lang="de"><head><title>%s</title><meta name="description" content="%s"></head>'
            . '<body><main><h1>%s</h1><p>%s</p><h2>%s</h2><p>Weiterer Text.</p></main></body></html>',
            $content['title'] ?? 'T',
            $content['description'] ?? 'D',
            $content['h1'] ?? 'H',
            $content['intro'] ?? 'Ein einleitender Absatz mit genug Text.',
            $content['h2'] ?? 'S',
        );

        return (new FocusTopicCheck(new TopicMatcher()))->run(new AnalysisContext(
            pageUid: 12,
            languageId: 0,
            pageRecord: [
                'uid' => 12,
                'tstamp' => 0,
                FocusTopicCheck::TOPIC_FIELD => $topic,
                FocusTopicCheck::CORNERSTONE_FIELD => $cornerstone,
            ],
            document: HtmlDocument::fromHtml($html),
            url: $url,
            expectedLanguageTag: 'de',
        ));
    }
}
