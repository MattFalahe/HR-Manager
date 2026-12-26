<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\MemberHistoryEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Append-only event log for player timelines. Writers (HR-internal +
 * MC EventBus subscribers) call record(); the player profile timeline +
 * future reporting reads back from this table.
 *
 * Idempotency: a stable source_reference (e.g. 'esi-notif:NNN',
 * 'mining-tax:NNN', 'hr-app:NNN') becomes the idempotency_key. Replays
 * of the same event silently no-op via the unique constraint, so MC
 * EventBus retries don't double-record.
 */
class HistoryEventService
{
    /**
     * Record an event. Returns the model on first write, or null on
     * idempotent replay (already recorded under this key).
     *
     * @param string $eventType  Stable dotted key e.g. 'hr.player.joined_corp'
     * @param array $payload     Free-form event data
     * @param array $context     ['user_id', 'character_id', 'corporation_id', 'occurred_at', 'idempotency_key', 'source_plugin']
     */
    public function record(string $eventType, array $payload, array $context = []): ?MemberHistoryEvent
    {
        $occurredAt = $context['occurred_at'] ?? now();
        if (is_string($occurredAt)) {
            $occurredAt = Carbon::parse($occurredAt);
        }

        $data = [
            'user_id'         => $context['user_id'] ?? null,
            // WHO took the action. Auto-captured from the authenticated request
            // (a director clicking something); NULL in console / queue / EventBus
            // context = no human = "automated". An explicit context key wins, so
            // an automated action running inside an HTTP request (e.g. the
            // board-triggered squad cleanup) can force NULL.
            'actor_user_id'   => array_key_exists('actor_user_id', $context)
                ? $context['actor_user_id']
                : (auth()->check() ? (int) auth()->id() : null),
            'character_id'    => $context['character_id'] ?? null,
            'corporation_id'  => $context['corporation_id'] ?? null,
            'event_type'      => $eventType,
            'source_plugin'   => $context['source_plugin'] ?? 'hr-manager',
            'payload'         => $payload,
            'idempotency_key' => $context['idempotency_key'] ?? null,
            'occurred_at'     => $occurredAt,
            'recorded_at'     => now(),
        ];

        try {
            return MemberHistoryEvent::create($data);
        } catch (QueryException $e) {
            // Unique violation on idempotency_key — already recorded, ignore.
            if (str_contains($e->getMessage(), 'hr_history_idempotency_unique')
                || str_contains(strtolower($e->getMessage()), 'duplicate')) {
                Log::debug('[HR Manager] History event already recorded under idempotency key', [
                    'event'    => $eventType,
                    'key'      => $data['idempotency_key'],
                ]);
                return null;
            }
            throw $e;
        }
    }

    /**
     * Player timeline. Combines user-level events (user_id match), per-character
     * events (character_id IN), and corp-level events for any of those
     * characters' tracked corps.
     */
    public function timelineForPlayer(int $userId, array $characterIds, int $limit = 200): \Illuminate\Database\Eloquent\Collection
    {
        return $this->load(
            $this->newest('user_id', [$userId], $limit) + $this->newest('character_id', $characterIds, $limit),
            $limit
        );
    }

    /** The newest events about any of these characters, newest first. */
    public function timelineForCharacters(array $characterIds, int $limit): \Illuminate\Database\Eloquent\Collection
    {
        return $this->load($this->newest('character_id', $characterIds, $limit), $limit);
    }

    /**
     * Ids of the newest events, with when each happened. Asked apart for the
     * account and for its characters, because each has an index with the time in
     * it that answers this without opening a row. Asked for both at once, every
     * event either ever had is read and sorted, and a few alts with an empty
     * wallet add up to thousands.
     *
     * @return array<int, string>
     */
    private function newest(string $column, array $ids, int $limit): array
    {
        if (empty($ids)) {
            return [];
        }

        return DB::table('hr_manager_member_history_events')
            ->whereIn($column, $ids)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('occurred_at', 'id')
            ->all();
    }

    /** @param array<int, string> $times when each event happened, by id */
    private function load(array $times, int $limit): \Illuminate\Database\Eloquent\Collection
    {
        $ids = array_keys($times);
        usort($ids, fn ($a, $b) => [$times[$b], $b] <=> [$times[$a], $a]);

        return MemberHistoryEvent::whereIn('id', array_slice($ids, 0, $limit))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();
    }
}
