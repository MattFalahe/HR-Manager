<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Models\Leave;
use HrManager\Services\LeaveService;
use HrManager\Services\NameResolutionService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Leave of absence, from the side of whoever answers the requests. Members ask
 * from the Leave tab of My Corp, in MyCorpController.
 */
class LeaveController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    private const FILTERS = ['open', 'closed', 'all'];

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(LeaveService::mayHandle($request->user()), 403);
            abort_unless(app(LeaveService::class)->available(), 503, 'The leave table is missing: restart SeAT to run the pending migration.');

            return $next($request);
        });
    }

    public function index(Request $request, LeaveService $service, NameResolutionService $resolver)
    {
        $filter = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'open';

        $query = $this->scopeToAllowedCorps(Leave::query());
        if ($filter === 'open') {
            // What needs an answer first, then who is away, then who will be.
            $query->whereIn('status', Leave::OPEN)
                ->orderByRaw("case status when 'new' then 0 when 'running' then 1 else 2 end")->orderBy('starts_on')->orderBy('id');
        } elseif ($filter === 'closed') {
            $query->whereNotIn('status', Leave::OPEN)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }
        $leaves = $query->paginate(30);

        $characterIds = [];
        $corporationIds = [];
        foreach ($leaves as $leave) {
            array_push($characterIds, $leave->main_character_id, $leave->handled_by_character_id);
            $corporationIds[] = $leave->corporation_id;
        }

        return view('hr-manager::leave.index', [
            'leaves'       => $leaves,
            'facts'        => $service->facts($leaves->items()),
            'filter'       => $filter,
            'pageTabs'     => $this->requestTabs('leave'),
            'ownId'        => (int) auth()->id(),
            'names'        => $resolver->getCharacterNames(array_values(array_unique(array_filter($characterIds)))),
            'corporations' => array_map(fn ($e) => $e['name'], $resolver->resolveEntityNames(array_values(array_unique($corporationIds)))),
        ]);
    }

    public function approve(Request $request, int $id, LeaveService $service)
    {
        $leave = $this->leave($id);
        $problem = $service->approve($leave, (int) auth()->id(), $request->input('answer'));

        return $this->done($problem, $leave->isRunning() ? 'saved_running' : 'saved_approved');
    }

    public function decline(Request $request, int $id, LeaveService $service)
    {
        return $this->done($service->decline($this->leave($id), (int) auth()->id(), $request->input('answer')), 'saved_declined');
    }

    public function stop(Request $request, int $id, LeaveService $service)
    {
        return $this->done($service->stop($this->leave($id), (int) auth()->id(), $request->input('answer')), 'saved_stopped');
    }

    private function leave(int $id): Leave
    {
        $leave = Leave::find($id);
        abort_if($leave === null, 404);
        $this->assertCanAccessCorp($leave->corporation_id);

        return $leave;
    }

    private function done(?string $problem, string $saved)
    {
        return $problem === null
            ? redirect()->back()->with('success', trans('hr-manager::leave.' . $saved))
            : redirect()->back()->withInput()->with('error', trans('hr-manager::leave.' . $problem, ['n' => LeaveService::MAX_TEXT]));
    }
}
