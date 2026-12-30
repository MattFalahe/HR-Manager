<?php

namespace HrManager\Http\Controllers\Traits;

use HrManager\Services\AltJoinService;
use HrManager\Services\AltRequestService;
use HrManager\Services\BoardService;
use HrManager\Services\LeaveService;
use HrManager\Services\ReportService;
use HrManager\Services\SurveyService;

/**
 * Pages that share one menu entry, as tabs. Each keeps its address and its own
 * permissions, so links from before still work and everybody only gets the
 * tabs they may open. Needs ScopesCorporationAccess next to it.
 */
trait SharesMenuEntry
{
    /**
     * What HR puts on My Corp for members to read and answer.
     *
     * @param ?int $corporationId the one on screen, which the next tab opens on too
     */
    protected function contentTabs(?string $current = null, ?int $corporationId = null): array
    {
        $user = auth()->user();
        $same = $corporationId === null ? [] : ['corporation_id' => $corporationId];

        return ['entry' => 'hr-manager.member-content', 'current' => $current, 'tabs' => array_filter([
            'message' => $user->can('hr-manager.director') ? self::tab('member-page', 'fa-bullhorn', $same) : null,
            'board'   => BoardService::mayWrite($user) ? self::tab('board', 'fa-newspaper', $same) : null,
            'surveys' => SurveyService::mayRun($user) ? self::tab('surveys', 'fa-poll') : null,
        ])];
    }

    /** What recruiting takes: the pages, their forms, and news for the recruiters. */
    protected function recruitmentTabs(?string $current = null): array
    {
        $user = auth()->user();
        $director = $user->can('hr-manager.director');

        return ['entry' => 'hr-manager.recruitment', 'current' => $current, 'tabs' => array_filter([
            'pages'      => $director ? self::tab('landings', 'fa-bullhorn') : null,
            'templates'  => $director ? self::tab('landings', 'fa-clipboard-list', ['tab' => 'templates']) : null,
            'recruiters' => BoardService::mayWrite($user, BoardService::RECRUITERS) ? self::tab('recruiter-board', 'fa-chalkboard') : null,
        ])];
    }

    /** What members send in, with how many of each wait for an answer. */
    protected function requestTabs(?string $current = null): array
    {
        $user = auth()->user();
        $corporationIds = $this->getAllowedCorpIds();
        $kinds = ReportService::kindsFor($user);

        return ['entry' => 'hr-manager.member-requests', 'current' => $current, 'tabs' => array_filter([
            'alts' => AltRequestService::mayHandle($user)
                ? self::tab('alt-requests', 'fa-user-plus', [], app(AltRequestService::class)->waiting($corporationIds) + app(AltJoinService::class)->waiting($corporationIds))
                : null,
            'leave' => LeaveService::mayHandle($user)
                ? self::tab('leave', 'fa-umbrella-beach', [], app(LeaveService::class)->toDecide($user, $corporationIds))
                : null,
            'reports' => $kinds !== []
                ? self::tab('reports', 'fa-inbox', [], app(ReportService::class)->waiting($kinds, $corporationIds, (int) $user->id))
                : null,
        ])];
    }

    private static function tab(string $page, string $icon, array $query = [], int $waiting = 0): array
    {
        return ['url' => route("hr-manager.$page.index", $query), 'icon' => $icon, 'waiting' => $waiting];
    }
}
