<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend\Controller;

use Ahobitt\PageQuality\Analysis\PageAnalyzer;
use Ahobitt\PageQuality\Backend\BackendUserProvider;
use Ahobitt\PageQuality\Backend\PageAccessService;
use Ahobitt\PageQuality\Backend\ReportPresenter;
use Ahobitt\PageQuality\Domain\Repository\AnalysisResultRepository;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * AJAX endpoint for re-running the analysis without reloading the module.
 */
#[AsController]
final class AnalysisController
{
    public function __construct(
        private readonly PageAnalyzer $analyzer,
        private readonly AnalysisResultRepository $repository,
        private readonly ReportPresenter $presenter,
        private readonly PageAccessService $pageAccessService,
        private readonly BackendUserProvider $backendUserProvider,
    ) {}

    public function analyseAction(ServerRequestInterface $request): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $payload = is_array($parsedBody) ? $parsedBody : [];

        $pageUid = (int)($payload['pageUid'] ?? 0);
        $languageId = (int)($payload['languageId'] ?? 0);

        if ($pageUid <= 0) {
            return new JsonResponse(['error' => 'A page uid is required.'], 400);
        }

        $backendUser = $this->backendUserProvider->resolve($request);
        if ($backendUser === null) {
            return new JsonResponse(['error' => 'No authenticated backend user.'], 403);
        }

        // The panel already hides itself in a workspace, but this endpoint is
        // reachable on its own.
        if (!$this->backendUserProvider->isInLiveWorkspace($backendUser)) {
            return new JsonResponse(['error' => 'Analysis is only available in the live workspace.'], 409);
        }

        if (!$this->pageAccessService->isAccessible($backendUser, $pageUid, $languageId)) {
            return new JsonResponse(['error' => 'No access to this page.'], 403);
        }

        try {
            $report = $this->analyzer->analyse($pageUid, $languageId);
        } catch (PageNotRenderableException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }

        $this->repository->save($report);

        return new JsonResponse($this->presenter->present($report));
    }
}
