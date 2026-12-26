<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Note;
use HrManager\Services\IntelService;
use HrManager\Services\MemberArchiveService;
use HrManager\Services\NameResolutionService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * People who used to be members.
 *
 * Deliberately its own surface rather than a filter on Players. The Members and
 * Players views are live rosters: every column on them (tier, token health,
 * days inactive) is a statement about somebody currently in the corp, and none
 * of it means anything for a person who left eighteen months ago. More
 * importantly the access rule is different -- those pages ask whether somebody
 * is in a corp you manage RIGHT NOW, which is exactly the question that stops
 * being answerable the moment they leave.
 *
 * Here, access comes from the archived stint's own corporation_id. A director
 * who could read somebody's file while they were a member can still read it
 * afterwards, and a director of a corp they were never in still cannot. That is
 * the same durable scoping intel notes use, and the reason intel survives a
 * departure when a player note does not.
 */
class FormerMemberController extends Controller
{
    use ScopesCorporationAccess;

    public function index(Request $request, MemberArchiveService $archives)
    {
        $allowedCorps = $this->getAllowedCorpIds();
        $search       = trim((string) $request->input('search', ''));

        $asked = $request->input('corporation_id');
        $asked = is_scalar($asked) ? trim((string) $asked) : '';
        if (ctype_digit($asked)) {
            $this->assertCanAccessCorp((int) $asked);
        }

        $picker = $archives->corporationPicker($allowedCorps, $asked);
        ['people' => $people, 'cut' => $cut] = $archives->formerMembers($picker['corporations'], $search ?: null);

        // Corp names for the picker and the badges. Only corps with a record,
        // not every corporation SeAT has ever resolved -- that list runs to
        // thousands and rendering against it is what blew the settings page.
        $corpIds = array_merge($picker['used'], $picker['others']);
        foreach ($people as $person) {
            foreach ($person['corporation_ids'] as $cid) {
                $corpIds[] = $cid;
            }
        }
        $corpNames = $this->corporationNames($corpIds);

        foreach (['used', 'others'] as $group) {
            usort($picker[$group], fn (int $a, int $b) => strcasecmp($corpNames[$a] ?? '~' . $a, $corpNames[$b] ?? '~' . $b));
        }

        $reconstructed = 0;
        foreach ($people as $person) {
            if ($person['reconstructed']) {
                $reconstructed++;
            }
        }

        return view('hr-manager::former-members.index', compact(
            'people', 'corpNames', 'search', 'reconstructed', 'picker', 'cut'
        ));
    }

    /**
     * One former member's frozen record.
     *
     * The archive holds figures. Everything else -- notes, intel, history -- is
     * read live from tables that were never at risk, so this page links to the
     * real records rather than keeping copies that could fall out of step.
     */
    public function show(Request $request, string $key, MemberArchiveService $archives)
    {
        $allowedCorps = $this->getAllowedCorpIds();

        $stints = $archives->stintsForHuman($key, $allowedCorps);
        if ($stints->isEmpty()) {
            abort(404, 'No archived membership you can see for that person.');
        }

        $characterIds = $stints->pluck('character_id')->map(fn ($c) => (int) $c)->unique()->values()->all();
        $userId       = $stints->first()->user_id;

        $resolver = app(NameResolutionService::class);
        $names    = $resolver->getCharacterNamesWithFallback($characterIds);

        $corpIds = $stints->pluck('corporation_id')->merge(
            $stints->pluck('destination_corporation_id')
        )->filter()->map(fn ($c) => (int) $c)->unique()->values()->all();

        $corpNames = $this->corporationNames($corpIds);

        $latest      = $stints->first();
        $displayName = $resolver->isUsableName($latest->character_name)
            ? $latest->character_name
            : ($names[$latest->character_id] ?? ('#' . $latest->character_id));

        // Notes are keyed to the ACCOUNT, so an unregistered member has none to
        // find. That is a fact about the record, not a failure to look.
        $notes = collect();
        if ($userId) {
            try {
                $notes = Note::where('noteable_type', 'player')
                    ->where('noteable_id', $userId)
                    ->orderByDesc('created_at')
                    ->get();
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] former-member note read failed: ' . $e->getMessage());
            }
        }

        $intelNotes = collect();
        try {
            $viewerTier = auth()->user()->can('hr-manager.admin') ? 'admin'
                : (auth()->user()->can('hr-manager.director') ? 'director' : 'recruiter');

            $intelNotes = app(IntelService::class)->notesForCharacters(
                $characterIds,
                (int) auth()->user()->id,
                $allowedCorps,
                $viewerTier
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] former-member intel read failed: ' . $e->getMessage());
        }

        $noteAuthorNames = [];
        $authorIds = $notes->pluck('author_id')->merge($intelNotes->pluck('author_id'))
            ->filter()->map(fn ($a) => (int) $a)->unique()->values()->all();
        if (!empty($authorIds)) {
            $noteAuthorNames = app(NameResolutionService::class)->getUserNames($authorIds);
        }

        return view('hr-manager::former-members.show', compact(
            'key', 'stints', 'displayName', 'names', 'corpNames',
            'notes', 'intelNotes', 'noteAuthorNames', 'userId', 'characterIds'
        ));
    }

    /**
     * SeAT only holds the corps its own characters have been in, and a leaver
     * can go anywhere.
     *
     * @param array<int> $corporationIds
     * @return array<int, string>
     */
    private function corporationNames(array $corporationIds): array
    {
        return array_map(
            fn (array $entity) => $entity['name'],
            app(NameResolutionService::class)->resolveEntityNames($corporationIds)
        );
    }
}
