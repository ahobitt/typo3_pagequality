<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\PageAnalyzer;
use Ahobitt\PageQuality\Analysis\PageDocumentFactoryInterface;
use Ahobitt\PageQuality\Analysis\ScoreCalculator;
use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\HtmlDocument;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PageAnalyzerTest extends UnitTestCase
{
    /**
     * The error isolation must not itself break the report. An earlier version
     * produced Severity::Error and then sorted with a lookup table that had no
     * entry for it - so a single broken check emitted a warning while being
     * handled.
     */
    #[Test]
    public function aThrowingCheckYieldsACompleteReport(): void
    {
        $report = $this->createAnalyzer([
            $this->throwingCheck('seo.broken', Dimension::Seo),
            $this->passingCheck('seo.fine', Dimension::Seo),
        ])->analyseContext($this->context());

        self::assertCount(2, $report->results);
        self::assertSame(Severity::Error, $report->results[0]->severity);
        self::assertSame('check.failed', $report->results[0]->messageKey);
        self::assertSame(Severity::Ok, $report->results[1]->severity);
    }

    #[Test]
    public function failuresAreSortedAboveEverythingElse(): void
    {
        $report = $this->createAnalyzer([
            $this->passingCheck('a.ok', Dimension::Seo),
            $this->throwingCheck('a.broken', Dimension::Seo),
        ])->analyseContext($this->context());

        self::assertSame(
            [Severity::Error, Severity::Ok],
            array_map(static fn(CheckResult $r): Severity => $r->severity, $report->results),
        );
    }

    #[Test]
    public function aDimensionWithAFailedCheckIsMarkedUnreliable(): void
    {
        $report = $this->createAnalyzer([
            $this->throwingCheck('a.broken', Dimension::Accessibility),
        ])->analyseContext($this->context());

        self::assertFalse($report->isDimensionReliable(Dimension::Accessibility));
        self::assertTrue($report->isDimensionReliable(Dimension::Seo));
    }

    #[Test]
    public function everySeverityHasASortOrder(): void
    {
        $orders = array_map(static fn(Severity $s): int => $s->getSortOrder(), Severity::cases());

        self::assertSame(count(Severity::cases()), count(array_unique($orders)));
    }

    /**
     * @param list<CheckInterface> $checks
     */
    private function createAnalyzer(array $checks): PageAnalyzer
    {
        return new PageAnalyzer(
            self::createStub(PageDocumentFactoryInterface::class),
            new ScoreCalculator(),
            $checks,
        );
    }

    /**
     * @param non-empty-string $identifier
     */
    private function throwingCheck(string $identifier, Dimension $dimension): CheckInterface
    {
        return new class ($identifier, $dimension) implements CheckInterface {
            /**
             * @param non-empty-string $identifier
             */
            public function __construct(private readonly string $identifier, private readonly Dimension $dimension) {}

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getDimension(): Dimension
            {
                return $this->dimension;
            }

            public function run(AnalysisContext $context): CheckResult
            {
                throw new \RuntimeException('deliberate failure', 1758100999);
            }
        };
    }

    /**
     * @param non-empty-string $identifier
     */
    private function passingCheck(string $identifier, Dimension $dimension): CheckInterface
    {
        return new class ($identifier, $dimension) implements CheckInterface {
            /**
             * @param non-empty-string $identifier
             */
            public function __construct(private readonly string $identifier, private readonly Dimension $dimension) {}

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getDimension(): Dimension
            {
                return $this->dimension;
            }

            public function run(AnalysisContext $context): CheckResult
            {
                return CheckResult::create($this->identifier, $this->dimension, Severity::Ok, 'check.ok');
            }
        };
    }

    private function context(): AnalysisContext
    {
        return new AnalysisContext(
            pageUid: 12,
            languageId: 0,
            pageRecord: ['uid' => 12, 'tstamp' => 0],
            document: HtmlDocument::fromHtml('<html lang="de"><body><main><p>Text</p></main></body></html>'),
            url: 'https://example.org/',
        );
    }
}
