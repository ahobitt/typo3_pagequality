<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Functional;

use Ahobitt\PageQuality\Analysis\PageUrlBuilder;
use Ahobitt\PageQuality\Analysis\PreviewTokenService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The cases unit tests cannot reach: they need a real pages table, a site
 * configuration and a rendering frontend.
 *
 * Every request here goes through executeFrontendSubRequest(), which boots the
 * TYPO3 frontend application inside the test instance. Calling the analyser's
 * HTTP client instead would fire a real request at the configured base URL,
 * which is what an earlier version of this file mistakenly did.
 *
 * The column name blunder that made the middleware query a non-existent
 * "extend_to_subpages" would have surfaced here on the first run, and nowhere
 * else.
 */
final class PreviewRenderingTest extends FunctionalTestCase
{
    private const BASE_URL = 'https://example.org/';

    /**
     * German is the default language of the fixture pages.
     */
    private const LANGUAGE_PRESETS = [
        'DE' => ['id' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
        'EN' => ['id' => 1, 'title' => 'English', 'locale' => 'en_US.UTF-8'],
    ];

    /**
     * EXT:seo is a hard requirement in composer.json; the testing framework
     * refuses to set up the instance without it.
     */
    protected array $coreExtensionsToLoad = ['typo3/cms-seo'];

    protected array $testExtensionsToLoad = ['ahobitt/pagequality'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/fe_groups.csv');

        $this->writeSiteConfiguration(
            'main',
            $this->buildSiteConfiguration(1, self::BASE_URL),
            [
                $this->buildDefaultLanguageConfiguration('DE', '/'),
                $this->buildLanguageConfiguration('EN', '/en/', ['DE']),
            ],
        );

        $this->setUpFrontendRootPage(1, [
            'EXT:ue_pagequality/Tests/Functional/Fixtures/TypoScript/setup.typoscript',
        ]);
    }

    #[Test]
    public function aPublicPageIsDeliveredWithoutAToken(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE_URL));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Inhalt der Startseite', (string)$response->getBody());
    }

    #[Test]
    public function aHiddenPageIsNotPublic(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE_URL . 'entwurf'));

        self::assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function aHiddenPageRendersWithAValidToken(): void
    {
        $response = $this->executeFrontendSubRequest($this->previewRequest(self::BASE_URL . 'entwurf', 2));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Inhalt des Entwurfs', (string)$response->getBody());
    }

    /**
     * The preview renders at the page's own start time, so a page scheduled for
     * the future is reachable without switching time restrictions off.
     */
    #[Test]
    public function aPageWithAFutureStartTimeRendersWithAToken(): void
    {
        $response = $this->executeFrontendSubRequest($this->previewRequest(self::BASE_URL . 'kuenftig', 3));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Immer sichtbar', (string)$response->getBody());
    }

    /**
     * The restriction sits on the parent with extendToSubpages, not on the page
     * itself - and it is the magic group -2, which needs a simulated session.
     */
    #[Test]
    public function anInheritedAccessRestrictionIsResolved(): void
    {
        $response = $this->executeFrontendSubRequest($this->previewRequest(self::BASE_URL . 'intern/unterseite', 5));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Inhalt der Unterseite', (string)$response->getBody());
    }

    /**
     * The regression that made the whole mechanism pointless: a token issued
     * for one hidden page must not unlock another.
     */
    #[Test]
    public function aTokenDoesNotUnlockADifferentPage(): void
    {
        $token = $this->get(PreviewTokenService::class)
            ->createToken(2, 0, self::BASE_URL . 'entwurf');

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE_URL . 'kuenftig'))
                ->withQueryParameter(PreviewTokenService::QUERY_PARAMETER, $token),
        );

        self::assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function anExpiredOrForgedTokenChangesNothing(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE_URL . 'entwurf'))
                ->withQueryParameter(PreviewTokenService::QUERY_PARAMETER, '2:0:9999999999:forged'),
        );

        self::assertSame(404, $response->getStatusCode());
    }

    /**
     * The preview must simulate an actual session, not merely a set of group
     * ids: a UserAspect built from groups alone leaves isLoggedIn() false and
     * TypoScript conditions would render the anonymous variant.
     */
    #[Test]
    public function theSimulatedVisitorCountsAsLoggedIn(): void
    {
        $response = $this->executeFrontendSubRequest($this->previewRequest(self::BASE_URL . 'intern/unterseite', 5));

        self::assertStringContainsString('SIMULIERTE_ANMELDUNG', (string)$response->getBody());
    }

    #[Test]
    public function anOrdinaryVisitorIsNotLoggedIn(): void
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE_URL));

        self::assertStringNotContainsString('SIMULIERTE_ANMELDUNG', (string)$response->getBody());
    }

    /**
     * The point of previewing at a moment in time rather than switching time
     * restrictions off: only the content that will actually be there when the
     * page goes live may appear.
     */
    #[Test]
    public function onlyContentLiveAtThePreviewMomentIsRendered(): void
    {
        $body = (string)$this->executeFrontendSubRequest(
            $this->previewRequest(self::BASE_URL . 'kuenftig', 3),
        )->getBody();

        self::assertStringContainsString('Immer sichtbar', $body);
        self::assertStringContainsString('Startet mit der Seite', $body);

        // These would all appear at once if scheduled records were simply
        // switched on - a state the page never has.
        self::assertStringNotContainsString('Startet erst viel spaeter', $body);
        self::assertStringNotContainsString('Bereits abgelaufen', $body);
    }

    /**
     * A section starting in the future keeps its subpages unreachable, even
     * though the subpage itself carries no time restriction. The preview moment
     * therefore has to be inherited through extendToSubpages, just like
     * fe_group is.
     */
    #[Test]
    public function aStartTimeInheritedFromTheSectionIsHonoured(): void
    {
        $response = $this->executeFrontendSubRequest(
            $this->previewRequest(self::BASE_URL . 'bereich/unterseite', 7),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Inhalt der Bereichsunterseite', (string)$response->getBody());
    }

    /**
     * Two nested sections, each restricted to a different group, each extending
     * that restriction to its subpages.
     *
     * TYPO3 blocks a page if ANY page of its rootline with extendToSubpages
     * denies access, so a visitor who can see this page is a member of group 5
     * AND of group 7. Simulating only the closest restriction - which the core
     * preview link does, because its ADMCMD parameter carries a single group -
     * would model a visitor who cannot actually reach the page, and this
     * request would come back 404.
     *
     * This test is what decides the question: it passes with the cumulative
     * resolution implemented here and fails with a nearest-only one.
     */
    #[Test]
    public function nestedAccessRestrictionsAreAllSatisfied(): void
    {
        $response = $this->executeFrontendSubRequest($this->previewRequest(self::BASE_URL . 'a/b/c', 10));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Inhalt der doppelt geschuetzten Seite', (string)$response->getBody());
    }

    /**
     * The router needs a preview capable context to build the slug of a page it
     * cannot normally load. Without it the site root comes back, answers 200,
     * and the homepage gets reported as the hidden page - with no error at all.
     */
    #[Test]
    public function theUrlOfAHiddenPageIsNotTheSiteRoot(): void
    {
        self::assertStringEndsWith('/entwurf', $this->get(PageUrlBuilder::class)->build(2, 0));
    }

    #[Test]
    public function theUrlOfAScheduledPageIsNotTheSiteRoot(): void
    {
        self::assertStringEndsWith('/kuenftig', $this->get(PageUrlBuilder::class)->build(3, 0));
    }

    private function previewRequest(string $url, int $pageUid, int $languageId = 0): InternalRequest
    {
        $token = $this->get(PreviewTokenService::class)->createToken($pageUid, $languageId, $url);

        return (new InternalRequest($url))
            ->withQueryParameter(PreviewTokenService::QUERY_PARAMETER, $token);
    }

    /*
     * Site configuration helpers. They follow the core's SiteBasedTestTrait,
     * which cannot be used here: it lives in the core's test sources, and
     * those are not part of the installed package. An earlier version called
     * these methods without having them, so the whole class failed to run.
     */

    /**
     * @param array<string, mixed> $site
     * @param list<array<string, mixed>> $languages
     */
    private function writeSiteConfiguration(string $identifier, array $site, array $languages): void
    {
        // No configuration of an earlier test may leak into this one.
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/' . $identifier, true);

        $this->get(SiteWriter::class)->write($identifier, [...$site, 'languages' => $languages]);
    }

    /**
     * @return array{rootPageId: int, base: string}
     */
    private function buildSiteConfiguration(int $rootPageId, string $base): array
    {
        return ['rootPageId' => $rootPageId, 'base' => $base];
    }

    /**
     * @param 'DE'|'EN' $identifier
     * @return array<string, mixed>
     */
    private function buildDefaultLanguageConfiguration(string $identifier, string $base): array
    {
        $configuration = $this->buildLanguageConfiguration($identifier, $base);
        $configuration['flag'] = 'global';
        unset($configuration['fallbackType'], $configuration['fallbacks']);

        return $configuration;
    }

    /**
     * @param 'DE'|'EN' $identifier
     * @param list<'DE'|'EN'> $fallbackIdentifiers
     * @return array<string, mixed>
     */
    private function buildLanguageConfiguration(string $identifier, string $base, array $fallbackIdentifiers = []): array
    {
        $preset = self::LANGUAGE_PRESETS[$identifier];

        $configuration = [
            'languageId' => $preset['id'],
            'title' => $preset['title'],
            'navigationTitle' => $preset['title'],
            'base' => $base,
            'locale' => $preset['locale'],
            'flag' => '',
            'fallbackType' => 'strict',
        ];

        if ($fallbackIdentifiers !== []) {
            $configuration['fallbackType'] = 'fallback';
            $configuration['fallbacks'] = implode(',', array_map(
                static fn(string $fallback): int => self::LANGUAGE_PRESETS[$fallback]['id'],
                $fallbackIdentifiers,
            ));
        }

        return $configuration;
    }
}
