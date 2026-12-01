<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\PageDocumentFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The rule that decides which response describes the page.
 *
 * The factory is final and carries six collaborators, so it is instantiated
 * without its constructor here: the method under test touches none of them and
 * this keeps the rule itself testable without a database or a frontend.
 */
final class PageFetchStrategyTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: int, 1: int, 2: string, 3: string, 4: string}>
     */
    public static function strategyProvider(): array
    {
        return [
            'hidden page renders in preview' => [404, 200, '', '', PageDocumentFactory::STRATEGY_PREVIEW],
            'access restricted page renders in preview' => [403, 200, '', '', PageDocumentFactory::STRATEGY_PREVIEW],
            // A RedirectLoginErrorHandler sends an anonymous visitor to the
            // login page. Following that silently would produce a formally
            // valid report describing the login form.
            'login redirect is answered by the preview' => [302, 200, '/login', '', PageDocumentFactory::STRATEGY_PREVIEW],
            'ordinary redirect is followed' => [
                301, 301, 'https://example.org/ziel', 'https://example.org/ziel',
                PageDocumentFactory::STRATEGY_FOLLOW_REDIRECT,
            ],
            'a trailing slash difference still counts as the same target' => [
                307, 307, 'https://example.org/ziel/', 'https://example.org/ziel',
                PageDocumentFactory::STRATEGY_FOLLOW_REDIRECT,
            ],
            'the preview parameter in the target is ignored' => [
                307, 307, 'https://example.org/ziel',
                'https://example.org/ziel?tx_uepagequality_preview=abc',
                PageDocumentFactory::STRATEGY_FOLLOW_REDIRECT,
            ],
            // Both sides are 3xx, yet they point somewhere entirely different:
            // the public side to a login form, the preview to the page itself.
            // Judging by status code alone would follow the login redirect.
            'two redirects to different targets are not followed' => [
                302, 307, 'https://example.org/login', 'https://example.org/studium/neu/',
                PageDocumentFactory::STRATEGY_PREVIEW,
            ],
            'a redirect without a target is not followed' => [
                302, 302, '', '', PageDocumentFactory::STRATEGY_PREVIEW,
            ],
            'still missing with a token stays the preview answer' => [404, 404, '', '', PageDocumentFactory::STRATEGY_PREVIEW],
            'server error under preview is reported, not followed' => [302, 500, '/login', '', PageDocumentFactory::STRATEGY_PREVIEW],
        ];
    }

    #[Test]
    #[DataProvider('strategyProvider')]
    public function theRightResponseIsChosen(
        int $publicStatus,
        int $previewStatus,
        string $publicLocation,
        string $previewLocation,
        string $expected,
    ): void {
        $subject = (new \ReflectionClass(PageDocumentFactory::class))->newInstanceWithoutConstructor();
        $normalise = new \ReflectionMethod($subject, 'normaliseLocation');
        $decide = new \ReflectionMethod($subject, 'decideStrategy');

        self::assertSame($expected, $decide->invoke(
            $subject,
            $publicStatus,
            $previewStatus,
            $normalise->invoke($subject, $publicLocation),
            $normalise->invoke($subject, $previewLocation),
        ));
    }
}
