<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Middleware;

use Ahobitt\PageQuality\Middleware\PreviewMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The two rules the preview rests on, isolated from database and frontend.
 *
 * The middleware is instantiated without its constructor: neither method under
 * test touches a collaborator.
 */
final class PreviewSimulationTest extends UnitTestCase
{
    private const ANY_LOGIN = -2;

    /**
     * @return array<string, array{0: list<int>, 1: int|null}>
     */
    public static function constraintProvider(): array
    {
        return [
            'no restriction needs no session' => [[], null],
            'a concrete group is simulated' => [[5], 5],
            'any-login is recognised as such' => [[-2], self::ANY_LOGIN],
            // A visitor belongs to one of the groups, never to both, so
            // rendering the union would show content nobody actually sees.
            'only the first of several groups is simulated' => [[5, 7], 5],
            'hide-at-login triggers no simulation' => [[-1], null],
            'hide-at-login next to a real group is ignored' => [[-1, 5], 5],
            'a real group wins over any-login' => [[-2, 5], 5],
        ];
    }

    /**
     * @param list<int> $constraints
     */
    #[Test]
    #[DataProvider('constraintProvider')]
    public function theRightAccessConstraintIsPicked(array $constraints, ?int $expected): void
    {
        $pick = new \ReflectionMethod($this->subject(), 'pickConstraint');

        self::assertSame($expected, $pick->invoke($this->subject(), $constraints));
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: int}>
     */
    public static function previewTimeProvider(): array
    {
        return [
            'no time restriction previews now' => [0, 0, 1_000_000],
            'a future page is previewed at its start' => [1_000_500, 0, 1_000_500],
            // SIM_ACCESS_TIME only has minute resolution, so a start time with
            // seconds has to round up - rounding down would place the preview
            // before the page's own start.
            'a start time with seconds rounds up to the next minute' => [1_000_501, 0, 1_000_560],
            'one second before a full minute still rounds up' => [1_000_559, 0, 1_000_560],
            'an expired page is previewed in its last moment' => [0, 999_500, 999_499],
            'a running page previews now' => [999_000, 1_000_500, 1_000_000],
            'a future start wins over an end time' => [1_000_500, 1_000_900, 1_000_500],
        ];
    }

    #[Test]
    #[DataProvider('previewTimeProvider')]
    public function thePreviewMomentFollowsThePublicationWindow(int $startTime, int $endTime, int $expected): void
    {
        $resolve = new \ReflectionMethod($this->subject(), 'resolvePreviewTime');

        self::assertSame($expected, $resolve->invoke($this->subject(), $startTime, $endTime, 1_000_000));
    }

    /**
     * @return array<string, array{0: list<array{fe_group: string, starttime: int, endtime: int}>, 1: array<string, mixed>}>
     */
    public static function accessLevelProvider(): array
    {
        $level = static fn(string $group = '', int $start = 0, int $end = 0): array
            => ['fe_group' => $group, 'starttime' => $start, 'endtime' => $end];

        return [
            // A section starting tomorrow keeps its subpages unreachable today,
            // so the preview moment has to come from the parent.
            'a start time is inherited from the section above' => [
                [$level(), $level('', 2_000)],
                ['groupConstraints' => [], 'starttime' => 2_000, 'endtime' => 0],
            ],
            // TYPO3 blocks a page if any rootline page with extendToSubpages
            // denies access, so the effective window is the intersection of all
            // of them - not the one of the closest ancestor.
            'the latest start of all applicable levels wins' => [
                [$level('', 2_000), $level('', 5_000)],
                ['groupConstraints' => [], 'starttime' => 5_000, 'endtime' => 0],
            ],
            'the earliest end of all applicable levels wins' => [
                [$level('', 0, 9_000), $level('', 0, 4_000)],
                ['groupConstraints' => [], 'starttime' => 0, 'endtime' => 4_000],
            ],
            // Alternatives within a level, requirements across levels: a
            // visitor who reaches a page below two differently restricted
            // sections is a member of one group from each.
            'each restricting level contributes its own constraint' => [
                [$level('5,7'), $level('-2')],
                ['groupConstraints' => [[5, 7], [-2]], 'starttime' => 0, 'endtime' => 0],
            ],
            'time and group may come from different levels' => [
                [$level('', 2_000), $level('8')],
                ['groupConstraints' => [[8]], 'starttime' => 2_000, 'endtime' => 0],
            ],
            'no restriction at all' => [
                [$level(), $level()],
                ['groupConstraints' => [], 'starttime' => 0, 'endtime' => 0],
            ],
        ];
    }

    /**
     * @param list<array{fe_group: string, starttime: int, endtime: int}> $levels
     * @param array<string, mixed> $expected
     */
    #[Test]
    #[DataProvider('accessLevelProvider')]
    public function restrictionsOfTheRootlineAreCombined(array $levels, array $expected): void
    {
        $merge = new \ReflectionMethod($this->subject(), 'mergeAccessRestrictions');

        self::assertSame($expected, $merge->invoke($this->subject(), $levels));
    }

    /**
     * The regression: the middleware runs before the core has necessarily
     * created the cache instruction, and an earlier version only disabled
     * caching on an existing one - silently doing nothing otherwise.
     */
    #[Test]
    public function aPreviewRequestCarriesADisabledCacheInstructionEvenIfNoneExistedYet(): void
    {
        $disable = new \ReflectionMethod($this->subject(), 'withCachingDisabled');

        $request = $disable->invoke($this->subject(), new ServerRequest('https://www.example.org/'));
        $instruction = $request->getAttribute('frontend.cache.instruction');

        self::assertInstanceOf(CacheInstruction::class, $instruction);
        self::assertFalse($instruction->isCachingAllowed());
    }

    #[Test]
    public function anExistingCacheInstructionIsDisabledAndKept(): void
    {
        $disable = new \ReflectionMethod($this->subject(), 'withCachingDisabled');
        $existing = new CacheInstruction();

        $request = $disable->invoke(
            $this->subject(),
            (new ServerRequest('https://www.example.org/'))->withAttribute('frontend.cache.instruction', $existing),
        );

        self::assertSame($existing, $request->getAttribute('frontend.cache.instruction'));
        self::assertFalse($existing->isCachingAllowed());
    }

    private function subject(): PreviewMiddleware
    {
        return (new \ReflectionClass(PreviewMiddleware::class))->newInstanceWithoutConstructor();
    }
}
