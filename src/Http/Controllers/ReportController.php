<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Models\Report;
use HrManager\Services\MemberAreaService;
use HrManager\Services\ReportService;
use HrManager\Services\TimelineService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Reports from members, from the side of whoever answers them.
 *
 * Every read is narrowed twice: to the kinds this person handles and to the
 * corporations they are in. Nobody handles a report they sent themselves; that
 * one they read on My Corp like any other member, without HR's notes on it.
 */
class ReportController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    private const FILTERS = ['open', 'closed', 'all'];

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_if(empty(ReportService::kindsFor($request->user())), 403);
            abort_unless(app(ReportService::class)->available(), 503, 'The report tables are missing: restart SeAT to run the pending migration.');

            return $next($request);
        });
    }

    public function index(Request $request, ReportService $service, MemberAreaService $area)
    {
        $kinds = ReportService::kindsFor($request->user());
        $kind = in_array($request->query('kind'), $kinds, true) ? $request->query('kind') : null;
        $filter = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'open';

        $query = $this->scopeToAllowedCorps(Report::query())->whereIn('kind', $kind === null ? $kinds : [$kind]);
        if ($filter !== 'all') {
            $query->where('status', $filter === 'closed' ? '=' : '!=', Report::STATUS_CLOSED);
        }
        $reports = $query->orderByDesc('awaiting_hr')->orderByDesc('updated_at')->orderByDesc('id')->paginate(30);

        return view('hr-manager::reports.index', [
            'reports'      => $reports,
            'ownId'        => (int) auth()->id(),
            'names'        => $service->names($reports->items()),
            'corporations' => $area->corporationNames(array_map(fn ($r) => $r->corporation_id, $reports->items())),
            'kinds'        => $kinds,
            'kind'         => $kind,
            'filter'       => $filter,
            'pageTabs'     => $this->requestTabs('reports'),
        ]);
    }

    public function show(int $id, ReportService $service, MemberAreaService $area, TimelineService $history)
    {
        $report = $this->report($id);
        // What the handlers wrote about it is not for the one who sent it. They
        // stay on this side all the same: whoever follows the link in a Discord
        // message would take their own My Corp page for a wrong link.
        if ($this->isOwn($report)) {
            return redirect()->route('hr-manager.reports.index', $report->isClosed() ? ['show' => 'closed'] : [])
                ->with('own_report', ['id' => $report->id, 'subject' => $report->subject]);
        }
        $messages = $service->messagesForHandler($report, (int) auth()->id());
        $timeline = $service->history($report);

        return view('hr-manager::reports.show', [
            'report'          => $report,
            'messages'        => $messages,
            'names'           => $service->names([$report], $messages),
            'timeline'        => $timeline,
            'timelineNames'   => $history->names($timeline),
            'corporationName' => $area->corporationNames([$report->corporation_id])[$report->corporation_id] ?? ('#' . $report->corporation_id),
        ]);
    }

    public function write(Request $request, int $id, ReportService $service)
    {
        $report = $this->handled($id);
        $visibility = $request->input('visibility');
        $problem = $service->write($report, (int) auth()->id(), $request->input('body'), $visibility);

        return $this->back($report, $problem, $problem === null ? 'saved_' . $visibility : '');
    }

    /**
     * The reason is sent as "why", not "reason": the activity log copies a
     * field of that name, and it is read by people who may not open this report.
     */
    public function setStatus(Request $request, int $id, ReportService $service)
    {
        $report = $this->handled($id);
        $problem = $service->setStatus($report, (int) auth()->id(), $request->input('status'), $request->input('why'));

        return $this->back($report, $problem, 'saved_status');
    }

    private function back(Report $report, ?string $problem, string $done)
    {
        $back = redirect()->route('hr-manager.reports.show', $report->id);

        return $problem === null
            ? $back->with('success', trans('hr-manager::reports.' . $done))
            : $back->withInput()->with('error', trans('hr-manager::reports.' . $problem, [
                'n' => $problem === 'reason_too_long' ? ReportService::MAX_REASON : ReportService::MAX_BODY,
            ]));
    }

    public function destroy(int $id, ReportService $service)
    {
        $service->delete($this->handled($id));

        return redirect()->route('hr-manager.reports.index')->with('success', trans('hr-manager::reports.deleted'));
    }

    /**
     * One this person may read. An incident is a 404 for anybody who may not,
     * so that its existence is not given away by trying numbers.
     */
    private function report(int $id): Report
    {
        $report = Report::find($id);
        abort_if($report === null || !in_array($report->kind, ReportService::kindsFor(auth()->user()), true), 404);
        $this->assertCanAccessCorp($report->corporation_id);

        return $report;
    }

    /** One this person may also answer, move on or delete. */
    private function handled(int $id): Report
    {
        $report = $this->report($id);
        abort_if($this->isOwn($report), 403, 'You sent this report yourself, so somebody else handles it.');

        return $report;
    }

    private function isOwn(Report $report): bool
    {
        return $report->user_id === (int) auth()->id();
    }
}
