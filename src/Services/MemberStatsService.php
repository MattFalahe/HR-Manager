<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\CorpMonth;
use HrManager\Models\MemberMonth;
use HrManager\Models\MemberSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the month-by-month figures behind the members' page and the numbers
 * shown above a survey.
 *
 * Runs once a day per account and writes rows that pages only read, so a page
 * never sums anybody's history while it loads. An account's months are built
 * in full the first time and whenever its set of characters changes, since a
 * new alt brings its own past; otherwise only the last few months are rebuilt,
 * which is as far back as late killmails and journal entries reach.
 *
 * Every source is SeAT's own data, so this works with no other plugin
 * installed. Kills and losses go by the corporation recorded on the killmail.
 * PvE ISK and mining go by the character's corporation history, because the
 * wallet journal and the mining ledger do not say which corporation a
 * character was in at the time.
 */
class MemberStatsService
{
    /** Wallet entries that are a character's own PvE income. */
    public const PVE_REF_TYPES = [
        'bounty_prizes',
        'ess_escrow_transfer',
        'agent_mission_reward',
        'agent_mission_time_bonus_reward',
    ];

    /** The current month and the two before it are rebuilt on every pass. */
    public const RECENT_MONTHS = 3;

    /** An account built more recently than this is left for the next pass. */
    public const REFRESH_AFTER_HOURS = 20;

    /** How many systems each month keeps, per kind, for "where you flew". */
    private const SYSTEMS_KEPT = 10;

    private const CAPSULE_GROUP_ID = 29;

    public function available(): bool
    {
        foreach (['hr_manager_member_months', 'hr_manager_member_summaries', 'hr_manager_corp_months', 'refresh_tokens', 'character_affiliations'] as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * One pass. Accounts not built for the longest go first, so a pass cut
     * short by its time budget is picked up where it stopped.
     *
     * @return array{available:bool, corporations:int, accounts:int, built:int, full:int, skipped:int, stopped:bool, corp_months:int, failed:int}
     */
    public function run(bool $full = false, ?int $onlyUser = null, int $budgetSeconds = 300, bool $force = false): array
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
        $result['accounts'] = count($accounts);

        $lastBuilt = MemberSummary::whereIn('user_id', array_keys($accounts))
            ->pluck('computed_at', 'user_id')->all();
        uksort($accounts, fn ($a, $b) => strcmp((string) ($lastBuilt[$a] ?? ''), (string) ($lastBuilt[$b] ?? '')));

        $fresh = Carbon::now()->subHours(self::REFRESH_AFTER_HOURS);
        $started = microtime(true);
        $touched = [];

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
                $built = $this->buildAccount((int) $userId, $characterIds, $corporations, $full);
                $result['built']++;
                if ($built['full']) {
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
            if (!$force && !$full && !isset($touched[$corporationId]) && !$stale) {
                continue;
            }
            try {
                $result['corp_months'] += $this->buildCorporation((int) $corporationId, $full);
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

        if (empty($users)) {
            return [];
        }

        $accounts = [];
        foreach (DB::table('refresh_tokens')->whereIn('user_id', $users)->get(['user_id', 'character_id']) as $row) {
            $accounts[(int) $row->user_id][] = (int) $row->character_id;
        }

        return $accounts;
    }

    /**
     * Rebuild one account's months.
     *
     * @return array{full:bool, corporations:array<int>}
     */
    public function buildAccount(int $userId, array $characterIds, array $corporations, bool $forceFull = false): array
    {
        $characterIds = array_values(array_unique(array_map('intval', $characterIds)));
        sort($characterIds);
        $hash = hash('sha256', implode(',', $characterIds));

        $summary = MemberSummary::firstOrNew(['user_id' => $userId]);
        $full = $forceFull || !$summary->exists || $summary->full_build_at === null || $summary->characters_hash !== $hash;
        $from = $full ? null : Carbon::now()->startOfMonth()->subMonths(self::RECENT_MONTHS - 1);

        $stints = app(CorpStintService::class)->forCharacters($characterIds);

        $kills = $this->fetchKills($characterIds, $corporations, $from);
        $losses = $this->fetchLosses($characterIds, $corporations, $from);
        $pve = $this->fetchPve($characterIds, $from);
        $mining = $this->fetchMining($characterIds, $from);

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
            $this->capsules($shipTypes)
        );

        $now = Carbon::now();
        DB::transaction(function () use ($userId, $from, $months, $now) {
            DB::table('hr_manager_member_months')
                ->where('user_id', $userId)
                ->when($from !== null, fn ($q) => $q->where('month', '>=', $from->toDateString()))
                ->delete();

            foreach (array_chunk($months, 200) as $chunk) {
                DB::table('hr_manager_member_months')->insert(array_map(fn ($m) => [
                    'user_id'        => $userId,
                    'corporation_id' => $m['corporation_id'],
                    'month'          => $m['month'],
                    'kills'          => $m['kills'],
                    'final_blows'    => $m['final_blows'],
                    'losses'         => $m['losses'],
                    'pve_isk'        => round($m['pve_isk'], 2),
                    'mined_m3'       => round($m['mined_m3'], 2),
                    'mined_isk'      => round($m['mined_isk'], 2),
                    'details'        => json_encode($m['details']),
                    'computed_at'    => $now,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ], $chunk));
            }
        });

        if ($full) {
            $summary->characters_hash = $hash;
            $summary->coverage = $this->coverage($characterIds);
            $summary->full_build_at = $now;
        }
        $summary->computed_at = $now;
        $summary->save();

        return [
            'full'         => $full,
            'corporations' => array_values(array_unique(array_column($months, 'corporation_id'))),
        ];
    }

    /**
     * Turn the raw rows into one entry per corporation and month.
     *
     * Pure, so the tests drive the real thing. Several of the account's
     * characters on one killmail are one kill. A kill on somebody of the same
     * corporation is not counted as a kill for it. Only corporations HR looks
     * after get rows.
     *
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
        array $capsules = []
    ): array {
        $watched = array_flip(array_map('intval', $corporations));
        $months = [];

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
                    'details'        => [
                        'biggest_kill'   => null,
                        'worst_loss'     => null,
                        'first_kill_at'  => null,
                        'pve_systems'    => [],
                        'mining_systems' => [],
                    ],
                ];
            }

            return $key;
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
            if ((bool) $row->final_blow) {
                $months[$key]['final_blows'][$id] = true;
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

            $type = (int) $row->ship_type_id;
            $value = (float) ($prices[$type] ?? 0);
            $details = &$months[$key]['details'];
            if (!isset($capsules[$type]) && $value > 0 && ($details['worst_loss'] === null || $value > $details['worst_loss']['value'])) {
                $details['worst_loss'] = ['killmail_id' => $id, 'type_id' => $type, 'value' => $value, 'at' => $at, 'system_id' => (int) $row->solar_system_id];
            }
            unset($details);
        }

        foreach ($pve as $row) {
            $corporationId = CorpStintService::corpOn($stints[(int) $row->character_id] ?? [], (string) $row->day);
            if ($corporationId === null || !isset($watched[$corporationId])) {
                continue;
            }
            $amount = (float) $row->total;
            if ($amount <= 0) {
                continue;
            }
            $key = $slot($corporationId, (string) $row->day);
            $months[$key]['pve_isk'] += $amount;
            $system = (int) ($row->system_id ?? 0);
            if ($system > 0) {
                $months[$key]['details']['pve_systems'][$system] = ($months[$key]['details']['pve_systems'][$system] ?? 0) + $amount;
            }
        }

        foreach ($mining as $row) {
            $corporationId = CorpStintService::corpOn($stints[(int) $row->character_id] ?? [], (string) $row->day);
            if ($corporationId === null || !isset($watched[$corporationId])) {
                continue;
            }
            $quantity = (float) $row->quantity;
            $type = (int) $row->type_id;
            $m3 = $quantity * (float) ($volumes[$type] ?? 0);
            $key = $slot($corporationId, (string) $row->day);
            $months[$key]['mined_m3'] += $m3;
            $months[$key]['mined_isk'] += $quantity * (float) ($prices[$type] ?? 0);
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
            $out[] = $m;
        }

        usort($out, fn ($a, $b) => [$a['corporation_id'], $a['month']] <=> [$b['corporation_id'], $b['month']]);

        return $out;
    }

    /**
     * Rebuild one corporation's months from its killmails, its wallet and its
     * members' rows. In full the first time, the recent months afterwards.
     *
     * @return int months written
     */
    public function buildCorporation(int $corporationId, bool $forceFull = false): int
    {
        $full = $forceFull || !CorpMonth::where('corporation_id', $corporationId)->exists();
        $from = $full ? null : Carbon::now()->startOfMonth()->subMonths(self::RECENT_MONTHS - 1);

        $months = [];
        $blank = fn (string $m) => ['kills' => 0, 'losses' => 0, 'isk_in' => 0.0, 'isk_out' => 0.0,
            'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0, 'active_members' => 0,
            'details' => ['income' => [], 'spending' => []]];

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
                $months[$row->m] ??= $blank($row->m);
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
                $months[$row->m] ??= $blank($row->m);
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
                $months[$row->m] ??= $blank($row->m);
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

        $members = DB::table('hr_manager_member_months')
            ->where('corporation_id', $corporationId)
            ->when($from !== null, fn ($q) => $q->where('month', '>=', $from->toDateString()))
            ->selectRaw('month as m, SUM(pve_isk) as pve, SUM(mined_m3) as m3, SUM(mined_isk) as isk, COUNT(DISTINCT user_id) as people')
            ->groupBy('month')
            ->get();
        foreach ($members as $row) {
            $key = substr((string) $row->m, 0, 10);
            $months[$key] ??= $blank($key);
            $months[$key]['pve_isk'] = (float) $row->pve;
            $months[$key]['mined_m3'] = (float) $row->m3;
            $months[$key]['mined_isk'] = (float) $row->isk;
            $months[$key]['active_members'] = (int) $row->people;
        }

        $now = Carbon::now();
        DB::transaction(function () use ($corporationId, $from, $months, $now) {
            DB::table('hr_manager_corp_months')
                ->where('corporation_id', $corporationId)
                ->when($from !== null, fn ($q) => $q->where('month', '>=', $from->toDateString()))
                ->delete();

            $rows = [];
            foreach ($months as $month => $m) {
                arsort($m['details']['income']);
                arsort($m['details']['spending']);
                $rows[] = [
                    'corporation_id' => $corporationId,
                    'month'          => $month,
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
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('hr_manager_corp_months')->insert($chunk);
            }
        });

        return count($months);
    }

    // ------------------------------------------------------------------
    // Reads from SeAT
    // ------------------------------------------------------------------

    private function fetchKills(array $characterIds, array $corporations, ?Carbon $from): array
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
            ->get([
                'ka.killmail_id', 'ka.corporation_id', 'ka.final_blow', 'kd.killmail_time', 'kd.solar_system_id',
                'kv.ship_type_id as victim_ship_type_id', 'kv.corporation_id as victim_corporation_id',
            ])
            ->all();
    }

    private function fetchLosses(array $characterIds, array $corporations, ?Carbon $from): array
    {
        if (!Schema::hasTable('killmail_victims')) {
            return [];
        }

        return DB::table('killmail_victims as kv')
            ->join('killmail_details as kd', 'kd.killmail_id', '=', 'kv.killmail_id')
            ->whereIn('kv.character_id', $characterIds)
            ->whereIn('kv.corporation_id', $corporations)
            ->when($from !== null, fn ($q) => $q->where('kd.killmail_time', '>=', $from->toDateTimeString()))
            ->get(['kv.killmail_id', 'kv.corporation_id', 'kv.ship_type_id', 'kd.killmail_time', 'kd.solar_system_id'])
            ->all();
    }

    /** Summed per character, day and system, which is the finest the corp history is used at. */
    private function fetchPve(array $characterIds, ?Carbon $from): array
    {
        if (!Schema::hasTable('character_wallet_journals')) {
            return [];
        }

        return DB::table('character_wallet_journals')
            ->whereIn('character_id', $characterIds)
            ->whereIn('ref_type', self::PVE_REF_TYPES)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->toDateTimeString()))
            ->selectRaw("character_id, DATE(date) as day, CASE WHEN context_id_type = 'system_id' THEN context_id ELSE NULL END as system_id, SUM(amount) as total")
            ->groupBy('character_id', 'day', 'system_id')
            ->get()
            ->all();
    }

    private function fetchMining(array $characterIds, ?Carbon $from): array
    {
        if (!Schema::hasTable('character_minings')) {
            return [];
        }

        return DB::table('character_minings')
            ->whereIn('character_id', $characterIds)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->toDateString()))
            ->selectRaw('character_id, date as day, solar_system_id, type_id, SUM(quantity) as quantity')
            ->groupBy('character_id', 'date', 'solar_system_id', 'type_id')
            ->get()
            ->all();
    }

    /**
     * SeAT's own average price for each type. A ship's is the hull alone, and
     * ore is valued at today's price, so both are estimates and the page says
     * so.
     */
    private function prices(array $typeIds): array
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
    private function coverage(array $characterIds): array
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
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] member stats coverage read failed: ' . $e->getMessage());
        }

        return $coverage;
    }
}
