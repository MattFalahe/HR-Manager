<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\PlayerStatus;
use HrManager\Models\PurgeReminder;
use HrManager\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Cron-driven purge reminder dispatcher. Scans player_status rows flagged
 * for purge with a scheduled date and fires reminders at T-7d / T-3d /
 * T-48h / T-0. The unique constraint on purge_reminders (player_status_id,
 * milestone) makes the cron safe to run multiple times daily without
 * duplicating notifications.
 *
 * The T-48h notification is the headline message — it lists every in-corp
 * character on the account so a human can remove Discord roles + queue the
 * in-game kick before the deadline. (No auto-removal; ESI can't kick, and
 * auto-stripping Discord is a footgun.)
 */
class PurgeService
{
    private NotificationService $notifications;
    private HistoryEventService $history;
    private PlayerService $players;

    public function __construct(
        NotificationService $notifications,
        HistoryEventService $history,
        PlayerService $players
    ) {
        $this->notifications = $notifications;
        $this->history = $history;
        $this->players = $players;
    }

    /**
     * Dispatch every due reminder. Returns counts by milestone for cron output.
     *
     * @return array<string, int>
     */
    public function dispatchDue(): array
    {
        $counts = array_fill_keys(PurgeReminder::ALL_MILESTONES, 0);

        // Close finished purges first, so nobody who has already left the corp
        // gets another reminder. The purge board runs this per-corp on render;
        // here it's the global backstop for corps nobody has opened.
        try {
            app(PurgeBoardService::class)->detectAllRemovals();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] purge departure check failed: ' . $e->getMessage());
        }
        try {
            $this->closeCompletedPurges();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] purge close-completed sweep failed: ' . $e->getMessage());
        }

        $rows = PlayerStatus::where('status', PlayerStatus::STATUS_MARKED_FOR_PURGE)
            ->whereNotNull('purge_scheduled_for')
            ->get();

        foreach ($rows as $status) {
            $milestone = $this->computeMilestone($status->purge_scheduled_for);
            if (!$milestone) {
                continue; // not yet due for any reminder
            }

            if ($this->alreadySent($status->id, $milestone)) {
                continue;
            }

            try {
                $this->sendReminder($status, $milestone);
                $counts[$milestone]++;
            } catch (\Throwable $e) {
                Log::error('[HR Manager] PurgeService dispatch failed', [
                    'player_status_id' => $status->id,
                    'milestone'        => $milestone,
                    'error'            => $e->getMessage(),
                ]);
            }
        }

        return $counts;
    }

    /**
     * Determine which milestone (if any) is currently due for a given
     * scheduled date. Returns the EARLIEST not-yet-passed milestone — so
     * a player flagged 8 days out gets a t7 reminder when day 7 arrives,
     * not t48 immediately.
     */
    public function computeMilestone(Carbon $scheduledFor): ?string
    {
        $daysAway = (int) now()->startOfDay()->diffInDays($scheduledFor->startOfDay(), false);

        if ($daysAway < 0) {
            return null; // past — no more milestones
        }
        if ($daysAway === 0) {
            return PurgeReminder::MILESTONE_T0;
        }
        if ($daysAway <= 2) {
            return PurgeReminder::MILESTONE_T48;
        }
        if ($daysAway <= 3) {
            return PurgeReminder::MILESTONE_T3;
        }
        if ($daysAway <= 7) {
            return PurgeReminder::MILESTONE_T7;
        }
        return null;
    }

    private function alreadySent(int $playerStatusId, string $milestone): bool
    {
        return PurgeReminder::where('player_status_id', $playerStatusId)
            ->where('milestone', $milestone)
            ->exists();
    }

    private function sendReminder(PlayerStatus $status, string $milestone): void
    {
        // Fire notification first. If it fails, don't record the dedup row -
        // next cron tick retries.
        $charactersInCorp = app(CorpPresenceService::class)
            ->namedCharactersInCorp((int) $status->user_id, (int) $status->corporation_id);

        $this->notifications->notifyPurgeReminder($status, $milestone, $charactersInCorp);

        // Publish to MC EventBus for external subscribers (Pings calendar etc.)
        // Fixed topic name + milestone in the payload (registry convention:
        // the tier is data, not part of the topic). The history->record call
        // below keeps the per-tier suffix so its once-per-day dedup stays
        // tier-distinct.
        $this->publishToEventBus('hr.purge.reminder', [
            'source_plugin'   => 'hr-manager',
            'schema_version'  => 1,
            'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
            'player_status_id'=> $status->id,
            'user_id'         => $status->user_id,
            'corporation_id'  => $status->corporation_id,
            'milestone'       => $milestone,
            'scheduled_for'   => $status->purge_scheduled_for?->toIso8601String(),
            'reason'          => $status->reason,
            'characters_in_corp' => $charactersInCorp,
        ]);

        // Record persistent history + dedup row last
        $this->history->record("hr.purge.reminder_{$milestone}", [
            'player_status_id' => $status->id,
            'milestone'        => $milestone,
            'scheduled_for'    => $status->purge_scheduled_for?->toDateString(),
        ], [
            'user_id'        => $status->user_id,
            'corporation_id' => $status->corporation_id,
            'occurred_at'    => now(),
            // With the date: the same row can carry a second purge later on.
            'idempotency_key' => "purge-reminder:{$status->id}:{$milestone}:" . $status->purge_scheduled_for?->toDateString(),
        ]);

        PurgeReminder::create([
            'player_status_id' => $status->id,
            'milestone'        => $milestone,
            'dispatched_at'    => now(),
        ]);
    }

    /**
     * Put an account up for purge.
     *
     * There is one status row per account and corp for good, so it can still
     * carry how an earlier purge ended. Left there, the old departure stamp
     * closes the new purge on the next pass, and the old reminder rows keep it
     * from ever sending one. Re-dating a purge that is already open keeps its
     * progress.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function open(int $userId, int $corporationId, array $attributes): PlayerStatus
    {
        $status = PlayerStatus::where('user_id', $userId)
            ->where('corporation_id', $corporationId)
            ->first();

        if ($status !== null && ($status->status !== PlayerStatus::STATUS_MARKED_FOR_PURGE || $status->purge_left_corp_at !== null)) {
            foreach (['purge_roles_removed_at', 'purge_left_corp_at', 'purge_left_corp_to', 'purge_squads_removed_at'] as $column) {
                if (Schema::hasColumn('hr_manager_player_status', $column)) {
                    $attributes[$column] = null;
                }
            }
            PurgeReminder::where('player_status_id', $status->id)->delete();
        }

        return PlayerStatus::updateOrCreate(
            ['user_id' => $userId, 'corporation_id' => $corporationId],
            $attributes + ['status' => PlayerStatus::STATUS_MARKED_FOR_PURGE, 'loa_until' => null]
        );
    }

    /**
     * Mark a purge as actually executed by a director (button on profile).
     * Publishes the executed event and archives the status row.
     */
    public function markExecuted(PlayerStatus $status, int $executorUserId): void
    {
        $this->history->record('hr.purge.executed', [
            'player_status_id' => $status->id,
            'executed_by'      => $executorUserId,
            'scheduled_for'    => $status->purge_scheduled_for?->toDateString(),
            'reason'           => $status->reason,
        ], [
            'user_id'        => $status->user_id,
            'corporation_id' => $status->corporation_id,
            'occurred_at'    => now(),
        ]);

        PurgeReminder::firstOrCreate(
            ['player_status_id' => $status->id, 'milestone' => PurgeReminder::MILESTONE_EXECUTED],
            ['dispatched_at' => now()]
        );

        $this->publishToEventBus('hr.purge.executed', [
            'source_plugin'   => 'hr-manager',
            'schema_version'  => 1,
            'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
            'player_status_id'=> $status->id,
            'user_id'         => $status->user_id,
            'corporation_id'  => $status->corporation_id,
            'executed_by'     => $executorUserId,
        ]);

        // Status row is preserved as historical record; status flipped to active
        // and reason annotated.
        $status->update([
            'status'        => PlayerStatus::STATUS_ACTIVE,
            'reason'        => 'Purge executed ' . now()->toDateString() . ($status->reason ? ' — ' . $status->reason : ''),
            'status_set_by' => $executorUserId,
            'status_set_at' => now(),
        ]);
    }

    /**
     * Close a purge that completed on its own — the player was detected as
     * having left the corp, so there is nothing left for a director to do.
     *
     * Without this the row sat at marked_for_purge forever: the purge board
     * kept listing someone who was already gone, and their profile kept the
     * "strip in-game roles NOW" banner up long after the kick. Mirrors
     * markExecuted() (status back to active, row preserved as the historical
     * record) but attributes it to the system rather than a director, and
     * writes the full arc — who scheduled it, when, the date it was due versus
     * the date it actually happened, and whatever was in the purge notes — to
     * both the history timeline and a note on the profile.
     *
     * Idempotent: a row that is no longer marked_for_purge is left alone.
     */
    public function completeOnDeparture(PlayerStatus $status): void
    {
        if ($status->status !== PlayerStatus::STATUS_MARKED_FOR_PURGE) {
            return;
        }

        $scheduledFor = $status->purge_scheduled_for?->toDateString();
        $leftAt       = $status->purge_left_corp_at ?? now();
        $scheduledBy  = $status->status_set_by ? (int) $status->status_set_by : null;

        // Days between the date it was due and the date it actually happened.
        // Negative = they left early (walked before the deadline).
        $slipDays = $status->purge_scheduled_for
            ? (int) $status->purge_scheduled_for->copy()->startOfDay()->diffInDays($leftAt->copy()->startOfDay(), false)
            : null;

        $payload = [
            'player_status_id' => $status->id,
            'executed_by'      => null,           // system: detected, not confirmed by hand
            'detected'         => true,
            'scheduled_by'     => $scheduledBy,
            'marked_at'        => $status->status_set_at?->toDateTimeString(),
            'scheduled_for'    => $scheduledFor,
            'left_corp_at'     => $leftAt->toDateTimeString(),
            'left_corp_to'     => $status->purge_left_corp_to,
            'slip_days'        => $slipDays,
            'roles_removed_at' => $status->purge_roles_removed_at?->toDateTimeString(),
            'squads_removed_at'=> $status->purge_squads_removed_at?->toDateTimeString(),
            'purge_notes'      => $status->purge_notes,
            'origin'           => $status->purge_origin,
            'reason'           => $status->reason,
        ];

        $this->history->record('hr.purge.executed', $payload, [
            'user_id'        => $status->user_id,
            'corporation_id' => $status->corporation_id,
            'occurred_at'    => $leftAt,
        ]);

        // Stop the reminder ladder. firstOrCreate because the unique constraint
        // on (player_status_id, milestone) would otherwise throw if a director
        // had already hand-confirmed the same purge.
        try {
            PurgeReminder::firstOrCreate(
                ['player_status_id' => $status->id, 'milestone' => PurgeReminder::MILESTONE_EXECUTED],
                ['dispatched_at' => now()]
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] purge executed-milestone stamp failed for status ' . $status->id . ': ' . $e->getMessage());
        }

        $this->publishToEventBus('hr.purge.executed', array_merge([
            'source_plugin'  => 'hr-manager',
            'schema_version' => 1,
            'event_id'       => 'hr-evt-' . Str::uuid()->toString(),
            'user_id'        => $status->user_id,
            'corporation_id' => $status->corporation_id,
        ], $payload));

        $this->purgeCompletionNote($status, $scheduledBy, $leftAt, $slipDays);

        $status->update([
            'status'        => PlayerStatus::STATUS_ACTIVE,
            'reason'        => 'Purge completed ' . $leftAt->toDateString() . ' (left corp)'
                . ($status->reason ? ' — ' . $status->reason : ''),
            'status_set_at' => now(),
        ]);
    }

    /**
     * Sweep purges that finished but were never closed: the player is stamped
     * as having left, yet the row is still marked_for_purge. Covers rows that
     * departed before auto-completion existed, and any run where the close
     * failed partway. Scoped to one corp so the board can call it cheaply.
     *
     * @return int rows closed
     */
    public function closeCompletedPurges(?int $corporationId = null): int
    {
        if (!Schema::hasColumn('hr_manager_player_status', 'purge_left_corp_at')) {
            return 0;
        }

        $query = PlayerStatus::where('status', PlayerStatus::STATUS_MARKED_FOR_PURGE)
            ->whereNotNull('purge_left_corp_at');
        if ($corporationId !== null) {
            $query->where('corporation_id', $corporationId);
        }

        $closed = 0;
        foreach ($query->get() as $status) {
            try {
                $this->completeOnDeparture($status);
                $closed++;
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] purge auto-close failed for status ' . $status->id . ': ' . $e->getMessage());
            }
        }

        return $closed;
    }

    /**
     * The human-readable summary that lands on the player's profile. Author 0 +
     * the 'purge' source tag renders it as an HR Manager system note rather
     * than the Watchdog's security branding.
     */
    private function purgeCompletionNote(PlayerStatus $status, ?int $scheduledBy, Carbon $leftAt, ?int $slipDays): void
    {
        $lines = ['Purge completed — player left the corp on ' . $leftAt->toDateString() . '.'];

        if ($status->status_set_at) {
            $who = $scheduledBy ? ($this->userDisplayName($scheduledBy) ?? ('User #' . $scheduledBy)) : 'HR (automated)';
            $lines[] = 'Scheduled by ' . $who . ' on ' . $status->status_set_at->toDateString()
                . ($status->purge_origin === PlayerStatus::ORIGIN_TOKEN_LOSS ? ' (security auto-purge: SeAT token loss).' : '.');
        }

        if ($status->purge_scheduled_for) {
            $due = 'Due ' . $status->purge_scheduled_for->toDateString() . ', left ' . $leftAt->toDateString();
            if ($slipDays !== null && $slipDays !== 0) {
                $due .= $slipDays > 0
                    ? ' (' . $slipDays . ' day' . ($slipDays === 1 ? '' : 's') . ' late).'
                    : ' (' . abs($slipDays) . ' day' . (abs($slipDays) === 1 ? '' : 's') . ' early).';
            } else {
                $due .= ' (on time).';
            }
            $lines[] = $due;
        }

        if ($status->reason) {
            $lines[] = 'Reason: ' . $status->reason;
        }
        if ($status->purge_notes) {
            $lines[] = 'Purge notes: ' . $status->purge_notes;
        }

        try {
            \HrManager\Models\Note::create([
                'noteable_type' => 'player',
                'noteable_id'   => $status->user_id,
                'author_id'     => 0,
                'system_source' => \HrManager\Models\Note::SOURCE_PURGE,
                'content'       => implode("\n", $lines),
                'is_private'    => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] purge completion note failed for status ' . $status->id . ': ' . $e->getMessage());
        }
    }

    /** Best-effort display name for a SeAT user (their main character). */
    private function userDisplayName(int $userId): ?string
    {
        try {
            $mainId = (int) \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->value('main_character_id');
            if ($mainId <= 0) {
                return null;
            }
            return app(NameResolutionService::class)->getCharacterName($mainId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function publishToEventBus(string $eventName, array $payload): void
    {
        // Topics::publish is the canonical publish path (registry validation +
        // idempotency-template composition + sanitization). No-ops cleanly
        // when MC is absent.
        if (!class_exists('\\ManagerCore\\Topics')) {
            return;
        }
        try {
            \ManagerCore\Topics::publish($eventName, $payload);
        } catch (\Throwable $e) {
            Log::warning("[HR Manager] Topics publish failed for {$eventName}: " . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------
    // Opt-in auto squad cleanup (Settings -> Purge squad cleanup)
    // -----------------------------------------------------------------

    /** Master toggle for the opt-in auto squad cleanup. Off by default. */
    public function autoSquadRemovalEnabled(): bool
    {
        return (bool) Setting::getValue('purge_auto_squad_removal', false);
    }

    /**
     * Hours before the scheduled kick date that the safety auto-removal fires
     * (operator-configurable: 24 or 12; default 24).
     */
    public function autoSquadRemovalHours(): int
    {
        $h = (int) Setting::getValue('purge_auto_squad_removal_hours', 24);

        return in_array($h, [12, 24], true) ? $h : 24;
    }

    /**
     * Cron pass: for every still-active purge, run the opt-in auto squad
     * cleanup when it is due. "Due" means either the player has already left
     * the corp (no cancellation risk) OR the kick date is within T-minus-X
     * hours (the safety window). Fires once per purge via the
     * purge_squads_removed_at marker. No-op when the toggle is off.
     *
     * @return int number of purges whose squads were processed this run
     */
    public function processAutoSquadRemovals(): int
    {
        if (!$this->autoSquadRemovalEnabled()
            || !Schema::hasColumn('hr_manager_player_status', 'purge_squads_removed_at')) {
            return 0;
        }

        $hours = $this->autoSquadRemovalHours();
        $count = 0;

        $rows = PlayerStatus::where('status', PlayerStatus::STATUS_MARKED_FOR_PURGE)
            ->whereNull('purge_squads_removed_at')
            ->get();

        foreach ($rows as $s) {
            $due = false;

            if ($s->purge_left_corp_at !== null) {
                $due = true; // already gone — no cancellation risk
            } elseif ($s->purge_scheduled_for !== null
                && now()->gte($s->purge_scheduled_for->copy()->subHours($hours))) {
                $due = true; // within the T-minus-X safety window
            }

            if (!$due) {
                continue;
            }

            try {
                $this->removeSquadsForPurge($s, 'purge_auto');
                $count++;
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] auto squad cleanup failed for status ' . $s->id . ': ' . $e->getMessage());
            }
        }

        return $count;
    }

    /**
     * Called when a purge-scheduled player is newly detected as having left the
     * corp (PurgeBoardService::recordLeft). Clears their squads immediately when
     * the opt-in cleanup is on (no cancellation risk once they are gone).
     */
    public function maybeRemoveSquadsOnDeparture(PlayerStatus $status): void
    {
        if (!$this->autoSquadRemovalEnabled()
            || !Schema::hasColumn('hr_manager_player_status', 'purge_squads_removed_at')
            || $status->purge_squads_removed_at !== null) {
            return;
        }

        $this->removeSquadsForPurge($status, 'purge_auto');
    }

    /**
     * Execute the squad cleanup for one purge: detach the removable (manual /
     * hidden, non-excluded) squads via SeatSquadService, stamp
     * purge_squads_removed_at so it fires exactly once, and record one
     * hr.squad.removed history event per squad. Returns the removed squads.
     *
     * @param  string  $via  audit tag ('purge_auto' | 'purge_manual')
     * @return array<int, array{id:int,name:string}>
     */
    public function removeSquadsForPurge(PlayerStatus $status, string $via = 'purge_manual'): array
    {
        $removed = app(\HrManager\Services\SeatSquadService::class)
            ->removeUserFromRemovableSquads((int) $status->user_id);

        // Stamp the marker even when nothing was removed, so the cron pass
        // doesn't re-scan this purge on every run.
        if (Schema::hasColumn('hr_manager_player_status', 'purge_squads_removed_at')) {
            $status->update(['purge_squads_removed_at' => now()]);
        }

        // purge_auto and token_loss are automated (cron / detection pass), so
        // force a NULL actor; purge_manual is the director who clicked (auth is
        // captured, but pass it explicitly for clarity).
        $actorUserId = in_array($via, ['purge_auto', 'token_loss'], true)
            ? null
            : (auth()->check() ? (int) auth()->id() : null);

        foreach ($removed as $squad) {
            $this->history->record('hr.squad.removed', [
                'squad_id'   => $squad['id'],
                'squad_name' => $squad['name'],
                'via'        => $via,
            ], [
                'user_id'        => (int) $status->user_id,
                'corporation_id' => (int) $status->corporation_id,
                'actor_user_id'  => $actorUserId,
                'occurred_at'    => now(),
            ]);
        }

        return $removed;
    }
}
