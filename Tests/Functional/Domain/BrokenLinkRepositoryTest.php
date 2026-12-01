<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Functional\Domain;

use Ahobitt\PageQuality\Domain\Repository\BrokenLinkRepository;
use Ahobitt\PageQuality\Model\BrokenLink;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Which linkvalidator findings belong to which page.
 *
 * The regression: findings were looked up by record_pid alone. For a page
 * record linkvalidator stores the page above it there, so a broken link in the
 * page properties of page 20 was reported on page 10 - and missing on 20.
 */
final class BrokenLinkRepositoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-linkvalidator', 'typo3/cms-seo'];

    protected array $testExtensionsToLoad = ['ahobitt/pagequality'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/Fixtures/broken-links.csv');
    }

    #[Test]
    public function linksInThePagePropertiesBelongToThePageItself(): void
    {
        self::assertEqualsCanonicalizing(
            ['https://broken.example.org/page-properties', 'https://broken.example.org/content'],
            $this->urlsFor(20, 0),
        );
    }

    #[Test]
    public function theParentPageDoesNotInheritLinksOfItsSubpages(): void
    {
        self::assertSame(['https://broken.example.org/parent-properties'], $this->urlsFor(10, 0));
    }

    #[Test]
    public function aTranslationGetsTheLinksOfItsOwnPageRecordAndContent(): void
    {
        self::assertEqualsCanonicalizing(
            ['https://broken.example.org/translated-page-properties', 'https://broken.example.org/translated-content'],
            $this->urlsFor(20, 1),
        );
    }

    /**
     * @return list<string>
     */
    private function urlsFor(int $pageUid, int $languageId): array
    {
        $links = $this->get(BrokenLinkRepository::class)->findByPage($pageUid, $languageId);
        if ($links === null) {
            self::fail('The linkvalidator table could not be queried.');
        }

        return array_values(array_map(static fn(BrokenLink $link): string => $link->url, $links));
    }
}
