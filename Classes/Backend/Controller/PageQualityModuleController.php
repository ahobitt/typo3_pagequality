<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend\Controller;

use Ahobitt\PageQuality\Ai\SuggestionProviderInterface;
use Ahobitt\PageQuality\Analysis\PageChangeTimestampService;
use Ahobitt\PageQuality\Backend\BackendUserProvider;
use Ahobitt\PageQuality\Backend\PageAccessService;
use Ahobitt\PageQuality\Backend\PerformanceLoader;
use Ahobitt\PageQuality\Backend\ReportPresenter;
use Ahobitt\PageQuality\Domain\Repository\AnalysisResultRepository;
use Ahobitt\PageQuality\Model\PageReport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * The backend module: one page, three scores, a list of findings with direct
 * edit links.
 */
#[AsController]
final class PageQualityModuleController
{
    private const LANGUAGE_FILE = 'EXT:ue_pagequality/Resources/Private/Language/locallang.xlf';

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly AnalysisResultRepository $repository,
        private readonly ReportPresenter $presenter,
        private readonly SuggestionProviderInterface $suggestionProvider,
        private readonly PageRenderer $pageRenderer,
        private readonly PageAccessService $pageAccessService,
        private readonly PageChangeTimestampService $changeTimestampService,
        private readonly BackendUserProvider $backendUserProvider,
        private readonly PerformanceLoader $performanceLoader,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $queryParameters = $request->getQueryParams();
        $pageUid = (int)($queryParameters['id'] ?? 0);
        $languageId = (int)($queryParameters['language'] ?? 0);

        $this->loadAssets();

        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $moduleTemplate->assignMultiple([
            'pageUid' => $pageUid,
            'languageId' => $languageId,
            'aiAvailable' => $this->suggestionProvider->isAvailable(),
        ]);

        if ($pageUid <= 0) {
            return $moduleTemplate->renderResponse('PageQuality/NoPageSelected');
        }

        $backendUser = $this->backendUserProvider->resolve($request);
        if ($backendUser === null || !$this->pageAccessService->isAccessible($backendUser, $pageUid, $languageId)) {
            // A distinct template on purpose: rendering "please select a page"
            // here would make a permission problem look like an empty state.
            return $moduleTemplate->renderResponse('PageQuality/NoAccess');
        }

        $returnUrl = (string)$request->getUri();
        $storedRecord = $this->repository->findByPage($pageUid, $languageId);

        // The module never analyses while the page is being built. Rendering
        // a page over HTTP can take many seconds on a large site, and the
        // backend shows nothing but its loading bar meanwhile - 8 to 32
        // seconds were measured on production pages without a stored report.
        // Without one, the module opens at once and the browser starts the
        // analysis, with visible progress.
        if ($storedRecord === null) {
            $moduleTemplate->assignMultiple([
                'pageUid' => $pageUid,
                'languageId' => $languageId,
            ]);

            return $moduleTemplate->renderResponse('PageQuality/Pending');
        }

        $report = PageReport::fromStoredRecord($storedRecord);
        $analysedAt = (int)($storedRecord['tstamp'] ?? 0);

        // Only now, and only against the real change timestamp - the stored
        // report is shown either way.
        $stale = $report->pageTimestamp < $this->changeTimestampService->resolve($pageUid, $languageId);

        $moduleTemplate->assignMultiple([
            'report' => $this->presenter->present($report, $returnUrl),
            'performance' => $this->performanceLoader->load($pageUid, $languageId, $report),
            'analysedAt' => $analysedAt,
            'analysedAtFormatted' => $analysedAt > 0 ? BackendUtility::datetime($analysedAt) : '-',
            'stale' => $stale,
        ]);

        return $moduleTemplate->renderResponse('PageQuality/Index');
    }

    private function loadAssets(): void
    {
        $this->pageRenderer->addCssFile('EXT:ue_pagequality/Resources/Public/Css/page-quality.css');
        $this->pageRenderer->addInlineLanguageLabelFile(self::LANGUAGE_FILE, 'js.');
        $this->pageRenderer->loadJavaScriptModule('@ahobitt/ue-pagequality/page-quality.js');
    }
}
