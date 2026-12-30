<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Models\AltRequest;
use HrManager\Models\MembershipEvent;
use HrManager\Services\AltJoinService;
use HrManager\Services\AltRequestService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\WatchlistService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Alt invites, from the side of whoever sends them in EVE. Members ask from
 * the Characters tab of My Corp, in MyCorpController.
 */
class AltRequestController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    private const FILTERS = ['open', 'closed', 'all'];

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(AltRequestService::mayHandle($request->user()), 403);
            abort_unless(app(AltRequestService::class)->available(), 503, 'The alt request table is missing: restart SeAT to run the pending migration.');

            return $next($request);
        });
    }

    public function index(Request $request, AltRequestService $service, NameResolutionService $resolver, WatchlistService $watchlist, AltJoinService $joins)
    {
        $filter = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'open';
        $service->settleJoined();

        $query = $this->scopeToAllowedCorps(AltRequest::query());
        if ($filter === 'open') {
            // Whoever has waited longest comes first, before the ones that
            // only wait for the character to accept.
            $query->whereIn('status', AltRequest::OPEN)->orderByDesc('status')->orderBy('id');
        } elseif ($filter === 'closed') {
            $query->whereNotIn('status', AltRequest::OPEN)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }
        $requests = $query->paginate(30);

        $facts = $service->facts($requests->items());
        $characterIds = [];
        $corporationIds = [];
        foreach ($requests as $r) {
            array_push($characterIds, $r->character_id, $r->main_character_id, $r->handled_by_character_id);
            array_push($corporationIds, $r->corporation_id, $facts[$r->id]['corporation_id']);
        }

        // Alts that got in without a request: the ones to explain come with the
        // open list, and what was said about the others with the closed ones.
        $unexplained = $joins->available() && $filter !== 'closed' ? $joins->unexplained($this->getAllowedCorpIds())->get() : collect();
        $explained = $joins->available() && $filter !== 'open' ? $joins->explained($this->getAllowedCorpIds()) : collect();
        $invites = [];
        foreach ($unexplained as $event) {
            $invites[$event->id] = $joins->onRecord($event->corporation_id, $event->character_id);
            array_push($characterIds, $event->character_id, $event->main_character_id, $invites[$event->id]['by_character_id']);
            $corporationIds[] = $event->corporation_id;
        }
        $saidBy = $explained->isEmpty() ? [] : DB::table('users')
            ->whereIn('id', $explained->map(fn ($e) => $e->reviewed_by)->filter()->unique()->values()->all())->pluck('main_character_id', 'id')->all();
        foreach ($explained as $event) {
            array_push($characterIds, $event->character_id, $event->main_character_id, (int) ($saidBy[$event->reviewed_by] ?? 0));
            $corporationIds[] = $event->corporation_id;
        }

        return view('hr-manager::alt-requests.index', [
            'unexplained'  => $unexplained,
            'explained'    => $explained,
            'invites'      => $invites,
            'saidBy'       => $saidBy,
            'requests'     => $requests,
            'facts'        => $facts,
            'joined'       => $service->joinedAt($requests->items()),
            'filter'       => $filter,
            'pageTabs'     => $this->requestTabs('alts'),
            'names'        => $resolver->getCharacterNames(array_values(array_unique(array_filter($characterIds)))),
            'corporations' => array_map(fn ($e) => $e['name'], $resolver->resolveEntityNames(array_filter($corporationIds))),
            'blacklisted'  => $this->blacklisted($requests->items(), $watchlist),
        ]);
    }

    public function update(Request $request, int $id, AltRequestService $service)
    {
        $alt = AltRequest::find($id);
        abort_if($alt === null, 404);
        $this->assertCanAccessCorp($alt->corporation_id);

        $service->settleJoined();
        $problem = $service->answer($alt->refresh(), (int) auth()->id(), $request->input('status'), $request->input('answer'));

        return $problem === null
            ? redirect()->back()->with('success', trans('hr-manager::alts.saved_' . $alt->status))
            : redirect()->back()->with('error', trans('hr-manager::alts.' . $problem, ['n' => AltRequestService::MAX_TEXT]));
    }

    /** Who let in an alt that joined without a request. */
    public function explain(Request $request, int $id, AltJoinService $joins)
    {
        $event = $joins->available() ? MembershipEvent::find($id) : null;
        abort_if($event === null || $event->classification !== MembershipEvent::CLASS_ALT_NO_REQUEST, 404);
        $this->assertCanAccessCorp($event->corporation_id);

        $problem = $joins->explain($event, (int) auth()->id(), $request->boolean('mine'), $request->input('note'));

        return $problem === null
            ? redirect()->back()->with('success', trans('hr-manager::alts.said'))
            : redirect()->back()->withInput()->with('error', trans('hr-manager::alts.' . $problem, ['n' => AltJoinService::MAX_NOTE]));
    }

    /**
     * Blacklist entries on anybody's account who is asking, for the ones still
     * open. A member can be blacklisted after they joined.
     *
     * @return array<int, \HrManager\Models\WatchlistEntry> by request id
     */
    private function blacklisted(array $requests, WatchlistService $watchlist): array
    {
        $open = array_filter($requests, fn ($r) => $r->isOpen());
        if (empty($open)) {
            return [];
        }
        $alliances = DB::table('corporation_infos')->whereIn('corporation_id', array_unique(array_map(fn ($r) => $r->corporation_id, $open)))
            ->pluck('alliance_id', 'corporation_id');

        $out = [];
        foreach ($open as $r) {
            $entry = $watchlist->activeBlacklist($r->character_id, $this->getAllowedCorpIds(), $r->corporation_id, ((int) ($alliances[$r->corporation_id] ?? 0)) ?: null);
            if ($entry !== null) {
                $out[$r->id] = $entry;
            }
        }

        return $out;
    }
}
