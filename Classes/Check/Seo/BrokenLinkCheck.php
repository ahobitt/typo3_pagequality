<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Seo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Domain\Repository\BrokenLinkRepository;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\BrokenLink;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\EditTarget;

/**
 * Surfaces the findings of EXT:linkvalidator in the quality report.
 *
 * A study regulation linking into the void is the worst thing a university page
 * can do, and it is the finding editors act on fastest.
 */
final readonly class BrokenLinkCheck implements CheckInterface
{
    public function __construct(private BrokenLinkRepository $repository) {}

    public function getIdentifier(): string
    {
        return 'seo.brokenLinks';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        if (!$this->repository->isAvailable()) {
            return $this->result(Severity::NotApplicable, 'notInstalled');
        }

        $brokenLinks = $this->repository->findByPage($context->pageUid, $context->languageId);

        if ($brokenLinks === null) {
            return $this->result(Severity::NotApplicable, 'notInstalled');
        }

        if ($brokenLinks === []) {
            // An empty table means linkvalidator has not run, not that
            // everything is fine. Claiming a pass here would be a lie.
            return $this->repository->hasAnyEntries()
                ? $this->result(Severity::Ok, 'ok')
                : $this->result(Severity::NotApplicable, 'notChecked');
        }

        $first = $brokenLinks[0];

        return $this->result(
            Severity::Problem,
            'broken',
            [
                (string)count($brokenLinks),
                implode(', ', array_map(
                    static fn(BrokenLink $link): string => $link->format(),
                    array_slice($brokenLinks, 0, 3),
                )),
            ],
            $first->tableName !== '' && $first->recordUid > 0
                ? EditTarget::record($first->tableName, $first->recordUid)
                : null,
        );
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
