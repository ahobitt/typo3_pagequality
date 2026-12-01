<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Seo;

use Ahobitt\PageQuality\Analysis\TopicMatcher;
use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\EditTarget;

/**
 * Checks whether the main topic an editor named actually shows up where it
 * counts.
 *
 * One check with one summarising message rather than Yoast's six separate
 * assessments: "found in title and introduction, missing in the description"
 * tells an editor what to do in a single line, and keeps the report short.
 *
 * Title, headline and introduction are where a visitor - and a search engine,
 * and an answer engine quoting the page - decides what the page is about. Missing
 * in all three is a problem; missing in the description, the subheadings or the
 * address is room for improvement.
 */
final readonly class FocusTopicCheck implements CheckInterface
{
    public const TOPIC_FIELD = 'tx_uepagequality_focus_keyphrase';
    public const CORNERSTONE_FIELD = 'tx_uepagequality_cornerstone';

    /**
     * The places a visitor reads first. The topic missing from all of them
     * means the page does not say what it is about.
     */
    private const CORE_PLACES = ['title', 'headline', 'introduction'];

    /**
     * Places that live in page properties, and the fields that hold them.
     * Headline, introduction and subheadings are content elements and are
     * fixed in the page module, not here.
     */
    private const PLACE_FIELDS = [
        'title' => ['title', 'seo_title'],
        'description' => ['description'],
        'url' => ['slug'],
    ];

    public function __construct(private TopicMatcher $matcher) {}

    public function getIdentifier(): string
    {
        return 'seo.focusTopic';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $topic = $context->getPageField(self::TOPIC_FIELD);
        $target = EditTarget::pageProperties($context->getEditablePageUid(), self::TOPIC_FIELD);

        if ($topic === '') {
            // Only a key page is expected to name its topic. On an ordinary
            // page an empty field is a choice, not a defect, and reporting it on
            // every page would bury the findings that matter.
            return $context->getPageField(self::CORNERSTONE_FIELD) === '1'
                ? $this->result(Severity::Problem, 'missingOnKeyPage', [], $target)
                : $this->result(Severity::NotApplicable, 'notSet');
        }

        $found = [];
        $missing = [];

        foreach ($this->collectPlaces($context) as $place => $text) {
            if ($this->matcher->matches($topic, $text, $context->expectedLanguageTag)) {
                $found[] = $place;
            } else {
                $missing[] = $place;
            }
        }

        if ($missing === []) {
            return $this->result(Severity::Ok, 'ok', [$topic]);
        }

        // Open the topic together with the fields that lack it, so the editor
        // can fix the description without hunting for it.
        $fixTarget = EditTarget::pageProperties(
            $context->getEditablePageUid(),
            implode(',', $this->fieldsForPlaces($missing)),
        );

        if (array_intersect(self::CORE_PLACES, $found) === []) {
            return $this->result(Severity::Problem, 'missing', [$topic], $fixTarget);
        }

        return $this->result(Severity::Notice, 'partial', [$topic, 'places:' . implode(',', $missing)], $fixTarget);
    }

    /**
     * @param list<string> $places
     * @return list<string>
     */
    private function fieldsForPlaces(array $places): array
    {
        $fields = [self::TOPIC_FIELD];

        foreach ($places as $place) {
            foreach (self::PLACE_FIELDS[$place] ?? [] as $field) {
                $fields[] = $field;
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * @return array<string, string>
     */
    private function collectPlaces(AnalysisContext $context): array
    {
        $headline = '';
        $subheadings = [];

        foreach ($context->document->getHeadings() as $heading) {
            if ($heading['level'] === 1 && $headline === '') {
                $headline = $heading['text'];
            } elseif ($heading['level'] > 1) {
                $subheadings[] = $heading['text'];
            }
        }

        $path = (string)parse_url($context->url, PHP_URL_PATH);

        return [
            'title' => $context->document->getTitle(),
            'headline' => $headline,
            'introduction' => $context->document->getIntroductionText(),
            'description' => $context->document->getMetaContent('description'),
            'subheadings' => implode(' ', $subheadings),
            'url' => str_replace(['-', '_', '/'], ' ', $path),
        ];
    }

    /**
     * @param list<string> $arguments
     */
    private function result(Severity $severity, string $state, array $arguments = [], ?EditTarget $target = null): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            $target,
            weight: 3,
        );
    }
}
