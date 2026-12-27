<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * What characters mined, from SeAT's own ledger. For a server without Mining
 * Manager, which has the better figures: this one knows no tax, no moons and
 * no price from the day, and a character with a lost key stops adding to it.
 */
class SeatMiningService
{
    public function __construct(private MemberStatsService $stats)
    {
    }

    /**
     * Ore value at SeAT's average prices of today, and in how many months
     * they mined at all.
     *
     * @param  array<int>  $characterIds
     * @return array{value: float, active_months: int}
     */
    public function totals(array $characterIds, Carbon $since): array
    {
        $mined = $this->byCharacter($characterIds, $since);

        return [
            'value'         => (float) array_sum(array_column($mined, 'value')),
            'active_months' => count(array_unique(array_merge(...array_values(array_column($mined, 'months'))))),
        ];
    }

    /**
     * Whoever mined nothing is left out.
     *
     * @param  array<int>  $characterIds
     * @return array<int, array{value: float, months: array<string>}> by character
     */
    public function byCharacter(array $characterIds, Carbon $since): array
    {
        $rows = $this->rows($characterIds, $since);
        $prices = $this->stats->prices(array_map(fn ($r) => (int) $r->type_id, $rows));

        $mined = [];
        foreach ($rows as $row) {
            $own = &$mined[(int) $row->character_id];
            $own['value'] = ($own['value'] ?? 0.0) + (float) $row->quantity * ($prices[(int) $row->type_id] ?? 0.0);
            $month = substr((string) $row->date, 0, 7);
            if (!in_array($month, $own['months'] ?? [], true)) {
                $own['months'][] = $month;
            }
            unset($own);
        }

        return $mined;
    }

    /** @return array<int, int> units by ore, most first */
    public function ores(int $characterId, Carbon $since, int $limit): array
    {
        $units = [];
        foreach ($this->rows([$characterId], $since) as $row) {
            $units[(int) $row->type_id] = ($units[(int) $row->type_id] ?? 0) + (int) $row->quantity;
        }
        arsort($units);

        return array_slice($units, 0, $limit, true);
    }

    /** @return array<int, array{quantity: int, days: int}> by solar system, most first */
    public function systems(int $characterId, Carbon $since, int $limit): array
    {
        $systems = [];
        foreach ($this->rows([$characterId], $since) as $row) {
            $id = (int) $row->solar_system_id;
            $systems[$id]['quantity'] = ($systems[$id]['quantity'] ?? 0) + (int) $row->quantity;
            $systems[$id]['days'][substr((string) $row->date, 0, 10)] = true;
        }
        $systems = array_map(fn (array $s) => ['quantity' => $s['quantity'], 'days' => count($s['days'])], $systems);
        uasort($systems, fn (array $a, array $b) => $b['quantity'] <=> $a['quantity']);

        return array_slice($systems, 0, $limit, true);
    }

    /** Units of ore between two dates, or null when SeAT keeps no ledger. */
    public function units(int $characterId, ?Carbon $from, Carbon $to): ?float
    {
        if (!Schema::hasTable('character_minings')) {
            return null;
        }

        $units = 0.0;
        foreach ($this->rows([$characterId], $from) as $row) {
            if (substr((string) $row->date, 0, 10) <= $to->toDateString()) {
                $units += (float) $row->quantity;
            }
        }

        return $units;
    }

    /** One row for each character, day, ore and system. */
    private function rows(array $characterIds, ?Carbon $since): array
    {
        if (empty($characterIds) || !Schema::hasTable('character_minings')) {
            return [];
        }

        return DB::table('character_minings')
            ->whereIn('character_id', $characterIds)
            ->when($since !== null, fn ($q) => $q->where('date', '>=', $since->toDateString()))
            ->selectRaw('character_id, date, solar_system_id, type_id, SUM(quantity) as quantity')
            ->groupBy('character_id', 'date', 'solar_system_id', 'type_id')
            ->get()
            ->all();
    }
}
