<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Middleware;

use Ahobitt\PageQuality\Analysis\PreviewTokenService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Aspect\PreviewAspect;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Lets the analyser render a page that is hidden, time restricted or behind a
 * frontend user group - the exact state a page is in while an editor is still
 * working on it.
 *
 * The token is validated against the URL of this very request, so a token
 * issued for one page cannot be replayed against another.
 */
final readonly class PreviewMiddleware implements MiddlewareInterface
{
    /**
     * TYPO3's magic group for "show at any login".
     */
    private const GROUP_ANY_LOGIN = -2;

    private const MAXIMUM_ROOTLINE_DEPTH = 20;

    /**
     * Uid of the simulated frontend user. Deliberately out of reach of any real
     * fe_users record, so nothing can mistake it for an existing account.
     */
    private const SIMULATED_USER_UID = PHP_INT_MAX;

    /**
     * Fallback group uid when a page demands "any login" and the installation
     * has no frontend group at all.
     */
    private const SIMULATED_GROUP_UID = PHP_INT_MAX;

    public function __construct(
        private PreviewTokenService $tokenService,
        private Context $context,
        private ConnectionPool $connectionPool,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $request->getQueryParams()[PreviewTokenService::QUERY_PARAMETER] ?? null;

        if (!is_string($token) || $token === '') {
            return $handler->handle($request);
        }

        $claim = $this->tokenService->resolveClaimForUri($token, $request->getUri());
        if ($claim === null) {
            // Strip the parameter anyway: an invalid token must not be able to
            // break cache hash validation for an otherwise valid request.
            return $handler->handle($this->withoutPreviewParameter($request));
        }

        $this->context->setAspect('visibility', new VisibilityAspect(
            includeHiddenPages: true,
            includeHiddenContent: true,
        ));
        $this->context->setAspect('frontend.preview', new PreviewAspect(true));

        // Groups and publication window come from the same walk: TYPO3 inherits
        // fe_group, starttime and endtime together through extendToSubpages.
        $access = $this->mergeAccessRestrictions($this->collectAccessLevels($claim['pageUid']));

        $this->simulatePreviewTime($access['starttime'], $access['endtime']);

        $groupIds = $this->resolveSimulatedGroups($access['groupConstraints']);
        if ($groupIds !== []) {
            $this->simulateFrontendUser($request, $groupIds);
        }

        $request = $this->withCachingDisabled($this->withoutPreviewParameter($request));

        return $handler->handle($request);
    }

    /**
     * A preview response must never end up in the page cache. It may contain
     * hidden content elements, and a page restricted to a frontend group would
     * then be served from the cache - drafts included - to real members of
     * that group.
     *
     * This middleware runs before the core has necessarily created the cache
     * instruction, so it creates one if needed and writes it back, as the core
     * documentation describes for early middlewares. An earlier version only
     * called disableCache() on an existing attribute, which silently did
     * nothing whenever the attribute was not there yet.
     */
    private function withCachingDisabled(ServerRequestInterface $request): ServerRequestInterface
    {
        $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
        if (!$cacheInstruction instanceof CacheInstruction) {
            $cacheInstruction = new CacheInstruction();
        }

        $cacheInstruction->disableCache('EXT:ue_pagequality: quality analysis preview');

        return $request->withAttribute('frontend.cache.instruction', $cacheInstruction);
    }

    /**
     * Removes the parameter from query array and URI alike before the request
     * reaches page resolution.
     *
     * With enforced cache hash validation an unknown dynamic parameter makes
     * the request invalid, which would break exactly the second attempt this
     * mechanism exists for.
     */
    private function withoutPreviewParameter(ServerRequestInterface $request): ServerRequestInterface
    {
        $queryParameters = $request->getQueryParams();
        unset($queryParameters[PreviewTokenService::QUERY_PARAMETER]);

        $uriQueryParameters = [];
        parse_str($request->getUri()->getQuery(), $uriQueryParameters);
        unset($uriQueryParameters[PreviewTokenService::QUERY_PARAMETER]);

        return $request
            ->withQueryParams($queryParameters)
            ->withUri($request->getUri()->withQuery(http_build_query($uriQueryParameters)));
    }

    /**
     * Moves the clock instead of switching time restrictions off.
     *
     * includeScheduledRecords would make every scheduled record visible at
     * once: a page starting tomorrow would show content that ended yesterday
     * next to content starting next week - a state the page never has. Setting
     * a preview moment instead answers the question editors actually ask:
     * how will this page look when it goes live?
     */
    private function simulatePreviewTime(int $startTime, int $endTime): void
    {
        $now = time();
        $previewTime = $this->resolvePreviewTime($startTime, $endTime, $now);

        if ($previewTime === $now) {
            return;
        }

        $GLOBALS['SIM_EXEC_TIME'] = $previewTime;
        $GLOBALS['SIM_ACCESS_TIME'] = $previewTime - ($previewTime % 60);

        $this->context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $previewTime)));
    }

    /**
     * The moment the page is previewed at.
     *
     * Kept free of database access so the rule can be tested directly.
     */
    private function resolvePreviewTime(int $startTime, int $endTime, int $now): int
    {
        if ($startTime > $now) {
            // SIM_ACCESS_TIME has a resolution of 60 seconds. A start time of
            // 10:00:30 would round down to 10:00:00 - before its own start -
            // and the page would stay hidden despite a valid token. The core
            // rounds up to the next full minute for the same reason.
            return $startTime % 60 === 0 ? $startTime : intdiv($startTime, 60) * 60 + 60;
        }

        // A page whose publication window has closed is shown as it looked in
        // its last moment.
        if ($endTime > 0 && $endTime <= $now) {
            return $endTime - 1;
        }

        return $now;
    }

    /**
     * Simulates a logged in visitor, not merely a set of groups.
     *
     * The groups are written into the authentication object itself, not only
     * into the aspect: extensions and Fluid code such as f:security.ifHasRole
     * read the raw FrontendUserAuthentication, and an aspect alone would leave
     * them looking at an anonymous visitor with no groups.
     *
     * An existing session keeps its identity; the groups are only added.
     *
     * @param list<int> $groupIds
     */
    private function simulateFrontendUser(ServerRequestInterface $request, array $groupIds): void
    {
        $frontendUser = $request->getAttribute('frontend.user');

        if (!$frontendUser instanceof FrontendUserAuthentication) {
            $this->context->setAspect(
                'frontend.user',
                new UserAspect(null, [0, self::GROUP_ANY_LOGIN, ...$groupIds]),
            );

            return;
        }

        if ((int)($frontendUser->user['uid'] ?? 0) === 0) {
            $frontendUser->user = [
                'uid' => self::SIMULATED_USER_UID,
                'pid' => 0,
                'username' => '_ue_pagequality_preview',
                'usergroup' => implode(',', $groupIds),
            ];
        }

        foreach ($groupIds as $groupId) {
            $frontendUser->userGroups[$groupId] = $this->fetchGroupRecord($groupId);
        }

        $this->context->setAspect('frontend.user', $frontendUser->createUserAspect());
    }

    /**
     * One group per restricting level of the rootline.
     *
     * Within a level the values of fe_group are alternatives - a visitor is in
     * group 5 or in group 7, never in both - so exactly one is simulated.
     * Across levels they are cumulative: a page below a restricted section has
     * to satisfy the section as well, so each level contributes its own group.
     *
     * @param list<list<int>> $groupConstraints
     * @return list<int>
     */
    private function resolveSimulatedGroups(array $groupConstraints): array
    {
        $groupIds = [];

        foreach ($groupConstraints as $constraints) {
            $picked = $this->pickConstraint($constraints);

            if ($picked === null) {
                continue;
            }

            // "Any login" names no group, so any existing one will do - the
            // same approach the core preview takes.
            $groupIds[] = $picked === self::GROUP_ANY_LOGIN
                ? ($this->findAnyExistingGroup() ?? self::SIMULATED_GROUP_UID)
                : $picked;
        }

        return array_values(array_unique($groupIds));
    }

    /**
     * Picks the restriction to satisfy on one level.
     *
     * Kept free of database access so the rule can be tested directly.
     *
     * @param list<int> $constraints
     * @return int|null Group uid, GROUP_ANY_LOGIN, or null for no simulation
     */
    private function pickConstraint(array $constraints): ?int
    {
        foreach ($constraints as $constraint) {
            if ($constraint > 0) {
                return $constraint;
            }
        }

        // -1 means "hide at login". Simulating a session would hide the very
        // page we are trying to render, so only -2 leads to a simulation.
        return in_array(self::GROUP_ANY_LOGIN, $constraints, true) ? self::GROUP_ANY_LOGIN : null;
    }

    /**
     * Combines the restrictions of every level that applies to the page.
     *
     * A page is visible only while all of them allow it, so the effective start
     * is the latest start and the effective end the earliest end. Groups stay
     * separated per level because they combine differently: alternatives within
     * a level, requirements across levels.
     *
     * Kept free of database access so the rule can be tested directly.
     *
     * @param list<array{fe_group: string, starttime: int, endtime: int}> $levels
     * @return array{groupConstraints: list<list<int>>, starttime: int, endtime: int}
     */
    private function mergeAccessRestrictions(array $levels): array
    {
        $groupConstraints = [];
        $startTime = 0;
        $endTime = 0;

        foreach ($levels as $level) {
            $feGroup = trim($level['fe_group']);
            if ($feGroup !== '') {
                $groupConstraints[] = GeneralUtility::intExplode(',', $feGroup, true);
            }

            $startTime = max($startTime, $level['starttime']);

            if ($level['endtime'] > 0) {
                $endTime = $endTime === 0 ? $level['endtime'] : min($endTime, $level['endtime']);
            }
        }

        return [
            'groupConstraints' => $groupConstraints,
            'starttime' => $startTime,
            'endtime' => $endTime,
        ];
    }

    /**
     * The page's own restrictions plus those of every ancestor that extends
     * them to subpages.
     *
     * @return list<array{fe_group: string, starttime: int, endtime: int}>
     */
    private function collectAccessLevels(int $pageUid): array
    {
        $levels = [];
        $currentUid = $pageUid;
        $isRequestedPage = true;

        for ($depth = 0; $depth < self::MAXIMUM_ROOTLINE_DEPTH && $currentUid > 0; ++$depth) {
            $record = $this->fetchAccessRecord($currentUid);
            if ($record === null) {
                break;
            }

            if ($isRequestedPage || (int)($record['extendToSubpages'] ?? 0) === 1) {
                $levels[] = [
                    'fe_group' => is_scalar($record['fe_group'] ?? null) ? (string)$record['fe_group'] : '',
                    'starttime' => (int)($record['starttime'] ?? 0),
                    'endtime' => (int)($record['endtime'] ?? 0),
                ];
            }

            $currentUid = (int)($record['pid'] ?? 0);
            $isRequestedPage = false;
        }

        return $levels;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchAccessRecord(int $pageUid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $record = $queryBuilder
            // Note the camel case: TYPO3 names this column extendToSubpages,
            // unlike its snake_case neighbour fe_group.
            ->select('uid', 'pid', 'fe_group', 'extendToSubpages', 'starttime', 'endtime')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $record === false ? null : $record;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchGroupRecord(int $groupId): array
    {
        if ($groupId !== self::SIMULATED_GROUP_UID) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('fe_groups');
            $queryBuilder->getRestrictions()
                ->removeAll()
                ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

            $record = $queryBuilder
                ->select('*')
                ->from('fe_groups')
                ->where(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($groupId, Connection::PARAM_INT)),
                )
                ->setMaxResults(1)
                ->executeQuery()
                ->fetchAssociative();

            if (is_array($record)) {
                return $record;
            }
        }

        return ['uid' => $groupId, 'pid' => 0, 'title' => 'Page Quality preview'];
    }

    private function findAnyExistingGroup(): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('fe_groups');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            // A disabled group would let the simulation stand in for access
            // nobody actually has.
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));

        $uid = $queryBuilder
            ->select('uid')
            ->from('fe_groups')
            ->orderBy('uid', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int)$uid : null;
    }
}
