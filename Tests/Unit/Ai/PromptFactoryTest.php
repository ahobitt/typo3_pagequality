<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Ai;

use Ahobitt\PageQuality\Ai\PromptFactory;
use Ahobitt\PageQuality\Model\SuggestionRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PromptFactoryTest extends UnitTestCase
{
    private PromptFactory $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new PromptFactory();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function languageProvider(): array
    {
        return [
            'german page' => ['de-DE', 'auf Deutsch'],
            'english page' => ['en-GB', 'in English'],
            'french page' => ['fr', 'in français'],
            'unknown tag falls back to the tag itself' => ['sv', 'in sv'],
            'missing tag defaults to German' => ['', 'auf Deutsch'],
        ];
    }

    #[Test]
    #[DataProvider('languageProvider')]
    public function thePromptAsksForTheLanguageOfThePage(string $languageTag, string $expected): void
    {
        self::assertStringContainsString(
            $expected,
            $this->subject->getMetaDescriptionSystemPrompt($this->request($languageTag)),
        );
    }

    /**
     * The regression: a hard coded prompt asked for a German description on an
     * English page, producing a suggestion no editor could use.
     */
    #[Test]
    public function anEnglishPageIsNotAskedForGerman(): void
    {
        self::assertStringNotContainsString(
            'auf Deutsch',
            $this->subject->getMetaDescriptionSystemPrompt($this->request('en-GB')),
        );
    }

    /**
     * The extension is used beyond the site it was written for. A prompt that
     * insists on "a German university" gives every other site suggestions in
     * the wrong voice.
     */
    #[Test]
    public function withoutASiteDescriptionThePromptStaysNeutral(): void
    {
        foreach (['de', 'en'] as $languageTag) {
            $prompt = $this->subject->getMetaDescriptionSystemPrompt($this->request($languageTag));

            self::assertStringNotContainsString('niversit', $prompt);
            self::assertStringNotContainsString('Zur Website:', $prompt);
            self::assertStringNotContainsString('About the website:', $prompt);
        }
    }

    #[Test]
    public function theSiteDescriptionIsPassedOnInEveryLanguage(): void
    {
        $description = 'Universität Erfurt, eine staatliche Universität in Thüringen.';

        self::assertStringContainsString(
            'Zur Website: Universität Erfurt, eine staatliche Universität in Thüringen.',
            $this->subject->getMetaDescriptionSystemPrompt($this->request('de'), $description),
        );
        self::assertStringContainsString(
            'About the website: Universität Erfurt, eine staatliche Universität in Thüringen.',
            $this->subject->getMetaDescriptionSystemPrompt($this->request('en'), $description),
        );
    }

    #[Test]
    public function theUserPromptFollowsTheSameLanguage(): void
    {
        self::assertStringContainsString('Seitentitel:', $this->subject->getMetaDescriptionUserPrompt($this->request('de')));
        self::assertStringContainsString('Page title:', $this->subject->getMetaDescriptionUserPrompt($this->request('en')));
    }

    #[Test]
    public function theLanguageIsPartOfTheCacheFingerprint(): void
    {
        self::assertNotSame(
            $this->request('de')->getContentFingerprint(),
            $this->request('en')->getContentFingerprint(),
        );
    }

    private function request(string $languageTag): SuggestionRequest
    {
        return new SuggestionRequest(1, 0, 'Title', 'Headline', ['A'], 'Body', '', $languageTag);
    }
}
