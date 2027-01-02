<?php

namespace HrManager\Http\Controllers;

use HrManager\Models\AltRequest;
use HrManager\Models\Leave;
use HrManager\Models\Report;
use HrManager\Models\Survey;
use HrManager\Services\AltRequestService;
use HrManager\Services\BoardService;
use HrManager\Services\BoardSquadService;
use HrManager\Services\CorpFiguresService;
use HrManager\Services\LeaveService;
use HrManager\Services\MemberActivityService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\MemberInboxService;
use HrManager\Services\MemberSquadService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\ReportService;
use HrManager\Services\SurveyService;
use HrManager\Services\TokenHealthService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * My Corp: a member's own page.
 *
 * Everything on it is about the signed-in account and nobody else's. It never
 * reads what HR keeps about people (notes, flags, categories, intel), so a
 * member with this permission and no other learns nothing about anybody.
 *
 * It is the same page for directors. What they put on it is set in
 * MemberPageController.
 */
class MyCorpController extends Controller
{
    public function index(Request $request, MemberAreaService $area, MemberInboxService $box, ReportService $reports, AltRequestService $alts, MemberSquadService $squads, LeaveService $leaves, BoardService $board)
    {
        $userId = (int) auth()->id();
        $corporations = $area->corporationsFor($userId);

        if (empty($corporations)) {
            return view('hr-manager::my-corp.index', ['corporations' => [], 'corporationId' => null]);
        }

        $corporationId = (int) $request->input('corp', array_key_first($corporations));
        if (!isset($corporations[$corporationId])) {
            $corporationId = (int) array_key_first($corporations);
        }

        // Every tab needs these: the header, and the counts on the tab bar.
        if ($alts->available()) {
            $alts->settleJoined();
        }
        $characters = $area->characters($userId, $corporationId);
        $inbox = $box->in($userId, $corporationId, $characters);

        $asked = $request->input('tab');
        $takesReports = $reports->available();
        // Members only get the squads tab once somebody picked one for them.
        $showSquads = $squads->hasAny($corporationId);
        $takesLeave = $leaves->available();
        // Nor an empty board: it comes with the first post.
        $showBoard = $board->hasAny($userId, $corporationId);
        $tab = MemberAreaService::tab(is_string($asked) ? $asked : null, $request->filled('year'), !empty($inbox['surveyList']), $takesReports, $showSquads, $takesLeave, $showBoard);
        $data = $inbox + [
            'corporations'   => $corporations,
            'corporationId'  => $corporationId,
            'tab'            => $tab,
            'timeIn'         => $area->timeIn($userId, $corporationId),
            'characters'     => $characters,
            'takesReports'   => $takesReports,
            'takesAlts'      => $alts->available(),
            'takesLeave'     => $takesLeave,
            'showSquads'     => $showSquads,
            'showBoard'      => $showBoard,
            // A sold or parked character keeps its dead key for good, so only
            // the ones in this corporation are worth pointing at.
            'keysLost'       => array_values(array_filter($characters, fn ($c) => $c['in_corp'] && !$c['token_ok'])),
            'keysShort'      => array_values(array_filter($characters, fn ($c) => $c['in_corp'] && !empty($c['missing']))),
        ];

        // The cards on this tab say what HR answered.
        if ($tab === 'characters' && !empty($data['altsAnswered'])) {
            $alts->markRead($userId, $corporationId);
        }

        if ($tab === 'leave') {
            $data['leaveOnHold'] = in_array(true, array_column($leaves->facts($inbox['ownLeaves']->filter(fn ($l) => $l->isOpen())), 'purge'), true);
            if ($inbox['ownLeaves']->contains(fn ($l) => $l->member_unread)) {
                $leaves->markRead($userId, $corporationId);
            }
        }

        if ($tab === 'board') {
            $posts = $board->forMember($userId, $corporationId);
            $data['posts'] = $posts;
            $data['names'] = self::postNames($posts->items());
            $data['postSquads'] = app(BoardSquadService::class)->badgesFor($posts->items(), $userId);
            // The new ones are on the first page, still marked as new this once.
            if ($inbox['postsNew']->isNotEmpty() && $posts->onFirstPage()) {
                $board->markRead($userId, $corporationId, (int) $inbox['postsNew']->max('id'));
            }
        }

        // The rest is read for the open tab only.
        if ($tab === 'overview' || $tab === 'year') {
            $years = $area->years($userId, $corporationId);
            $year = $tab === 'year' ? (int) $request->input('year') : 0;
            if (!in_array($year, $years, true)) {
                $year = MemberAreaService::openingYear($years);
            }
            $data += ['years' => $years, 'year' => $year, 'card' => $area->yearCard($userId, $corporationId, $year), 'coverage' => $area->coverage($userId)];
            if ($tab === 'year') {
                $data['card']['standing'] = $area->standing($userId, $corporationId, $year);
            }
            if ($tab === 'year' && count($years) > 1) {
                $other = MemberAreaService::otherYear($years, $year, $request->input('against'));
                $data += ['other' => $other, 'byMonth' => $area->yearByMonth($userId, $corporationId, $year, $other)];
            }
        }

        if ($tab === 'overview') {
            $data['otherCorps'] = $box->waitingIn($userId, array_values(array_diff(array_keys($corporations), [$corporationId])), $characters);
            $data['message'] = $area->message($corporationId);
            $data['postsFeatured'] = $board->featured($userId, $corporationId);
            $data['names'] = self::postNames($data['postsFeatured']->all());
            $data['postSquads'] = app(BoardSquadService::class)->badgesFor($data['postsFeatured'], $userId);
        }

        if ($tab === 'characters') {
            $data['linkUrl'] = self::linkUrl(app(TokenHealthService::class));
            $data['relinkBringsScopes'] = MemberAreaService::relinkBringsScopes($characters);
        }

        if ($tab === 'activity') {
            $here = array_filter($characters, fn ($c) => $c['in_corp']);
            $data['activity'] = app(MemberActivityService::class)->forMember($userId, $corporationId, array_column($here, 'character_id'));
            $data['activity']['ratting_place'] = ($data['activity']['ratting_cut'] ?? 0) > 0
                ? $area->pvePlace($userId, $corporationId, $data['activity']['months'])
                : null;
        }

        if ($tab === 'squads') {
            $data['squads'] = $squads->forMember($userId, $corporationId);
        }

        if ($tab === 'history') {
            $allTime = $area->allTime($userId, $corporationId);
            $data += ['allTime' => $allTime, 'timeline' => $area->timeline($userId, $corporationId, $allTime)];
        }

        return view('hr-manager::my-corp.index', $data);
    }

    /**
     * Out and in again through EVE, the only way a main gets more scopes: for
     * as long as somebody is signed in, SeAT asks for the ones that key has.
     */
    public function signInAgain(Request $request, TokenHealthService $health)
    {
        auth()->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('url.intended', route('hr-manager.my-corp.index', ['corp' => (int) $request->input('corp'), 'tab' => 'characters']));

        return redirect()->to(self::linkUrl($health));
    }

    /** SeAT's EVE sign-in, asking for every required scope. */
    private static function linkUrl(TokenHealthService $health): string
    {
        $profile = $health->signInProfile();

        return $profile === null ? route('seatcore::auth.eve') : route('seatcore::auth.eve.profile', ['profile' => $profile]);
    }

    public function survey(int $id, MemberAreaService $area, SurveyService $surveys)
    {
        $userId = (int) auth()->id();
        $survey = $this->visibleSurvey($id, $userId, $surveys);

        $phase = $survey->phase();
        $answered = $surveys->hasAnswered($survey, $userId);
        $ownAnswers = $surveys->ownAnswers($survey, $userId);
        $questions = $survey->questions()->get();

        $numbers = null;
        $personal = null;
        if ($survey->show_numbers && $survey->numbers_year) {
            $numbers = $survey->isClosed() && $survey->numbers_snapshot
                ? $survey->numbers_snapshot
                : $area->corpYear($survey->corporation_id, $survey->numbers_year);
            // By the corporation's choice for everybody, a director too: this
            // page is what the members get.
            $numbers = CorpFiguresService::cutTo($numbers, app(CorpFiguresService::class)->level($survey->corporation_id));
            $personal = $area->yearCard($userId, $survey->corporation_id, $survey->numbers_year)
                + ['standing' => $area->standing($userId, $survey->corporation_id, $survey->numbers_year)];
        }

        // Members see how a closed survey came out only when whoever runs it
        // chose to share it, and only the tick-box questions: written answers
        // can name people and were not given to the whole corporation.
        $shared = null;
        if ($phase === 'closed' && $survey->share_results) {
            $results = $surveys->results($survey);
            $shared = [
                'tally'       => $results['tally'],
                'respondents' => $results['respondents'],
                'votes'       => $results['votes'],
            ];
        }
        $voteValue = in_array($phase, ['scheduled', 'open', 'closing'], true) ? $surveys->voteValueOf($survey, $userId) : null;
        $altDays = $surveys->altDays($survey);
        $altsTooNew = $voteValue !== null && $altDays !== null ? $surveys->altsTooNew($survey, $userId) : 0;

        $corporationName = $area->corporationNames([$survey->corporation_id])[$survey->corporation_id] ?? '';

        return view('hr-manager::my-corp.survey', compact(
            'survey', 'phase', 'answered', 'ownAnswers', 'questions', 'numbers', 'personal', 'shared', 'corporationName', 'voteValue', 'altDays', 'altsTooNew'
        ));
    }

    public function submitSurvey(Request $request, int $id, SurveyService $surveys)
    {
        $userId = (int) auth()->id();
        $survey = $this->visibleSurvey($id, $userId, $surveys);

        $errors = $surveys->submit($survey, $userId, (array) $request->input('answers', []));

        if (isset($errors['survey'])) {
            return redirect()->route('hr-manager.my-corp.survey', $survey->id)->with('error', $errors['survey']);
        }
        if (!empty($errors)) {
            return redirect()->route('hr-manager.my-corp.survey', $survey->id)
                ->withInput()
                ->with('survey_errors', $errors)
                ->with('error', trans('hr-manager::my-corp.answers_need_look'));
        }

        return redirect()->route('hr-manager.my-corp.survey', $survey->id)
            ->with('success', trans($survey->anonymous ? 'hr-manager::my-corp.thanks_anonymous' : 'hr-manager::my-corp.thanks_named'));
    }

    public function askForAlt(Request $request, MemberAreaService $area, AltRequestService $alts)
    {
        abort_unless($alts->available(), 404);

        $userId = (int) auth()->id();
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($area->corporationsFor($userId)[$corporationId]), 404);

        $problem = $alts->ask($userId, $corporationId, (int) $request->input('character_id'), $request->input('note'));

        return $this->toCharacters($corporationId, $problem, 'asked');
    }

    public function withdrawAlt(int $id, AltRequestService $alts)
    {
        abort_unless($alts->available(), 404);

        $ask = AltRequest::find($id);
        abort_if($ask === null || $ask->user_id !== (int) auth()->id(), 404);

        return $this->toCharacters($ask->corporation_id, $alts->withdraw($ask), 'withdrawn');
    }

    private function toCharacters(int $corporationId, ?string $problem, string $done)
    {
        $back = redirect()->route('hr-manager.my-corp.index', ['corp' => $corporationId, 'tab' => 'characters']);

        return $problem === null
            ? $back->with('success', trans('hr-manager::alts.' . $done))
            : $back->with('error', trans('hr-manager::alts.' . $problem, ['n' => AltRequestService::MAX_TEXT]));
    }

    public function askForLeave(Request $request, MemberAreaService $area, LeaveService $leaves)
    {
        abort_unless($leaves->available(), 404);

        $userId = (int) auth()->id();
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($area->corporationsFor($userId)[$corporationId]), 404);

        $problem = $leaves->ask($userId, $corporationId, $request->input('from'), $request->input('to'), $request->input('reason'));

        return $this->toLeave($corporationId, $problem, 'asked');
    }

    public function endLeave(int $id, LeaveService $leaves)
    {
        abort_unless($leaves->available(), 404);

        $leave = Leave::find($id);
        abort_if($leave === null || $leave->user_id !== (int) auth()->id(), 404);
        $done = $leave->isRunning() ? 'back' : 'withdrawn';

        return $this->toLeave($leave->corporation_id, $leaves->end($leave), $done);
    }

    private function toLeave(int $corporationId, ?string $problem, string $done)
    {
        $back = redirect()->route('hr-manager.my-corp.index', ['corp' => $corporationId, 'tab' => 'leave']);

        return $problem === null
            ? $back->with('success', trans('hr-manager::leave.' . $done))
            : $back->withInput()->with('error', trans('hr-manager::leave.' . $problem, ['n' => LeaveService::MAX_TEXT, 'days' => LeaveService::MAX_DAYS]));
    }

    public function sendReport(Request $request, MemberAreaService $area, ReportService $reports)
    {
        abort_unless($reports->available(), 404);

        $userId = (int) auth()->id();
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($area->corporationsFor($userId)[$corporationId]), 404);

        $sent = $reports->send($userId, $corporationId, $request->only(['kind', 'subject', 'about', 'body']));
        if ($sent['report'] === null) {
            return redirect()->route('hr-manager.my-corp.index', ['corp' => $corporationId, 'tab' => 'reports'])
                ->withInput()
                ->with('report_errors', $sent['errors'])
                ->with('error', trans('hr-manager::reports.' . ($sent['errors']['report'] ?? 'need_look')));
        }

        return redirect()->route('hr-manager.my-corp.report', $sent['report']->id)
            ->with('success', trans('hr-manager::reports.sent'));
    }

    public function report(int $id, MemberAreaService $area, ReportService $reports)
    {
        $report = $this->ownReport($id, $reports);
        $reports->markRead($report);
        $messages = $reports->messagesForMember($report);

        return view('hr-manager::my-corp.report', [
            'report'          => $report,
            'messages'        => $messages,
            'names'           => $reports->names([$report], $messages),
            'corporationName' => $area->corporationNames([$report->corporation_id])[$report->corporation_id] ?? '',
        ]);
    }

    public function addToReport(Request $request, int $id, ReportService $reports)
    {
        $report = $this->ownReport($id, $reports);
        $problem = $reports->addFromMember($report, $request->input('body'));

        $back = redirect()->route('hr-manager.my-corp.report', $report->id);

        return $problem === null
            ? $back->with('success', trans('hr-manager::reports.added'))
            : $back->withInput()->with('error', trans('hr-manager::reports.' . $problem, ['n' => ReportService::MAX_BODY]));
    }

    /** Theirs or a 404, so nobody can find out which numbers exist. */
    private function ownReport(int $id, ReportService $reports): Report
    {
        abort_unless($reports->available(), 404);

        $report = Report::find($id);
        abort_if($report === null || $report->user_id !== (int) auth()->id(), 404);

        return $report;
    }

    /** Who wrote these posts and who changed them, names by character. */
    private static function postNames(array $posts): array
    {
        $ids = [];
        foreach ($posts as $post) {
            array_push($ids, $post->created_by_character_id, $post->edited_by_character_id);
        }

        return app(NameResolutionService::class)->getCharacterNames(array_values(array_unique(array_filter($ids))));
    }

    /**
     * A survey the member may see. Anything else is a 404, so a member cannot
     * tell one that has not opened, or another corporation's, from one that
     * does not exist.
     */
    private function visibleSurvey(int $id, int $userId, SurveyService $surveys): Survey
    {
        abort_unless($surveys->available(), 404);

        $survey = Survey::find($id);
        abort_if($survey === null || !$surveys->canSee($survey, $userId), 404);

        return $survey;
    }
}
