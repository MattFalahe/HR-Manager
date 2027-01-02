<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\CorpMonth;
use HrManager\Models\MemberMonth;
use HrManager\Models\MemberSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Builds the month-by-month figures behind the members' page and the numbers
 * shown above a survey.
 *
 * Runs once a day per account and writes rows that pages only read, so a page
 * never sums anybody's history while it loads. Each pass works out the last few
 * months again, which is as far back as late killmails and journal entries
 * reach.
 *
 * A month older than that is finished, and this table is the record of it: SeAT
 * may have lost what it was made from, and prices have moved since. So it is
 * never worked out afresh. A character new to the account adds its own past to
 * it, and nothing else touches it. Nothing is deleted when somebody leaves, so
 * they go on from where they were if they come back.
 *
 * Ratting is Ratting Manager's figure and mining is Mining Manager's wherever
 * they have one, so a member reads the same here as in those plugins. SeAT's
 * own data fills in the rest, and is all there is with no other plugin
 * installed.
 *
 * Kills and losses go by the corporation recorded on the killmail, and Ratting
 * Manager says which corporation it counted the ratting for. PvE ISK from the
 * wallet and mining go by the character's corporation history, because the
 * wallet journal and the mining ledger do not say which corporation a
 * character was in at the time.
 */
class MemberStatsService
{
    /** Wallet entries that are a character's own PvE income. */
    public const PVE_REF_TYPES = [
        'bounty_prizes',
        'ess_escrow_transfer',
        ...self::MISSION_REF_TYPES,
    ];

    /** The ones Ratting Manager does not count, so they are the wallet's either way. */
    private const MISSION_REF_TYPES = ['agent_mission_reward', 'agent_mission_time_bonus_reward'];

    /** What a month keeps besides its columns, with nothing in it. */
    private const NO_DETAILS = [
        'biggest_kill' => null, 'worst_loss' => null, 'first_kill_at' => null,
        'pve_systems' => [], 'mining_systems' => [],
        'corp_cut' => 0.0, 'characters' => [], 'plugins' => [],
    ];

    /** What each character of the account did, in details.characters. A figure that is not there is 0. */
    private const CHARACTER_FIELDS = ['kills', 'final_blows', 'losses', 'pve_isk', 'corp_cut', 'mined_m3', 'mined_isk'];

    /** The current month and the two before it are rebuilt on every pass. Older ones are finished. */
    public const RECENT_MONTHS = 3;

    /** As far back as Ratting Manager names who ratted for a corporation. */
    private const RATTERS_FROM_MONTHS = 12;

    /** An account built more recently than this is left for the next pass. */
    public const REFRESH_AFTER_HOURS = 20;

    /** How many systems each month keeps, per kind, for "where you flew". */
    private const SYSTEMS_KEPT = 10;

    private const CAPSULE_GROUP_ID = 29;

    /** @var array<int, int>|null character => the account whose finished months count it */
    private ?array $countedBy = null;

    /** False until the migrations have run: without the column, finished months would count an alt twice. */
    public function available(): bool
    {
        foreach (['hr_manager_member_months', 'hr_manager_member_summaries', 'hr_manager_corp_months', 'refresh_tokens', 'character_affiliations'] as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return Schema::hasColumn('hr_manager_member_summaries', 'counted_history');
    }

    /**
     * One pass. Accounts not built for the longest go first, so a pass cut
     * short by its time budget is picked up where it stopped.
     *
     * @param bool $again also look at finished months again, for anything SeAT has found since
     * @return array{available:bool, corporations:int, accounts:int, built:int, full:int, skipped:int, stopped:bool, corp_months:int, failed:int}
     */
    public function run(bool $again = false, ?int $onlyUser = null, int $budgetSeconds = 300, bool $force = false): array
    {
        $result = ['available' => false, 'corporations' => 0, 'accounts' => 0, 'built' => 0, 'full' => 0,
            'skipped' => 0, 'stopped' => false, 'corp_months' => 0, 'failed' => 0];

        if (!$this->available()) {
            return $result;
        }
        $result['available'] = true;

        $corporations = app(MembershipChangeService::class)->monitoredCorporations();
        $result['corporations'] = count($corporations);
        if (empty($corporations)) {
            return $result;
        }

        $accounts = $this->memberAccounts($corporations, $onlyUser);
        $leavers = $this->leavers(array_keys($accounts), $corporations, $onlyUser);
        $accounts += $leavers;
        $result['accounts'] = count($accounts);

        // Whoever is still in goes first: they are the ones who look.
        $lastBuilt = MemberSummary::whereIn('user_id', array_keys($accounts))
            ->pluck('computed_at', 'user_id')->all();
        $turn = fn ($userId) => (isset($leavers[$userId]) ? '1' : '0') . ($lastBuilt[$userId] ?? '');
        uksort($accounts, fn ($a, $b) => strcmp($turn($a), $turn($b)));

        $fresh = Carbon::now()->subHours(self::REFRESH_AFTER_HOURS);
        $started = microtime(true);
        $touched = [];
        $this->countedBy = null;

        foreach ($accounts as $userId => $characterIds) {
            if (!$force && $onlyUser === null && isset($lastBuilt[$userId]) && Carbon::parse($lastBuilt[$userId])->gt($fresh)) {
                $result['skipped']++;
                continue;
            }
            if (microtime(true) - $started > $budgetSeconds) {
                $result['stopped'] = true;
                break;
            }

            try {
                $built = $this->buildAccount((int) $userId, $characterIds, $corporations, $again);
                $result['built']++;
                if ($built['first']) {
                    $result['full']++;
                }
                foreach ($built['corporations'] as $corporationId) {
                    $touched[$corporationId] = true;
                }
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::warning("[HR Manager] member stats failed for user {$userId}: " . $e->getMessage());
            }
        }

        foreach ($corporations as $corporationId) {
            $stale = !CorpMonth::where('corporation_id', $corporationId)->where('computed_at', '>', $fresh)->exists();
            if (!$force && !$again && !isset($touched[$corporationId]) && !$stale) {
                continue;
            }
            try {
                $result['corp_months'] += $this->buildCorporation((int) $corporationId, $again);
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::warning("[HR Manager] corp stats failed for corporation {$corporationId}: " . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Every account with a character in a corporation HR looks after, with
     * all of that account's characters. A revoked token still belongs to the
     * person, so its character's past still counts.
     *
     * @return array<int, array<int>> user id => character ids
     */
    public function memberAccounts(array $corporations, ?int $onlyUser = null): array
    {
        $users = DB::table('refresh_tokens as rt')
            ->join('character_affiliations as ca', 'ca.character_id', '=', 'rt.character_id')
            ->whereIn('ca.corporation_id', $corporations)
            ->when($onlyUser !== null, fn ($q) => $q->where('rt.user_id', $onlyUser))
            ->distinct()
            ->pluck('rt.user_id')
            ->map(fn ($u) => (int) $u)
            ->all();

        $accounts = [];
        foreach (DB::table('refresh_tokens')->whereIn('user_id', $users)->get(['user_id', 'character_id']) as $row) {
            $accounts[(int) $row->user_id][] = (int) $row->character_id;
        }

        return $accounts;
    }

    /**
     * Accounts in none of these corporations any more that HR still has
     * something to count for. There are two kinds:
     *
     * - Somebody it has counted whose character moved since the open months
     *   began. What they did between the last pass and leaving, and killmails
     *   that turn up late, still belong in their months.
     * - Somebody who was in a corporation it has not counted them for, because
     *   they left before HR began. Once is enough: nothing is added later.
     *
     * @param  int[] $members the accounts that are still in
     * @return array<int, array<int>> user id => character ids
     */
    private function leavers(array $members, array $corporations, ?int $onlyUser): array
    {
        if (!Schema::hasTable('character_corporation_histories')) {
            return [];
        }
        $counted = [];
        foreach (MemberSummary::whereNotNull('counted_history')->get(['user_id', 'counted_history']) as $row) {
            $counted[(int) $row->user_id] = array_flip($row->counted_history['corporations'] ?? []);
        }

        $members = array_flip($members);
        $accounts = $owner = [];
        foreach (DB::table('refresh_tokens')->when($onlyUser !== null, fn ($q) => $q->where('user_id', $onlyUser))->get(['user_id', 'character_id']) as $row) {
            if (!isset($members[(int) $row->user_id])) {
                $accounts[(int) $row->user_id][] = (int) $row->character_id;
                $owner[(int) $row->character_id] = (int) $row->user_id;
            }
        }

        $due = [];
        foreach (array_chunk(array_keys($owner), 1000) as $chunk) {
            $moved = DB::table('character_corporation_histories')->whereIn('character_id', $chunk)
                ->where('start_date', '>=', self::openFrom(null)->toDateTimeString())->pluck('character_id');
            foreach ($moved as $characterId) {
                if (isset($counted[$owner[(int) $characterId]])) {
                    $due[$owner[(int) $characterId]] = true;
                }
            }
            $were = DB::table('character_corporation_histories')->whereIn('character_id', $chunk)
                ->whereIn('corporation_id', $corporations)->get(['character_id', 'corporation_id']);
            foreach ($were as $row) {
                if (!isset($counted[$owner[(int) $row->character_id]][(int) $row->corporation_id])) {
                    $due[$owner[(int) $row->character_id]] = true;
                }
            }
        }

        return array_intersect_key($accounts, $due);
    }

    /**
     * The first month that is still open, or was at the last pass. Counted from
     * the last pass, so that months which went by while SeAT was off, or while
     * somebody was in another corporation, are still caught up.
     */
    public static function openFrom($lastPass): Carbon
    {
        $now = Carbon::now();
        $last = $lastPass === null ? $now : Carbon::parse($lastPass);

        return ($last->lt($now) ? $last->copy() : $now)->startOfMonth()->subMonths(self::RECENT_MONTHS - 1);
    }

    /**
     * Bring one account's months up to date.
     *
     * @return array{first:bool, corporations:array<int>}
     */
    public function buildAccount(int $userId, array $characterIds, array $corporations, bool $again = false): array
    {
        $characterIds = array_values(array_unique(array_map('intval', $characterIds)));
        sort($characterIds);
        $corporations = array_values(array_map('intval', $corporations));
        $hash = hash('sha256', implode(',', $characterIds));

        $summary = MemberSummary::where('user_id', $userId)->first() ?? new MemberSummary(['user_id' => $userId]);
        $counted = $summary->counted_history;
        if ($counted === null && $summary->full_build_at !== null && $summary->characters_hash === $hash) {
            // Built before HR kept count, by these same characters.
            $counted = ['characters' => $characterIds, 'corporations' => $corporations];
        }
        $first = $counted === null;
        $counted ??= ['characters' => [], 'corporations' => []];

        $open = self::openFrom(null);
        $stints = app(CorpStintService::class)->forCharacters($characterIds);
        $recent = $this->months($characterIds, $corporations, $stints, $open, null);

        $stored = $first ? [] : $this->storedMonths($userId, $open);
        $finished = $first ? [] : $this->caughtUp(
            $stored,
            array_values(array_intersect($characterIds, $counted['characters'])),
            array_values(array_intersect($corporations, $counted['corporations'])),
            $stints,
            $summary->computed_at,
            $open
        );

        // A character that came from another account is counted there already.
        // Its past stays with that account while it still has somebody, and
        // moves here with the whole account when it has nobody left.
        $newcomers = array_values(array_diff($characterIds, $counted['characters']));
        $emptied = [];
        foreach ($newcomers as $i => $characterId) {
            $other = $this->countedBy($characterId, $userId);
            if ($other === null) {
                continue;
            }
            unset($newcomers[$i]);
            if (!DB::table('refresh_tokens')->where('user_id', $other)->exists()) {
                $emptied[$other] = true;
            }
        }
        $newcomers = array_values($newcomers);
        $known = array_merge($counted['characters'], $newcomers);

        // Corporations not counted yet: all of them the first time, one HR has
        // only just started looking after later on.
        $newCorporations = array_values(array_diff($corporations, $counted['corporations']));
        if (!empty($newCorporations)) {
            $counting = $first ? $newcomers : array_values(array_intersect($characterIds, $known));
            foreach ($this->months($counting, $newCorporations, $stints, null, $open) as $key => $month) {
                // Already there if HR looked after it once before.
                $finished[$key] = isset($finished[$key]) ? self::raise($finished[$key], $month) : $month;
            }
        }
        $oldCorporations = array_values(array_intersect($corporations, $counted['corporations']));
        if (!empty($newcomers) && !empty($oldCorporations)) {
            $shared = $this->sharedKills($counted['characters'], $newcomers, $oldCorporations, $open);
            foreach ($this->months($newcomers, $oldCorporations, $stints, null, $open) as $key => $month) {
                $finished[$key] = self::add($finished[$key] ?? null, $month, $shared[$key] ?? 0);
            }
        }
        foreach (array_keys($emptied) as $other) {
            $theirs = array_keys($this->countedBy, $other, true);
            $shared = $this->sharedKills($known, $theirs, $corporations, $open);
            $months = $this->caughtUp(
                $this->storedMonths($other, $open),
                array_values(array_intersect($characterIds, $theirs)),
                $corporations,
                $stints,
                MemberSummary::where('user_id', $other)->first()?->computed_at,
                $open
            );
            foreach ($months as $key => $month) {
                $finished[$key] = self::add($finished[$key] ?? null, $month, $shared[$key] ?? 0);
            }
            $known = array_merge($known, $theirs);
        }
        if ($again && !$first) {
            foreach ($this->months(array_values(array_intersect($characterIds, $known)), $corporations, $stints, null, $open) as $key => $month) {
                $finished[$key] = isset($finished[$key]) ? self::raise($finished[$key], $month) : $month;
            }
        }

        if ($first || !empty($newcomers) || !empty($emptied) || $again) {
            $summary->coverage = $this->earliest($summary->coverage ?? [], $this->coverage($characterIds, $corporations));
        }
        $now = Carbon::now();
        $summary->characters_hash = $hash;
        $summary->counted_history = ['characters' => array_values(array_unique($known)), 'corporations' => $corporations];
        $summary->full_build_at ??= $now;
        $summary->computed_at = $now;

        DB::transaction(function () use ($userId, $corporations, $first, $open, $finished, $stored, $recent, $emptied, $summary, $now) {
            // Only what is written again below: a corporation HR stopped
            // looking after keeps its last months as they are.
            DB::table('hr_manager_member_months')->where('user_id', $userId)->whereIn('corporation_id', $corporations)
                ->when(!$first, fn ($q) => $q->where('month', '>=', $open->toDateString()))
                ->delete();

            $new = array_diff_key($finished, $stored);
            foreach (array_chunk(array_merge(array_values($new), array_values($recent)), 200) as $chunk) {
                DB::table('hr_manager_member_months')->insert(array_map(
                    fn ($m) => ['user_id' => $userId, 'corporation_id' => $m['corporation_id'], 'month' => $m['month'], 'created_at' => $now] + self::memberRow($m, $now),
                    $chunk
                ));
            }
            foreach (array_intersect_key($finished, $stored) as $key => $m) {
                if ($m != $stored[$key]) {
                    DB::table('hr_manager_member_months')->where('user_id', $userId)
                        ->where('corporation_id', $m['corporation_id'])->where('month', $m['month'])
                        ->update(self::memberRow($m, $now));
                }
            }
            if (!empty($emptied)) {
                DB::table('hr_manager_member_months')->whereIn('user_id', array_keys($emptied))->delete();
                DB::table('hr_manager_member_summaries')->whereIn('user_id', array_keys($emptied))->delete();
            }
            $summary->save();
        });

        foreach ($known as $characterId) {
            $this->countedBy[$characterId] = $userId;
        }

        return [
            'first'        => $first,
            'corporations' => array_values(array_unique(array_merge(array_column($recent, 'corporation_id'), array_column($finished, 'corporation_id')))),
        ];
    }

    /**
     * An account's finished months, brought up to date for the time since its
     * last pass. Somebody who was away for months comes back to figures SeAT may
     * have lost the source of, so they can go up and never down.
     */
    private function caughtUp(array $months, array $characterIds, array $corporations, array $stints, $lastPass, Carbon $open): array
    {
        $from = self::openFrom($lastPass);
        if ($from->lt($open)) {
            foreach ($this->months($characterIds, $corporations, $stints, $from, $open) as $key => $month) {
                $months[$key] = isset($months[$key]) ? self::raise($months[$key], $month) : $month;
            }
        }

        return $months;
    }

    /** The account, other than this one, whose finished months count a character. */
    private function countedBy(int $characterId, int $userId): ?int
    {
        $by = $this->counting()[$characterId] ?? null;

        return $by === $userId ? null : $by;
    }

    /** @return array<int, int> the account whose finished months count each character */
    private function counting(): array
    {
        if ($this->countedBy === null) {
            $this->countedBy = [];
            foreach (MemberSummary::whereNotNull('counted_history')->get(['user_id', 'counted_history']) as $row) {
                foreach ($row->counted_history['characters'] ?? [] as $id) {
                    $this->countedBy[(int) $id] = (int) $row->user_id;
                }
            }
        }

        return $this->countedBy;
    }

    /**
     * What these characters did between two dates, one entry per corporation
     * and month, by "corporation|month".
     */
    protected function months(array $characterIds, array $corporations, array $stints, ?Carbon $from, ?Carbon $until): array
    {
        if (empty($characterIds) || empty($corporations)) {
            return [];
        }
        $kills = $this->fetchKills($characterIds, $corporations, $from, $until);
        $losses = $this->fetchLosses($characterIds, $corporations, $from, $until);
        $pve = $this->fetchPve($characterIds, $from, $until);
        $mining = $this->fetchMining($characterIds, $from, $until);
        $ratting = $this->fetchRatting($characterIds, $corporations, $from, $until);

        $shipTypes = array_merge(
            array_map(fn ($r) => (int) $r->victim_ship_type_id, $kills),
            array_map(fn ($r) => (int) $r->ship_type_id, $losses)
        );
        $oreTypes = array_map(fn ($r) => (int) $r->type_id, $mining);

        $months = self::assemble(
            $kills,
            $losses,
            $pve,
            $mining,
            $stints,
            $corporations,
            $this->prices(array_merge($shipTypes, $oreTypes)),
            $this->volumes($oreTypes),
            $this->capsules($shipTypes),
            $ratting,
            $this->fetchCorpCut($characterIds, $corporations, $ratting, $from, $until)
        );

        return array_combine(array_map(fn ($m) => $m['corporation_id'] . '|' . $m['month'], $months), $months);
    }

    /** An account's finished months as they are stored, in the same form. */
    private function storedMonths(int $userId, Carbon $until): array
    {
        $months = [];
        foreach (DB::table('hr_manager_member_months')->where('user_id', $userId)->where('month', '<', $until->toDateString())->get() as $row) {
            $month = substr((string) $row->month, 0, 10);
            $details = is_array($row->details) ? $row->details : (json_decode((string) $row->details, true) ?: []);
            $months[(int) $row->corporation_id . '|' . $month] = [
                'corporation_id' => (int) $row->corporation_id,
                'month'          => $month,
                'kills'          => (int) $row->kills,
                'final_blows'    => (int) $row->final_blows,
                'losses'         => (int) $row->losses,
                'pve_isk'        => (float) $row->pve_isk,
                'mined_m3'       => (float) $row->mined_m3,
                'mined_isk'      => (float) $row->mined_isk,
                'details'        => $details + self::NO_DETAILS,
            ];
        }

        return $months;
    }

    private static function memberRow(array $m, Carbon $now): array
    {
        return [
            'kills'       => $m['kills'],
            'final_blows' => $m['final_blows'],
            'losses'      => $m['losses'],
            'pve_isk'     => round($m['pve_isk'], 2),
            'mined_m3'    => round($m['mined_m3'], 2),
            'mined_isk'   => round($m['mined_isk'], 2),
            'details'     => json_encode($m['details']),
            'computed_at' => $now,
            'updated_at'  => $now,
        ];
    }

    /** Put one character's month on top of what the account already has for it. */
    public static function add(?array $have, array $more, int $sharedKills = 0): array
    {
        if ($have === null) {
            return $more;
        }
        // Both on the same killmail is one kill for the account.
        $have['kills'] += max(0, $more['kills'] - $sharedKills);
        foreach (['final_blows', 'losses', 'pve_isk', 'mined_m3', 'mined_isk'] as $field) {
            $have[$field] += $more[$field];
        }
        foreach (['pve_systems', 'mining_systems'] as $kind) {
            foreach ($more['details'][$kind] as $system => $amount) {
                $have['details'][$kind][$system] = round(($have['details'][$kind][$system] ?? 0) + $amount, 2);
            }
        }
        $have['details']['corp_cut'] = round($have['details']['corp_cut'] + $more['details']['corp_cut'], 2);
        foreach ($more['details']['characters'] as $characterId => $theirs) {
            foreach ($theirs as $field => $amount) {
                $have['details']['characters'][$characterId][$field] = round(($have['details']['characters'][$characterId][$field] ?? 0) + $amount, 2);
            }
        }
        $have['details']['plugins'] = self::bothPlugins($have, $more);

        return self::highlights($have, $more);
    }

    /**
     * A finished month looked at again. SeAT can have found more since, from an
     * imported killmail say, and can have lost some, so a figure only goes up.
     * Ore that is new is valued at today's price, and the rest keeps its own,
     * until Mining Manager has the month: its prices are from the day itself.
     */
    public static function raise(array $have, array $now): array
    {
        $revalued = in_array('mining-manager', $now['details']['plugins'], true)
            && !in_array('mining-manager', $have['details']['plugins'], true);
        $have['mined_isk'] = self::raisedValue($have, $now, $revalued);
        foreach ($now['details']['characters'] as $characterId => $theirs) {
            $theirs += array_fill_keys(self::CHARACTER_FIELDS, 0);
            $own = ($have['details']['characters'][$characterId] ?? []) + array_fill_keys(self::CHARACTER_FIELDS, 0);
            $own['mined_isk'] = self::raisedValue($own, $theirs, $revalued);
            foreach (array_diff(self::CHARACTER_FIELDS, ['mined_isk']) as $field) {
                $own[$field] = max($own[$field], $theirs[$field]);
            }
            $have['details']['characters'][$characterId] = array_filter($own);
        }
        $have['details']['corp_cut'] = max($have['details']['corp_cut'], $now['details']['corp_cut']);
        $have['details']['plugins'] = self::bothPlugins($have, $now);
        foreach (['kills', 'final_blows', 'losses'] as $field) {
            $have[$field] = max($have[$field], $now[$field]);
        }
        foreach (['pve_isk', 'mined_m3'] as $field) {
            $have[$field] = max($have[$field], round($now[$field], 2));
        }
        foreach (['pve_systems', 'mining_systems'] as $kind) {
            foreach ($now['details'][$kind] as $system => $amount) {
                $have['details'][$kind][$system] = max($have['details'][$kind][$system] ?? 0, $amount);
            }
        }

        return self::highlights($have, $now);
    }

    private static function raisedValue(array $have, array $now, bool $revalued): float
    {
        if ($revalued) {
            return round(max($have['mined_isk'], $now['mined_isk']), 2);
        }
        if (round($now['mined_m3'], 2) > $have['mined_m3']) {
            return $have['mined_isk'] + ($now['mined_m3'] - $have['mined_m3']) * ($now['mined_isk'] / $now['mined_m3']);
        }

        return $have['mined_isk'];
    }

    private static function bothPlugins(array $have, array $more): array
    {
        $plugins = array_values(array_unique(array_merge($have['details']['plugins'], $more['details']['plugins'])));
        sort($plugins);

        return $plugins;
    }

    /** The first kill, the biggest fights and the busiest systems of two versions of a month. */
    private static function highlights(array $have, array $more): array
    {
        foreach (['biggest_kill', 'worst_loss'] as $key) {
            $theirs = $more['details'][$key];
            if ($theirs !== null && ($have['details'][$key] === null || $theirs['value'] > $have['details'][$key]['value'])) {
                // The same fight again is no news, whatever its hull costs today.
                if (($have['details'][$key]['killmail_id'] ?? null) !== $theirs['killmail_id']) {
                    $have['details'][$key] = $theirs;
                }
            }
        }
        $first = array_filter([$have['details']['first_kill_at'], $more['details']['first_kill_at']]);
        $have['details']['first_kill_at'] = empty($first) ? null : min($first);
        foreach (['pve_systems', 'mining_systems'] as $kind) {
            arsort($have['details'][$kind]);
            $have['details'][$kind] = array_slice($have['details'][$kind], 0, self::SYSTEMS_KEPT, true);
        }

        return $have;
    }

    /**
     * How many kills two sets of characters were on together, by
     * "corporation|month".
     *
     * @return array<string, int>
     */
    protected function sharedKills(array $known, array $new, array $corporations, Carbon $until): array
    {
        if (empty($known) || empty($new)) {
            return [];
        }
        $theirs = [];
        foreach ($this->fetchKills($known, $corporations, null, $until) as $row) {
            $theirs[(int) $row->corporation_id . '|' . (int) $row->killmail_id] = true;
        }
        $shared = [];
        foreach ($this->fetchKills($new, $corporations, null, $until) as $row) {
            $corporationId = (int) $row->corporation_id;
            if (isset($theirs[$corporationId . '|' . (int) $row->killmail_id]) && (int) $row->victim_corporation_id !== $corporationId) {
                $shared[$corporationId . '|' . substr((string) $row->killmail_time, 0, 7) . '-01'][(int) $row->killmail_id] = true;
            }
        }

        return array_map('count', $shared);
    }

    /** The earlier of two answers to how far back each kind of data goes. */
    private function earliest(array $before, array $now): array
    {
        foreach ($now as $kind => $date) {
            $both = array_filter([$before[$kind] ?? null, $date]);
            $now[$kind] = empty($both) ? null : min($both);
        }

        return $now;
    }

    /**
     * Turn the raw rows into one entry per corporation and month.
     *
     * Pure, so the tests drive the real thing. Several of the account's
     * characters on one killmail are one kill. A kill on somebody of the same
     * corporation is not counted as a kill for it. Only corporations HR looks
     * after get rows.
     *
     * details.characters has the same figures by character. Kills there can add
     * up to more than the month's, since each character on a killmail was on it.
     *
     * @param array $ratting Ratting Manager's months, by corporation, character and YYYY-MM. Where
     *                       there is one, it stands in for the wallet's bounties and ESS
     * @param array $corpCut what the corporation got of ratting and missions, by the same keys
     * @return array<int, array{corporation_id:int, month:string, kills:int, final_blows:int, losses:int, pve_isk:float, mined_m3:float, mined_isk:float, details:array}>
     */
    public static function assemble(
        array $kills,
        array $losses,
        array $pve,
        array $mining,
        array $stints,
        array $corporations,
        array $prices,
        array $volumes,
        array $capsules = [],
        array $ratting = [],
        array $corpCut = []
    ): array {
        $watched = array_flip(array_map('intval', $corporations));
        $months = [];
        $seen = [];

        $slot = function (int $corporationId, string $day) use (&$months): string {
            $month = substr($day, 0, 7) . '-01';
            $key = $corporationId . '|' . $month;
            if (!isset($months[$key])) {
                $months[$key] = [
                    'corporation_id' => $corporationId,
                    'month'          => $month,
                    'kills'          => [],
                    'final_blows'    => [],
                    'losses'         => [],
                    'pve_isk'        => 0.0,
                    'mined_m3'       => 0.0,
                    'mined_isk'      => 0.0,
                    'details'        => self::NO_DETAILS,
                ];
            }

            return $key;
        };
        $own = function (string $key, int $characterId, string $field, float $amount) use (&$months): void {
            if ($characterId > 0) {
                $months[$key]['details']['characters'][$characterId][$field] = ($months[$key]['details']['characters'][$characterId][$field] ?? 0) + $amount;
            }
        };

        foreach ($kills as $row) {
            $corporationId = (int) $row->corporation_id;
            if (!isset($watched[$corporationId]) || (int) $row->victim_corporation_id === $corporationId) {
                continue;
            }
            $at = (string) $row->killmail_time;
            $key = $slot($corporationId, $at);
            $id = (int) $row->killmail_id;
            $months[$key]['kills'][$id] = true;
            $characterId = (int) ($row->character_id ?? 0);
            if (!isset($seen['kill'][$id][$characterId])) {
                $seen['kill'][$id][$characterId] = true;
                $own($key, $characterId, 'kills', 1);
            }
            if ((bool) $row->final_blow) {
                $months[$key]['final_blows'][$id] = true;
                $own($key, (int) ($row->character_id ?? 0), 'final_blows', 1);
            }

            $details = &$months[$key]['details'];
            if ($details['first_kill_at'] === null || $at < $details['first_kill_at']) {
                $details['first_kill_at'] = $at;
            }
            $type = (int) $row->victim_ship_type_id;
            $value = (float) ($prices[$type] ?? 0);
            if (!isset($capsules[$type]) && $value > 0 && ($details['biggest_kill'] === null || $value > $details['biggest_kill']['value'])) {
                $details['biggest_kill'] = ['killmail_id' => $id, 'type_id' => $type, 'value' => $value, 'at' => $at, 'system_id' => (int) $row->solar_system_id];
            }
            unset($details);
        }

        foreach ($losses as $row) {
            $corporationId = (int) $row->corporation_id;
            if (!isset($watched[$corporationId])) {
                continue;
            }
            $at = (string) $row->killmail_time;
            $key = $slot($corporationId, $at);
            $id = (int) $row->killmail_id;
            $months[$key]['losses'][$id] = true;
            $own($key, (int) ($row->character_id ?? 0), 'losses', 1);

            $type = (int) $row->ship_type_id;
            $value = (float) ($prices[$type] ?? 0);
            $details = &$months[$key]['details'];
            if (!isset($capsules[$type]) && $value > 0 && ($details['worst_loss'] === null || $value > $details['worst_loss']['value'])) {
                $details['worst_loss'] = ['killmail_id' => $id, 'type_id' => $type, 'value' => $value, 'at' => $at, 'system_id' => (int) $row->solar_system_id];
            }
            unset($details);
        }

        foreach ($pve as $row) {
            $characterId = (int) $row->character_id;
            $corporationId = CorpStintService::corpOn($stints[$characterId] ?? [], (string) $row->day);
            if ($corporationId === null || !isset($watched[$corporationId])) {
                continue;
            }
            if (($row->kind ?? 'ratting') === 'ratting' && isset($ratting[$corporationId][$characterId][substr((string) $row->day, 0, 7)])) {
                continue;
            }
            $amount = (float) $row->total;
            if ($amount <= 0) {
                continue;
            }
            $key = $slot($corporationId, (string) $row->day);
            $months[$key]['pve_isk'] += $amount;
            $own($key, $characterId, 'pve_isk', $amount);
            $system = (int) ($row->system_id ?? 0);
            if ($system > 0) {
                $months[$key]['details']['pve_systems'][$system] = ($months[$key]['details']['pve_systems'][$system] ?? 0) + $amount;
            }
        }

        foreach ($ratting as $corporationId => $characters) {
            foreach (isset($watched[$corporationId]) ? $characters : [] as $characterId => $byMonth) {
                foreach ($byMonth as $month => $row) {
                    $amount = (float) ($row['received'] ?? 0);
                    if ($amount <= 0) {
                        continue;
                    }
                    $key = $slot($corporationId, $month . '-01');
                    $months[$key]['pve_isk'] += $amount;
                    $months[$key]['details']['plugins']['ratting-manager'] = true;
                    $own($key, $characterId, 'pve_isk', $amount);
                    foreach ($row['systems'] ?? [] as $system => $isk) {
                        $months[$key]['details']['pve_systems'][(int) $system] = ($months[$key]['details']['pve_systems'][(int) $system] ?? 0) + (float) $isk;
                    }
                }
            }
        }

        foreach ($corpCut as $corporationId => $characters) {
            foreach (isset($watched[$corporationId]) ? $characters : [] as $characterId => $byMonth) {
                foreach ($byMonth as $month => $amount) {
                    if ($amount <= 0) {
                        continue;
                    }
                    $key = $slot($corporationId, $month . '-01');
                    $months[$key]['details']['corp_cut'] += $amount;
                    $own($key, $characterId, 'corp_cut', $amount);
                }
            }
        }

        foreach ($mining as $row) {
            $characterId = (int) $row->character_id;
            $corporationId = CorpStintService::corpOn($stints[$characterId] ?? [], (string) $row->day);
            if ($corporationId === null || !isset($watched[$corporationId])) {
                continue;
            }
            $quantity = (float) $row->quantity;
            $type = (int) $row->type_id;
            $m3 = $quantity * (float) ($volumes[$type] ?? 0);
            $key = $slot($corporationId, (string) $row->day);
            $months[$key]['mined_m3'] += $m3;
            // Only Mining Manager's rows say what the ore was worth that day.
            $counted = (float) ($row->value ?? 0);
            $value = $counted > 0 ? $counted : $quantity * (float) ($prices[$type] ?? 0);
            if ($counted > 0) {
                $months[$key]['details']['plugins']['mining-manager'] = true;
            }
            $months[$key]['mined_isk'] += $value;
            $own($key, $characterId, 'mined_m3', $m3);
            $own($key, $characterId, 'mined_isk', $value);
            $system = (int) $row->solar_system_id;
            if ($system > 0 && $m3 > 0) {
                $months[$key]['details']['mining_systems'][$system] = ($months[$key]['details']['mining_systems'][$system] ?? 0) + $m3;
            }
        }

        $out = [];
        foreach ($months as $m) {
            foreach (['pve_systems', 'mining_systems'] as $kind) {
                arsort($m['details'][$kind]);
                $m['details'][$kind] = array_map(
                    fn ($v) => round($v, 2),
                    array_slice($m['details'][$kind], 0, self::SYSTEMS_KEPT, true)
                );
            }
            $m['kills'] = count($m['kills']);
            $m['final_blows'] = count($m['final_blows']);
            $m['losses'] = count($m['losses']);
            $m['details']['corp_cut'] = round($m['details']['corp_cut'], 2);
            $m['details']['plugins'] = array_keys($m['details']['plugins']);
            sort($m['details']['plugins']);
            $m['details']['characters'] = array_filter(array_map(
                fn (array $figures) => array_filter(array_map(fn ($v) => round($v, 2), $figures)),
                $m['details']['characters']
            ));
            $out[] = $m;
        }

        usort($out, fn ($a, $b) => [$a['corporation_id'], $a['month']] <=> [$b['corporation_id'], $b['month']]);

        return $out;
    }

    /**
     * Bring one corporation's months up to date from its killmails, its wallet
     * and its members' rows.
     *
     * Its finished months keep their own kills, losses and wallet. What members
     * did is added up again for every month, because an account built or an alt
     * linked later on still adds to it.
     *
     * @return int months written
     */
    public function buildCorporation(int $corporationId, bool $again = false): int
    {
        $lastPass = DB::table('hr_manager_corp_months')->where('corporation_id', $corporationId)->max('computed_at');
        $from = self::openFrom($lastPass);
        $open = self::openFrom(null);

        $stored = $this->storedCorporationMonths($corporationId);
        $months = $this->corporationMonths($corporationId, $lastPass === null || $again ? null : $from);
        $others = $this->fetchOthers($corporationId, $lastPass === null || $again ? null : $from);
        foreach ($others['months'] as $month => $people) {
            $months[$month] ??= self::blankCorporationMonth();
            $months[$month]['details']['others'] = $people;
        }
        foreach ($stored as $month => $was) {
            if ($month < $open->toDateString()) {
                $months[$month] = isset($months[$month]) ? self::raiseCorporation($was, $months[$month]) : $was;
            } elseif (!$others['ratting']) {
                // Nobody could say this time, which is no reason to forget it.
                foreach ($was['details']['others'] ?? [] as $id => $own) {
                    if ($own[0] > 0) {
                        $months[$month] ??= self::blankCorporationMonth();
                        $months[$month]['details']['others'][$id] = [$own[0]] + ($months[$month]['details']['others'][$id] ?? [0, 0, 0]);
                    }
                }
            }
        }

        foreach ($months as $month => $row) {
            $months[$month] = array_merge($row, ['pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0, 'active_members' => 0]);
        }
        $counted = [];
        $members = DB::table('hr_manager_member_months')
            ->where('corporation_id', $corporationId)
            ->get(['month', 'user_id', 'pve_isk', 'mined_m3', 'mined_isk']);
        foreach ($members as $row) {
            $key = substr((string) $row->month, 0, 10);
            $months[$key] ??= self::blankCorporationMonth();
            $months[$key]['pve_isk'] += (float) $row->pve_isk;
            $months[$key]['mined_m3'] += (float) $row->mined_m3;
            $months[$key]['mined_isk'] += (float) $row->mined_isk;
            $months[$key]['active_members']++;
            $counted[$key][(int) $row->user_id] = true;
        }
        // Left out for a month their own account has: somebody who signed in to
        // SeAT later brought it along, and it would count twice.
        $accounts = $this->accountsOf(array_merge([], ...array_map(fn (array $m) => array_keys($m['details']['others'] ?? []), array_values($months))));
        foreach ($months as $month => $row) {
            foreach ($row['details']['others'] ?? [] as $id => [$pve, $m3, $isk]) {
                if (!array_intersect_key($accounts[$id] ?? [], $counted[$month] ?? [])) {
                    $months[$month]['pve_isk'] += $pve;
                    $months[$month]['mined_m3'] += $m3;
                    $months[$month]['mined_isk'] += $isk;
                }
            }
        }

        $now = Carbon::now();
        $written = 0;
        DB::transaction(function () use ($corporationId, $open, $months, $stored, $now, &$written) {
            DB::table('hr_manager_corp_months')->where('corporation_id', $corporationId)
                ->where('month', '>=', $open->toDateString())->delete();

            foreach ($months as $month => $m) {
                $finished = isset($stored[$month]) && $month < $open->toDateString();
                if ($finished && $m == $stored[$month]) {
                    continue;
                }
                arsort($m['details']['income']);
                arsort($m['details']['spending']);
                $row = [
                    'kills'          => $m['kills'],
                    'losses'         => $m['losses'],
                    'isk_in'         => round($m['isk_in'], 2),
                    'isk_out'        => round($m['isk_out'], 2),
                    'pve_isk'        => round($m['pve_isk'], 2),
                    'mined_m3'       => round($m['mined_m3'], 2),
                    'mined_isk'      => round($m['mined_isk'], 2),
                    'active_members' => $m['active_members'],
                    'details'        => json_encode($m['details']),
                    'computed_at'    => $now,
                    'updated_at'     => $now,
                ];
                if ($finished) {
                    DB::table('hr_manager_corp_months')->where('corporation_id', $corporationId)->where('month', $month)->update($row);
                } else {
                    DB::table('hr_manager_corp_months')->insert(['corporation_id' => $corporationId, 'month' => $month, 'created_at' => $now] + $row);
                }
                $written++;
            }
        });

        return $written;
    }

    private static function blankCorporationMonth(): array
    {
        return ['kills' => 0, 'losses' => 0, 'isk_in' => 0.0, 'isk_out' => 0.0,
            'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0, 'active_members' => 0,
            'details' => ['income' => [], 'spending' => []]];
    }

    /** @return array<string, array> a corporation's stored months by date */
    private function storedCorporationMonths(int $corporationId): array
    {
        $months = [];
        foreach (DB::table('hr_manager_corp_months')->where('corporation_id', $corporationId)->get() as $row) {
            $details = is_array($row->details) ? $row->details : (json_decode((string) $row->details, true) ?: []);
            $months[substr((string) $row->month, 0, 10)] = [
                'kills'          => (int) $row->kills,
                'losses'         => (int) $row->losses,
                'isk_in'         => (float) $row->isk_in,
                'isk_out'        => (float) $row->isk_out,
                'pve_isk'        => (float) $row->pve_isk,
                'mined_m3'       => (float) $row->mined_m3,
                'mined_isk'      => (float) $row->mined_isk,
                'active_members' => (int) $row->active_members,
                'details'        => $details + ['income' => [], 'spending' => []],
            ];
        }

        return $months;
    }

    /**
     * What everybody in the corporation ratted and mined, whether they are
     * signed in to SeAT or not: from Ratting Manager, and from SeAT's records of
     * the refineries, valued by Mining Manager where it has them. Those with an
     * account of their own are sorted out where this is added up.
     *
     * @return array{ratting: bool, months: array<string, array<int, array{0: float, 1: float, 2: float}>>}
     *         by month and character: PvE ISK, m3 and ore value. ratting is false
     *         when nobody could say who ratted.
     */
    protected function fetchOthers(int $corporationId, ?Carbon $from): array
    {
        $months = [];
        $ratting = app(RattingManagerService::class);
        $ratters = $ratting->corpRatters($corporationId, self::RATTERS_FROM_MONTHS);
        foreach ($ratters ? $ratting->months(array_keys($ratters), $corporationId) : [] as $id => $theirs) {
            foreach (self::between($theirs, $from, null) as $month => $row) {
                if ($row['received'] > 0) {
                    $months[$month . '-01'][$id] = [round((float) $row['received'], 2), 0, 0];
                }
            }
        }

        $mined = $this->fetchRefineries($corporationId, $from);
        $types = array_values(array_unique(array_map(fn (object $row) => (int) $row->type_id, $mined)));
        $prices = $this->prices($types);
        $volumes = $this->volumes($types);
        $worth = [];
        $miners = array_values(array_unique(array_map(fn (object $row) => (int) $row->character_id, $mined)));
        foreach (app(CrossPluginDataService::class)->miningDays($miners, $from, null) as $row) {
            if ($row->value > 0 && $row->quantity > 0) {
                $worth[(int) $row->character_id . '|' . substr((string) $row->day, 0, 10) . '|' . (int) $row->type_id] = $row->value / $row->quantity;
            }
        }
        foreach ($mined as $row) {
            $id = (int) $row->character_id;
            $type = (int) $row->type_id;
            $day = substr((string) $row->day, 0, 10);
            $own = $months[substr($day, 0, 7) . '-01'][$id] ?? [0, 0, 0];
            $own[1] = round($own[1] + $row->quantity * ($volumes[$type] ?? 0), 2);
            $own[2] = round($own[2] + $row->quantity * ($worth[$id . '|' . $day . '|' . $type] ?? $prices[$type] ?? 0), 2);
            $months[substr($day, 0, 7) . '-01'][$id] = $own;
        }

        return ['ratting' => $ratters !== null, 'months' => $months];
    }

    /** What SeAT has of mining at refineries by characters who were in the corporation at the time. */
    protected function fetchRefineries(int $corporationId, ?Carbon $from): array
    {
        if (!Schema::hasTable('corporation_industry_mining_observer_data')) {
            return [];
        }

        return DB::table('corporation_industry_mining_observer_data')
            ->where('recorded_corporation_id', $corporationId)
            ->when($from !== null, fn ($q) => $q->where('last_updated', '>=', $from->toDateTimeString()))
            ->selectRaw('character_id, DATE(last_updated) as day, type_id, SUM(quantity) as quantity')
            ->groupBy('character_id', 'day', 'type_id')
            ->get()
            ->all();
    }

    /**
     * Whose account each character is on, and whose months count it. Once an
     * account is deleted in SeAT, only its months still say who that was.
     *
     * @param  int[] $characterIds
     * @return array<int, array<int, bool>> user ids, as keys, by character
     */
    private function accountsOf(array $characterIds): array
    {
        $characterIds = array_values(array_unique($characterIds));
        $accounts = array_map(fn (int $userId) => [$userId => true], array_intersect_key($this->counting(), array_flip($characterIds)));
        foreach (array_chunk($characterIds, 1000) as $chunk) {
            foreach (DB::table('refresh_tokens')->whereIn('character_id', $chunk)->get(['character_id', 'user_id']) as $row) {
                $accounts[(int) $row->character_id][(int) $row->user_id] = true;
            }
        }

        return $accounts;
    }

    /** The same rule as raise(): a finished month can gain, never lose. */
    private static function raiseCorporation(array $was, array $now): array
    {
        $was['kills'] = max($was['kills'], $now['kills']);
        $was['losses'] = max($was['losses'], $now['losses']);
        foreach (['isk_in' => 'income', 'isk_out' => 'spending'] as $field => $types) {
            if (round($now[$field], 2) > $was[$field]) {
                $was[$field] = round($now[$field], 2);
                $was['details'][$types] = $now['details'][$types];
            }
        }
        foreach ($now['details']['others'] ?? [] as $id => $own) {
            $was['details']['others'][$id] = array_map('max', $was['details']['others'][$id] ?? [0, 0, 0], $own);
        }

        return $was;
    }

    /** A corporation's kills, losses and wallet by month, from SeAT's own tables. */
    protected function corporationMonths(int $corporationId, ?Carbon $from): array
    {
        $months = [];

        if (Schema::hasTable('killmail_attackers')) {
            $kills = DB::table('killmail_attackers as ka')
                ->join('killmail_details as kd', 'kd.killmail_id', '=', 'ka.killmail_id')
                ->join('killmail_victims as kv', 'kv.killmail_id', '=', 'ka.killmail_id')
                ->where('ka.corporation_id', $corporationId)
                ->where(fn ($q) => $q->whereNull('kv.corporation_id')->orWhere('kv.corporation_id', '<>', $corporationId))
                ->when($from !== null, fn ($q) => $q->where('kd.killmail_time', '>=', $from->toDateTimeString()))
                ->selectRaw("DATE_FORMAT(kd.killmail_time, '%Y-%m-01') as m, COUNT(DISTINCT ka.killmail_id) as n")
                ->groupBy('m')
                ->get();
            foreach ($kills as $row) {
                $months[$row->m] ??= self::blankCorporationMonth();
                $months[$row->m]['kills'] = (int) $row->n;
            }

            $losses = DB::table('killmail_victims as kv')
                ->join('killmail_details as kd', 'kd.killmail_id', '=', 'kv.killmail_id')
                ->where('kv.corporation_id', $corporationId)
                ->when($from !== null, fn ($q) => $q->where('kd.killmail_time', '>=', $from->toDateTimeString()))
                ->selectRaw("DATE_FORMAT(kd.killmail_time, '%Y-%m-01') as m, COUNT(*) as n")
                ->groupBy('m')
                ->get();
            foreach ($losses as $row) {
                $months[$row->m] ??= self::blankCorporationMonth();
                $months[$row->m]['losses'] = (int) $row->n;
            }
        }

        if (Schema::hasTable('corporation_wallet_journals')) {
            // Moving ISK between the corporation's own divisions writes a row
            // in each with the corporation on both sides. Counting them would
            // add the same ISK to both income and spending.
            $wallet = DB::table('corporation_wallet_journals')
                ->where('corporation_id', $corporationId)
                ->whereRaw('NOT (first_party_id <=> second_party_id)')
                ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->toDateTimeString()))
                ->selectRaw("DATE_FORMAT(date, '%Y-%m-01') as m, ref_type, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as income, SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) as spent")
                ->groupBy('m', 'ref_type')
                ->get();
            foreach ($wallet as $row) {
                $months[$row->m] ??= self::blankCorporationMonth();
                $in = (float) $row->income;
                $out = -(float) $row->spent;
                $months[$row->m]['isk_in'] += $in;
                $months[$row->m]['isk_out'] += $out;
                if ($in > 0) {
                    $months[$row->m]['details']['income'][$row->ref_type] = round($in, 2);
                }
                if ($out > 0) {
                    $months[$row->m]['details']['spending'][$row->ref_type] = round($out, 2);
                }
            }
        }

        return $months;
    }

    // ------------------------------------------------------------------
    // Reads from SeAT
    // ------------------------------------------------------------------

    protected function fetchKills(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
    {
        if (!Schema::hasTable('killmail_attackers')) {
            return [];
        }

        return DB::table('killmail_attackers as ka')
            ->join('killmail_details as kd', 'kd.killmail_id', '=', 'ka.killmail_id')
            ->join('killmail_victims as kv', 'kv.killmail_id', '=', 'ka.killmail_id')
            ->whereIn('ka.character_id', $characterIds)
            ->whereIn('ka.corporation_id', $corporations)
            ->when($from !== null, fn ($q) => $q->where('kd.killmail_time', '>=', $from->toDateTimeString()))
            ->when($until !== null, fn ($q) => $q->where('kd.killmail_time', '<', $until->toDateTimeString()))
            ->get([
                'ka.killmail_id', 'ka.character_id', 'ka.corporation_id', 'ka.final_blow', 'kd.killmail_time', 'kd.solar_system_id',
                'kv.ship_type_id as victim_ship_type_id', 'kv.corporation_id as victim_corporation_id',
            ])
            ->all();
    }

    protected function fetchLosses(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
    {
        if (!Schema::hasTable('killmail_victims')) {
            return [];
        }

        return DB::table('killmail_victims as kv')
            ->join('killmail_details as kd', 'kd.killmail_id', '=', 'kv.killmail_id')
            ->whereIn('kv.character_id', $characterIds)
            ->whereIn('kv.corporation_id', $corporations)
            ->when($from !== null, fn ($q) => $q->where('kd.killmail_time', '>=', $from->toDateTimeString()))
            ->when($until !== null, fn ($q) => $q->where('kd.killmail_time', '<', $until->toDateTimeString()))
            ->get(['kv.killmail_id', 'kv.character_id', 'kv.corporation_id', 'kv.ship_type_id', 'kd.killmail_time', 'kd.solar_system_id'])
            ->all();
    }

    /** Summed per character, day, system and kind, which is the finest the corp history is used at. */
    protected function fetchPve(array $characterIds, ?Carbon $from, ?Carbon $until): array
    {
        if (!Schema::hasTable('character_wallet_journals')) {
            return [];
        }

        return DB::table('character_wallet_journals')
            ->whereIn('character_id', $characterIds)
            ->whereIn('ref_type', self::PVE_REF_TYPES)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->toDateTimeString()))
            ->when($until !== null, fn ($q) => $q->where('date', '<', $until->toDateTimeString()))
            ->selectRaw("character_id, DATE(date) as day, CASE WHEN context_id_type = 'system_id' THEN context_id ELSE NULL END as system_id, CASE WHEN ref_type IN ('" . implode("', '", self::MISSION_REF_TYPES) . "') THEN 'missions' ELSE 'ratting' END as kind, SUM(amount) as total")
            ->groupBy('character_id', 'day', 'system_id', 'kind')
            ->get()
            ->all();
    }

    /**
     * Mining Manager's rows, with what the ore was worth that day, and SeAT's
     * for whatever it does not have: days from before it was installed, say.
     */
    protected function fetchMining(array $characterIds, ?Carbon $from, ?Carbon $until): array
    {
        $rows = [];
        if (Schema::hasTable('character_minings')) {
            $rows = DB::table('character_minings')
                ->whereIn('character_id', $characterIds)
                ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->toDateString()))
                ->when($until !== null, fn ($q) => $q->where('date', '<', $until->toDateString()))
                ->selectRaw('character_id, date as day, solar_system_id, type_id, SUM(quantity) as quantity')
                ->groupBy('character_id', 'date', 'solar_system_id', 'type_id')
                ->get()
                ->all();
        }

        return self::minedBy(app(CrossPluginDataService::class)->miningDays($characterIds, $from, $until), $rows);
    }

    /** One row for each character, day, system and ore: the first list's where it has one. */
    public static function minedBy(array $counted, array $seat): array
    {
        $key = fn (object $row) => implode('|', [(int) $row->character_id, substr((string) $row->day, 0, 10), (int) $row->solar_system_id, (int) $row->type_id]);
        $rows = [];
        foreach (array_merge($seat, $counted) as $row) {
            $rows[$key($row)] = $row;
        }

        return array_values($rows);
    }

    /**
     * Ratting Manager's months, by corporation, character and YYYY-MM. Always
     * the same question to it whichever months are wanted, so it is asked once
     * for an account.
     */
    protected function fetchRatting(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
    {
        $figures = app(RattingManagerService::class);
        $ratting = [];
        foreach ($corporations as $corporationId) {
            foreach ($figures->months($characterIds, (int) $corporationId) as $characterId => $months) {
                $ratting[(int) $corporationId][$characterId] = self::between($months, $from, $until);
            }
        }

        return $ratting;
    }

    /**
     * What the corporation got of each character's ratting and missions, by
     * corporation, character and YYYY-MM: Ratting Manager's figure for the
     * ratting where it has the month, the corporation's own wallet for the rest.
     *
     * @param array $ratting what fetchRatting gave
     */
    protected function fetchCorpCut(array $characterIds, array $corporations, array $ratting, ?Carbon $from, ?Carbon $until): array
    {
        $cut = [];
        foreach ($corporations as $corporationId) {
            $paid = app(CrossPluginDataService::class)->getCorpRattingPaid((int) $corporationId);
            foreach ($characterIds as $characterId) {
                $counted = $ratting[$corporationId][$characterId] ?? [];
                $wallet = self::between($paid[$characterId]['months'] ?? [], $from, $until);
                foreach ($wallet + $counted as $month => $row) {
                    $cut[$corporationId][$characterId][$month] = (float) ($wallet[$month]['mission'] ?? 0)
                        + (float) ($counted[$month]['corp_tax'] ?? (($wallet[$month]['bounty'] ?? 0) + ($wallet[$month]['ess'] ?? 0)));
                }
            }
        }

        return $cut;
    }

    /** The months, by YYYY-MM, from the one $from is in up to but not including the one $until is in. */
    private static function between(array $months, ?Carbon $from, ?Carbon $until): array
    {
        return array_filter(
            $months,
            fn (string $month) => ($from === null || $month >= $from->format('Y-m')) && ($until === null || $month < $until->format('Y-m')),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * SeAT's own average price for each type. A ship's is the hull alone, and
     * ore is valued at today's price, so both are estimates and the page says
     * so.
     */
    public function prices(array $typeIds): array
    {
        $typeIds = array_values(array_unique(array_filter($typeIds)));
        if (empty($typeIds) || !Schema::hasTable('market_prices')) {
            return [];
        }

        $prices = [];
        foreach (array_chunk($typeIds, 1000) as $chunk) {
            foreach (DB::table('market_prices')->whereIn('type_id', $chunk)->get(['type_id', 'average_price', 'adjusted_price']) as $row) {
                $price = (float) $row->average_price > 0 ? (float) $row->average_price : (float) $row->adjusted_price;
                $prices[(int) $row->type_id] = $price;
            }
        }

        return $prices;
    }

    private function volumes(array $typeIds): array
    {
        $typeIds = array_values(array_unique(array_filter($typeIds)));
        if (empty($typeIds) || !Schema::hasTable('invTypes')) {
            return [];
        }

        return DB::table('invTypes')->whereIn('typeID', $typeIds)->pluck('volume', 'typeID')
            ->map(fn ($v) => (float) $v)->all();
    }

    /** Pods are lost and killed all the time; a "biggest kill" should be a ship. */
    private function capsules(array $typeIds): array
    {
        $typeIds = array_values(array_unique(array_filter($typeIds)));
        if (empty($typeIds) || !Schema::hasTable('invTypes')) {
            return [];
        }

        return array_flip(DB::table('invTypes')->whereIn('typeID', $typeIds)
            ->where('groupID', self::CAPSULE_GROUP_ID)->pluck('typeID')->map(fn ($v) => (int) $v)->all());
    }

    /**
     * How far back SeAT's data goes for the account, per source. Shown beside
     * each figure so a short history reads as short, not as quiet.
     */
    private function coverage(array $characterIds, array $corporations): array
    {
        $coverage = ['killmails' => null, 'wallet' => null, 'mining' => null];

        try {
            if (Schema::hasTable('killmail_attackers')) {
                $attacked = DB::table('killmail_attackers as ka')
                    ->join('killmail_details as kd', 'kd.killmail_id', '=', 'ka.killmail_id')
                    ->whereIn('ka.character_id', $characterIds)->min('kd.killmail_time');
                $lost = DB::table('killmail_victims as kv')
                    ->join('killmail_details as kd', 'kd.killmail_id', '=', 'kv.killmail_id')
                    ->whereIn('kv.character_id', $characterIds)->min('kd.killmail_time');
                $first = array_filter([$attacked, $lost]);
                $coverage['killmails'] = empty($first) ? null : substr((string) min($first), 0, 10);
            }
            if (Schema::hasTable('character_wallet_journals')) {
                $date = DB::table('character_wallet_journals')->whereIn('character_id', $characterIds)->min('date');
                $coverage['wallet'] = $date ? substr((string) $date, 0, 10) : null;
            }
            if (Schema::hasTable('character_minings')) {
                $date = DB::table('character_minings')->whereIn('character_id', $characterIds)->min('date');
                $coverage['mining'] = $date ? substr((string) $date, 0, 10) : null;
            }

            // The plugins can reach further back than SeAT does.
            $ratted = [];
            foreach ($this->fetchRatting($characterIds, $corporations, null, null) as $characters) {
                foreach ($characters as $months) {
                    $ratted = array_merge($ratted, array_keys($months));
                }
            }
            $coverage = $this->earliest($coverage, [
                'wallet' => $ratted === [] ? null : min($ratted) . '-01',
                'mining' => app(CrossPluginDataService::class)->firstMined($characterIds),
            ] + $coverage);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] member stats coverage read failed: ' . $e->getMessage());
        }

        return $coverage;
    }
}
