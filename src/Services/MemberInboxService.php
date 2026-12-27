<?php

namespace HrManager\Services;

use HrManager\Models\Survey;

/**
 * What is waiting for a member on My Corp.
 *
 * The page shows one corporation at a time. Somebody with characters in two
 * would never hear about the one they are not looking at, so Overview asks for
 * the others as well, by the same rules.
 */
class MemberInboxService
{
    public function __construct(
        private SurveyService $surveys,
        private ReportService $reports,
        private AltRequestService $alts
    ) {
    }

    /** @param array $characters the account's, as MemberAreaService::characters() returns them */
    public function in(int $userId, int $corporationId, array $characters): array
    {
        $surveyList = $this->surveyList($userId, $corporationId);
        $ownReports = $this->reports->available() ? $this->reports->mine($userId, $corporationId) : collect();
        $altRequests = $this->alts->available() ? $this->alts->mine($userId, $corporationId) : [];

        return [
            'surveyList'     => $surveyList,
            'surveysWaiting' => array_values(array_filter($surveyList, fn ($e) => $e['phase'] === 'open' && !$e['answered'])),
            'ownReports'     => $ownReports,
            'reportsUnread'  => $ownReports->filter(fn ($r) => $r->member_unread)->values(),
            'altRequests'    => $altRequests,
            // Only for characters still outside: one that got in needs no telling.
            'altsAnswered'   => array_values(array_filter(
                $characters,
                fn ($c) => $c['corporation_id'] !== $corporationId && ($altRequests[$c['character_id']] ?? null)?->member_unread
            )),
        ];
    }

    /**
     * How much is waiting in each of these corporations, leaving out the ones
     * where nothing is.
     *
     * @return array<int, array{surveys:int, reports:int, alts:int}> by corporation id
     */
    public function waitingIn(int $userId, array $corporationIds, array $characters): array
    {
        $out = [];
        foreach ($corporationIds as $corporationId) {
            $inbox = $this->in($userId, $corporationId, $characters);
            $counts = [
                'surveys' => count($inbox['surveysWaiting']),
                'reports' => $inbox['reportsUnread']->count(),
                'alts'    => count($inbox['altsAnswered']),
            ];
            if (array_sum($counts) > 0) {
                $out[$corporationId] = $counts;
            }
        }

        return $out;
    }

    /** Surveys a member may open: running ones, and closed ones whose results are shared. */
    private function surveyList(int $userId, int $corporationId): array
    {
        if (!$this->surveys->available()) {
            return [];
        }

        $list = [];
        foreach (Survey::where('corporation_id', $corporationId)
            ->whereIn('status', [Survey::STATUS_OPEN, Survey::STATUS_CLOSED])
            ->orderByDesc('id')->limit(10)->get() as $survey) {
            $phase = $survey->phase();
            if ($phase === 'scheduled' || ($phase === 'closed' && !$survey->share_results)) {
                continue;
            }
            $list[] = ['survey' => $survey, 'phase' => $phase, 'answered' => $this->surveys->hasAnswered($survey, $userId)];
        }

        return $list;
    }
}
