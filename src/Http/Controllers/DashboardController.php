<?php

namespace HrManager\Http\Controllers;

use Illuminate\Routing\Controller;
use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Application;
use HrManager\Models\FormTemplate;
use HrManager\Models\Setting;
use HrManager\Services\AltJoinService;
use HrManager\Services\AltRequestService;
use HrManager\Services\BlacklistProposalService;
use HrManager\Services\BoardService;
use HrManager\Services\HandlerService;
use HrManager\Services\LeaveService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\ReportService;

class DashboardController extends Controller
{
    use ScopesCorporationAccess;

    /** How many past applications of the viewer the page lists. The rest are one click away. */
    private const PAST_SHOWN = 10;

    public function index()
    {
        // Scoped stats — only counts apps in user's accessible corps
        $stats = [
            'pending'      => $this->scopeToAllowedCorps(Application::withStatus('applied'))->count(),
            'under_review' => $this->scopeToAllowedCorps(Application::withStatus('under_review'))->count(),
            'interview'    => $this->scopeToAllowedCorps(Application::withStatus('interview'))->count(),
            'total_active' => $this->scopeToAllowedCorps(Application::pending())->count(),
        ];

        $recentApplications = $this->scopeToAllowedCorps(Application::with(['character', 'handlers.mainCharacter']))
            ->orderBy('submitted_at', 'desc')
            ->limit(10)
            ->get();

        $templateCount = FormTemplate::active()->count();

        $reportsWaiting = app(ReportService::class)->waiting(ReportService::kindsFor(auth()->user()), $this->getAllowedCorpIds(), (int) auth()->id());
        $altsWaiting = app(AltRequestService::class)->waiting($this->getAllowedCorpIds());
        $altsUnexplained = app(AltJoinService::class)->waiting($this->getAllowedCorpIds());
        $leaveWaiting = app(LeaveService::class)->toDecide(auth()->user(), $this->getAllowedCorpIds());
        $proposals = app(BlacklistProposalService::class);
        $proposalsWaiting = $proposals->toDecide(auth()->user(), $this->getAllowedCorpIds());
        $proposalsAnswered = $proposals->unread((int) auth()->id());

        return view('hr-manager::dashboard.index', compact('stats', 'recentApplications', 'templateCount', 'reportsWaiting', 'altsWaiting', 'altsUnexplained', 'leaveWaiting', 'proposalsWaiting', 'proposalsAnswered')
            + $this->board() + $this->handled());
    }

    /** What the recruiters' board says, for the corporations the viewer belongs to. */
    private function board(): array
    {
        $posts = app(BoardService::class)->forRecruiters($this->getAllowedCorpIds());
        $people = $posts->flatMap(fn ($post) => [$post->created_by_character_id, $post->edited_by_character_id])->filter()->unique()->values()->all();

        return [
            'boardPosts'        => $posts,
            'boardNames'        => $people === [] ? [] : app(NameResolutionService::class)->getCharacterNames($people),
            'boardCorporations' => $posts->isEmpty() ? [] : app(MemberAreaService::class)->corporationNames($posts->pluck('corporation_id')->unique()->values()->all()),
            'mayWriteBoard'     => BoardService::mayWrite(auth()->user(), BoardService::RECRUITERS),
        ];
    }

    /** The applications the viewer is on, as main handler or helping. */
    private function handled(): array
    {
        $handlers = app(HandlerService::class);
        $who = [(int) auth()->id(), $this->getAllowedCorpIds()];

        return [
            'handledOpen'   => $handlers->open(...$who),
            'handledPast'   => $handlers->past(...[...$who, self::PAST_SHOWN]),
            'handledCounts' => $handlers->pastCounts(...$who),
            'staleDays'     => max(1, (int) Setting::getValue('stale_days', config('hr-manager.applications.stale_days', 7))),
        ];
    }
}
