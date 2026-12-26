<?php

namespace HrManager\Http\Controllers;

use Carbon\Carbon;
use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\BlacklistProposal;
use HrManager\Models\WatchlistEntry;
use HrManager\Services\AuditService;
use HrManager\Services\BlacklistProposalService;
use HrManager\Services\IntelService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * One proposal for the blacklist: made by a recruiter, decided by somebody
 * else. The list is a tab of the Watchlist, in WatchlistController.
 */
class BlacklistProposalController extends Controller
{
    use ScopesCorporationAccess;

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(app(BlacklistProposalService::class)->available(), 503, 'The blacklist proposal table is missing: restart SeAT to run the pending migration.');

            return $next($request);
        });
    }

    public function store(Request $request, BlacklistProposalService $service)
    {
        abort_unless(BlacklistProposalService::mayPropose($request->user()), 403);
        $corporationId = $this->corporationFrom($request);

        $done = $service->propose((int) auth()->id(), [
            'one_player'     => $request->input('about') !== 'several',
            'main'           => $request->input('main'),
            'others'         => $request->input('others'),
            'corporation_id' => $corporationId,
            'severity'       => $request->input('severity'),
            'reason'         => $request->input('reason'),
        ], $this->getAllowedCorpIds());
        if ($done['problem'] !== null) {
            return redirect()->route('hr-manager.watchlist.index', ['list_type' => 'proposals'])->withInput()->with('error', $this->problem($done['problem'], $done['names']));
        }

        $this->log('proposals.store', 'Proposed characters for the blacklist', $done['proposal']);
        $says = trans('hr-manager::proposals.sent');
        if (!empty($done['skipped'])) {
            $says .= ' ' . trans('hr-manager::proposals.left_out', ['names' => implode(', ', $done['skipped'])]);
        }

        return redirect()->route('hr-manager.watchlist.index', ['list_type' => 'proposals'])->with('success', $says);
    }

    public function show(int $id, BlacklistProposalService $service, NameResolutionService $resolver)
    {
        $proposal = $this->proposal($id);
        $userId = (int) auth()->id();
        $own = $proposal->user_id === $userId;
        $decides = BlacklistProposalService::mayDecide(auth()->user());
        $deciding = $decides && !$own && $proposal->isWaiting();
        if ($own) {
            $service->markRead($userId);
        }

        $review = $deciding ? $service->review($proposal) : null;
        $corporationIds = [$proposal->corporation_id];
        foreach (array_merge($review['proposed'] ?? [], $review['known'] ?? []) as $c) {
            $corporationIds[] = $c['corporation_id'];
        }

        return view('hr-manager::watchlist.proposal', [
            'p'            => $proposal,
            'own'          => $own,
            'decides'      => $decides,
            'deciding'     => $deciding,
            'review'       => $review,
            'names'        => $resolver->getCharacterNames(array_values(array_filter([$proposal->main_character_id, $proposal->handled_by_character_id]))),
            'corporations' => array_map(fn ($e) => $e['name'], $resolver->resolveEntityNames(array_values(array_unique(array_filter($corporationIds))))),
            'picker'       => $deciding ? $this->corporationsToPick($proposal) : [],
            'dossiers'     => $this->dossiers(array_keys($review ? $review['proposed'] + $review['known'] : $proposal->proposed() + $proposal->listed())),
        ]);
    }

    public function approve(Request $request, int $id, BlacklistProposalService $service)
    {
        $proposal = $this->toDecide($id);
        $request->validate([
            'severity'   => 'required|in:' . implode(',', BlacklistProposalService::SEVERITIES),
            'expires_at' => 'nullable|date|after:today',
        ]);
        $corporationId = $this->corporationFrom($request);

        $problem = $service->approve($proposal, (int) auth()->id(), [
            'characters'     => (array) $request->input('characters'),
            'corporation_id' => $corporationId,
            'severity'       => $request->input('severity'),
            'reason'         => $request->input('reason'),
            'answer'         => $request->input('answer'),
            'expires_at'     => $request->filled('expires_at') ? Carbon::parse($request->input('expires_at')) : null,
        ]);
        if ($problem !== null) {
            return redirect()->back()->withInput()->with('error', $this->problem($problem));
        }

        $listed = $proposal->listed();
        $this->log('proposals.approve', 'Added ' . implode(', ', $listed) . ' to blacklist, as proposed', $proposal, [
            'severity'             => $request->input('severity'),
            'scope_corporation_id' => $corporationId,
        ]);

        return redirect()->route('hr-manager.proposals.show', $id)
            ->with('success', trans_choice('hr-manager::proposals.saved_approved', count($listed), ['n' => count($listed)]));
    }

    public function decline(Request $request, int $id, BlacklistProposalService $service)
    {
        $proposal = $this->toDecide($id);
        $problem = $service->decline($proposal, (int) auth()->id(), $request->input('answer'));
        if ($problem !== null) {
            return redirect()->back()->withInput()->with('error', $this->problem($problem));
        }
        $this->log('proposals.decline', 'Declined a blacklist proposal', $proposal);

        return redirect()->route('hr-manager.proposals.show', $id)->with('success', trans('hr-manager::proposals.saved_declined'));
    }

    public function withdraw(int $id, BlacklistProposalService $service)
    {
        $proposal = $this->proposal($id);
        abort_unless($proposal->user_id === (int) auth()->id(), 403);
        $problem = $service->withdraw($proposal);
        if ($problem !== null) {
            return redirect()->back()->with('error', $this->problem($problem));
        }
        $this->log('proposals.withdraw', 'Withdrew a blacklist proposal', $proposal);

        return redirect()->route('hr-manager.watchlist.index', ['list_type' => 'proposals'])->with('success', trans('hr-manager::proposals.saved_withdrawn'));
    }

    /** One this person may read: their own, or any they could decide. */
    private function proposal(int $id): BlacklistProposal
    {
        $proposal = BlacklistProposal::find($id);
        abort_if($proposal === null, 404);
        if ($proposal->user_id === (int) auth()->id()) {
            return $proposal;
        }
        abort_unless(BlacklistProposalService::mayDecide(auth()->user()), 403);
        if ($proposal->corporation_id !== null) {
            $this->assertCanAccessCorp($proposal->corporation_id);
        }

        return $proposal;
    }

    private function toDecide(int $id): BlacklistProposal
    {
        abort_unless(BlacklistProposalService::mayDecide(auth()->user()), 403);

        return $this->proposal($id);
    }

    /** The corporation picked on the form, or null for every one. */
    private function corporationFrom(Request $request): ?int
    {
        if (!$request->filled('corporation_id')) {
            return null;
        }
        $id = (int) $request->input('corporation_id');
        $this->assertCanAccessCorp($id);

        return $id;
    }

    /**
     * Which of these characters have a dossier this person can open, and what
     * is in it. A link to one without anything in it would lead nowhere.
     *
     * @param array<int> $characterIds
     * @return array<int, array{notes: int, cleared: ?Carbon}> by character id
     */
    private function dossiers(array $characterIds): array
    {
        $user = auth()->user();
        if (!$user->can('hr-manager.recruiter')) {
            return [];
        }
        $allowed = $this->getAllowedCorpIds();
        $tier = $user->can('hr-manager.admin') ? 'admin' : ($user->can('hr-manager.director') ? 'director' : 'recruiter');

        $out = $tier === 'recruiter' ? [] : array_fill_keys($characterIds, ['notes' => 0, 'cleared' => null]);
        $entries = WatchlistEntry::whereIn('character_id', $characterIds)->where(function ($q) use ($allowed) {
            $q->where(fn ($g) => $g->whereNull('scope_corporation_id')->whereNull('scope_alliance_id'))->orWhereIn('scope_corporation_id', $allowed ?? []);
            if ($allowed === null) {
                $q->orWhereNotNull('scope_corporation_id')->orWhereNotNull('scope_alliance_id');
            }
        })->get();
        foreach ($entries as $entry) {
            $out[$entry->character_id] ??= ['notes' => 0, 'cleared' => null];
            if ($entry->list_type === WatchlistEntry::TYPE_BLACKLIST && $entry->status === WatchlistEntry::STATUS_CLEARED) {
                $out[$entry->character_id]['cleared'] = $entry->cleared_at;
            }
        }
        foreach (app(IntelService::class)->notesForCharacters($characterIds, (int) $user->id, $allowed, $tier) as $note) {
            $out[$note->character_id] ??= ['notes' => 0, 'cleared' => null];
            $out[$note->character_id]['notes']++;
        }

        return $out;
    }

    /** @return array<int, string> names by id, the one proposed always among them */
    private function corporationsToPick(BlacklistProposal $proposal): array
    {
        $proposed = array_filter([$proposal->corporation_id]);

        return $this->managedCorporations() + app(MemberAreaService::class)->corporationNames($proposed);
    }

    private function problem(string $key, string $names = ''): string
    {
        return trans('hr-manager::proposals.' . $key, ['names' => $names, 'n' => BlacklistProposalService::MAX_TEXT, 'most' => BlacklistProposalService::MAX_CHARACTERS]);
    }

    /**
     * Directors read the Activity Log and may not be among those who read
     * proposals, so it names nobody before they are on the blacklist.
     */
    private function log(string $action, string $summary, BlacklistProposal $proposal, array $context = []): void
    {
        app(AuditService::class)->action($action, AuditService::CAT_SECURITY, [
            'target_type'    => 'proposal',
            'target_id'      => (int) $proposal->id,
            'corporation_id' => $proposal->corporation_id,
            'summary'        => mb_substr($summary, 0, 250),
            'context'        => $context ?: null,
        ]);
    }
}
