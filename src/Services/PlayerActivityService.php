<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Raw activity totals behind the role badges — the "extended details of
 * classification". The badges say WHAT a character does; this gives the number.
 *
 * Batched: one query per metric across ALL the passed characters, so it stays
 * fast for a many-alt account (pass a single id for the per-character view).
 * Everything except PvP / FC works on SeAT alone, ore value then as an
 * estimate; those two self-hide when their source (a warm zKill cache / SeAT
 * Broadcast) is absent. Pass $userId to include the account-level FC broadcast
 * count (player view); omit it on the per-character view, where FC isn't a
 * character-level signal. My Corp shows byCharacter to the member themselves,
 * so a director and the member read the same figures.
 *
 * Window follows HR_ACTIVITY_WINDOW_MONTHS (default 6), same as the classifier.
 */
class PlayerActivityService
{
    /** One character's figures, with nothing in them. */
    private const NOTHING = [
        'ratting_isk' => 0.0, 'mission_isk' => 0.0, 'ore_value_isk' => 0.0,
        'trade_volume_isk' => 0.0, 'trade_txns' => 0,
        'industry_jobs' => 0, 'pi_colonies' => 0, 'pvp_kills' => 0,
        'ratting_corp_tax_isk' => 0.0, 'mission_corp_tax_isk' => 0.0,
    ];

    /**
     * @param  array<int>  $characterIds
     * ratting_isk is what they got from ratting, bounties and ESS, and
     * ratting_corp_tax_isk what the corporation took of it.
     *
     * @return array{ratting_isk:float,mission_isk:float,ore_value_isk:float,trade_volume_isk:float,trade_txns:int,industry_jobs:int,pi_colonies:int,pvp_kills:int,fc_broadcasts:int,ratting_corp_tax_isk:float,mission_corp_tax_isk:float,months:int,has_data:bool}
     */
    public function forCharacters(array $characterIds, int $corporationId, ?int $months = null, ?int $userId = null): array
    {
        $months = $months ?? self::window();
        $m = self::NOTHING;
        foreach ($this->byCharacter($characterIds, $corporationId, $months) as $own) {
            foreach (array_keys(self::NOTHING) as $field) {
                $m[$field] += $own[$field];
            }
        }
        $m += ['fc_broadcasts' => 0, 'months' => $months];

        // FC broadcasts — account-level, only when a user id is given (player view).
        if ($userId !== null && $userId > 0 && $characterIds !== []) {
            try {
                $fc = app(FcActivityService::class)->getForUser($userId);
                $m['fc_broadcasts'] = (int) ($fc['total'] ?? 0);
            } catch (\Throwable $e) {
                Log::info('[HR Manager] activity fc failed: ' . $e->getMessage());
            }
        }

        $m['has_data'] = ($m['ratting_isk'] > 0 || $m['ratting_corp_tax_isk'] > 0 || $m['mission_isk'] > 0 || $m['ore_value_isk'] > 0
            || $m['trade_volume_isk'] > 0 || $m['industry_jobs'] > 0 || $m['pi_colonies'] > 0
            || $m['pvp_kills'] > 0 || $m['fc_broadcasts'] > 0);

        return $m;
    }

    /** How many months back the figures go. */
    public static function window(): int
    {
        return (int) config('hr-manager.performance.activity_window_months', 6);
    }

    /**
     * The same figures for each character apart, every one of them listed.
     *
     * ratting_known is false for somebody the corporation took a cut from whose
     * own earnings nothing here can say. from_rm is true where the ratting is
     * Ratting Manager's figure.
     *
     * @param  array<int>  $characterIds
     * @return array<int, array> by character
     */
    public function byCharacter(array $characterIds, int $corporationId, ?int $months = null): array
    {
        $characterIds = array_values(array_unique(array_filter(array_map('intval', $characterIds))));
        $months = $months ?? self::window();
        $since  = now()->subMonths($months);

        $own = array_fill_keys($characterIds, self::NOTHING + ['ratting_known' => true, 'from_rm' => false]);
        if (empty($characterIds)) {
            return [];
        }

        // Ratting and agent missions, from where every other panel has them.
        try {
            $figures = app(RattingManagerService::class);
            foreach ($figures->received($characterIds, $corporationId, $months) as $id => $row) {
                $own[$id]['ratting_isk'] = (float) $row['ratting'];
                $own[$id]['ratting_known'] = $row['ratting'] !== null;
                $own[$id]['from_rm'] = $row['from_rm'];
                $own[$id]['mission_isk'] = (float) $row['missions'];
            }
            foreach ($figures->paidToCorp($characterIds, $corporationId, $months) as $id => $row) {
                $own[$id]['ratting_corp_tax_isk'] = (float) $row['ratting'];
                $own[$id]['mission_corp_tax_isk'] = (float) $row['missions'];
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] activity ratting/missions failed: ' . $e->getMessage());
        }

        // Market trading (SeAT core wallet transactions).
        try {
            if (Schema::hasTable('character_wallet_transactions')) {
                $rows = DB::table('character_wallet_transactions')
                    ->whereIn('character_id', $characterIds)
                    ->where('date', '>=', $since)
                    ->selectRaw('character_id, COUNT(*) AS cnt, SUM(unit_price * quantity) AS vol')
                    ->groupBy('character_id')
                    ->get();
                foreach ($rows as $row) {
                    $own[(int) $row->character_id]['trade_txns'] = (int) $row->cnt;
                    $own[(int) $row->character_id]['trade_volume_isk'] = (float) $row->vol;
                }
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] activity trade failed: ' . $e->getMessage());
        }

        // Industry jobs and planetary colonies (SeAT core) — what is on record.
        foreach (['industry_jobs' => 'character_industry_jobs', 'pi_colonies' => 'character_planets'] as $field => $table) {
            try {
                if (Schema::hasTable($table)) {
                    $rows = DB::table($table)
                        ->whereIn('character_id', $characterIds)
                        ->selectRaw('character_id, COUNT(*) AS cnt')
                        ->groupBy('character_id')
                        ->get();
                    foreach ($rows as $row) {
                        $own[(int) $row->character_id][$field] = (int) $row->cnt;
                    }
                }
            } catch (\Throwable $e) {
                Log::info('[HR Manager] activity ' . $field . ' failed: ' . $e->getMessage());
            }
        }

        // Ore value — Mining Manager's, or without it SeAT's ledger at SeAT's
        // prices.
        try {
            $cross = app(CrossPluginDataService::class);
            $mined = $cross->readsMiningManager()
                ? $cross->getMiningValueTotals($characterIds, $months)
                : array_map(
                    fn (array $row) => $row['value'],
                    app(SeatMiningService::class)->byCharacter($characterIds, now()->subMonths($months)->startOfMonth())
                );
            foreach ($mined as $id => $value) {
                $own[$id]['ore_value_isk'] = (float) $value;
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] activity mining failed: ' . $e->getMessage());
        }

        // PvP kills — zKill cache PEEK only (never a cold fetch from here).
        try {
            $zkill = app(ZkillService::class);
            foreach ($characterIds as $cid) {
                $stats = $zkill->getCachedStats($cid);
                if (is_array($stats) && ($stats['available'] ?? false)) {
                    $own[$cid]['pvp_kills'] = (int) ($stats['ships_destroyed'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] activity pvp failed: ' . $e->getMessage());
        }

        return $own;
    }
}
