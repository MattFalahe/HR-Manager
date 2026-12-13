<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tokenless public lookup of a character's CURRENT corporation, via CCP's
 * public ESI affiliation endpoint (no auth, batched, official). Used as the
 * FALLBACK for the Purge board's corp-removal detection when SeAT's
 * director-token data can't confirm a departure (e.g. the token lapsed, or
 * the leaver was never registered): it tells "actually left for corp X" apart
 * from "SeAT just lost track."
 *
 * Mirrors ZkillService's polite direct-HTTP pattern: identifying User-Agent,
 * fast timeout, warm cache, best-effort (failures return nothing rather than
 * throwing). Never touches refresh_tokens or ESI scopes, so it can't affect
 * SeAT auth or anyone's keys.
 *
 * Not EveWho, which works its lists out from this same data: those are partial
 * and go on naming people who have left.
 */
class PublicCorpLookupService
{
    private const CACHE_TTL    = 3600; // 1 hour — departures aren't minute-sensitive
    private const FETCH_TIMEOUT = 4;
    private const USER_AGENT   = 'SeAT HR Manager Plugin (https://github.com/MattFalahe/hr-manager)';
    private const ESI_ENDPOINT = 'https://esi.evetech.net/latest/characters/affiliation/';
    private const ESI_HISTORY  = 'https://esi.evetech.net/latest/characters/%d/corporationhistory/';

    /** ESI blocks a client that collects too many refusals within a minute. */
    private const MAX_REFUSALS = 40;

    private int $refusals = 0;

    /**
     * Resolve current corporation_id for each character. Returns
     * [characterId => corporationId]; characters whose lookup failed are
     * simply absent from the result (so callers can treat "missing" as
     * "couldn't confirm"). Serves warm cache first; only the misses hit ESI.
     *
     * @param array<int> $characterIds
     * @return array<int,int>
     */
    public function currentCorps(array $characterIds): array
    {
        $this->refusals = 0;

        $characterIds = array_values(array_unique(array_filter(
            array_map('intval', $characterIds),
            fn ($id) => $id > 0
        )));
        if (empty($characterIds)) {
            return [];
        }

        $result = [];
        $misses = [];
        foreach ($characterIds as $id) {
            $cached = Cache::get("hr-pubcorp-{$id}");
            if ($cached !== null) {
                if ((int) $cached > 0) {
                    $result[$id] = (int) $cached;
                }
            } else {
                $misses[] = $id;
            }
        }

        // ESI affiliation accepts up to 1000 ids per call.
        foreach (array_chunk($misses, 1000) as $chunk) {
            $fetched = $this->fetchAffiliations($chunk);
            foreach ($chunk as $id) {
                $corp = (int) ($fetched[$id] ?? 0);
                // Cache the answer (0 = "no answer") so a failed lookup doesn't
                // hammer ESI on every tab load within the TTL.
                Cache::put("hr-pubcorp-{$id}", $corp, self::CACHE_TTL);
                if ($corp > 0) {
                    $result[$id] = $corp;
                }
            }
        }

        return $result;
    }

    /**
     * When a character joined and left this corp, from their public history.
     *
     * The last stint only. left_at and next_corp are null while they are still
     * in, or when CCP's copy, which is up to a day old, does not show them
     * leaving yet. Everything is null when the history could not be read.
     *
     * @return array{joined_at:?Carbon, left_at:?Carbon, next_corp:?int}
     */
    public function lastStint(int $characterId, int $corporationId): array
    {
        $stint = ['joined_at' => null, 'left_at' => null, 'next_corp' => null];

        foreach ($this->corporationHistory($characterId) as $record) {
            if ($record['corporation_id'] === $corporationId) {
                // Being in the corp twice in a row (it changed alliance, or the
                // record was split) is still one stint.
                if ($stint['joined_at'] === null || $stint['left_at'] !== null) {
                    $stint = ['joined_at' => $record['start'], 'left_at' => null, 'next_corp' => null];
                }
            } elseif ($stint['joined_at'] !== null && $stint['left_at'] === null) {
                $stint['left_at']   = $record['start'];
                $stint['next_corp'] = $record['corporation_id'];
            }
        }

        return $stint;
    }

    /**
     * A character's public corp history, oldest first. Empty when it could not
     * be read. Public like the affiliation lookup above, so it works for people
     * who never registered and for those who took their token back, and for both
     * SeAT has no history of its own.
     *
     * @return array<int, array{corporation_id:int, start:Carbon}>
     */
    private function corporationHistory(int $characterId): array
    {
        try {
            $response = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept'     => 'application/json',
                ])
                ->timeout(self::FETCH_TIMEOUT)
                ->get(sprintf(self::ESI_HISTORY, $characterId));

            if (!$response->successful()) {
                return [];
            }

            $records = [];
            foreach ((array) $response->json() as $row) {
                if (isset($row['corporation_id'], $row['start_date'])) {
                    $records[] = [
                        'corporation_id' => (int) $row['corporation_id'],
                        'start'          => Carbon::parse($row['start_date']),
                        'record'         => (int) ($row['record_id'] ?? 0),
                    ];
                }
            }

            usort($records, fn (array $a, array $b) => [$a['start']->getTimestamp(), $a['record']]
                <=> [$b['start']->getTimestamp(), $b['record']]);

            return $records;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] public corp history lookup failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @param array<int> $characterIds
     * @return array<int,int>
     */
    private function fetchAffiliations(array $characterIds): array
    {
        try {
            $response = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept'     => 'application/json',
                ])
                ->timeout(self::FETCH_TIMEOUT)
                ->post(self::ESI_ENDPOINT, array_values($characterIds));

            // One id ESI does not know refuses the whole batch, so the good
            // ones are found by halving it.
            if ($response->status() === 400 && count($characterIds) > 1 && $this->refusals < self::MAX_REFUSALS) {
                $this->refusals++;
                $half = intdiv(count($characterIds), 2);

                return $this->fetchAffiliations(array_slice($characterIds, 0, $half))
                    + $this->fetchAffiliations(array_slice($characterIds, $half));
            }

            if (!$response->successful()) {
                Log::warning('[HR Manager] public affiliation lookup http ' . $response->status());
                return [];
            }

            $out = [];
            foreach ((array) $response->json() as $row) {
                if (isset($row['character_id'], $row['corporation_id'])) {
                    $out[(int) $row['character_id']] = (int) $row['corporation_id'];
                }
            }
            return $out;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] public affiliation lookup failed: ' . $e->getMessage());
            return [];
        }
    }
}
