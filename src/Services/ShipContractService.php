<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Setting;
use HrManager\Models\ShipFlag;
use HrManager\Models\WebhookConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Flags members who hand a forbidden ship to somebody on a contract.
 *
 * Reads the contracts SeAT already fetches, so it sees members whose key works
 * and contracts in the name of a corp SeAT follows. A ship handed over in a
 * trade window never shows up in ESI.
 *
 * What counts starts when it is switched on. A contract still up at that
 * moment counts too, because somebody can still accept it; one that was
 * finished before then never does.
 */
class ShipContractService
{
    public const SETTING_ENABLED = 'ship_flags_enabled';
    public const SETTING_KINDS   = 'ship_flags_kinds';
    public const SETTING_RULE    = 'ship_flags_rule';
    public const SETTING_SINCE   = 'ship_flags_since';
    private const SETTING_LAST   = 'ship_flags_last_scan';

    public const RULE_NEVER    = 'never';
    public const RULE_ALLIANCE = 'alliance';   // fine as long as it stays inside

    /** Ship kinds to choose from, as EVE inventory groups. */
    public const KINDS = [
        'titan'        => [30],
        'supercarrier' => [659],
        'dreadnought'  => [485, 4594],
        'carrier'      => [547, 5120],
        'auxiliary'    => [1538],
        'industrial'   => [883],
        'freighter'    => [513, 902],
    ];

    /** Ticked until somebody saves their own choice: the capitals that fight. */
    public const DEFAULT_KINDS = ['titan', 'supercarrier', 'dreadnought', 'carrier', 'auxiliary'];

    /** A contract is up for two weeks at most, and ESI lists a month of them. */
    private const LOOK_BACK_DAYS = 45;

    private const SOLD_STATUSES = ['finished', 'finished_issuer', 'finished_contractor'];

    /** @var array<int, array{name:string, category:string}> who is who, for one pass */
    private array $entities = [];

    public function __construct(
        private DonationScanService $corps,
        private NameResolutionService $names,
        private AccountCharacterResolver $accounts,
        private NotificationService $notifications
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) Setting::getValue(self::SETTING_ENABLED, false);
    }

    /** @return array<int, string> keys of KINDS */
    public function kinds(): array
    {
        $kinds = Setting::getValue(self::SETTING_KINDS, self::DEFAULT_KINDS);

        return array_values(array_intersect(array_keys(self::KINDS), is_array($kinds) ? $kinds : []));
    }

    public function rule(): string
    {
        return Setting::getValue(self::SETTING_RULE, self::RULE_ALLIANCE) === self::RULE_NEVER
            ? self::RULE_NEVER
            : self::RULE_ALLIANCE;
    }

    /**
     * Save the rule. Switching it on or changing it starts over from now, so
     * nobody is flagged for a sale that was allowed when they made it.
     *
     * @param array<int, string> $kinds
     */
    public function configure(bool $enabled, array $kinds, string $rule): void
    {
        $before = [$this->isEnabled(), $this->kinds(), $this->rule()];

        Setting::setValue(self::SETTING_ENABLED, $enabled ? '1' : '0', 'boolean');
        Setting::setValue(self::SETTING_KINDS, array_values(array_intersect(array_keys(self::KINDS), $kinds)), 'json');
        Setting::setValue(self::SETTING_RULE, $rule === self::RULE_NEVER ? self::RULE_NEVER : self::RULE_ALLIANCE, 'string');

        if ($enabled && $before !== [true, $this->kinds(), $this->rule()]) {
            Setting::setValue(self::SETTING_SINCE, now()->toDateTimeString(), 'string');
        }
    }

    /**
     * @return array{available:bool, enabled:bool, configured:bool, contracts:int, flagged:int, waiting:int}
     */
    public function scan(): array
    {
        $out = ['available' => $this->available(), 'enabled' => $this->isEnabled(), 'configured' => false, 'contracts' => 0, 'flagged' => 0, 'waiting' => 0];
        $since = Setting::getValue(self::SETTING_SINCE);
        if (!$out['available'] || !$out['enabled'] || !$since) {
            return $out;
        }

        $this->entities = [];
        $since = Carbon::parse($since);
        $from  = now()->subDays(self::LOOK_BACK_DAYS);
        $this->follow($from);

        $types = $this->forbiddenTypes();
        if ($types === []) {
            return $out;
        }
        $out['configured'] = true;

        foreach ($this->corps->trackedCorporations() as $corporationId) {
            $handovers = $this->handovers($corporationId, $types, $from, $since);
            $out['contracts'] += count($handovers);

            foreach ($this->judge($handovers, $corporationId) as $verdict) {
                if ($verdict === null) {
                    $out['waiting']++;
                    continue;
                }
                ShipFlag::create($verdict);
                $out['flagged']++;
            }
        }

        Setting::setValue(self::SETTING_LAST, ['at' => now()->toDateTimeString(), 'waiting' => $out['waiting']], 'json');

        return $out;
    }

    public function available(): bool
    {
        foreach (['hr_manager_ship_flags', 'contract_details', 'contract_items', 'invTypes'] as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> name of every forbidden ship, by type id */
    private function forbiddenTypes(): array
    {
        $groups = array_merge([], ...array_map(fn (string $kind) => self::KINDS[$kind], $this->kinds()));
        if ($groups === []) {
            return [];
        }

        return DB::table('invTypes')->whereIn('groupID', $groups)->pluck('typeName', 'typeID')
            ->map(fn ($name) => (string) $name)->all();
    }

    /**
     * Contracts not flagged yet on which a member of this corp gives, or gave,
     * a forbidden ship.
     *
     * @param  array<int, string> $types
     * @return array<int, array{contract:object, kind:string, member:int, ships:array<int, array{name:string, quantity:int}>}>
     */
    private function handovers(int $corporationId, array $types, Carbon $from, Carbon $since): array
    {
        $roster = $this->corps->rosterMemberIds($corporationId);
        $members = array_fill_keys($roster, true);

        $contracts = [];
        foreach (array_chunk($roster, 1000) as $chunk) {
            foreach (['issuer_id', 'acceptor_id'] as $side) {
                $rows = DB::table('contract_details')
                    ->whereIn($side, $chunk)
                    ->whereIn('type', ['item_exchange', 'auction'])
                    ->where('date_issued', '>=', $from)
                    ->get(['contract_id', 'issuer_id', 'issuer_corporation_id', 'assignee_id', 'acceptor_id', 'type', 'status', 'for_corporation',
                        'availability', 'date_issued', 'date_expired', 'date_accepted', 'date_completed', 'price', 'reward', 'buyout']);
                foreach ($rows as $row) {
                    $state = $this->stateOf($row);
                    if ($state === ShipFlag::OPEN || ($state === ShipFlag::SOLD && $this->closedAt($row)->gte($since))) {
                        $contracts[(int) $row->contract_id] = $row;
                    }
                }
            }
        }

        $given = [];
        $flagged = [];
        foreach (array_chunk(array_keys($contracts), 500) as $ids) {
            $items = DB::table('contract_items')->whereIn('contract_id', $ids)->whereIn('type_id', array_keys($types))
                ->get(['contract_id', 'type_id', 'quantity', 'is_included']);
            foreach ($items as $item) {
                $kind = (bool) $item->is_included ? ShipFlag::KIND_OFFERED : ShipFlag::KIND_ACCEPTED;
                $ship = $types[(int) $item->type_id];
                $given[(int) $item->contract_id][$kind][$ship] = ($given[(int) $item->contract_id][$kind][$ship] ?? 0) + max(1, (int) $item->quantity);
            }
            foreach (ShipFlag::whereIn('contract_id', $ids)->get() as $flag) {
                $flagged[$flag->contract_id . '|' . $flag->character_id] = true;
            }
        }

        $out = [];
        foreach ($given as $id => $sides) {
            $contract = $contracts[$id];
            foreach ($sides as $kind => $ships) {
                $offered = $kind === ShipFlag::KIND_OFFERED;
                $member  = (int) ($offered ? $contract->issuer_id : $contract->acceptor_id);
                $sold    = $this->stateOf($contract) === ShipFlag::SOLD;

                // Asking for a ship is no crime. Giving it to who asked is.
                // And what somebody sold for another corp was not ours to forbid.
                if (!isset($members[$member]) || isset($flagged[$id . '|' . $member])
                    || (!$offered && !$sold)
                    || ($offered && $sold && (int) $contract->issuer_corporation_id !== $corporationId)) {
                    continue;
                }

                $out[] = ['contract' => $contract, 'kind' => $kind, 'member' => $member,
                    'ships' => array_map(fn ($name, $quantity) => ['name' => (string) $name, 'quantity' => $quantity], array_keys($ships), $ships)];
            }
        }

        return $out;
    }

    /**
     * What to write for each one that breaks the rule. Null for one that can
     * not be judged yet: the next pass finds it again and asks again.
     *
     * @return array<int, array<string, mixed>|null>
     */
    private function judge(array $handovers, int $corporationId): array
    {
        if ($handovers === []) {
            return [];
        }

        $others = [];
        $people = [];
        foreach ($handovers as $handover) {
            $other = $this->otherSide($handover);
            $buyer = (int) $handover['contract']->acceptor_id;
            $others[$other] = $people[$handover['member']] = $people[$other] = true;
            $others[$buyer] = true;
        }
        unset($others[0], $people[0]);
        $others = array_keys($others);

        $this->identify($others);
        $characters = array_values(array_filter($others, fn (int $id) => ($this->entities[$id]['category'] ?? null) === 'character'));
        $corps      = array_values(array_filter($others, fn (int $id) => ($this->entities[$id]['category'] ?? null) === 'corporation'));
        $flies      = $characters === [] ? [] : $this->names->resolveAffiliations($characters);
        $alliances  = $this->names->resolveCorporationAlliances(array_merge([$corporationId], $corps));
        $accounts   = $this->accounts->accountKeysFor(array_keys($people));
        $rule       = $this->rule();

        $out = [];
        foreach ($handovers as $handover) {
            $contract = $handover['contract'];
            $other    = $this->otherSide($handover);

            // Moving a ship to their own alt is no sale.
            if ($other !== 0 && isset($accounts[$other], $accounts[$handover['member']]) && $accounts[$other] === $accounts[$handover['member']]) {
                continue;
            }

            if ($rule === self::RULE_ALLIANCE && $other !== 0) {
                $outside = $this->isOutside($other, $flies, $alliances, $corporationId);
                if ($outside === null) {
                    $out[] = null;
                    continue;
                }
                if (!$outside) {
                    continue;
                }
            }

            $state = $this->stateOf($contract);
            $offered = $handover['kind'] === ShipFlag::KIND_OFFERED;
            $buyer = $offered && $state === ShipFlag::SOLD ? (int) $contract->acceptor_id : 0;
            $out[] = [
                'contract_id'       => (int) $contract->contract_id,
                'character_id'      => $handover['member'],
                'corporation_id'    => $corporationId,
                'kind'              => $handover['kind'],
                'contract_type'     => $contract->type,
                'ships'             => $handover['ships'],
                'for_corporation'   => $offered && (bool) $contract->for_corporation,
                // On a contract that asks for a ship, ISK runs the other way.
                'price'             => $offered ? $contract->price : $contract->reward,
                'buyout'            => $contract->type === 'auction' ? $contract->buyout : null,
                'counterparty_id'   => $other ?: null,
                'counterparty_name' => $this->entities[$other]['name'] ?? null,
                'flagged_for'       => $rule === self::RULE_NEVER ? ShipFlag::FOR_NEVER : ShipFlag::FOR_OUTSIDE,
                'state'             => $state,
                'buyer_id'          => $buyer ?: null,
                'buyer_name'        => $this->entities[$buyer]['name'] ?? null,
                'issued_at'         => Carbon::parse($contract->date_issued),
                'expires_at'        => $contract->date_expired ? Carbon::parse($contract->date_expired) : null,
                'closed_at'         => $state === ShipFlag::SOLD ? $this->closedAt($contract) : null,
            ];
        }

        return $out;
    }

    /** Who can have the ship: 0 for everybody. */
    private function otherSide(array $handover): int
    {
        $contract = $handover['contract'];
        if ($handover['kind'] === ShipFlag::KIND_ACCEPTED) {
            return (int) $contract->issuer_id;
        }

        return $contract->availability === 'public' ? 0 : (int) $contract->assignee_id;
    }

    /** Null while ESI does not say who this is or who they fly for. */
    private function isOutside(int $id, array $flies, array $alliances, int $corporationId): ?bool
    {
        $type = $this->entities[$id]['category'] ?? null;
        $corp = $type === 'corporation' ? $id : ($flies[$id]['corporation_id'] ?? null);
        if ($corp !== null && (int) $corp === $corporationId) {
            return false;
        }

        $placed = match ($type) {
            'alliance'    => true,
            'corporation' => array_key_exists($id, $alliances),
            'character'   => $corp !== null,
            default       => false,
        };
        if (!$placed || !array_key_exists($corporationId, $alliances)) {
            return null;
        }

        $alliance = $type === 'corporation' ? $alliances[$id] : ($flies[$id]['alliance_id'] ?? null);

        return DonationScanService::isOutside($type, $id, $corp, $alliance, $corporationId, $alliances[$corporationId]);
    }

    /** @param array<int, int> $ids */
    private function identify(array $ids): void
    {
        $missing = array_values(array_diff($ids, array_keys($this->entities), [0]));
        if ($missing === []) {
            return;
        }
        $this->entities += $this->names->resolveEntityNames($missing);

        // ESI turns down a whole list for one id it does not know, so the
        // others get a turn of their own.
        $left = array_values(array_diff($missing, array_keys($this->entities)));
        if (count($left) > 1) {
            foreach (array_slice($left, 0, 20) as $id) {
                $this->entities += $this->names->resolveEntityNames([$id]);
            }
        }
    }

    private function stateOf(object $contract): string
    {
        if (in_array($contract->status, self::SOLD_STATUSES, true)) {
            return ShipFlag::SOLD;
        }
        if ($contract->status === 'in_progress') {
            return ShipFlag::OPEN;
        }
        if ($contract->status !== 'outstanding') {
            return ShipFlag::WITHDRAWN;
        }

        // ESI keeps an expired contract outstanding until its owner clears it.
        return $contract->date_expired && Carbon::parse($contract->date_expired)->isPast() ? ShipFlag::EXPIRED : ShipFlag::OPEN;
    }

    private function closedAt(object $contract): Carbon
    {
        return Carbon::parse($contract->date_accepted ?? $contract->date_completed ?? $contract->date_issued);
    }

    /** What became of the ones flagged earlier: sold, and to whom, or not. */
    private function follow(Carbon $from): void
    {
        $flags = ShipFlag::where('issued_at', '>=', $from)->whereIn('state', [ShipFlag::OPEN, ShipFlag::EXPIRED])->get()->all();
        foreach (array_chunk($flags, 500) as $chunk) {
            $rows = DB::table('contract_details')
                ->whereIn('contract_id', array_map(fn ($flag) => (int) $flag->contract_id, $chunk))
                ->get(['contract_id', 'status', 'acceptor_id', 'date_issued', 'date_expired', 'date_accepted', 'date_completed'])
                ->keyBy('contract_id')->all();

            foreach ($chunk as $flag) {
                $contract = $rows[$flag->contract_id] ?? null;
                $state = $contract === null ? $flag->state : $this->stateOf($contract);
                if ($state === $flag->state) {
                    continue;
                }
                $changes = ['state' => $state];
                if ($state === ShipFlag::SOLD) {
                    $buyer = (int) $contract->acceptor_id;
                    $this->identify([$buyer]);
                    // Whoever heard of it while it was up has to hear that it is gone.
                    $changes += ['announced_at' => null, 'buyer_id' => $buyer ?: null, 'buyer_name' => $this->entities[$buyer]['name'] ?? null, 'closed_at' => $this->closedAt($contract)];
                }
                $flag->update($changes);
            }
        }
    }

    /**
     * Tell the webhooks that asked for it, one message per person.
     *
     * @return int contracts announced
     */
    public function announce(): int
    {
        $webhooks = $this->available() ? $this->listening() : [];
        if ($webhooks === []) {
            return 0;
        }

        $since = min(array_map(fn ($webhook) => Carbon::parse($webhook->ship_contract_since), $webhooks));
        $flags = ShipFlag::whereNull('announced_at')->where('updated_at', '>=', $since)->orderBy('issued_at')->get()
            ->filter(fn ($flag) => self::newsAt($flag)->gte($since))->all();
        $accounts = $this->accounts->accountKeysFor(array_values(array_unique(array_map(fn ($flag) => (int) $flag->character_id, $flags))));

        $people = [];
        foreach ($flags as $flag) {
            $people[$flag->corporation_id . '|' . ($accounts[(int) $flag->character_id] ?? 'char:' . $flag->character_id)][] = $flag;
        }

        $announced = 0;
        foreach ($people as $theirs) {
            try {
                $announced += $this->tell($webhooks, $theirs);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] ship contract message failed: ' . $e->getMessage());
            }
        }

        return $announced;
    }

    /** Accepted after HR flagged it. One already gone when HR found it was never changed since. */
    private static function acceptedSince(object $flag): bool
    {
        return $flag->kind === ShipFlag::KIND_OFFERED && $flag->state === ShipFlag::SOLD
            && Carbon::parse($flag->updated_at)->gt(Carbon::parse($flag->created_at));
    }

    /** When HR found out what it has to tell about this one. */
    private static function newsAt(object $flag): Carbon
    {
        return Carbon::parse(self::acceptedSince($flag) ? $flag->updated_at : $flag->created_at);
    }

    /**
     * @param array<int, object> $webhooks
     * @param array<int, object> $flags one person's, in one corp
     */
    private function tell(array $webhooks, array $flags): int
    {
        $corporationId = (int) $flags[0]->corporation_id;
        $done = [];
        $sent = [];

        foreach ($webhooks as $webhook) {
            if ($webhook->corporation_id !== null && (int) $webhook->corporation_id !== $corporationId) {
                continue;
            }
            $since = Carbon::parse($webhook->ship_contract_since);
            foreach ([false, true] as $accepted) {
                $new = array_values(array_filter($flags, fn ($flag) => self::acceptedSince($flag) === $accepted && self::newsAt($flag)->gte($since)));
                if ($new === []) {
                    continue;
                }

                // Switched off in Settings counts as dealt with, or switching it
                // back on would send the whole backlog. A webhook that failed does
                // not, so the next pass tries again.
                $took = $this->notifications->notifyShipContracts($webhook, $corporationId, $new, $accepted);
                foreach ($took === false ? [] : $new as $flag) {
                    $done[$flag->id] = $flag;
                    if ($took) {
                        $sent[$flag->id] = true;
                    }
                }
            }
        }

        foreach ($done as $flag) {
            $flag->update(['announced_at' => now()]);
        }

        return count($sent);
    }

    /** @return array<int, object> enabled webhooks with the category on */
    private function listening(): array
    {
        return WebhookConfiguration::where('is_enabled', true)
            ->where('notify_ship_contract', true)
            ->get()
            ->filter(fn ($webhook) => !empty($webhook->ship_contract_since))
            ->values()
            ->all();
    }

    /**
     * Flags for one account, newest first.
     *
     * @param  array<int>      $characterIds
     * @param  array<int>|null $allowedCorps corps the viewer may see, null for all
     * @return array{rows: iterable, total: int, open: int}
     */
    public function flagsForCharacters(array $characterIds, ?array $allowedCorps = null, int $limit = 25): array
    {
        $empty = ['rows' => [], 'total' => 0, 'open' => 0];
        if ($characterIds === [] || !Schema::hasTable('hr_manager_ship_flags')) {
            return $empty;
        }

        try {
            $query = ShipFlag::whereIn('character_id', $characterIds);
            if ($allowedCorps !== null) {
                $query = $query->whereIn('corporation_id', $allowedCorps ?: [0]);
            }
            $rows = $query->orderByDesc('issued_at')->get();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] ship flag read failed: ' . $e->getMessage());

            return $empty;
        }

        return [
            'rows'  => $rows->take($limit),
            'total' => $rows->count(),
            'open'  => $rows->filter(fn ($flag) => $flag->state === ShipFlag::OPEN)->count(),
        ];
    }

    /**
     * @return array<int, array{label: string, status: string, message: string}>
     */
    public function diagnosticChecks(): array
    {
        $label = 'Forbidden ship contracts';
        if (!Schema::hasTable('hr_manager_ship_flags')) {
            return [['label' => $label, 'status' => 'warn', 'message' => 'Its table is missing. Restart SeAT to run the migrations']];
        }

        $listening = count($this->listening());
        if (!$this->isEnabled()) {
            return [$listening > 0
                ? ['label' => $label, 'status' => 'warn', 'message' => 'A webhook has the category on, but the check itself is off in Settings, Standings, so it never gets one']
                : ['label' => $label, 'status' => 'info', 'message' => 'Switched off in Settings, Standings']];
        }
        if (!$this->available()) {
            return [['label' => $label, 'status' => 'warn', 'message' => 'SeAT\'s contract tables or its static data (invTypes) are missing, so nothing can be checked']];
        }
        if ($this->kinds() === []) {
            return [['label' => $label, 'status' => 'warn', 'message' => 'On, but no ship is ticked in Settings, Standings, so nothing is ever flagged']];
        }

        $types = count($this->forbiddenTypes());
        if ($types === 0) {
            return [['label' => $label, 'status' => 'warn', 'message' => 'None of the ticked ships are in SeAT\'s static data, which needs an update']];
        }

        $says = $types . ' ships are ' . ($this->rule() === self::RULE_NEVER ? 'never allowed on contracts. ' : 'only allowed on contracts inside the alliance. ');
        if ($listening === 0) {
            $says .= 'No webhook has the category on, so they only show on the player page.';
        } elseif (!$this->notifications->shipContractsOn()) {
            $says .= $listening . ' webhook(s) ask for them, but the message is switched off in Settings.';
        } else {
            $says .= 'New ones go to ' . $listening . ' webhook(s).';
        }
        $checks = [['label' => $label, 'status' => 'ok', 'message' => $says]];

        // It runs every fifteen minutes. An hour without it is not a hiccup.
        $last = Setting::getValue(self::SETTING_LAST);
        $at   = is_array($last) && !empty($last['at']) ? Carbon::parse($last['at']) : null;
        $late = $at !== null && $at->lt(now()->subHour());
        $wait = (int) ($last['waiting'] ?? 0);
        $checks[] = [
            'label'   => 'Ship contract scan',
            'status'  => $at === null ? 'info' : ($late ? 'warn' : 'ok'),
            'message' => $at === null
                ? 'Has not run yet. It runs every 15 minutes, or by hand with hr-manager:scan-contracts'
                : 'Last ran ' . $at->diffForHumans()
                    . ($late ? '. It should run every 15 minutes: check that hr-manager:scan-contracts is on SeAT\'s schedule' : '')
                    . ($wait > 0 ? '. ' . $wait . ' contract(s) wait for ESI to say who they are for' : ''),
        ];

        return $checks;
    }
}
