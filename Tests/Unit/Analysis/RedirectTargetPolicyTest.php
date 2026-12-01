<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\AnalysablePageType;
use Ahobitt\PageQuality\Analysis\RedirectTargetPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Which redirects the analysis follows, and which pages it fetches at all.
 *
 * The regression: an editor creates a page of type "link to external URL"
 * pointing into the server's own network and clicks "Analyse again". TYPO3
 * answers with a redirect, the analysis followed it, and the report showed
 * title, description and headings of the internal address.
 */
final class RedirectTargetPolicyTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function targetProvider(): array
    {
        return [
            'same host' => ['https://www.example.org/studium/', true],
            'same host, upper case' => ['https://WWW.Example.org/studium/', true],
            'http to https on the same host' => ['http://www.example.org/', true],
            'explicit default port' => ['https://www.example.org:443/', true],
            'another configured site' => ['https://blog.example.org/beitrag', true],
            'a host outside every site' => ['https://www.example.com/', false],
            'an address in the own network' => ['http://10.0.0.5/admin', false],
            'the loopback interface' => ['http://127.0.0.1:8080/', false],
            'another port on the same host' => ['https://www.example.org:8443/', false],
            'user info pretending to be the host' => ['https://www.example.org@10.0.0.5/', false],
            'a scheme other than http' => ['ftp://www.example.org/datei', false],
            'no host at all' => ['/relative/path', false],
        ];
    }

    #[Test]
    #[DataProvider('targetProvider')]
    public function onlyHostsOfTheConfiguredSitesAreAllowed(string $target, bool $expected): void
    {
        $policy = new RedirectTargetPolicy([
            'https://www.example.org/',
            'https://blog.example.org/',
            // A language base without a host adds nothing.
            '/en/',
            null,
        ]);

        self::assertSame($expected, $policy->allows($target));
    }

    #[Test]
    public function withoutAnyBaseNothingIsAllowed(): void
    {
        self::assertFalse((new RedirectTargetPolicy([]))->allows('https://www.example.org/'));
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function pageTypeProvider(): array
    {
        return [
            'standard page' => [1, true],
            'link to external URL' => [3, false],
            'shortcut' => [4, false],
            'mount point' => [7, false],
            'spacer' => [199, false],
            'folder' => [254, false],
        ];
    }

    #[Test]
    #[DataProvider('pageTypeProvider')]
    public function onlyStandardPagesAreAnalysed(int $doktype, bool $expected): void
    {
        self::assertSame($expected, AnalysablePageType::isAnalysable($doktype));
    }
}
