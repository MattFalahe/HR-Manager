<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * What My Corp's Activity tab shows a member about themselves: the last months
 * of every character they have in the corporation, together and apart.
 *
 * Read from the services behind the player page, so the member and a director
 * see the same figures. Those take another plugin's figure where there is one
 * and SeAT's own otherwise.
 *
 * Only what the member did and paid belongs here. What HR makes of it (flags,
 * badges, tiers, notes) never does.
 */
class MemberActivityService
{
    private const CACHE_MINUTES = 10;

    /** Moon mining has a window of its own, as on the player page. */
    private const MOON_DAYS = 90;

    /** The figures of one character, for the table and the totals. */
    public const FIELDS = [
        'ratting', 'missions', 'ore', 'trade', 'industry', 'planets',
        'kills', 'losses', 'corp_cut', 'tax_paid', 'tax_open', 'paid_in',
    ];

    public function __construct(
        private PlayerActivityService $activity,
        private CrossPluginDataService $cross,
    ) {}

    /**
     * @param int[] $characterIds their characters in the corporation now
     */
    public function forMember(int $userId, int $corporationId, array $characterIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $characterIds)));
        sort($ids);

        return Cache::remember(
            'hr-my-activity-' . $userId . '-' . $corporationId . '-' . md5(implode(',', $ids)),
            self::CACHE_MINUTES * 60,
            fn () => $this->build($userId, $corporationId, $ids)
        );
    }

    private function build(int $userId, int $corporationId, array $ids): array
    {
        $months = PlayerActivityService::window();
        $people = array_fill_keys($ids, array_fill_keys(self::FIELDS, 0));
        $sources = [];
        $unknownRatting = false;
        $rattingCut = 0.0;

        foreach ($this->activity->byCharacter($ids, $corporationId, $months) as $id => $own) {
            $people[$id] = [
                'ratting'  => $own['ratting_isk'],
                'missions' => $own['mission_isk'],
                'ore'      => $own['ore_value_isk'],
                'trade'    => $own['trade_volume_isk'],
                'industry' => $own['industry_jobs'],
                'planets'  => $own['pi_colonies'],
                'corp_cut' => $own['ratting_corp_tax_isk'] + $own['mission_corp_tax_isk'],
            ] + $people[$id];
            $unknownRatting = $unknownRatting || !$own['ratting_known'];
            $rattingCut += $own['ratting_corp_tax_isk'];
            if ($own['from_rm']) {
                $sources['ratting-manager'] = true;
            }
        }
        if ($this->cross->readsMiningManager()) {
            $sources['mining-manager'] = true;
        }

        $fights = $this->fights($ids, $corporationId, now()->subMonths($months));
        foreach (['kills', 'losses'] as $kind) {
            foreach ($fights[$kind] as $id => $count) {
                $people[$id][$kind] = $count;
            }
        }

        $late = 0;
        $tax = $this->cross->getTaxTotals($ids, $months);
        foreach ($tax ?? [] as $id => $bills) {
            $people[$id]['tax_paid'] = $bills['paid'];
            $people[$id]['tax_open'] = $bills['owed'] - $bills['paid'] + $bills['not_due'];
            $late += $bills['late'];
        }

        $paidIn = false;
        foreach ($ids as $id) {
            $ever = $this->cross->getCharacterLifetimeSummary($id, $corporationId)['data'] ?? null;
            if (is_array($ever) && isset($ever['lifetime_total_contributed'])) {
                $paidIn = true;
                $people[$id]['paid_in'] = (float) $ever['lifetime_total_contributed'];
            }
        }

        $totals = [];
        foreach (self::FIELDS as $field) {
            $totals[$field] = array_sum(array_column($people, $field));
        }
        // Two of their characters on one killmail is one kill.
        $totals['kills'] = $fights['together'];

        return [
            'months'          => $months,
            'totals'          => $totals,
            'characters'      => $people,
            'sources'         => array_keys($sources),
            'unknown_ratting' => $unknownRatting,
            'ratting_cut'     => $rattingCut,
            // False is "nobody could say", which the page leaves out: a member
            // reading 0 would take it for what they paid.
            'knows'           => ['tax' => $tax !== null, 'paid_in' => $paidIn],
            'tax_late'        => $late,
            'ops'             => $this->ask('mining ops', fn () => $this->ops($ids, $corporationId, $months)),
            'moon'            => $this->ask('moon mining', fn () => $this->cross->getMoonMining($ids, self::MOON_DAYS)),
            'buyback'         => $this->ask('buyback', fn () => $this->having(app(BuybackContributionService::class)->forCharacters($ids))),
            'blueprints'      => $this->ask('blueprints', fn () => $this->having(app(BlueprintActivityService::class)->getForPlayer($ids, $corporationId))),
            'fleets'          => $this->ask('fleets', fn () => $this->fleets($userId, $months)),
            'presence'        => $this->ask('time online', fn () => $this->presence($userId, $ids)),
            'updated'         => Carbon::now()->toDateTimeString(),
        ];
    }

    /** How long the count behind the star on the Activity tab takes: the more somebody made, the longer. */
    public static function starSeconds(?float $place): int
    {
        return match (true) {
            $place !== null && $place <= 5  => 75,
            $place !== null && $place <= 50 => 45,
            default                         => 15,
        };
    }

    /** One panel failing leaves the rest of the tab standing. */
    private function ask(string $what, \Closure $answer): ?array
    {
        try {
            return $answer();
        } catch (\Throwable $e) {
            Log::warning("[HR Manager] My Corp activity, {$what} failed: " . $e->getMessage());

            return null;
        }
    }

    private function having(array $answer): ?array
    {
        return ($answer['available'] ?? false) && ($answer['has_data'] ?? false) ? $answer : null;
    }

    private function ops(array $ids, int $corporationId, int $months): ?array
    {
        $mining = $this->cross->getMiningEngagement($ids, $corporationId, $months);

        return $mining['has_ops'] ? ['attended' => $mining['ops_attended'], 'total' => $mining['ops_total']] : null;
    }

    private function fleets(int $userId, int $months): ?array
    {
        $fc = app(FcActivityService::class)->getForUser($userId, $months);
        $called = (int) ($fc['total'] ?? 0);
        $planned = (int) ($fc['formups_total'] ?? 0);

        return $called + $planned > 0 ? ['called' => $called, 'planned' => $planned] : null;
    }

    /** Hours of the last 30 days, null for whatever HR does not record or has not seen yet. */
    private function presence(int $userId, array $ids): ?array
    {
        $summary = app(ActivityTrackingService::class)->playerSummary($userId, $ids);
        $eve = $summary['eve_available'] && $summary['eve_since'] !== null ? (int) $summary['eve_seconds_30d'] : null;
        $voice = $summary['voice_available'] && $summary['linked'] && $summary['voice_since'] !== null
            ? (int) ($summary['voice']['seconds_30d'] ?? 0)
            : null;

        return $eve === null && $voice === null ? null : ['eve' => $eve, 'voice' => $voice];
    }

    /**
     * Kills and losses for the corporation, by the rule the year goes by: the
     * corporation is the one on the killmail, and shooting a corpmate is no
     * kill.
     *
     * @return array{kills: array<int, int>, losses: array<int, int>, together: int}
     */
    private function fights(array $ids, int $corporationId, Carbon $since): array
    {
        $fights = ['kills' => [], 'losses' => [], 'together' => 0];
        if ($ids === [] || !Schema::hasTable('killmail_attackers') || !Schema::hasTable('killmail_details')) {
            return $fights;
        }

        try {
            $kills = DB::table('killmail_attackers as ka')
                ->join('killmail_details as kd', 'kd.killmail_id', '=', 'ka.killmail_id')
                ->join('killmail_victims as kv', 'kv.killmail_id', '=', 'ka.killmail_id')
                ->whereIn('ka.character_id', $ids)
                ->where('ka.corporation_id', $corporationId)
                ->where('kd.killmail_time', '>=', $since->toDateTimeString())
                ->get(['ka.killmail_id', 'ka.character_id', 'kv.corporation_id as victim_corporation_id']);
            $seen = [];
            foreach ($kills as $row) {
                if ((int) $row->victim_corporation_id !== $corporationId) {
                    $seen[(int) $row->killmail_id][(int) $row->character_id] = true;
                }
            }
            $fights['together'] = count($seen);
            foreach ($seen as $pilots) {
                foreach (array_keys($pilots) as $id) {
                    $fights['kills'][$id] = ($fights['kills'][$id] ?? 0) + 1;
                }
            }

            $losses = DB::table('killmail_victims as kv')
                ->join('killmail_details as kd', 'kd.killmail_id', '=', 'kv.killmail_id')
                ->whereIn('kv.character_id', $ids)
                ->where('kv.corporation_id', $corporationId)
                ->where('kd.killmail_time', '>=', $since->toDateTimeString())
                ->get(['kv.killmail_id', 'kv.character_id']);
            foreach ($losses as $row) {
                $fights['losses'][(int) $row->character_id] = ($fights['losses'][(int) $row->character_id] ?? 0) + 1;
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] My Corp kills failed: ' . $e->getMessage());
        }

        return $fights;
    }
}
