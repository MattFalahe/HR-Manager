<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\MembershipEvent;
use HrManager\Support\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Who joined a corp and who left it, month by month, counted once by character
 * and once by player.
 *
 * A player joins with their first character and leaves with their last, so five
 * alts leaving together are five characters and one player. Whether it was the
 * last one is worked out backwards from who is in the corp now.
 */
class MembershipFlowService
{
    public const MONTHS = 12;

    /** Joins of somebody who already had a character in the corp. */
    private const ALTS = [MembershipEvent::CLASS_KNOWN_ALT, MembershipEvent::CLASS_ALT_NO_REQUEST];

    public function __construct(private CorpPresenceService $presence)
    {
    }

    /**
     * The corps HR keeps a member list of, which are the ones it can say this
     * about.
     *
     * @param  array<int>|null  $allowed  the ones the viewer may see, null for all
     * @return array<int>
     */
    public function corporations(?array $allowed): array
    {
        if ($allowed === [] || !Schema::hasTable('hr_manager_corp_members')) {
            return [];
        }

        $ids = DB::table('hr_manager_corp_members')->distinct()->pluck('corporation_id')
            ->map(fn ($id) => (int) $id)->all();

        return $allowed === null ? $ids : array_values(array_intersect($ids, array_map('intval', $allowed)));
    }

    /**
     * @return array{months: array<int, array{month:Carbon, characters:array, players:array}>,
     *               characters: array{joined:int, left:int}, players: array{joined:int, left:int},
     *               no_account: int, since: ?Carbon}
     */
    public function forCorporation(int $corporationId): array
    {
        $from   = now()->startOfMonth()->subMonths(self::MONTHS - 1);
        $none   = ['joined' => 0, 'left' => 0];
        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $from->copy()->addMonths($i);
            $months[$month->format('Y-m')] = ['month' => $month, 'characters' => $none, 'players' => $none];
        }

        $events  = $this->events($corporationId, $from);
        $owner   = $this->presence->accountsFor(array_map(fn (object $event) => (int) $event->character_id, $events));
        $inside  = $events === [] ? [] : $this->presence->accountsInCorp($corporationId);
        $unknown = [];

        // Newest first: every step back takes out whoever joined and puts back
        // whoever left, so what remains is who was in the corp just before.
        foreach (array_reverse($events) as $event) {
            $character = (int) $event->character_id;
            $user      = $owner[$character] ?? 0;
            $what      = $event->change_type;
            $month     = substr((string) $event->occurred_at, 0, 7);
            if (!isset($months[$month])) {
                continue;
            }
            if ($user === 0) {
                $unknown[$character] = true;
            }

            // Without an account, by the main HR knew them under at the time.
            $person = $user > 0 ? 'u' . $user : 'c' . ((int) $event->main_character_id ?: $character);
            $theirs = $inside[$person] ?? $inside[$user] ?? [];

            if ($what === MembershipEvent::CHANGE_JOINED) {
                unset($theirs[$character]);
                $isPlayer = $theirs === [] && !in_array($event->classification, self::ALTS, true);
            } else {
                $isPlayer = $theirs === [] && !$event->player_still_present;
                $theirs[$character] = true;
            }
            $inside[$person] = $theirs;

            $months[$month]['characters'][$what]++;
            $months[$month]['players'][$what] += $isPlayer ? 1 : 0;
        }

        $months = array_values($months);
        $sum    = fn (string $by) => [
            'joined' => array_sum(array_column(array_column($months, $by), 'joined')),
            'left'   => array_sum(array_column(array_column($months, $by), 'left')),
        ];

        return [
            'months'     => $months,
            'characters' => $sum('characters'),
            'players'    => $sum('players'),
            'no_account' => count($unknown),
            'since'      => $this->presence->followedSince($corporationId, $from),
        ];
    }

    /** @return array<int, object>  oldest first */
    private function events(int $corporationId, Carbon $from): array
    {
        if (!Schema::hasTable('hr_manager_membership_events')) {
            return [];
        }

        return DB::table('hr_manager_membership_events')
            ->where('corporation_id', $corporationId)
            ->where('occurred_at', '>=', $from->toDateTimeString())
            ->whereIn('change_type', [MembershipEvent::CHANGE_JOINED, MembershipEvent::CHANGE_LEFT])
            ->orderBy('occurred_at')->orderBy('id')
            ->get(['id', 'character_id', 'main_character_id', 'change_type', 'classification', 'player_still_present', 'occurred_at'])
            ->all();
    }
}
