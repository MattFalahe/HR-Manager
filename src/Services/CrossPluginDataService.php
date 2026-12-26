<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

class CrossPluginDataService
{
    /**
     * Cross-request cache TTL (seconds) for successful bridge responses. Every
     * cross-plugin read (ratting / mining / contribution / blueprint …) funnels
     * through callPluginBridge, and a player profile with many alts fans out to
     * dozens of these per load. They are all multi-month AGGREGATES that barely
     * move minute-to-minute, so a short read-through cache turns repeat loads
     * (and the per-alt fan-out) from dozens of MC dispatches into cache hits,
     * while staying fresh enough for HR's purposes. Only successful responses
     * are cached — "absent / not-registered" states are cheap and must stay
     * live so an install/uninstall reflects immediately.
     */
    private const BRIDGE_CACHE_TTL = 300;

    /**
     * For what reads a corporation's whole wallet journal. That can take
     * seconds, and SeAT fetches the journal about once an hour, so asking again
     * every few minutes only finds the same rows.
     */
    private const JOURNAL_CACHE_TTL = 1800;

    /** Capabilities of Corp Wallet Manager that read that much. */
    private const JOURNAL_CAPABILITIES = [
        'wallet.getDirectorAttribution',
        'wallet.getCorpOutflows',
        'contribution.getCharacterEntries',
    ];

    /** @var array<string, true> plugins that failed to answer */
    private array $failed = [];

    /**
     * The corp wallet entries that hold its share of ratting and missions, and
     * what each was paid for. The same ones Corp Wallet Manager counts.
     */
    public const CORP_RATTING_TYPES = [
        'bounty_prizes'                                   => 'bounty',
        'bounty_prize'                                    => 'bounty',
        'bounty_prize_corporation_tax'                    => 'bounty',
        'ess_escrow_transfer'                             => 'ess',
        'agent_mission_reward'                            => 'mission',
        'agent_mission_time_bonus_reward'                 => 'mission',
        'agent_mission_reward_corporation_tax'            => 'mission',
        'agent_mission_time_bonus_reward_corporation_tax' => 'mission',
    ];

    /** Far enough back to be everything Corp Wallet Manager has counted. */
    private const ALL_MONTHS = 120;

    /** @var array<int, array{until: int, characters: array}> */
    private array $rattingPaid = [];

    /**
     * Cache for plugin availability checks within a single request.
     */
    private array $pluginCache = [];

    /**
     * Sentinel classes proving a sibling plugin is installed WITHOUT
     * needing Manager Core's bridge. Used as the fallback path for
     * plugins whose data HR reads via direct model queries (not bridge
     * capabilities) — so e.g. Mining Manager data still shows on an
     * MM-without-MC install.
     *
     * Only list plugins HR can read DIRECTLY. Corp Wallet Manager is
     * deliberately absent: its contribution data is exposed solely
     * through bridge capabilities, so without MC there is genuinely
     * no path to it — no sentinel would change that.
     */
    private const DIRECT_QUERY_SENTINELS = [
        'mining-manager' => 'MiningManager\MiningManagerServiceProvider',
    ];

    /**
     * Check if a sibling plugin is available.
     *
     * Primary path: Manager Core's PluginBridge::hasPlugin(). When MC
     * is absent, falls back to a sentinel-class existence check for
     * plugins HR reads via direct model queries (see
     * DIRECT_QUERY_SENTINELS) — so the MM integration no longer
     * silently requires MC just to gate a query that never touched
     * the bridge anyway.
     */
    public function isPluginAvailable(string $pluginName): bool
    {
        if (isset($this->pluginCache[$pluginName])) {
            return $this->pluginCache[$pluginName];
        }

        // Bridge path (preferred — authoritative when MC is present).
        if (class_exists('ManagerCore\Services\PluginBridge')) {
            try {
                $bridge = app(\ManagerCore\Services\PluginBridge::class);
                if ($bridge->hasPlugin($pluginName)) {
                    return $this->pluginCache[$pluginName] = true;
                }
            } catch (\Exception $e) {
                // Fall through to the sentinel fallback below.
            }
        }

        // Fallback path: direct sentinel-class check. Lets HR read a
        // sibling plugin's models even when MC isn't installed.
        $sentinel = self::DIRECT_QUERY_SENTINELS[$pluginName] ?? null;
        if ($sentinel !== null && class_exists($sentinel)) {
            return $this->pluginCache[$pluginName] = true;
        }

        return $this->pluginCache[$pluginName] = false;
    }

    /**
     * Get mining history for a character from Mining Manager.
     */
    public function getMiningHistory(int $characterId, int $months = 6): array
    {
        if (!$this->isPluginAvailable('mining-manager')) {
            return ['available' => false, 'data' => []];
        }

        try {
            // Direct model query — all plugins share the same Laravel app
            $summaryClass = 'MiningManager\Models\MiningLedgerMonthlySummary';
            if (!class_exists($summaryClass)) {
                return ['available' => false, 'data' => []];
            }

            $summaries = $summaryClass::where('character_id', $characterId)
                ->where('month', '>=', now()->subMonths($months)->startOfMonth())
                ->orderBy('month', 'desc')
                ->get();

            return [
                'available'        => true,
                'monthly_summaries' => $summaries,
                'total_value'      => $this->mined([$characterId], $months)[$characterId]['value'] ?? 0.0,
                'total_tax'        => $summaries->sum('total_tax'),
            ];
        } catch (\Exception $e) {
            Log::warning('[HR Manager] Mining data fetch failed: ' . $e->getMessage());
            return ['available' => false, 'error' => $e->getMessage()];
        }
    }

    /** Whether Mining Manager's ledger is there to read. One taken off can leave its tables behind. */
    public function readsMiningManager(): bool
    {
        return $this->isPluginAvailable('mining-manager') && Schema::hasTable('mining_ledger');
    }

    /**
     * Mining Manager's ledger by character, day, system and ore, with what the
     * ore was worth that day. Its pages show the same value. Empty without
     * Mining Manager.
     *
     * @param  array<int> $characterIds
     * @return array<object{character_id:int, day:string, solar_system_id:int, type_id:int, quantity:float, value:float}>
     */
    public function miningDays(array $characterIds, ?\DateTimeInterface $from, ?\DateTimeInterface $until): array
    {
        try {
            if ($characterIds === [] || !$this->readsMiningManager()) {
                return [];
            }

            return DB::table('mining_ledger')
                ->whereIn('character_id', $characterIds)
                ->whereNull('deleted_at')
                ->when($from !== null, fn ($q) => $q->where('date', '>=', $from->format('Y-m-d')))
                ->when($until !== null, fn ($q) => $q->where('date', '<', $until->format('Y-m-d')))
                ->selectRaw('character_id, DATE(date) as day, solar_system_id, type_id, SUM(quantity) as quantity, SUM(total_value) as value')
                ->groupBy('character_id', 'day', 'solar_system_id', 'type_id')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Mining Manager ledger read failed: ' . $e->getMessage());
            return [];
        }
    }

    /** The first day Mining Manager has mining of any of them, or null. */
    public function firstMined(array $characterIds): ?string
    {
        if ($characterIds === [] || !$this->readsMiningManager()) {
            return null;
        }
        $first = DB::table('mining_ledger')->whereIn('character_id', $characterIds)->whereNull('deleted_at')->min('date');

        return $first ? substr((string) $first, 0, 10) : null;
    }

    /**
     * Top ores a character mines, by total quantity over the window.
     * Direct query on mining_ledger (MM's raw table) joined to SeAT's
     * invTypes for ore names. "Favourite ores" — what they pull most.
     * Without Mining Manager, from SeAT's own ledger.
     *
     * @return array{available: bool, ores?: array<int,array{type_id:int,name:string,quantity:int}>}
     */
    public function getTopMiningOres(int $characterId, int $months = 6, int $limit = 6): array
    {
        try {
            $since = now()->subMonths($months)->startOfMonth();
            if ($this->readsMiningManager()) {
                // Mining Manager soft-deletes a ledger row that two ESI sources both
                // reported, and the query builder does not skip those as its model would.
                $rows = DB::table('mining_ledger')
                    ->where('character_id', $characterId)
                    ->whereNull('deleted_at')
                    ->where('date', '>=', $since)
                    ->groupBy('type_id')
                    ->selectRaw('type_id, SUM(quantity) as qty')
                    ->orderByDesc('qty')
                    ->limit($limit)
                    ->get();
            } else {
                $rows = collect(app(SeatMiningService::class)->ores($characterId, $since, $limit))
                    ->map(fn (int $units, int $typeId) => (object) ['type_id' => $typeId, 'qty' => $units])->values();
            }

            if ($rows->isEmpty()) {
                return ['available' => true, 'ores' => []];
            }

            $names = DB::table('invTypes')
                ->whereIn('typeID', $rows->pluck('type_id')->all())
                ->pluck('typeName', 'typeID')
                ->toArray();

            $ores = $rows->map(fn($r) => [
                'type_id'  => (int) $r->type_id,
                'name'     => $names[$r->type_id] ?? ('Type #' . $r->type_id),
                'quantity' => (int) $r->qty,
            ])->all();

            return ['available' => true, 'ores' => $ores];
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] getTopMiningOres failed: ' . $e->getMessage());
            return ['available' => false];
        }
    }

    /**
     * Top solar systems a character mines in, by total quantity over
     * the window. Direct query on mining_ledger joined to SeAT's
     * solar_systems for names. "Favourite systems" — where they mine.
     *
     * @return array{available: bool, systems?: array<int,array{system_id:int,name:string,quantity:int,entries:int}>}
     */
    public function getTopMiningSystems(int $characterId, int $months = 6, int $limit = 6): array
    {
        try {
            $since = now()->subMonths($months)->startOfMonth();
            if ($this->readsMiningManager()) {
                $rows = DB::table('mining_ledger')
                    ->where('character_id', $characterId)
                    ->whereNull('deleted_at')
                    ->where('date', '>=', $since)
                    ->groupBy('solar_system_id')
                    ->selectRaw('solar_system_id, SUM(quantity) as qty, COUNT(*) as entries')
                    ->orderByDesc('qty')
                    ->limit($limit)
                    ->get();
            } else {
                $rows = collect(app(SeatMiningService::class)->systems($characterId, $since, $limit))
                    ->map(fn (array $s, int $systemId) => (object) ['solar_system_id' => $systemId, 'qty' => $s['quantity'], 'entries' => $s['days']])->values();
            }

            if ($rows->isEmpty()) {
                return ['available' => true, 'systems' => []];
            }

            $names = [];
            if (Schema::hasTable('solar_systems')) {
                $names = DB::table('solar_systems')
                    ->whereIn('system_id', $rows->pluck('solar_system_id')->all())
                    ->pluck('name', 'system_id')
                    ->toArray();
            }

            $systems = $rows->map(fn($r) => [
                'system_id' => (int) $r->solar_system_id,
                'name'      => $names[$r->solar_system_id] ?? ('System #' . $r->solar_system_id),
                'quantity'  => (int) $r->qty,
                'entries'   => (int) $r->entries,
            ])->all();

            return ['available' => true, 'systems' => $systems];
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] getTopMiningSystems failed: ' . $e->getMessage());
            return ['available' => false];
        }
    }

    /**
     * Mining event attendance for a character — how many of the corp's
     * ore ops they showed up to. A strong engagement / retention
     * signal: "attended 8 of the corp's 12 ops (67%)".
     *
     * Numerator: distinct REAL events (completed/active, never planned)
     * the character has an event_participants row for, in the window.
     * Denominator: all real corp events in the window. Rate = the
     * fraction of ops they participated in.
     *
     * Also returns the most recent events with the character's mined
     * quantity so the profile can show "what they brought".
     *
     * @return array{available: bool, attended?: int, total_events?: int,
     *               rate_pct?: ?int, recent?: array}
     */
    public function getMiningEventAttendance(int $characterId, int $corporationId, int $months = 6): array
    {
        if (!$this->isPluginAvailable('mining-manager')
            || !Schema::hasTable('mining_events')
            || !Schema::hasTable('event_participants')) {
            return ['available' => false];
        }
        try {
            $since = now()->subMonths($months);
            $realStatuses = ['completed', 'active'];

            // Denominator: corp's real events in the window.
            $totalEvents = DB::table('mining_events')
                ->where('corporation_id', $corporationId)
                ->whereIn('status', $realStatuses)
                ->where('start_time', '>=', $since)
                ->count();

            // Events this character participated in (corp-scoped, real).
            $attendedRows = DB::table('event_participants as ep')
                ->join('mining_events as me', 'me.id', '=', 'ep.event_id')
                ->where('ep.character_id', $characterId)
                ->where('me.corporation_id', $corporationId)
                ->whereIn('me.status', $realStatuses)
                ->where('me.start_time', '>=', $since)
                ->orderByDesc('me.start_time')
                ->get([
                    'me.id', 'me.name', 'me.start_time', 'me.type',
                    'ep.quantity_mined', 'ep.value_mined',
                ]);

            $attended = $attendedRows->count();
            $ratePct = $totalEvents > 0 ? (int) round(($attended / $totalEvents) * 100) : null;

            $recent = $attendedRows->take(5)->map(fn($r) => [
                'event_id' => (int) $r->id,
                'name'     => $r->name ?: ('Op #' . $r->id),
                'date'     => $r->start_time,
                'type'     => $r->type,
                'quantity' => (int) ($r->quantity_mined ?? 0),
                'value'    => (float) ($r->value_mined ?? 0),
            ])->all();

            return [
                'available'    => true,
                'attended'     => $attended,
                'total_events' => $totalEvents,
                'rate_pct'     => $ratePct,
                'recent'       => $recent,
            ];
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] getMiningEventAttendance failed: ' . $e->getMessage());
            return ['available' => false];
        }
    }

    /**
     * How many of the corporation's mining ops each character joined, in one
     * read. An op without a corporation is open to everybody, this one
     * included. A character who joined none is left out.
     *
     * @param  array<int>  $characterIds
     * @return array<int, int>
     */
    public function opsJoined(array $characterIds, int $corporationId, int $months = 6): array
    {
        if (!$this->isPluginAvailable('mining-manager') || !Schema::hasTable('mining_events') || !Schema::hasTable('event_participants')) {
            return [];
        }

        return DB::table('event_participants as ep')
            ->join('mining_events as me', 'me.id', '=', 'ep.event_id')
            ->whereIn('ep.character_id', $characterIds)
            ->where(fn ($q) => $q->where('me.corporation_id', $corporationId)->orWhereNull('me.corporation_id'))
            ->whereIn('me.status', ['completed', 'active'])
            ->where('me.start_time', '>=', now()->subMonths($months))
            ->groupBy('ep.character_id')
            ->selectRaw('ep.character_id, COUNT(DISTINCT me.id) AS joined')
            ->pluck('joined', 'character_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * How often one player mined at the corporation's moons, asked of Mining
     * Manager: which chunk was up when is its own bookkeeping.
     *
     * @param  array<int> $characterIds every character of theirs
     * @return array{window:int, moons:int, days:int, chunks:int, value:float, last:?string}|null
     *         null without a Mining Manager that answers, or when they mined none
     */
    public function getMoonMining(array $characterIds, int $days = 90): ?array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds))));
        if ($ids === []) {
            return null;
        }
        // The same player in another order is the same question to the cache.
        sort($ids);

        $answer = $this->callPluginBridge('mining-manager', 'mining.getCharacterMoonMining', [$ids, $days])['data'] ?? null;
        if (!is_array($answer) || isset($answer['error']) || empty($answer['mining_days'])) {
            return null;
        }

        return [
            'window' => (int) ($answer['days_back'] ?? $days),
            'moons'  => (int) ($answer['moons'] ?? 0),
            'days'   => (int) $answer['mining_days'],
            'chunks' => (int) ($answer['chunks'] ?? 0),
            'value'  => (float) ($answer['total_isk_value'] ?? 0),
            'last'   => $answer['last_mined'] ?? null,
        ];
    }

    /**
     * Combined mining-engagement picture for one or many characters (pass a
     * whole account's ids to sum across alts). Batched — one query per metric —
     * so it's cheap even for a 30-alt account.
     *
     * Deliberately broader than event attendance alone, because a corp that
     * doesn't run scheduled ops made "attended 0 of 2 ops" read like a red flag
     * when it was really "we barely use events". So this also surfaces:
     *   - total ore value + active mining months (are they mining at all?),
     *   - scheduled-op attendance ONLY when the corp actually runs ops,
     *   - moon-mining: how many chunks the CORP pulled, and the moon-ore value
     *     these characters mined at the corp's own moon structures
     *     (mining_ledger.is_moon_ore at the corp's moon_extractions structures).
     *
     * has_ops / has_moons let the view show each dimension only when it's real.
     * Without Mining Manager only the ore value and the months are there, from
     * SeAT's own ledger, and from_seat says so.
     *
     * @param  array<int>  $characterIds
     * @return array{available:bool,has_data:bool,has_ops:bool,has_moons:bool,ore_value:float,moon_ore_value:float,active_months:int,ops_total:int,ops_attended:int,ops_rate:?int,moon_pulls_total:int,months:int,from_seat:bool}
     */
    public function getMiningEngagement(array $characterIds, int $corporationId, int $months = 6): array
    {
        $out = [
            'available' => false, 'has_data' => false, 'has_ops' => false, 'has_moons' => false,
            'ore_value' => 0.0, 'moon_ore_value' => 0.0, 'active_months' => 0,
            'ops_total' => 0, 'ops_attended' => 0, 'ops_rate' => null,
            'moon_pulls_total' => 0, 'months' => $months, 'from_seat' => false,
        ];

        $characterIds = array_values(array_unique(array_filter(array_map('intval', $characterIds))));
        if (empty($characterIds)) {
            return $out;
        }
        if (!$this->readsMiningManager()) {
            try {
                $mined = app(SeatMiningService::class)->totals($characterIds, now()->subMonths($months)->startOfMonth());
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] mining from SeAT failed: ' . $e->getMessage());
                return $out;
            }

            return array_merge($out, [
                'available' => true, 'has_data' => $mined['active_months'] > 0, 'from_seat' => true,
                'ore_value' => $mined['value'], 'active_months' => $mined['active_months'],
            ]);
        }
        $out['available'] = true;
        $since = now()->subMonths($months);

        try {
            // The Activity breakdown, the Assessment and My Corp add up the same
            // rows, so every ore value agrees.
            $mined = $this->mined($characterIds, $months);
            $out['ore_value']     = (float) array_sum(array_column($mined, 'value'));
            $out['active_months'] = count(array_unique(array_merge(...array_values(array_column($mined, 'months')))));

            // Scheduled-op attendance — only meaningful when the corp runs ops.
            if (Schema::hasTable('mining_events') && Schema::hasTable('event_participants')) {
                $real = ['completed', 'active'];
                $out['ops_total'] = (int) DB::table('mining_events')
                    ->where('corporation_id', $corporationId)
                    ->whereIn('status', $real)
                    ->where('start_time', '>=', $since)
                    ->count();
                if ($out['ops_total'] > 0) {
                    $out['ops_attended'] = (int) DB::table('event_participants as ep')
                        ->join('mining_events as me', 'me.id', '=', 'ep.event_id')
                        ->whereIn('ep.character_id', $characterIds)
                        ->where('me.corporation_id', $corporationId)
                        ->whereIn('me.status', $real)
                        ->where('me.start_time', '>=', $since)
                        ->distinct()
                        ->count('me.id');
                    $out['ops_rate'] = (int) round($out['ops_attended'] / $out['ops_total'] * 100);
                    $out['has_ops']  = true;
                }
            }

            // Moon mining — only when the corp actually runs moon extractions.
            if (Schema::hasTable('moon_extractions')) {
                $out['moon_pulls_total'] = (int) DB::table('moon_extractions')
                    ->where('corporation_id', $corporationId)
                    ->where('chunk_arrival_time', '>=', $since)
                    ->count();
                if ($out['moon_pulls_total'] > 0) {
                    $out['has_moons'] = true;
                    $moonStructures = DB::table('moon_extractions')
                        ->where('corporation_id', $corporationId)
                        ->distinct()
                        ->pluck('structure_id')
                        ->map(fn ($s) => (int) $s)
                        ->all();
                    if (!empty($moonStructures)) {
                        $out['moon_ore_value'] = (float) DB::table('mining_ledger')
                            ->whereIn('character_id', $characterIds)
                            ->whereNull('deleted_at')
                            ->whereIn('observer_id', $moonStructures)
                            ->where('is_moon_ore', 1)
                            ->where('date', '>=', $since)
                            ->sum('total_value');
                    }
                }
            }

            $out['has_data'] = $out['ore_value'] > 0 || $out['ops_total'] > 0 || $out['moon_pulls_total'] > 0;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] getMiningEngagement failed: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Get tax records for a character from Mining Manager.
     *
     * compliance_pct is null when no bill has been settled or missed yet, which
     * is not the same as having paid everything.
     */
    public function getTaxHistory(int $characterId, int $months = 6): array
    {
        try {
            $taxes = $this->taxBills([$characterId], $months);
            if ($taxes === null) {
                return ['available' => false, 'data' => []];
            }

            $billed = $this->taxBillsAskedFor($taxes);
            $totals = $this->sumTaxBills($taxes);

            return [
                'available'      => true,
                'tax_records'    => $taxes,
                'total_owed'     => $billed->sum(fn ($tax) => $this->taxBillDue($tax)),
                'total_paid'     => $billed->sum('amount_paid'),
                'compliance_pct' => self::compliancePct($totals['owed'], $totals['paid']),
            ] + $totals;
        } catch (\Exception $e) {
            Log::warning('[HR Manager] Tax data fetch failed: ' . $e->getMessage());
            return ['available' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Mining tax each character was asked for and paid, in one read. Every
     * compliance figure in HR is worked out from this count, so the classifier,
     * the profiles and Corp Health cannot disagree about who is behind.
     *
     * owed and paid cover the bills that are paid or past due, not_due is what
     * the bills still inside their time to pay ask for, late is how many bills
     * are past due and not fully paid. A character with no bills is left out.
     *
     * @param  array<int>  $characterIds
     * @return array<int, array{owed: float, paid: float, not_due: float, late: int}>|null
     *         null when Mining Manager's bills cannot be read
     */
    public function getTaxTotals(array $characterIds, int $months = 6): ?array
    {
        try {
            $taxes = $this->taxBills($characterIds, $months);

            return $taxes === null ? null : $taxes
                ->groupBy('character_id')
                ->map(fn ($own) => $this->sumTaxBills($own))
                ->all();
        } catch (\Exception $e) {
            Log::warning('[HR Manager] Tax totals fetch failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Share paid of what was owed. Null when nothing was owed. */
    public static function compliancePct(float $owed, float $paid): ?float
    {
        return $owed > 0 ? round(($paid / $owed) * 100, 2) : null;
    }

    /** Bills raised in the window, newest first, or null without Mining Manager. */
    private function taxBills(array $characterIds, int $months)
    {
        $taxClass = 'MiningManager\Models\MiningTax';
        if (!$this->isPluginAvailable('mining-manager') || !class_exists($taxClass)) {
            return null;
        }

        return $taxClass::whereIn('character_id', $characterIds)
            ->where('created_at', '>=', now()->subMonths($months)->startOfMonth())
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * A bill a director let off, waived or exempted, counts as never billed in
     * Mining Manager. Read as owed and unpaid it marked the member down, and
     * could list them as an untaxed earner on Corp Health, for a bill nobody
     * was asked to pay.
     */
    private function taxBillsAskedFor($taxes)
    {
        return $taxes->whereNotIn('status', ['waived', 'exempted']);
    }

    /**
     * What the member is asked to pay: the bill less any part a director waived
     * (Mining Manager 3.0.1). Older Mining Manager has no part waiver, so the
     * bill is all of it.
     */
    private function taxBillDue($tax): float
    {
        return method_exists($tax, 'getAmountDue')
            ? (float) $tax->getAmountDue()
            : (float) $tax->amount_owed;
    }

    /** @return array{owed: float, paid: float, not_due: float, late: int} */
    private function sumTaxBills($taxes): array
    {
        $sum = ['owed' => 0.0, 'paid' => 0.0, 'not_due' => 0.0, 'late' => 0];

        foreach ($this->taxBillsAskedFor($taxes) as $tax) {
            $due = $this->taxBillDue($tax);

            // Capped at what the bill asks for, so paying one bill over never
            // hides another left unpaid.
            $paid = min((float) ($tax->amount_paid ?? 0), $due);

            // Only bills that are settled or late are judged. A bill still
            // inside its time to pay has not been missed, so counting it as
            // unpaid marked a member down the day the bill was raised.
            if ($this->isJudgedTaxBill($tax)) {
                $sum['owed'] += $due;
                $sum['paid'] += $paid;
                $sum['late'] += $paid < $due ? 1 : 0;
            } else {
                $sum['not_due'] += $due - $paid;
            }
        }

        return $sum;
    }

    /**
     * Whether a Mining Manager bill counts toward compliance yet: paid in
     * full, or past its due date by Mining Manager's own rule, so the two
     * plugins agree on who is late. A bill whose due date cannot be read
     * counts, as every bill did before.
     */
    private function isJudgedTaxBill($tax): bool
    {
        if (in_array($tax->status, ['paid', 'overdue'], true)) {
            return true;
        }

        try {
            return !method_exists($tax, 'isOverdue') || (bool) $tax->isOverdue();
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Value each character mined over the window, in one read. A character who
     * mined nothing is left out.
     *
     * @param  array<int>  $characterIds
     * @return array<int, float>
     */
    public function getMiningValueTotals(array $characterIds, int $months = 6): array
    {
        if ($characterIds === [] || !$this->readsMiningManager()) {
            return [];
        }

        try {
            return array_map(fn (array $own) => $own['value'], $this->mined($characterIds, $months));
        } catch (\Exception $e) {
            Log::warning('[HR Manager] Mining totals fetch failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * What each character mined, from Mining Manager's ledger. Not from its
     * monthly summaries: a month gets one only once it is over, so the month
     * going on now would be missing.
     *
     * @param  array<int> $characterIds
     * @return array<int, array{value: float, months: array<string>}>
     */
    private function mined(array $characterIds, int $months): array
    {
        $rows = DB::table('mining_ledger')
            ->whereIn('character_id', $characterIds)
            ->whereNull('deleted_at')
            ->where('date', '>=', now()->subMonths($months)->startOfMonth()->toDateString())
            ->selectRaw("character_id, DATE_FORMAT(date, '%Y-%m') AS month, SUM(total_value) AS val")
            ->groupBy('character_id', 'month')
            ->get();

        $mined = [];
        foreach ($rows as $row) {
            $mined[(int) $row->character_id]['value'] = ($mined[(int) $row->character_id]['value'] ?? 0.0) + (float) $row->val;
            $mined[(int) $row->character_id]['months'][] = (string) $row->month;
        }

        return $mined;
    }

    /**
     * Get ore breakdown for a character from Mining Manager.
     */
    public function getOreBreakdown(int $characterId, int $months = 6): array
    {
        if (!$this->isPluginAvailable('mining-manager')) {
            return ['available' => false, 'data' => []];
        }

        try {
            $summaryClass = 'MiningManager\Models\MiningLedgerMonthlySummary';
            if (!class_exists($summaryClass)) {
                return ['available' => false, 'data' => []];
            }

            $summaries = $summaryClass::where('character_id', $characterId)
                ->where('month', '>=', now()->subMonths($months)->startOfMonth())
                ->whereNotNull('ore_breakdown')
                ->get();

            // Merge ore_breakdown JSON from all months. Newer Mining
            // Manager versions store each ore as a nested object
            // {volume, value} rather than a flat number, so the
            // straight `+` failed with "int + array". This handles
            // both shapes plus the case where the row is a plain
            // numeric (legacy data).
            $breakdown = [];
            foreach ($summaries as $summary) {
                $ores = $summary->ore_breakdown;
                if (is_array($ores)) {
                    foreach ($ores as $ore => $value) {
                        if (is_numeric($value)) {
                            $numeric = (float) $value;
                        } elseif (is_array($value)) {
                            // Prefer ISK value over raw volume; fall
                            // back to either if one is missing.
                            $numeric = (float) ($value['value'] ?? $value['volume'] ?? $value['amount'] ?? 0);
                        } elseif (is_object($value)) {
                            $numeric = (float) ($value->value ?? $value->volume ?? $value->amount ?? 0);
                        } else {
                            $numeric = 0;
                        }
                        $breakdown[$ore] = ($breakdown[$ore] ?? 0) + $numeric;
                    }
                }
            }

            arsort($breakdown);

            return [
                'available' => true,
                'breakdown' => $breakdown,
            ];
        } catch (\Exception $e) {
            Log::warning('[HR Manager] Ore breakdown fetch failed: ' . $e->getMessage());
            return ['available' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * What each pilot's ratting and missions paid the corp, by month, with
     * bounties, ESS and missions apart: character id => last_activity and
     * months. The corp wallet takes a share of every one of them and names the
     * pilot, registered or not.
     *
     * Corp Wallet Manager answers from 3.0.3. Without it, or with an older one
     * that has no ESS in its ratting figures, the same wallet entries are read
     * here, so the figure is the same either way.
     *
     * @return array<int, array{last_activity: string, months: array<string, array{bounty: float, ess: float, mission: float}>}>
     */
    public function getCorpRattingPaid(int $corporationId): array
    {
        // Kept on the object as well: a page asks once for every character,
        // and a whole corp's months are slow to unpack from the cache.
        $kept = $this->rattingPaid[$corporationId] ?? null;
        if ($kept !== null && $kept['until'] > time()) {
            return $kept['characters'];
        }

        $characters = Cache::get('hr-ratting-paid-' . $corporationId);
        if (!is_array($characters)) {
            $answer = $this->callBridge('ratting.getCorpMonthly', [$corporationId, 0]);
            $characters = $answer['data']['characters'] ?? $this->readCorpRattingPaid($corporationId);
            // Nothing at all is asked again soon: it is also what a failed read leaves.
            Cache::put('hr-ratting-paid-' . $corporationId, $characters, $characters === [] ? self::BRIDGE_CACHE_TTL : self::JOURNAL_CACHE_TTL);
        }

        $this->rattingPaid[$corporationId] = ['until' => time() + self::BRIDGE_CACHE_TTL, 'characters' => $characters];

        return $characters;
    }

    private function readCorpRattingPaid(int $corporationId): array
    {
        $characters = [];

        try {
            if (!Schema::hasTable('corporation_wallet_journals')) {
                return [];
            }
            $rows = DB::table('corporation_wallet_journals')
                ->where('corporation_id', $corporationId)
                ->where('second_party_id', '>=', 90_000_000)
                ->whereIn('ref_type', array_keys(self::CORP_RATTING_TYPES))
                ->groupBy('second_party_id', 'month', 'ref_type')
                ->selectRaw("second_party_id, DATE_FORMAT(date, '%Y-%m') AS month, ref_type, SUM(amount) AS total, MAX(date) AS last_activity")
                ->get();

            foreach ($rows as $row) {
                $id = (int) $row->second_party_id;
                $characters[$id]['last_activity'] = max($characters[$id]['last_activity'] ?? '', (string) $row->last_activity);
                $characters[$id]['months'][$row->month] ??= ['bounty' => 0.0, 'ess' => 0.0, 'mission' => 0.0];
                $characters[$id]['months'][$row->month][self::CORP_RATTING_TYPES[$row->ref_type]] += (float) $row->total;
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Corp ratting read failed: ' . $e->getMessage());
        }

        return $characters;
    }

    /** @return array<string> the current month and the ones before it, newest first, as Corp Wallet Manager names them */
    public static function lastMonths(int $months): array
    {
        $first = now()->startOfMonth();

        return array_map(fn (int $back) => $first->copy()->subMonthsNoOverflow($back)->format('Y-m'), range(0, max(1, $months) - 1));
    }

    // ==================================================================
    // CWM round-2 wallet signals — consumed by the Corp Health classifier
    // and the member profile's Wallet Activity panel. Every method goes
    // through MC's PluginBridge with a capability-name string; HR has no
    // direct reference to the corp-wallet-manager class namespace.
    //
    // All methods return ['available' => bool, ...] so callers can branch
    // on whether MC is installed AND the underlying CWM capability is
    // registered. Returning a structured "not available" instead of
    // throwing means the classifier can simply skip that scoring input
    // when CWM isn't on the install.
    // ==================================================================

    /**
     * Trend slope, average velocity, last-3-months vs prior-3-months
     * %-change, full per-period contribution series. HR uses the slope
     * + recent_vs_prior_pct as direct classifier inputs.
     */
    public function getCharacterContributionTrend(int $characterId, int $corporationId, int $months = 6): array
    {
        $answer = $this->callBridge('contribution.getCharacterTrend', [$characterId, $corporationId, $months]);
        $paid = $this->contributionMonths($characterId, $corporationId);
        if (!is_array($answer['data'] ?? null) || $paid === null) {
            return $answer;
        }

        $series = array_map(fn ($month) => ['period' => $month, 'amount' => $paid[$month] ?? 0.0], self::lastMonths($months));

        return ['data' => ['months' => $months, 'series' => $series] + self::trendOf(array_column($series, 'amount'))] + $answer;
    }

    /**
     * Zero-contribution gap analysis — gap_count, longest_gap_months,
     * months_with_activity, last_active_period. Drives the purge
     * workflow's T-7/T-3/T-48/T-0 ladder.
     */
    public function getCharacterActivityGaps(int $characterId, int $corporationId, int $months = 12): array
    {
        $answer = $this->callBridge('contribution.getActivityGaps', [$characterId, $corporationId, $months]);
        $paid = $this->contributionMonths($characterId, $corporationId);
        if (!is_array($answer['data'] ?? null) || $paid === null) {
            return $answer;
        }

        $gaps = array_map(fn ($month) => ['period' => $month, 'active' => isset($paid[$month])], self::lastMonths($months));
        $active = array_column(array_filter($gaps, fn ($gap) => $gap['active']), 'period');
        $runs = explode('1', implode('', array_map(fn ($gap) => $gap['active'] ? '1' : '0', $gaps)));

        return ['data' => [
            'gaps'                 => $gaps,
            'gap_count'            => count($gaps) - count($active),
            'longest_gap_months'   => max(array_map('strlen', $runs)),
            'months_with_activity' => count($active),
            'last_active_period'   => $active[0] ?? null,
        ]] + $answer;
    }

    /**
     * Contributed minus withdrawn over trailing N months, as net_position.
     * is_net_positive flag + withdrawal/contribution ratio catches "takes
     * more than they give" patterns.
     */
    public function getCharacterNetPosition(int $characterId, int $corporationId, int $months = 6): array
    {
        $answer = $this->callBridge('contribution.getNetPosition', [$characterId, $corporationId, $months]);
        $missed = array_sum(array_intersect_key(
            $this->uncountedRatting($characterId, $corporationId),
            array_flip(self::lastMonths($months))
        ));
        if (!is_array($answer['data'] ?? null) || $missed <= 0) {
            return $answer;
        }

        $net = $answer['data'];
        $net['total_contributed'] = (float) ($net['total_contributed'] ?? 0) + $missed;
        $net['net_position'] = (float) ($net['net_position'] ?? 0) + $missed;
        $net['is_net_positive'] = $net['net_position'] >= 0;
        $net['withdrawal_to_contribution_ratio'] = (float) ($net['total_withdrawn'] ?? 0) / $net['total_contributed'];

        return ['data' => $net] + $answer;
    }

    /**
     * All-time aggregate — lifetime_total_contributed,
     * lifetime_total_withdrawn, months_active, first/last contribution
     * period. Used by the milestone history events + the "tenure summary"
     * UI line on the member profile.
     */
    public function getCharacterLifetimeSummary(int $characterId, int $corporationId): array
    {
        $answer = $this->callBridge('contribution.getLifetimeSummary', [$characterId, $corporationId]);
        $paid = $this->contributionMonths($characterId, $corporationId);
        if (!is_array($answer['data'] ?? null) || $paid === null) {
            return $answer;
        }

        return ['data' => [
            'lifetime_total_contributed' => (float) ($answer['data']['lifetime_total_contributed'] ?? 0)
                + array_sum($this->uncountedRatting($characterId, $corporationId)),
            'months_active'              => count($paid),
            'first_contribution_period'  => min(array_keys($paid)),
            'last_contribution_period'   => max(array_keys($paid)),
        ] + $answer['data']] + $answer;
    }

    /**
     * Ratting and missions in the corp wallet that Corp Wallet Manager did not
     * count for this character, by month. Before 3.0.3 it looked for the pilot
     * in the wrong place and missed most of them, and the months it counted
     * then stay as they were. Its contribution figures are short by this much,
     * which had somebody who only rats down as never having paid anything in.
     *
     * Never below zero: SeAT can have dropped old wallet entries that Corp
     * Wallet Manager did count.
     *
     * @return array<string, float>
     */
    private function uncountedRatting(int $characterId, int $corporationId): array
    {
        $months = $this->getCorpRattingPaid($corporationId)[$characterId]['months'] ?? [];
        if ($months === []) {
            return [];
        }

        $counted = $this->contributionByMonth($characterId, $corporationId);
        if ($counted === null) {
            return [];
        }

        $missed = [];
        foreach ($months as $month => $paid) {
            $gap = array_sum($paid) - ($counted[$month]['ratting'] ?? 0) - ($counted[$month]['mission'] ?? 0);
            // Under an ISK is rounding.
            if ($gap >= 1) {
                $missed[$month] = $gap;
            }
        }

        return $missed;
    }

    /**
     * What the character paid in by month with the uncounted ratting added,
     * only the months they paid something. Null when Corp Wallet Manager missed
     * nothing, so its own answer stands.
     *
     * @return array<string, float>|null
     */
    private function contributionMonths(int $characterId, int $corporationId): ?array
    {
        $missed = $this->uncountedRatting($characterId, $corporationId);
        if ($missed === []) {
            return null;
        }

        $paid = array_map('array_sum', $this->contributionByMonth($characterId, $corporationId) ?? []);
        foreach ($missed as $month => $amount) {
            $paid[$month] = ($paid[$month] ?? 0.0) + $amount;
        }

        return array_filter($paid, fn ($amount) => $amount > 0);
    }

    /**
     * Corp Wallet Manager's count of what the character paid in, by month and
     * category, over everything it has. Withdrawals are in its answer too and
     * are left out: they are not something the member paid in.
     *
     * @return array<string, array<string, float>>|null null when it cannot be asked
     */
    private function contributionByMonth(int $characterId, int $corporationId): ?array
    {
        $answer = $this->callBridge('contribution.getCharacterByCategory', [$characterId, $corporationId, self::ALL_MONTHS]);
        if (!($answer['available'] ?? false)) {
            return null;
        }

        $months = [];
        foreach ($answer['data']['by_period'] ?? [] as $period) {
            foreach ($period as $category => $figures) {
                if (is_array($figures) && $category !== 'withdrawal') {
                    $months[$period['period']][$category] = (float) ($figures['amount'] ?? 0);
                }
            }
        }

        return $months;
    }

    /**
     * Where monthly amounts are heading, newest month first: the slope of the
     * line through them, and the last three months against the three before.
     * Worked out as Corp Wallet Manager does.
     */
    private static function trendOf(array $amounts): array
    {
        $oldestFirst = array_reverse($amounts);
        $count = count($oldestFirst);
        $middle = ($count - 1) / 2;
        $average = array_sum($oldestFirst) / $count;

        $rise = $run = 0.0;
        foreach ($oldestFirst as $i => $amount) {
            $rise += ($i - $middle) * ($amount - $average);
            $run += ($i - $middle) ** 2;
        }

        $recent = array_sum(array_slice($amounts, 0, 3)) / 3;
        $prior = array_sum(array_slice($amounts, 3, 3)) / 3;

        return [
            'slope'               => $run > 0 ? $rise / $run : 0.0,
            'recent_vs_prior_pct' => $prior > 0 ? max(-10.0, min(10.0, $recent / $prior - 1)) : null,
        ];
    }

    /**
     * Where this member ranks among everybody who contributed to the corp over
     * the trailing months: percentile is the share of them this member paid in
     * more than. UI uses for the "top X% contributor" badge.
     *
     * Ranked here from the corp roll-up because Corp Wallet Manager's own
     * ranking covers one calendar month, which puts the whole corp at the
     * bottom on the first of every month. data is null when nobody contributed,
     * so an empty corp shows no rank rather than a bad one.
     */
    public function getCharacterContributionPercentile(int $characterId, int $corporationId, int $months = 3): array
    {
        $answer = $this->getCorpMemberFinancials($corporationId, $months);

        $amounts = [];
        foreach ($answer['data']['members'] ?? [] as $member) {
            $id = (int) ($member['character_id'] ?? 0);
            $amount = (float) ($member['lifetime_contribution'] ?? 0);
            if ($amount > 0 && $id !== $corporationId) {
                $amounts[$id] = $amount;
            }
        }
        if ($amounts === []) {
            return ['data' => null] + $answer;
        }

        $own = $amounts[$characterId] ?? 0.0;
        $sorted = array_values($amounts);
        sort($sorted);
        $total = count($sorted);
        $below = count(array_filter($sorted, fn ($amount) => $amount < $own));

        return ['data' => [
            'character_amount'   => $own,
            'percentile'         => round($below / $total * 100, 1),
            'corp_median'        => ($sorted[intdiv($total - 1, 2)] + $sorted[intdiv($total, 2)]) / 2,
            'total_contributors' => $total,
        ]] + $answer;
    }

    /**
     * Per-character MM tax compliance over months. Returns null
     * top-level when MM isn't installed (the underlying CWM capability
     * returns null in that case); HR's classifier treats "null"
     * specifically as "no tax signal to score on" and skips this input
     * rather than scoring zero.
     *
     * The figures are HR's own count of the same Mining Manager bills. CWM
     * 3.0.2 counts a bill as unpaid from the day it was raised, later versions
     * do not, and Corp Health needs the count for members CWM has no row for.
     * total_owed and total_paid cover the bills compliance_pct is worked out
     * from; not_due is billed but still inside its time to pay.
     */
    public function getCharacterTaxCompliance(int $characterId, int $corporationId, int $months = 6): array
    {
        $answer = $this->callBridge('contribution.getCharacterTaxCompliance', [$characterId, $corporationId, $months]);

        $tax = $answer['data'] ?? null;
        if (!is_array($tax) && !is_object($tax)) {
            return $answer;
        }

        $totals = $this->getTaxTotals([$characterId], $months);
        if ($totals === null) {
            return ['data' => null] + $answer;
        }
        $own = $totals[$characterId] ?? ['owed' => 0.0, 'paid' => 0.0, 'not_due' => 0.0, 'late' => 0];

        return ['data' => [
            'total_owed'     => $own['owed'],
            'total_paid'     => $own['paid'],
            'compliance_pct' => self::compliancePct($own['owed'], $own['paid']),
            'not_due'        => $own['not_due'],
            'late_bills'     => $own['late'],
        ]] + $answer;
    }

    /**
     * Best-effort director-action attribution for a corp's outgoing
     * payments. Critical-alert pathway uses to flag directors moving
     * large ISK while otherwise quiet.
     */
    public function getDirectorAttribution(int $corporationId, int $months = 3, int $minAmount = 50_000_000): array
    {
        return $this->callBridge('wallet.getDirectorAttribution', [$corporationId, $months, $minAmount]);
    }

    /**
     * Corp wallet OUTFLOWS over a window, grouped by recipient. Powers
     * the Corp Health "Wallet Outflows" card — where is the corp wallet
     * spending its ISK, who's receiving it, and how much is
     * unattributed (CCP rarely structures the acting director on
     * outgoing journal entries). Director-tier surface.
     */
    public function getCorpOutflows(int $corporationId, int $months = 3): array
    {
        return $this->callBridge('wallet.getCorpOutflows', [$corporationId, $months]);
    }

    /**
     * Corp-level financial summary from CWM: live wallet balance + income /
     * expense / net over a window + per-month trend. Powers the Corp Health
     * Economy "financial pulse" strip. Needs CWM v3.1+ (the wallet.getCorpSummary
     * capability); older CWM / no MC returns the standard unavailable envelope.
     */
    public function getCorpFinancialSummary(int $corporationId, int $months = 6): array
    {
        return $this->callBridge('wallet.getCorpSummary', [$corporationId, $months]);
    }

    /**
     * Corp-wide per-member financial roll-up from CWM — EVERY member with
     * wallet activity (registered or not), in one call. Powers the Corp
     * Health Wallet Insights cards corp-wide instead of HR's registered-only
     * assessment cache. months=0 = all-time. Returns the standard bridge
     * envelope: ['available' => bool, 'data' => ['available', 'members' =>
     * [...]]].
     */
    public function getCorpMemberFinancials(int $corporationId, int $months = 0): array
    {
        $answer = $this->callBridge('contribution.getCorpMemberSummary', [$corporationId, $months]);
        if (!is_array($answer['data']['members'] ?? null)) {
            return $answer;
        }

        $members = array_column($answer['data']['members'], null, 'character_id');
        $window = $months > 0 ? array_flip(self::lastMonths($months)) : null;
        foreach ($this->getCorpRattingPaid($corporationId) as $id => $pilot) {
            $paid = $window === null ? $pilot['months'] : array_intersect_key($pilot['months'], $window);
            $missed = array_sum(array_map('array_sum', $paid)) - (float) ($members[$id]['ratting_income'] ?? 0);
            if ($missed < 1) {
                continue;
            }
            $members[$id] ??= ['character_id' => $id];
            $members[$id]['active_months'] = max((int) ($members[$id]['active_months'] ?? 0), count($paid));
            foreach (['lifetime_contribution', 'ratting_income', 'net_position'] as $figure) {
                $members[$id][$figure] = (float) ($members[$id][$figure] ?? 0) + $missed;
            }
        }

        return ['data' => ['members' => array_values($members)] + $answer['data']] + $answer;
    }

    /**
     * Per-category breakdown of a character's contributions (donations /
     * mining tax / ratting tax / etc.). Powers the "top contribution
     * categories" subsection on the member profile's Wallet Activity
     * panel.
     *
     * CWM answers month by month. categories adds the window up, largest
     * first, each with its share. Ratting and missions are the corp's cut as
     * every other panel shows it.
     */
    public function getCharacterCategoryBreakdown(int $characterId, int $corporationId, int $months = 6): array
    {
        $counted = $this->contributionByMonth($characterId, $corporationId);
        if ($counted === null) {
            return ['available' => false, 'data' => ['categories' => []]];
        }

        $amounts = [];
        foreach (array_intersect_key($counted, array_flip(self::lastMonths($months))) as $inMonth) {
            foreach ($inMonth as $category => $amount) {
                $amounts[$category] = ($amounts[$category] ?? 0.0) + $amount;
            }
        }
        $cut = (new RattingManagerService($this))->paidToCorp([$characterId], $corporationId, $months)[$characterId];
        foreach (['ratting' => $cut['ratting'], 'mission' => $cut['missions']] as $category => $amount) {
            if ($amount > 0) {
                $amounts[$category] = $amount;
            }
        }
        $amounts = array_filter($amounts, fn ($amount) => $amount > 0);
        arsort($amounts);
        $total = array_sum($amounts);

        $categories = [];
        foreach ($amounts as $category => $amount) {
            $categories[] = ['category' => $category, 'amount' => $amount, 'pct' => $amount / $total * 100];
        }

        return ['available' => true, 'data' => ['categories' => $categories]];
    }

    /**
     * Most-recent corp wallet entries naming a character (think
     * mini-statement), newest first. Powers the "latest 5 entries" subsection
     * on the member profile, and the withdrawals on the audit panel with
     * $withdrawalsOnly. CWM answers with every entry in the window, so the
     * limit is applied here.
     */
    public function getCharacterRecentEntries(int $characterId, int $corporationId, int $limit = 5, bool $withdrawalsOnly = false, int $months = 6): array
    {
        $answer = $this->callBridge('contribution.getCharacterEntries', [$characterId, $corporationId, $months]);

        $entries = $answer['data']['entries'] ?? [];
        if ($withdrawalsOnly) {
            $entries = array_filter($entries, fn ($entry) => (float) ($entry['amount'] ?? 0) < 0);
        }

        return ['data' => ['entries' => array_slice(array_values($entries), 0, $limit)]] + $answer;
    }

    /**
     * Single MC PluginBridge call wrapper. Handles the
     * class_exists guard + capability presence check + try/catch in one
     * place so every wallet-signal method above is one line. Returns
     * ['available' => false] consistently when MC or the capability is
     * absent; otherwise wraps the raw response with available=true and
     * spreads the response into the result.
     */
    protected function callBridge(string $capabilityName, array $args): array
    {
        return $this->callPluginBridge('corp-wallet-manager', $capabilityName, $args);
    }

    /**
     * Generalized MC PluginBridge call wrapper for any publisher plugin.
     * Same guard + capability-presence + try/catch contract as callBridge,
     * but the publisher is a parameter so HR can reach Blueprint Manager
     * (and any future capability provider) through the same path.
     */
    protected function callPluginBridge(string $plugin, string $capabilityName, array $args): array
    {
        if (!class_exists('ManagerCore\Services\PluginBridge')) {
            return ['available' => false, 'reason' => 'manager_core_absent'];
        }

        // Read-through cache on the successful payload only. Keyed by
        // plugin + capability + args so each (character, corp, window) tuple
        // caches independently. A cache hit skips the MC dispatch + the target
        // plugin's own query entirely — the bulk of a many-alt profile's cost.
        $cacheKey = 'hr-bridge-' . md5($plugin . '|' . $capabilityName . '|' . serialize($args));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $bridge = app(\ManagerCore\Services\PluginBridge::class);

            if (!$bridge->hasCapability($plugin, $capabilityName)) {
                return ['available' => false, 'reason' => 'capability_not_registered'];
            }

            $result = $bridge->call($plugin, $capabilityName, ...$args);

            $payload = $this->readAnswer($plugin, $capabilityName, $result, $bridge->getLastError());
            if ($payload['available']) {
                Cache::put($cacheKey, $payload, in_array($capabilityName, self::JOURNAL_CAPABILITIES, true) ? self::JOURNAL_CACHE_TTL : self::BRIDGE_CACHE_TTL);
            }
            return $payload;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Bridge call failed: ' . $plugin . '/' . $capabilityName . ': ' . $e->getMessage());
            return $this->noAnswer($plugin, $e->getMessage());
        }
    }

    /**
     * Wrap what came back through the bridge.
     *
     * Manager Core catches a plugin's error, logs it and hands back null, the
     * same null a plugin sends for "nothing to say about this one". Only the
     * error it keeps tells the two apart.
     */
    protected function readAnswer(string $plugin, string $capabilityName, $result, ?\Throwable $error): array
    {
        if ($error !== null) {
            return $this->noAnswer($plugin, $error->getMessage());
        }

        // Every capability answers with a list or a record. Pages read into
        // it, so anything else must not reach them.
        if (is_scalar($result)) {
            Log::warning('[HR Manager] Bridge call answered with neither a list nor a record: ' . $plugin . '/' . $capabilityName);
            return $this->noAnswer($plugin, 'unreadable answer');
        }

        // Capability may return null when an underlying optional
        // signal isn't available. Preserve that as available=true with
        // data=null so callers can distinguish "no MC" from "MC routed
        // but underlying signal absent".
        return ['available' => true, 'data' => $result];
    }

    private function noAnswer(string $plugin, string $error): array
    {
        $this->failed[$plugin] = true;

        return ['available' => false, 'reason' => 'call_failed', 'error' => $error];
    }

    /**
     * Did this plugin fail on us since forgetFailures()? For whoever would
     * otherwise take a missing answer for a clean one. A plugin that isn't
     * installed has not failed.
     */
    public function failedToAnswer(string $plugin): bool
    {
        return isset($this->failed[$plugin]);
    }

    public function forgetFailures(): void
    {
        $this->failed = [];
    }

    // -----------------------------------------------------------------
    // Ratting Manager (ratting.* capabilities). RattingManagerService reads
    // these and decides when the answer covers a character.
    // -----------------------------------------------------------------

    public function getRattingManagerCharacters(array $characterIds, ?int $corporationId, int $months = 6): array
    {
        return $this->callPluginBridge('ratting-manager', 'ratting.getCharacterSummaries', [$characterIds, $corporationId, $months]);
    }

    /** From Ratting Manager 1.0.2 on. */
    public function getRattingManagerMonths(array $characterIds, int $corporationId, int $months): array
    {
        return $this->callPluginBridge('ratting-manager', 'ratting.getCharacterMonths', [$characterIds, $corporationId, $months]);
    }

    public function getRattingManagerCorpRatters(int $corporationId, int $months = 6): array
    {
        return $this->callPluginBridge('ratting-manager', 'ratting.getCorpRatters', [$corporationId, $months]);
    }

    // -----------------------------------------------------------------
    // Blueprint Manager (blueprint.* capabilities)
    // -----------------------------------------------------------------

    /**
     * Per-character blueprint-request engagement (counts by status,
     * rejection rate, favourite types) scoped to one corp. Routed through
     * MC's PluginBridge to Blueprint Manager.
     */
    public function getBlueprintCharacterStats(int $characterId, int $corporationId): array
    {
        return $this->callPluginBridge('blueprint-manager', 'blueprint.getCharacterStats', [$characterId, $corporationId]);
    }

    /**
     * Corp-wide blueprint-request rollup (totals, unique requesters,
     * pending backlog age, top requesters).
     */
    public function getBlueprintCorpSummary(int $corporationId): array
    {
        return $this->callPluginBridge('blueprint-manager', 'blueprint.getCorpSummary', [$corporationId]);
    }

    // -----------------------------------------------------------------
    // Structure Manager (structure-doctrine compliance)
    // -----------------------------------------------------------------

    /**
     * Doctrine-compliance report for a corp's Upwell structures, sourced from
     * Structure Manager via Manager Core's PluginBridge. SM OWNS this feature;
     * HR consumes it (no local compute). Returns SM's `forCorporation` payload
     * (available / summary / structures / ...) when reachable, or
     * ['available' => false, 'reason' => 'sm_absent'] when Structure Manager (or
     * Manager Core) isn't installed, so the Corp Health tab can show a clear
     * "Structure Manager required" notice instead of a blank panel.
     */
    public function getStructureCompliance(int $corporationId): array
    {
        $res = $this->callPluginBridge('structure-manager', 'compliance.getForCorporation', [$corporationId]);
        if (empty($res['available'])) {
            return ['available' => false, 'reason' => 'sm_absent'];
        }
        $data = $res['data'] ?? null;
        return is_array($data) ? $data : ['available' => false, 'reason' => 'sm_absent'];
    }
}
