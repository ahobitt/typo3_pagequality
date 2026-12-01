<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend\Controller;

use Ahobitt\PageQuality\Ai\AiConfiguration;
use Ahobitt\PageQuality\Ai\RateLimiter;
use Ahobitt\PageQuality\Ai\SuggestionProviderInterface;
use Ahobitt\PageQuality\Analysis\PageDocumentFactoryInterface;
use Ahobitt\PageQuality\Backend\BackendUserProvider;
use Ahobitt\PageQuality\Backend\PageAccessService;
use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\SuggestionRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * AJAX endpoint that asks the local model for meta description suggestions.
 *
 * The response is a proposal. Nothing is written to the page record here; the
 * editor picks one and saves it like any other value.
 */
#[AsController]
final class SuggestionController
{
    public function __construct(
        private readonly SuggestionProviderInterface $suggestionProvider,
        private readonly PageDocumentFactoryInterface $documentFactory,
        private readonly RateLimiter $rateLimiter,
        private readonly AiConfiguration $configuration,
        private readonly PageAccessService $pageAccessService,
        private readonly BackendUserProvider $backendUserProvider,
    ) {}

    public function metaDescriptionAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->suggestionProvider->isAvailable()) {
            return new JsonResponse(['error' => 'AI suggestions are not configured.'], 503);
        }

        $backendUser = $this->backendUserProvider->resolve($request);
        if ($backendUser === null) {
            return new JsonResponse(['error' => 'No authenticated backend user.'], 403);
        }

        if (!$this->backendUserProvider->isInLiveWorkspace($backendUser)) {
            return new JsonResponse(['error' => 'Suggestions are only available in the live workspace.'], 409);
        }

        $parsedBody = $request->getParsedBody();
        $payload = is_array($parsedBody) ? $parsedBody : [];

        $pageUid = (int)($payload['pageUid'] ?? 0);
        $languageId = (int)($payload['languageId'] ?? 0);

        if ($pageUid <= 0) {
            return new JsonResponse(['error' => 'A page uid is required.'], 400);
        }

        if (!$this->pageAccessService->isAccessible($backendUser, $pageUid, $languageId)) {
            return new JsonResponse(['error' => 'No access to this page.'], 403);
        }

        // Checked after authorisation so a rejected request cannot burn
        // somebody else's budget, and before the model call so it cannot burn
        // GPU time.
        $backendUserId = (int)($backendUser->user['uid'] ?? 0);
        if (!$this->rateLimiter->consume($backendUserId, $this->configuration->getRateLimitPerHour())) {
            return new JsonResponse(['error' => 'Rate limit exceeded. Please try again later.'], 429);
        }

        try {
            $context = $this->documentFactory->createContext($pageUid, $languageId);
            $result = $this->suggestionProvider->suggestMetaDescriptions(SuggestionRequest::fromContext($context));
        } catch (PageNotRenderableException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        } catch (AiRequestFailedException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 502);
        }

        return new JsonResponse($result->toArray() + [
            'remaining' => $this->rateLimiter->getRemaining($backendUserId, $this->configuration->getRateLimitPerHour()),
        ]);
    }
}
