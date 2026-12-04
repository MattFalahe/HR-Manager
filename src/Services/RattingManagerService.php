<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\Log;

/**
 * Ratting figures from Ratting Manager, read through Manager Core.
 *
 * Ratting Manager counts what HR's own journal sums miss: ESS payouts, and a
 * member SeAT holds no wallet token for, worked out from the corporation's
 * cut. It also knows what each member paid the corporation. It answers only
 * for the corporations it tracks, and only once its first import is done, so
 * every method here leaves out what it cannot answer for and the caller keeps
 * its own sum for that.
 *
 * Ratting Manager's Help looks for this class to tell whether HR reads its
 * figures, so keep the name.
 */
class RattingManagerService
{
    /** Ratting Manager answers for at most this many characters a call. */
    private const CHUNK = 1000;

    public function __construct(private CrossPluginDataService $cross) {}

    /**
     * Each covered character's own figures, by character id: received,
     * corp_tax, ratted, ticks, last_tick and the rest Ratting Manager sends. A
     * character it does not cover is left out, and so is everything when
     * Manager Core or Ratting Manager is missing.
     *
     * @param int[] $characterIds
     * @return array<int, array>
     */
    public function characters(array $characterIds, ?int $corporationId, int $months = 6): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds), fn (int $id) => $id > 0)));
        sort($ids);

        $covered = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $answer = $this->answer($this->cross->getRattingManagerCharacters($chunk, $corporationId, $months));
            if ($answer === null) {
                return [];
            }
            foreach ($answer['characters'] ?? [] as $id => $row) {
                if (is_array($row) && !empty($row['covered'])) {
                    $covered[(int) $id] = $row;
                }
            }
        }

        return $covered;
    }

    /**
     * Everyone who ratted for the corporation in the window, by character id,
     * or null when Ratting Manager does not track it.
     *
     * @return array<int, array>|null
     */
    public function corpRatters(int $corporationId, int $months = 6): ?array
    {
        $answer = $this->answer($this->cross->getRattingManagerCorpRatters($corporationId, $months));
        if ($answer === null || empty($answer['tracked'])) {
            return null;
        }

        $ratters = [];
        foreach ($answer['characters'] ?? [] as $id => $row) {
            if (is_array($row)) {
                $ratters[(int) $id] = $row;
            }
        }

        return $ratters;
    }

    /**
     * ratting.gone_quiet: a player who ratted regularly has stopped. Goes on
     * the player's timeline, under their main.
     */
    public function recordGoneQuiet(string $eventName, string $publisher, array $payload): void
    {
        $mainId = (int) ($payload['main_id'] ?? 0);
        if ($mainId <= 0) {
            return;
        }

        $this->record($eventName, $publisher, $payload, $mainId, now());
    }

    /**
     * ratting.departed: a character who ratted for a tracked corporation has
     * left it. HR notices members leaving on its own; this one says a ratter
     * went, and reaches characters SeAT holds no token for.
     */
    public function recordDeparted(string $eventName, string $publisher, array $payload): void
    {
        $characterId = (int) ($payload['character_id'] ?? 0);
        if ($characterId <= 0) {
            return;
        }

        $this->record($eventName, $publisher, $payload, $characterId, $payload['left_at'] ?? now());
    }

    private function record(string $eventName, string $publisher, array $payload, int $characterId, $occurredAt): void
    {
        try {
            app(HistoryEventService::class)->record($eventName, $payload, [
                'character_id'    => $characterId,
                'corporation_id'  => isset($payload['corporation_id']) ? (int) $payload['corporation_id'] : null,
                'occurred_at'     => $occurredAt,
                'source_plugin'   => $publisher,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
                'actor_user_id'   => null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Ratting event not recorded: ' . $eventName . ': ' . $e->getMessage());
        }
    }

    /** The capability's answer, or null when it is missing or not ready yet. */
    private function answer(array $result): ?array
    {
        $data = $result['data'] ?? null;
        if (!($result['available'] ?? false) || !is_array($data) || empty($data['ready'])) {
            return null;
        }

        return $data;
    }
}
