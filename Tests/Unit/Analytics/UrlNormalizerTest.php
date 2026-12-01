<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\UrlNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UrlNormalizerTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function sameSpellingProvider(): array
    {
        return [
            'trailing slash' => ['https://www.uni-erfurt.de/studium/lehramt/'],
            'http' => ['http://www.uni-erfurt.de/studium/lehramt'],
            'host in capitals' => ['https://WWW.Uni-Erfurt.de/studium/lehramt'],
            'tracking parameters' => ['https://www.uni-erfurt.de/studium/lehramt?utm_source=newsletter'],
            'fragment' => ['https://www.uni-erfurt.de/studium/lehramt#bewerbung'],
        ];
    }

    /**
     * The same page reaches TYPO3, Matomo and Google in different spellings;
     * compared as strings a busy page would show "no data".
     */
    #[Test]
    #[DataProvider('sameSpellingProvider')]
    public function spellingsOfTheSamePageMatch(string $variant): void
    {
        $normalizer = new UrlNormalizer();

        self::assertSame(
            $normalizer->normalize('https://www.uni-erfurt.de/studium/lehramt'),
            $normalizer->normalize($variant),
        );
    }

    #[Test]
    public function percentEncodingIsDecoded(): void
    {
        self::assertSame(
            'www.uni-erfurt.de/studium/prüfung',
            (new UrlNormalizer())->normalize('https://www.uni-erfurt.de/studium/pr%C3%BCfung'),
        );
    }

    #[Test]
    public function differentHostsStayDifferent(): void
    {
        $normalizer = new UrlNormalizer();

        self::assertNotSame($normalizer->normalize('https://uni-erfurt.de/a'), $normalizer->normalize('https://www.uni-erfurt.de/a'));
    }

    #[Test]
    public function pathCaseIsKept(): void
    {
        $normalizer = new UrlNormalizer();

        self::assertNotSame($normalizer->normalize('https://x.de/Lehramt'), $normalizer->normalize('https://x.de/lehramt'));
    }
}
