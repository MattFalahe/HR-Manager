<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\MemberArchive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Keeps a record of people after they leave.
 *
 * Today a departure erases someone from HR's view almost completely: the roster
 * row is deleted, and the player profile decides access from CURRENT corp
 * membership, so the moment their affiliation changes their whole file becomes
 * unreachable. The notes and history are still on disk; what is lost is any way
 * to reach them.
 *
 * Figures are FROZEN at departure rather than recomputed later, because the
 * source data does not reliably survive. Leavers often revoke their ESI token,
 * syncing stops, and their history can be pruned outright, so a total worked
 * out afterwards would quietly under-report with nothing to show it was
 * partial. Frozen, it is at least complete as of a date we can name.
 *
 * But whether someone IS a former member is derived, never stored. A stored
 * flag would need flipping on every rejoin and would eventually disagree with
 * the roster. Derived, a rejoin costs nothing: they reappear on the roster,
 * stop matching the query, and their archive row stays as the history of the
 * stint that ended.
 */
class MemberArchiveService
{
    /** How long after a purge was confirmed a departure still belongs to it. */
    private const KICK_WINDOW_DAYS = 7;

    /** How many people the list shows, the last to leave first. */
    public const LIST_LIMIT = 500;

    /** How many records without a name a search looks up: one ESI request. */
    private const NAMELESS_LIMIT = 1000;

    /**
     * Freeze one character's completed membership.
     *
     * Called from departure detection, so it runs within half an hour of the
     * actual leave. By then their affiliation has already flipped, which is how
     * we learn where they went; wallet and mining are keyed to the character
     * and still readable.
     *
     * The dates and destination come from CCP's public record when the caller
     * has them. SeAT keeps neither for somebody who never registered, and a
     * departure can be found long after it happened.
     */
    public function recordDeparture(
        int $characterId,
        int $corporationId,
        ?int $mainCharacterId = null,
        ?Carbon $leftAt = null,
        ?Carbon $joinedAt = null,
        ?int $destinationCorporationId = null
    ): bool {
        if (!Schema::hasTable('hr_manager_member_archives')) {
            return false;
        }

        try {
            $leftAt   = $leftAt ?? now();
            $recorded = $this->stintStart($characterId, $corporationId);
            // Whichever knows of the later stint: SeAT's copy stops updating
            // with the token, CCP's is up to a day old.
            $joinedAt = ($recorded && $joinedAt) ? $recorded->max($joinedAt) : ($recorded ?? $joinedAt);
            $userId   = $this->userIdFor($characterId);

            $destination = $this->destinationCorp($characterId, $corporationId, $destinationCorporationId);

            $archive = [
                'character_id'      => $characterId,
                'corporation_id'    => $corporationId,
                'character_name'    => $this->characterName($characterId),
                'user_id'           => $userId,
                'main_character_id' => $mainCharacterId,
                'joined_at'         => $joinedAt,
                'left_at'           => $leftAt,
                'days_in_corp'      => $joinedAt ? max(0, $joinedAt->diffInDays($leftAt)) : null,

                'destination_corporation_id'   => $destination['id'],
                'destination_corporation_name' => $destination['name'],
                'departure_type'               => $this->departureType($userId, $corporationId, $leftAt),

                'token_valid_at_departure' => $this->hasLiveToken($characterId),
                'source'                   => MemberArchive::SOURCE_RECORDED,
            ];

            $archive += $this->judgementsAtDeparture($userId, $corporationId);
            $archive += $this->contributionForStint($characterId, $corporationId, $joinedAt, $leftAt);
            $archive += $this->recordCounts($characterId, $userId);

            $this->writeStint($characterId, $corporationId, $joinedAt, $archive);

            return true;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] member archive failed for ' . $characterId . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Write the stint, updating the existing record when this is the same one.
     *
     * This used to be an updateOrCreate keyed on left_at, which is set to
     * now() a few lines earlier -- so the match condition held a fresh
     * timestamp on every call and could never find the previous row. It read
     * like a guard against double-filing a departure while being, in fact,
     * an unconditional insert.
     *
     * A stint is identified by when it STARTED, which does not move. When the
     * start cannot be dated (no corp history for the character) there is
     * nothing stable to match on, so a departure already recorded within the
     * last day is treated as the same one: re-running detection must not
     * produce a second record, and two genuine stints a day apart are not a
     * real scenario.
     */
    private function writeStint(int $characterId, int $corporationId, ?Carbon $joinedAt, array $archive): void
    {
        $existing = MemberArchive::where('character_id', $characterId)
            ->where('corporation_id', $corporationId)
            ->orderByDesc('left_at')
            ->first();

        $sameStint = false;
        if ($existing !== null) {
            if ($joinedAt !== null && $existing->joined_at !== null) {
                $sameStint = $existing->joined_at->equalTo($joinedAt);
            } elseif ($joinedAt === null && $existing->left_at !== null) {
                $sameStint = $existing->left_at->greaterThan(now()->subDay());
            }
        }

        if ($sameStint) {
            $existing->update($archive);
            return;
        }

        MemberArchive::create($archive);
    }

    /**
     * Former members of these corps, rolled up per human.
     *
     * Derived: a closed stint whose character is not on the roster now. Anyone
     * who rejoined drops out of this on their own, with nothing to update.
     *
     * The newest departures come first and the list stops at $limit people;
     * "cut" says that somebody was left off the end.
     *
     * @param array<int>|null $allowedCorps null = admin (all corps)
     * @return array{people: array<int, array<string, mixed>>, cut: bool}
     */
    public function formerMembers(?array $allowedCorps, ?string $search = null, int $limit = self::LIST_LIMIT): array
    {
        $nobody = ['people' => [], 'cut' => false];
        if (!Schema::hasTable('hr_manager_member_archives')) {
            return $nobody;
        }

        try {
            $query = MemberArchive::query()->orderByDesc('left_at');

            if ($allowedCorps !== null) {
                $query->whereIn('corporation_id', $allowedCorps ?: [0]);
            }

            if ($search !== null && trim($search) !== '') {
                $needle   = '%' . trim($search) . '%';
                $nameless = $this->namelessMatching(trim($search), $allowedCorps);
                $query->where(function ($q) use ($needle, $nameless) {
                    $q->where('character_name', 'like', $needle)
                      ->orWhere('character_id', 'like', $needle)
                      ->orWhereIn('character_id', $nameless);
                });
            }

            // Pull more than the display limit: rows collapse per human, so one
            // person with several alts would otherwise cost several slots.
            $rows = $query->limit($limit * 4 + 1)->get();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] former-member read failed: ' . $e->getMessage());
            return $nobody;
        }

        if ($rows->isEmpty()) {
            return $nobody;
        }

        $onRoster = $this->currentRosterPairs($rows);
        $found    = $this->missingNames($rows);
        $resolver = app(NameResolutionService::class);

        $people = [];
        foreach ($rows as $row) {
            // Back in the corp: not a former member of it, whatever the archive
            // remembers. The row stays; it just does not belong on this list.
            if (isset($onRoster[$row->corporation_id . ':' . $row->character_id])) {
                continue;
            }

            $key   = $row->humanKey();
            $known = $resolver->isUsableName($row->character_name) ? $row->character_name : ($found[(int) $row->character_id] ?? null);
            $name  = $known ?? ('Character #' . $row->character_id);

            if (!isset($people[$key])) {
                $people[$key] = [
                    'key'             => $key,
                    'user_id'         => $row->user_id,
                    'display_name'    => $name,
                    'lead_character'  => (int) $row->character_id,
                    'characters'      => [],
                    'left_at'         => $row->left_at,
                    'corporation_ids' => [],
                    'days_in_corp'    => 0,
                    'wallet'          => 0.0,
                    'mining'          => 0.0,
                    'reconstructed'   => false,
                    'token_lost'      => false,
                    'was_blacklisted' => false,
                    'departure_type'  => $row->departure_type,
                ];
            }

            $people[$key]['characters'][] = [
                'character_id'   => (int) $row->character_id,
                'name'           => $name,
                'corporation_id' => (int) $row->corporation_id,
                'left_at'        => $row->left_at,
                'days_in_corp'   => $row->days_in_corp,
                'destination'    => $row->destination_corporation_name,
                'reconstructed'  => $row->isReconstructed(),
            ];

            $people[$key]['corporation_ids'][(int) $row->corporation_id] = (int) $row->corporation_id;

            // A person's tenure is their longest character's, not the sum: five
            // alts in the corp for a year is a year, not five.
            $people[$key]['days_in_corp'] = max($people[$key]['days_in_corp'], (int) $row->days_in_corp);
            $people[$key]['wallet']      += (float) $row->wallet_contributed;
            $people[$key]['mining']      += (float) $row->mining_contributed;

            // The most recent departure across their characters heads the row.
            if ($row->left_at && (!$people[$key]['left_at'] || $row->left_at->greaterThan($people[$key]['left_at']))) {
                $people[$key]['left_at']        = $row->left_at;
                $people[$key]['display_name']   = $known ?? $people[$key]['display_name'];
                $people[$key]['lead_character'] = (int) $row->character_id;
                $people[$key]['departure_type'] = $row->departure_type;
            }

            $people[$key]['reconstructed']   = $people[$key]['reconstructed'] || $row->isReconstructed();
            $people[$key]['token_lost']      = $people[$key]['token_lost'] || !$row->token_valid_at_departure;
            $people[$key]['was_blacklisted'] = $people[$key]['was_blacklisted'] || $row->was_blacklisted;
        }

        // A nominated main is a better label than whichever alt left last.
        // Resolved for every person in one query: asking per row cost a query
        // each, and this page shows up to 500 of them.
        $mainNames = $this->mainNamesForUsers(
            array_values(array_filter(array_column($people, 'user_id')))
        );

        foreach ($people as $key => $person) {
            if ($person['user_id'] && isset($mainNames[(int) $person['user_id']])) {
                $people[$key]['display_name'] = $mainNames[(int) $person['user_id']];
            }
            $people[$key]['corporation_ids'] = array_values($person['corporation_ids']);
        }

        $people = array_values($people);
        usort($people, function ($a, $b) {
            $at = $a['left_at'] ? $a['left_at']->getTimestamp() : 0;
            $bt = $b['left_at'] ? $b['left_at']->getTimestamp() : 0;

            return $bt <=> $at;
        });

        return [
            'people' => array_slice($people, 0, $limit),
            'cut'    => count($people) > $limit || $rows->count() > $limit * 4,
        ];
    }

    /**
     * The corp picker on Former Members: what it offers this viewer, and which
     * corps the list then covers.
     *
     * It opens on the corps HR is used for. Leavers are recorded for every corp
     * SeAT has a member list for, and one big corp nobody here runs is enough
     * to push everybody else off the end of the list.
     *
     * @param array<int>|null $allowedCorps null = admin (all corps)
     * @param string|null     $asked        a corporation ID, 'used', 'all', or nothing picked yet
     * @return array{choice: string, corporations: array<int>|null, used: array<int>, others: array<int>, elsewhere: int}
     *         elsewhere: how many corps with a record the choice leaves out
     */
    public function corporationPicker(?array $allowedCorps, ?string $asked = null): array
    {
        $used = app(MembershipChangeService::class)->corporationsInUse();
        if ($allowedCorps !== null) {
            $used = array_values(array_intersect($used, $allowedCorps));
        }
        $recorded = $this->recordedCorporations($allowedCorps);
        $others   = array_values(array_diff($recorded, $used));

        $choice = (string) $asked;
        if (ctype_digit($choice) && (int) $choice > 0) {
            // A corp with no records is still what they asked for, and the
            // picker has to be able to show it as the one that is picked.
            if (!in_array((int) $choice, array_merge($used, $others), true)) {
                $others[] = (int) $choice;
            }
        } elseif ($choice !== 'all' && ($choice !== 'used' || count($used) < 2)) {
            $choice = match (count($used)) {
                0       => 'all',
                1       => (string) $used[0],
                default => 'used',
            };
        }

        $corporations = match ($choice) {
            'all'   => $allowedCorps,
            'used'  => $used,
            default => [(int) $choice],
        };

        return [
            'choice'       => $choice,
            'corporations' => $corporations,
            'used'         => $used,
            'others'       => $others,
            'elsewhere'    => $choice === 'all' ? 0 : count(array_diff($recorded, $corporations)),
        ];
    }

    /**
     * @param array<int>|null $allowedCorps
     * @return array<int> corps somebody has a record in
     */
    private function recordedCorporations(?array $allowedCorps): array
    {
        if (!Schema::hasTable('hr_manager_member_archives')) {
            return [];
        }

        $query = DB::table('hr_manager_member_archives');
        if ($allowedCorps !== null) {
            $query->whereIn('corporation_id', $allowedCorps ?: [0]);
        }

        return $query->distinct()->pluck('corporation_id')->map(fn ($c) => (int) $c)->all();
    }

    /**
     * Names for the records that were taken without one.
     *
     * Asked for when the page is read and never written into the record, which
     * stays as it was taken. The resolver keeps what it finds in SeAT's own
     * name cache, so each character is looked up outside SeAT once.
     *
     * @return array<int, string> character_id => name, only for those found
     */
    private function missingNames($rows): array
    {
        $resolver = app(NameResolutionService::class);

        $ids = [];
        foreach ($rows as $row) {
            if (!$resolver->isUsableName($row->character_name)) {
                $ids[(int) $row->character_id] = (int) $row->character_id;
            }
        }

        try {
            return $ids === [] ? [] : $resolver->getCharacterNames(array_values($ids));
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] former-member name lookup failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Characters recorded without a name whose name matches a search. The
     * table cannot be asked for a name it does not hold.
     *
     * @param array<int>|null $allowedCorps
     * @return array<int>
     */
    private function namelessMatching(string $search, ?array $allowedCorps): array
    {
        $query = MemberArchive::query()->where(function ($q) {
            $q->whereNull('character_name')->orWhereIn('character_name', ['', 'Unknown']);
        });

        if ($allowedCorps !== null) {
            $query->whereIn('corporation_id', $allowedCorps ?: [0]);
        }

        $rows = $query->orderByDesc('left_at')->limit(self::NAMELESS_LIMIT)->get(['character_id', 'character_name']);

        return array_keys(array_filter(
            $this->missingNames($rows),
            fn (string $name) => mb_stripos($name, $search) !== false
        ));
    }

    /**
     * Every archived stint for one human, for the detail page.
     *
     * @param array<int>|null $allowedCorps
     */
    public function stintsForHuman(string $humanKey, ?array $allowedCorps)
    {
        if (!Schema::hasTable('hr_manager_member_archives')) {
            return collect();
        }

        [$kind, $value] = array_pad(explode(':', $humanKey, 2), 2, null);
        if (!in_array($kind, ['user', 'main', 'char'], true) || !ctype_digit((string) $value)) {
            return collect();
        }

        try {
            $query = MemberArchive::query();

            if ($kind === 'user') {
                $query->where('user_id', (int) $value);
            } elseif ($kind === 'main') {
                $query->whereNull('user_id')->where('main_character_id', (int) $value);
            } else {
                $query->whereNull('user_id')->whereNull('main_character_id')->where('character_id', (int) $value);
            }

            if ($allowedCorps !== null) {
                $query->whereIn('corporation_id', $allowedCorps ?: [0]);
            }

            return $query->orderByDesc('left_at')->get();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] former-member stint read failed: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * Which (corp, character) pairs are on a roster right now.
     *
     * One query for the whole page rather than a check per row. HR's own member
     * list counts as a roster, for a corp SeAT has none for, and anyone recorded
     * leaving since is off it whatever SeAT's copy still says.
     *
     * @return array<string, true>
     */
    private function currentRosterPairs($rows): array
    {
        $charIds = $rows->pluck('character_id')->map(fn ($c) => (int) $c)->unique()->values()->all();
        if (empty($charIds)) {
            return [];
        }

        $out = [];
        foreach (['corporation_members', 'corporation_member_trackings', 'hr_manager_corp_members'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            try {
                foreach (array_chunk($charIds, 1000) as $chunk) {
                    foreach (DB::table($table)->whereIn('character_id', $chunk)->get(['corporation_id', 'character_id']) as $r) {
                        $out[(int) $r->corporation_id . ':' . (int) $r->character_id] = true;
                    }
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        $presence = app(CorpPresenceService::class);
        foreach ($rows->pluck('corporation_id')->map(fn ($c) => (int) $c)->unique() as $corpId) {
            foreach ($presence->departedIds($corpId) as $characterId) {
                unset($out[$corpId . ':' . $characterId]);
            }
        }

        return $out;
    }

    // -----------------------------------------------------------------
    // Snapshot pieces
    // -----------------------------------------------------------------

    /** Start of the character's most recent stint in this corp. */
    private function stintStart(int $characterId, int $corporationId): ?Carbon
    {
        if (!Schema::hasTable('character_corporation_histories')) {
            return null;
        }

        try {
            $row = DB::table('character_corporation_histories')
                ->where('character_id', $characterId)
                ->where('corporation_id', $corporationId)
                ->orderByDesc('start_date')
                ->first(['start_date']);

            return ($row && $row->start_date) ? Carbon::parse($row->start_date) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Where they went. Unless the caller already knows, read from affiliation,
     * which by the time departure detection runs has usually been updated to
     * their new corp.
     *
     * @return array{id:?int, name:?string}
     */
    private function destinationCorp(int $characterId, int $fromCorporationId, ?int $knownCorporationId = null): array
    {
        try {
            $corpId = $knownCorporationId ?? DB::table('character_affiliations')
                ->where('character_id', $characterId)
                ->value('corporation_id');

            $corpId = $corpId ? (int) $corpId : null;
            if (!$corpId || $corpId === $fromCorporationId) {
                return ['id' => null, 'name' => null];
            }

            $name = null;
            if (Schema::hasTable('corporation_infos')) {
                $name = DB::table('corporation_infos')->where('corporation_id', $corpId)->value('name');
            }
            // SeAT only holds the corps its own characters have been in.
            $name = $name ?: (app(NameResolutionService::class)->resolveEntityNames([$corpId])[$corpId]['name'] ?? null);

            return ['id' => $corpId, 'name' => $name ? (string) $name : null];
        } catch (\Throwable $e) {
            return ['id' => null, 'name' => null];
        }
    }

    /**
     * Did they leave, or were they made to?
     *
     * Read from the purge record rather than guessed: a member who was marked
     * for purge and then departed was removed, and a record calling that a
     * resignation would misrepresent both the member and the corp.
     */
    private function departureType(?int $userId, int $corporationId, Carbon $leftAt): string
    {
        if ($userId === null || !Schema::hasTable('hr_manager_player_status')) {
            return MemberArchive::DEPARTURE_UNKNOWN;
        }

        try {
            $status = DB::table('hr_manager_player_status')
                ->where('user_id', $userId)
                ->where('corporation_id', $corporationId)
                ->first(['id', 'status']);

            if ($status && $status->status === \HrManager\Models\PlayerStatus::STATUS_MARKED_FOR_PURGE) {
                return MemberArchive::DEPARTURE_PURGED;
            }

            // A completed purge closes the record rather than setting a
            // 'purged' status, and it can be closed before the departure is
            // noticed here: by a director confirming the kick, or by the purge
            // board. Its last reminder row says when.
            if ($status && Schema::hasTable('hr_manager_purge_reminders')
                && DB::table('hr_manager_purge_reminders')
                    ->where('player_status_id', $status->id)
                    ->where('milestone', \HrManager\Models\PurgeReminder::MILESTONE_EXECUTED)
                    ->where('dispatched_at', '>=', $leftAt->copy()->subDays(self::KICK_WINDOW_DAYS))
                    ->exists()) {
                return MemberArchive::DEPARTURE_PURGED;
            }
        } catch (\Throwable $e) {
            return MemberArchive::DEPARTURE_UNKNOWN;
        }

        return MemberArchive::DEPARTURE_RESIGNED;
    }

    /**
     * Tier and classification as they stood.
     *
     * These are what make the snapshot worth taking: recomputed later,
     * days-inactive keeps rising and everyone historical reads as dead weight
     * however good they actually were.
     *
     * @return array<string, mixed>
     */
    private function judgementsAtDeparture(?int $userId, int $corporationId): array
    {
        $out = [
            'tier_at_departure'           => null,
            'classification_at_departure' => null,
            'days_inactive_at_departure'  => null,
        ];

        if ($userId === null || !Schema::hasTable('hr_manager_player_classifications')) {
            return $out;
        }

        try {
            $row = DB::table('hr_manager_player_classifications')
                ->where('user_id', $userId)
                ->where('corporation_id', $corporationId)
                ->first();

            if ($row) {
                $out['tier_at_departure'] = isset($row->tier_level) ? (string) $row->tier_level : null;
                // The classifier's column is `category` (active / at_risk /
                // inactive / dead_weight).
                $out['classification_at_departure'] = $row->category ?? null;
                $out['days_inactive_at_departure']  = isset($row->days_inactive) ? (int) $row->days_inactive : null;
            }
        } catch (\Throwable $e) {
            // A missing judgement is not worth failing the whole archive over.
            Log::debug('[HR Manager] archive classification read failed: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Wallet and mining over this stint only, so the figure means "contributed
     * while a member" rather than "ever". ISK sent to other characters carries
     * the same ref type as ISK sent to the corp, so it goes by who received it.
     *
     * mining_contributed is ore UNITS, not ISK, from Mining Manager's ledger
     * or SeAT's own where Mining Manager is not installed. Both
     * record what was pulled out of the rock, and converting to value
     * would need prices from the day of each entry, which is exactly the sort
     * of after-the-fact reconstruction this record exists to avoid. The UI
     * labels it as units for the same reason.
     *
     * @return array<string, mixed>
     */
    private function contributionForStint(int $characterId, int $corporationId, ?Carbon $from, Carbon $to): array
    {
        $out = ['wallet_contributed' => null, 'mining_contributed' => null, 'tax_compliance_pct' => null];

        try {
            if (Schema::hasTable('character_wallet_journals')) {
                $q = DB::table('character_wallet_journals')
                    ->where('character_id', $characterId)
                    ->where('amount', '<', 0)
                    ->where('second_party_id', $corporationId)
                    ->whereIn('ref_type', ['corporation_account_withdrawal', 'player_donation'])
                    ->where('date', '<=', $to);
                if ($from) {
                    $q->where('date', '>=', $from);
                }
                $out['wallet_contributed'] = abs((float) $q->sum('amount'));
            }
        } catch (\Throwable $e) {
            Log::debug('[HR Manager] archive wallet read failed: ' . $e->getMessage());
        }

        try {
            // A Mining Manager that was taken off can leave its table behind.
            if (!app(CrossPluginDataService::class)->readsMiningManager()) {
                $out['mining_contributed'] = app(SeatMiningService::class)->units($characterId, $from, $to);
            } else {
                $q = DB::table('mining_ledger')
                    ->where('character_id', $characterId)
                    ->whereNull('deleted_at')
                    ->where('date', '<=', $to);
                if ($from) {
                    $q->where('date', '>=', $from);
                }
                $out['mining_contributed'] = (float) $q->sum('quantity');
            }
        } catch (\Throwable $e) {
            Log::debug('[HR Manager] archive mining read failed: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * How much written record exists about them.
     *
     * Counts only. The notes and intel themselves are keyed to the character or
     * account and survive independently, so copying them here would duplicate
     * data that was never at risk.
     *
     * @return array<string, mixed>
     */
    private function recordCounts(int $characterId, ?int $userId): array
    {
        $out = ['note_count' => 0, 'intel_count' => 0, 'was_blacklisted' => false];

        try {
            if ($userId !== null && Schema::hasTable('hr_manager_notes')) {
                $out['note_count'] = (int) DB::table('hr_manager_notes')
                    ->where('noteable_type', 'player')
                    ->where('noteable_id', $userId)
                    ->whereNull('deleted_at')
                    ->count();
            }

            if (Schema::hasTable('hr_manager_intel_notes')) {
                $out['intel_count'] = (int) DB::table('hr_manager_intel_notes')
                    ->where('character_id', $characterId)->count();
            }

            if (Schema::hasTable('hr_manager_watchlist_entries')) {
                $out['was_blacklisted'] = DB::table('hr_manager_watchlist_entries')
                    ->where('character_id', $characterId)
                    ->where('list_type', 'blacklist')
                    ->exists();
            }
        } catch (\Throwable $e) {
            Log::debug('[HR Manager] archive count read failed: ' . $e->getMessage());
        }

        return $out;
    }

    // -----------------------------------------------------------------
    // Small lookups
    // -----------------------------------------------------------------

    private function userIdFor(int $characterId): ?int
    {
        try {
            // Query builder so a revoked (soft-deleted) token still resolves.
            // Somebody who dropped their key on the way out is still the same
            // human, and losing the account link would orphan their record.
            $id = DB::table('refresh_tokens')->where('character_id', $characterId)->value('user_id');

            return $id ? (int) $id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function hasLiveToken(int $characterId): bool
    {
        try {
            return DB::table('refresh_tokens')
                ->where('character_id', $characterId)
                ->whereNull('deleted_at')
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function characterName(int $characterId): ?string
    {
        try {
            // Not character_infos alone, which has no row for anyone who never
            // registered, nor for a leaver SeAT's data cleanup has got to. Some
            // of them were deleted, which is how they left.
            return app(NameResolutionService::class)->getCharacterName($characterId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Nominated main character names for many accounts at once.
     *
     * @param array<int> $userIds
     * @return array<int, string>
     */
    private function mainNamesForUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds), fn ($v) => $v > 0
        )));
        if (empty($userIds)) {
            return [];
        }

        $out = [];
        try {
            foreach (array_chunk($userIds, 1000) as $chunk) {
                $rows = DB::table('users')
                    ->join('character_infos as ci', 'ci.character_id', '=', 'users.main_character_id')
                    ->whereIn('users.id', $chunk)
                    ->get(['users.id', 'ci.name']);
                foreach ($rows as $r) {
                    if ($r->name) {
                        $out[(int) $r->id] = (string) $r->name;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('[HR Manager] main-name batch lookup failed: ' . $e->getMessage());
        }

        return $out;
    }
}
