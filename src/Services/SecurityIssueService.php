<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\DonationFlag;
use HrManager\Models\MembershipEvent;
use HrManager\Models\ShipFlag;
use HrManager\Support\Figures;
use HrManager\Support\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Security issues by person and by month, out of what HR has already written
 * down. Nothing is stored for it, so it covers everything on record.
 *
 * It counts people, not rows. Somebody who takes back ten keys leaves ten
 * events, and it is still one person doing one thing. So what the same person
 * does of the same kind within a day is one issue.
 */
class SecurityIssueService
{
    public const KEY_LOST    = 'key_lost';
    public const JOINED      = 'joined';
    public const BLACKLIST   = 'blacklist';
    public const HOSTILE_ISK = 'hostile_isk';
    public const SHIP        = 'ship';
    public const ODD_PAYMENT = 'odd_payment';
    public const OUTSIDE_ISK = 'outside_isk';
    public const NO_ACCOUNT  = 'no_account';

    /** In the order they stack in the chart, which is also the order of its colours. */
    public const KINDS = [
        self::KEY_LOST, self::JOINED, self::BLACKLIST, self::HOSTILE_ISK,
        self::SHIP, self::ODD_PAYMENT, self::OUTSIDE_ISK, self::NO_ACCOUNT,
    ];

    /**
     * Left out until asked for, because there can be enough of either to bury
     * everything else. ISK to and from people outside the alliance is mostly
     * ordinary trade. And without an account nobody can say which characters
     * belong together, so ten alts of one person would be ten people.
     */
    public const ON_REQUEST = [self::OUTSIDE_ISK, self::NO_ACCOUNT];

    public const MONTHS = 12;
    public const TOP = 10;
    public const LISTED = 100;

    private const TOGETHER_HOURS = 24;
    private const CHUNK = 1000;

    private const HISTORY = [
        TokenLossService::HISTORY_EVENT => self::KEY_LOST,
        'watchlist_application_hit'     => self::BLACKLIST,
        'hr.player.blacklist_override'  => self::BLACKLIST,
        'wallet_unusual_recipient'      => self::ODD_PAYMENT,
    ];

    public function __construct(
        private NameResolutionService $names,
        private CorpPresenceService $presence
    ) {
    }

    /**
     * The kinds to count, from a comma-separated list in the address, where
     * "none" leaves out every one of them.
     *
     * @return array<int, string>
     */
    public static function pick(?string $wanted): array
    {
        return $wanted === null || $wanted === ''
            ? array_values(array_diff(self::KINDS, self::ON_REQUEST))
            : array_values(array_intersect(self::KINDS, explode(',', $wanted)));
    }

    /**
     * A corp's last twelve months, for the people picked out of it as well.
     *
     * @param  array<int, string>  $kinds  see pick()
     */
    public function forCorporation(int $corporationId, array $kinds): array
    {
        $from   = self::firstMonth();
        $issues = array_values(array_filter(
            self::bundle($this->withPeople($this->corporationEvents(
                $corporationId,
                $from->copy()->subHours(self::TOGETHER_HOURS)->toDateTimeString()
            ))),
            fn (array $issue) => $issue['at'] >= $from->toDateTimeString()
        ));

        $shown = self::only($issues, $kinds);

        return [
            'kinds'   => $kinds,
            'counts'  => self::countByKind($issues),
            'watched' => $this->watched(),
            'months'  => self::byMonth($shown, $from),
            'total'   => count($shown),
            'people'  => count(array_unique(array_filter(array_column($shown, 'person')))),
            'top'     => $this->top($shown, $corporationId),
            'latest'  => $this->described(array_slice(array_reverse($shown), 0, self::TOP)),
            'since'   => $this->watchingSince($corporationId, $from),
        ];
    }

    /**
     * One person, every character of theirs, as far back as HR has it.
     *
     * @param  array<int>|null  $allowedCorps  corps the viewer may see, null for all
     */
    public function forPlayer(int $userId, ?array $allowedCorps): array
    {
        $issues = self::bundle(array_map(
            fn (array $event) => ['person' => 'u' . $userId] + $event,
            $this->playerEvents($userId, $this->presence->linkedCharacterIds($userId), $allowedCorps)
        ));
        $kinds = self::pick(null);
        $shown = self::only($issues, $kinds);
        $from  = self::firstMonth();

        return [
            'kinds'  => $kinds,
            'counts' => self::countByKind($issues),
            'months' => self::byMonth($shown, $from),
            'total'  => count($shown),
            'recent' => count(array_filter($shown, fn (array $issue) => $issue['at'] >= $from->toDateTimeString())),
            'last'   => $shown === [] ? null : Carbon::parse(end($shown)['at']),
            'list'   => $this->described(array_slice(array_reverse($shown), 0, self::LISTED)),
        ];
    }

    /**
     * What the same person did of the same kind within a day, as one issue.
     * Something nobody is on record for stays on its own.
     *
     * @param  array<int, array{kind:string, person:?string, at:string}>  $events
     * @return array<int, array{kind:string, person:?string, at:string, events:array}>  oldest first
     */
    public static function bundle(array $events): array
    {
        usort($events, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        $issues = $open = [];
        foreach ($events as $event) {
            $key = $event['person'] . '|' . $event['kind'];
            if ($event['person'] !== null && isset($open[$key])
                && Carbon::parse($issues[$open[$key]]['at'])->addHours(self::TOGETHER_HOURS)->gt(Carbon::parse($event['at']))) {
                $issues[$open[$key]]['events'][] = $event;
                continue;
            }

            $open[$key] = count($issues);
            $issues[]   = ['kind' => $event['kind'], 'person' => $event['person'], 'at' => $event['at'], 'events' => [$event]];
        }

        return $issues;
    }

    /**
     * Kinds HR is not looking for right now, so a zero is not taken for a clean
     * record. What it found while it was still looking counts all the same.
     *
     * @return array<string, bool>
     */
    public function watched(): array
    {
        $transfers = app(DonationScanService::class);

        return [
            // Switched on with no standings to go by, it finds nobody.
            self::HOSTILE_ISK => $transfers->isEnabled() && app(StandingsReferenceService::class)->resolvedStandings() !== [],
            self::OUTSIDE_ISK => $transfers->isEnabled() && $transfers->scope() === DonationScanService::SCOPE_OUTSIDE,
            self::SHIP        => app(ShipContractService::class)->isEnabled(),
            self::ODD_PAYMENT => class_exists('ManagerCore\Services\PluginBridge')
                && class_exists('CorpWalletManager\CorpWalletManagerServiceProvider'),
        ] + array_fill_keys(self::KINDS, true);
    }

    // -----------------------------------------------------------------

    private static function firstMonth(): Carbon
    {
        return now()->startOfMonth()->subMonths(self::MONTHS - 1);
    }

    private static function only(array $issues, array $kinds): array
    {
        return array_values(array_filter($issues, fn (array $issue) => in_array($issue['kind'], $kinds, true)));
    }

    /** @return array<string, int> */
    private static function countByKind(array $issues): array
    {
        return array_replace(array_fill_keys(self::KINDS, 0), array_count_values(array_column($issues, 'kind')));
    }

    /** @return array<int, array{month:Carbon, total:int, kinds:array<string, int>}>  oldest first */
    private static function byMonth(array $issues, Carbon $from): array
    {
        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $from->copy()->addMonths($i);
            $in    = array_filter($issues, fn (array $issue) => str_starts_with($issue['at'], $month->format('Y-m-')));

            $months[] = ['month' => $month, 'total' => count($in), 'kinds' => self::countByKind($in)];
        }

        return $months;
    }

    /**
     * Who it happened with most, people who have left since included: they are
     * part of what the months show.
     */
    private function top(array $issues, int $corporationId): array
    {
        $people = [];
        foreach ($issues as $issue) {
            if ($issue['person'] !== null) {
                $people[$issue['person']][] = $issue;
            }
        }
        uasort($people, fn (array $a, array $b) => [count($b), end($b)['at']] <=> [count($a), end($a)['at']]);
        $people = array_slice($people, 0, self::TOP, true);
        if ($people === []) {
            return [];
        }

        $who    = $this->who(array_keys($people));
        $inCorp = $this->presence->accountsInCorp($corporationId);
        $gone   = array_flip($this->presence->departedIds($corporationId));

        $rows = [];
        foreach ($people as $person => $theirs) {
            $id     = (int) substr($person, 1);
            $rows[] = $who[$person] + [
                'left'  => $person[0] === 'u' ? !isset($inCorp[$id]) : isset($gone[$id]),
                'total' => count($theirs),
                'kinds' => array_filter(self::countByKind($theirs)),
                'last'  => Carbon::parse(end($theirs)['at']),
            ];
        }

        return $rows;
    }

    /**
     * Name, portrait and account of these people.
     *
     * @param  array<int, string>  $people  "u12" for an account, "c9001" for a character without one
     * @return array<string, array{name:string, character_id:int, user_id:?int}>
     */
    private function who(array $people): array
    {
        $users = $characters = [];
        foreach ($people as $person) {
            $person[0] === 'u' ? $users[] = (int) substr($person, 1) : $characters[] = (int) substr($person, 1);
        }

        $userNames = $users === [] ? [] : $this->names->getUserNames($users);
        $mains     = $users === [] ? [] : DB::table('users')->whereIn('id', $users)->pluck('main_character_id', 'id')->all();
        $charNames = $characters === [] ? [] : $this->names->getCharacterNamesWithFallback($characters);

        $out = [];
        foreach ($users as $id) {
            $out['u' . $id] = ['name' => $userNames[$id] ?? ('User #' . $id), 'character_id' => (int) ($mains[$id] ?? 0), 'user_id' => $id];
        }
        foreach ($characters as $id) {
            $out['c' . $id] = ['name' => $charNames[$id] ?? ('#' . $id), 'character_id' => $id, 'user_id' => null];
        }

        return $out;
    }

    /** With who and what, in words. */
    private function described(array $issues): array
    {
        $ids = $lost = [];
        foreach ($issues as $issue) {
            foreach ($issue['events'] as $event) {
                $ids[(int) $event['character_id']] = true;
                if ($issue['kind'] === self::KEY_LOST) {
                    $lost[(int) $event['character_id']] = true;
                }
            }
        }
        unset($ids[0]);

        $names = $ids === [] ? [] : $this->names->getCharacterNamesWithFallback(array_keys($ids));
        $back  = $lost === [] ? [] : DB::table('refresh_tokens')->whereIn('character_id', array_keys($lost))
            ->whereNull('deleted_at')->pluck('character_id')->map(fn ($id) => (int) $id)->all();
        $who   = $this->who(array_values(array_unique(array_filter(array_column($issues, 'person')))));

        return array_map(function (array $issue) use ($names, $back, $who) {
            $characters = array_values(array_unique(array_filter(array_map(
                fn (array $event) => (int) $event['character_id'],
                $issue['events']
            ))));

            return [
                'kind'       => $issue['kind'],
                'at'         => Carbon::parse($issue['at']),
                'who'        => $who[$issue['person']] ?? null,
                'characters' => array_map(fn (int $id) => $names[$id] ?? ('#' . $id), $characters),
                'what'       => self::what($issue, count($characters)),
                'back'       => $issue['kind'] === self::KEY_LOST && array_diff($characters, $back) === [],
            ];
        }, $issues);
    }

    private static function what(array $issue, int $characters): string
    {
        $details = array_values(array_unique(array_filter(array_column($issue['events'], 'detail'))));

        switch ($issue['kind']) {
            case self::KEY_LOST:
                return (string) $characters;
            case self::HOSTILE_ISK:
            case self::OUTSIDE_ISK:
                return trans_choice('hr-manager::security.what_isk', count($issue['events']), [
                    'count' => count($issue['events']),
                    'isk'   => Figures::isk((float) array_sum(array_column($issue['events'], 'isk'))),
                    'with'  => implode(', ', array_slice($details, 0, 3)) . (count($details) > 3 ? ' …' : ''),
                ]);
            case self::SHIP:
            case self::ODD_PAYMENT:
                return implode(', ', $details);
        }

        return implode(', ', array_map(fn (string $detail) => trans('hr-manager::security.what_' . $detail), $details));
    }

    /**
     * When HR started keeping track of this corp, if that is recent enough to
     * explain empty months.
     */
    private function watchingSince(int $corporationId, Carbon $from): ?Carbon
    {
        if (!Schema::hasTable('hr_manager_corp_members')) {
            return null;
        }

        $first = DB::table('hr_manager_corp_members')->where('corporation_id', $corporationId)
            ->orderBy('first_seen_at')->limit(1)->value('first_seen_at');

        return $first !== null && Carbon::parse($first)->gt($from) ? Carbon::parse($first) : null;
    }

    // -----------------------------------------------------------------
    // What HR has written down
    // -----------------------------------------------------------------

    private function corporationEvents(int $corporationId, string $from): array
    {
        return $this->read(
            fn (string $table, string $corp, string $time) => [
                DB::table($table)->where($corp, $corporationId)->where($time, '>=', $from),
            ]
        );
    }

    private function playerEvents(int $userId, array $characterIds, ?array $allowedCorps): array
    {
        return $this->read(function (string $table, string $corp, string $time, bool $hasUser) use ($userId, $characterIds, $allowedCorps) {
            $queries = [];
            // Apart, because each has an index of its own that answers it.
            if ($characterIds !== []) {
                $queries[] = DB::table($table)->whereIn('character_id', $characterIds);
            }
            if ($hasUser) {
                $queries[] = DB::table($table)->where('user_id', $userId);
            }

            return $allowedCorps === null
                ? $queries
                : array_map(fn ($query) => $query->whereIn($corp, $allowedCorps ?: [0]), $queries);
        });
    }

    /**
     * @param  \Closure  $about  (table, corp column, time column, has a user_id) => queries
     * @return array<int, array{kind:string, at:string, user_id:int, character_id:int, detail:?string, isk:float}>
     */
    private function read(\Closure $about): array
    {
        $sources = [
            'hr_manager_member_history_events' => ['corporation_id', 'occurred_at', true,
                fn ($query) => $query->whereIn('event_type', array_keys(self::HISTORY)),
                fn (object $row) => [self::HISTORY[$row->event_type], self::historyDetail($row), 0.0]],
            'hr_manager_membership_events' => ['corporation_id', 'occurred_at', false,
                fn ($query) => $query->where('change_type', MembershipEvent::CHANGE_JOINED)
                    ->whereIn('classification', [MembershipEvent::CLASS_NO_APPLICATION, MembershipEvent::CLASS_UNREGISTERED]),
                fn (object $row) => [
                    $row->classification === MembershipEvent::CLASS_UNREGISTERED ? self::NO_ACCOUNT : self::JOINED,
                    $row->classification,
                    0.0,
                ]],
            'hr_manager_watchlist_detections' => ['detected_corporation_id', 'detected_at', false,
                fn ($query) => $query->where('detection_type', 'joined_managed_corp'),
                fn (object $row) => [self::BLACKLIST, 'blacklisted_joined', 0.0]],
            'hr_manager_donation_flags' => ['corporation_id', 'occurred_at', false,
                fn ($query) => $query->where('tier', DonationFlag::TIER_SUSPECT),
                fn (object $row) => [
                    ($row->flagged_for ?? null) === DonationFlag::FOR_OUTSIDE ? self::OUTSIDE_ISK : self::HOSTILE_ISK,
                    $row->counterparty_name ?: '#' . $row->counterparty_id,
                    abs((float) $row->amount),
                ]],
            'hr_manager_ship_flags' => ['corporation_id', 'issued_at', false,
                fn ($query) => $query,
                fn (object $row) => [self::SHIP, ShipFlag::shipList($row->ships), 0.0]],
        ];

        $events = [];
        foreach ($sources as $table => [$corp, $time, $hasUser, $narrow, $means]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            try {
                $rows = [];
                foreach ($about($table, $corp, $time, $hasUser) as $query) {
                    foreach ($narrow($query)->get() as $row) {
                        $rows[(int) $row->id] = $row;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] security issues could not be read from ' . $table . ': ' . $e->getMessage());
                continue;
            }
            foreach ($rows as $row) {
                if ($row->{$time} === null) {
                    continue;
                }
                [$kind, $detail, $isk] = $means($row);
                $events[] = [
                    'kind'         => $kind,
                    'at'           => (string) $row->{$time},
                    'user_id'      => (int) ($row->user_id ?? 0),
                    'character_id' => (int) ($row->character_id ?? 0),
                    'detail'       => $detail,
                    'isk'          => $isk,
                ];
            }
        }

        return $events;
    }

    private static function historyDetail(object $row): ?string
    {
        if ($row->event_type === 'wallet_unusual_recipient') {
            $payload = is_string($row->payload) ? json_decode($row->payload, true) : (array) $row->payload;

            return trans('hr-manager::security.what_odd_payment', [
                'isk'  => Figures::isk(abs((float) ($payload['amount'] ?? 0))),
                'name' => $payload['recipient_name'] ?? ('#' . ($payload['recipient_id'] ?? '?')),
            ]);
        }

        return match ($row->event_type) {
            'watchlist_application_hit'    => 'flagged_application',
            'hr.player.blacklist_override' => 'accepted_anyway',
            default                        => null,
        };
    }

    /**
     * Every event with the person behind it: the account, through its token
     * whatever has happened to that, or the character when there is none.
     */
    private function withPeople(array $events): array
    {
        $characters = array_values(array_unique(array_filter(array_column($events, 'character_id'))));

        $owner = [];
        if (Schema::hasTable('refresh_tokens')) {
            foreach (array_chunk($characters, self::CHUNK) as $chunk) {
                $owner += DB::table('refresh_tokens')->whereIn('character_id', $chunk)->pluck('user_id', 'character_id')->all();
            }
        }

        return array_map(function (array $event) use ($owner) {
            $user = $event['user_id'] ?: (int) ($owner[$event['character_id']] ?? 0);

            return ['person' => $user > 0 ? 'u' . $user : ($event['character_id'] > 0 ? 'c' . $event['character_id'] : null)] + $event;
        }, $events);
    }
}
