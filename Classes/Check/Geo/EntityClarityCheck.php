<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Geo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * When a page is split into chunks, the opening sentence loses its context.
 * "Hier finden Sie ..." says nothing once the headline is gone, while
 * "Der Masterstudiengang Staatswissenschaften an der Universitaet Erfurt ..."
 * still identifies its subject.
 */
final readonly class EntityClarityCheck implements CheckInterface
{
    /**
     * Deictic openers that only work while the reader can still see the page.
     *
     * @var list<string>
     */
    private const DEICTIC_OPENERS = [
        'hier ',
        'hier,',
        'auf dieser seite',
        'diese seite',
        'im folgenden',
        'nachfolgend',
        'unten ',
        'dieser bereich',
        'wir bieten',
        'wir freuen',
        'herzlich willkommen',
        'willkommen ',
    ];

    public function getIdentifier(): string
    {
        return 'geo.entityClarity';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $introduction = $context->document->getIntroductionText();

        if ($introduction === '') {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $normalised = mb_strtolower($introduction);
        foreach (self::DEICTIC_OPENERS as $opener) {
            if (str_starts_with($normalised, $opener)) {
                return $this->result(Severity::Notice, 'deictic', [mb_substr($introduction, 0, 60)]);
            }
        }

        return $this->result(Severity::Ok, 'ok');
    }

    /**
     * @param list<string> $arguments
     */
    private function result(Severity $severity, string $state, array $arguments = []): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            weight: 1,
        );
    }
}
