<?php

namespace HrManager\Http\Controllers;

use Illuminate\Routing\Controller;
use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Application;
use HrManager\Models\FormTemplate;
use HrManager\Services\AltJoinService;
use HrManager\Services\AltRequestService;
use HrManager\Services\BlacklistProposalService;
use HrManager\Services\ReportService;

class DashboardController extends Controller
{
    use ScopesCorporationAccess;

    public function index()
    {
        // Scoped stats — only counts apps in user's accessible corps
        $stats = [
            'pending'      => $this->scopeToAllowedCorps(Application::withStatus('applied'))->count(),
            'under_review' => $this->scopeToAllowedCorps(Application::withStatus('under_review'))->count(),
            'interview'    => $this->scopeToAllowedCorps(Application::withStatus('interview'))->count(),
            'total_active' => $this->scopeToAllowedCorps(Application::pending())->count(),
        ];

        $recentApplications = $this->scopeToAllowedCorps(Application::with('character'))
            ->orderBy('submitted_at', 'desc')
            ->limit(10)
            ->get();

        $templateCount = FormTemplate::active()->count();

        $reportsWaiting = app(ReportService::class)->waiting(ReportService::kindsFor(auth()->user()), $this->getAllowedCorpIds(), (int) auth()->id());
        $altsWaiting = app(AltRequestService::class)->waiting($this->getAllowedCorpIds());
        $altsUnexplained = app(AltJoinService::class)->waiting($this->getAllowedCorpIds());
        $proposals = app(BlacklistProposalService::class);
        $proposalsWaiting = $proposals->toDecide(auth()->user(), $this->getAllowedCorpIds());
        $proposalsAnswered = $proposals->unread((int) auth()->id());

        return view('hr-manager::dashboard.index', compact('stats', 'recentApplications', 'templateCount', 'reportsWaiting', 'altsWaiting', 'altsUnexplained', 'proposalsWaiting', 'proposalsAnswered'));
    }
}
