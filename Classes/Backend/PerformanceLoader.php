<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Domain\Repository\PageMetricsRepository;
use Ahobitt\PageQuality\Model\PageReport;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Stored metrics, ready for the panel and the module.
 *
 * Reads the database only. Opening a page in the backend never triggers a
 * request to Matomo or Google - the editor's work must not depend on either
 * being reachable.
 *
 * Shared by panel and module, so both show the same thing and both carry the
 * same safeguard: whatever goes wrong while loading - a table that does not
 * exist yet because extension:setup has not run, a damaged row - the page
 * module must keep working for every editor.
 */
final readonly class PerformanceLoader
{
    public function __construct(
        private AnalyticsConfiguration $configuration,
        private PageMetricsRepository $repository,
        private MetricsPresenter $presenter,
        private DisplayFormatProvider $displayFormatProvider,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @return array<string, mixed>|null Null when analytics is switched off,
     *                                   so no section appears at all
     */
    public function load(int $pageUid, int $languageId, ?PageReport $report): ?array
    {
        if (!$this->configuration->isEnabled()) {
            return null;
        }

        try {
            return $this->presenter->present(
                $this->repository->findLatest($pageUid, $languageId),
                $report,
                $this->isKeyPage($pageUid),
                $this->displayFormatProvider->get(),
                time(),
                $this->enabledProviders(),
            );
        } catch (\Throwable) {
            return ['available' => false, 'loadFailed' => true];
        }
    }

    /**
     * @return list<string>
     */
    private function enabledProviders(): array
    {
        return array_keys(array_filter([
            'matomo' => $this->configuration->isMatomoEnabled(),
            'search-console' => $this->configuration->isSearchConsoleEnabled(),
        ]));
    }

    private function isKeyPage(int $pageUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');

        return (int)$queryBuilder
            ->select('tx_uepagequality_cornerstone')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)))
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne() === 1;
    }
}
