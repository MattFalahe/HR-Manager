<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Application;
use HrManager\Models\CorpMember;
use HrManager\Models\MembershipEvent;
use HrManager\Models\PlayerStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Detects corp membership changes by diffing SeAT's live roster against HR's
 * own forward-only snapshot (hr_manager_corp_members), then classifies + routes
 * a notification for each change.
 *
 * Forward-only by design: the FIRST time a corp is seen, its whole roster is
 * seeded silently — existing members are never announced. Only joins / leaves
 * after that notify.
 *
 * Join classification (in precedence order):
 *   - known_alt      — the same account already has a character in the corp
 *                      (an existing member added an alt). NOT a security flag.
 *   - alt_no_request — the same, in a corp HR is used for, and nobody is on
 *                      record as inviting it: no alt request marked as sent and
 *                      no application of its own. Waits on Alt Invites.
 *   - applied        — a valid (non-rejected / non-withdrawn) HR application
 *                      exists for the character or the account.
 *   - no_application — a NEW person with no valid application (the security flag).
 *
 * known_alt, alt_no_request + applied route to notify_member_joined (the message
 * names the main, and who invited it or that nobody knows);
 * no_application routes to notify_join_no_application; leaves route to
 * notify_member_left. Each change fires exactly one category, so an "all
 * changes" channel just enables all three with no double-send.
 *
 * A revoked token never holds a departure up. Whose character it was, and
 * whether they have others in the corp, is read through CorpPresenceService,
 * which still knows after a revocation. When SeAT has no member list for a corp,
 * or has stopped updating the one it has, CCP's public records say who left.
 */
class MembershipChangeService
{
    /**
     * Departures found this long after the fact are dated from the public
     * record, and told in one message per corp rather than one each: the day a
     * corp's member list turns out to have been frozen, there can be dozens.
     */
    private const LATE_AFTER_DAYS = 2;

    /** One public history request per leaver, so a mass exodus stays bounded. */
    private const MAX_HISTORY_LOOKUPS = 60;

    /** Failures in a row before one run stops asking, so an outage stays cheap. */
    private const MAX_HISTORY_FAILURES = 3;

    /**
     * From this many in one pass, departures CCP's records turned up in a corp
     * without a working member list go out as one message.
     */
    private const GROUP_FROM = 5;

    private NotificationService $notifications;
    private CorpPresenceService $presence;
    private PublicCorpLookupService $publicLookup;

    private int $historyLookups = 0;
    private int $historyFailures = 0;

    public function __construct(
        NotificationService $notifications,
        CorpPresenceService $presence,
        PublicCorpLookupService $publicLookup
    ) {
        $this->notifications = $notifications;
        $this->presence      = $presence;
        $this->publicLookup  = $publicLookup;
    }

    /** Run the diff across every monitored corp. */
    public function detect(bool $dryRun = false): array
    {
        $summary = ['corps' => 0, 'seeded' => 0, 'joined' => 0, 'left' => 0, 'no_application' => 0, 'unregistered' => 0, 'registered_cleared' => 0];

        if (!Schema::hasTable('hr_manager_corp_members')) {
            return $summary;
        }

        foreach ($this->monitoredCorporations() as $corpId) {
            $res = $this->detectForCorporation($corpId, $dryRun);
            foreach (['seeded', 'joined', 'left', 'no_application', 'unregistered', 'registered_cleared'] as $k) {
                $summary[$k] += $res[$k];
            }
            $summary['corps']++;
        }

        return $summary;
    }

    public function detectForCorporation(int $corporationId, bool $dryRun = false): array
    {
        $out = ['seeded' => 0, 'joined' => 0, 'left' => 0, 'no_application' => 0, 'unregistered' => 0, 'registered_cleared' => 0];

        $source   = $this->rosterSource($corporationId);
        $live     = $source !== null && $this->presence->rosterIsLive($corporationId);
        $current  = $source !== null ? $this->currentRoster($corporationId, $source) : []; // [char_id => true]
        $knownIds = CorpMember::where('corporation_id', $corporationId)->pluck('character_id')
            ->map(fn ($c) => (int) $c)->all();

        // A member list that no longer moves says nothing by leaving somebody
        // out, so everyone HR knows of stays until the public record places
        // them elsewhere. Nor can it name anyone new: a name on it HR does not
        // know was gone before HR first looked, unless the public record says
        // otherwise. Registered members SeAT sees in the corp are added.
        if (!$live) {
            $registered = $this->registeredIn($corporationId);
            if (!empty($knownIds)) {
                $strangers = array_keys(array_diff_key($current, array_flip($knownIds), $registered));
                $current   = array_diff_key($current, array_flip(array_diff(
                    $strangers,
                    $this->presence->publiclyIn($corporationId, $strangers)
                )));
            }
            $current += array_fill_keys($knownIds, true) + $registered;
        }

        // First sighting: seed silently so current members are never announced.
        // The list is taken as it stands; whoever on it had already gone is
        // found on a later pass, once there is something to compare with.
        if (empty($knownIds)) {
            if (!$dryRun && !empty($current)) {
                $this->seed($corporationId, array_keys($current));
            }
            $out['seeded'] = count($current);
            return $out;
        }

        // Somebody HR has recorded leaving stays out however long the list goes
        // on naming them, until the public record has them back.
        $departed = $this->presence->departedIds($corporationId);
        $leavers  = array_intersect(array_keys($current), $departed);
        $returned = $this->presence->cameBack($corporationId, $leavers);
        $current  = array_diff_key($current, array_flip(array_diff($leavers, $returned)));
        if (!$dryRun && array_intersect($returned, $knownIds) !== []) {
            // Back before their row here was cleared. This is a new stint.
            CorpMember::where('corporation_id', $corporationId)
                ->whereIn('character_id', array_intersect($returned, $knownIds))
                ->update(['first_seen_at' => now()]);
        }

        // Who has gone without it being recorded yet. On a live list only
        // people HR already knew here: a newcomer's public record names their
        // old corp for a while.
        $gone = $this->presence->movedOn(
            $corporationId,
            $live ? array_intersect(array_keys($current), $knownIds) : array_keys($current),
            !$live
        );
        $current = array_diff_key($current, $gone);

        // Safety: a non-empty known roster but an empty live roster is almost
        // always a sync hiccup / lost token, not a real mass exodus. Skip rather
        // than fire a leave for every member, unless every one of them is known
        // to be somewhere else.
        if (empty($current) && empty($gone) && empty($leavers)) {
            Log::warning("[HR Manager] Membership diff skipped for corp {$corporationId}: live roster empty but snapshot has " . count($knownIds) . ' members.');
            return $out;
        }

        $knownSet = array_flip($knownIds);

        // Joins.
        foreach (array_keys($current) as $charId) {
            if (isset($knownSet[$charId])) {
                continue;
            }
            $cls = $this->classifyJoin($corporationId, (int) $charId, $knownSet);
            $registered = $cls['type'] !== 'unregistered';
            if (!$dryRun) {
                // Always own the snapshot state; only notify + log when the fast
                // path (MC notification handler) hasn't already done so.
                $this->recordMember($corporationId, (int) $charId, $cls['main_character_id'], $registered);
                if (!$this->recentlyHandled($corporationId, (int) $charId, [MembershipEvent::CHANGE_JOINED])) {
                    $this->dispatchJoin($corporationId, (int) $charId, $cls);
                }
            }
            $out['joined']++;
            if ($cls['type'] === 'no_application') {
                $out['no_application']++;
            } elseif ($cls['type'] === 'unregistered') {
                $out['unregistered']++;
            }
        }

        // Leaves.
        $leftRows = CorpMember::where('corporation_id', $corporationId)
            ->whereNotIn('character_id', array_keys($current))->get();
        $unannounced = [];
        foreach ($leftRows as $row) {
            // The rest keep for the next pass, which can date them properly.
            if (!$live && !$dryRun && $this->historyLookups >= self::MAX_HISTORY_LOOKUPS) {
                break;
            }
            if (!$dryRun) {
                // An in-game notification can have recorded this one already,
                // leaving only the row here to clear.
                if (!in_array((int) $row->character_id, $departed, true)
                    && !$this->recentlyHandled($corporationId, (int) $row->character_id, [MembershipEvent::CHANGE_LEFT])) {
                    $departure = $this->dispatchLeave(
                        $corporationId,
                        (int) $row->character_id,
                        $row->main_character_id !== null ? (int) $row->main_character_id : null,
                        $current,
                        $live,
                        $gone[(int) $row->character_id] ?? null
                    );
                    if ($departure !== null) {
                        $unannounced[] = $departure;
                    }
                }
                $row->delete();
            }
            $out['left']++;
        }
        $this->announceTogether($corporationId, $unannounced);

        // Clear the unregistered flag for any current member who has since
        // linked a SeAT account (registered as a main or an alt).
        if (!$dryRun) {
            $out['registered_cleared'] = $this->clearResolvedRegistrations($corporationId, $current);
        }

        return $out;
    }

    /**
     * Corps with a synced roster (the corps an operator manages in SeAT), plus
     * the ones HR is used for without one: those it already keeps members for,
     * recruits for, or has put somebody on leave or up for purge in.
     *
     * Not every corp a registered character is in. That would announce comings
     * and goings in the corps members keep their alts in.
     */
    public function monitoredCorporations(): array
    {
        $ids = [];
        foreach (['corporation_members', 'corporation_member_trackings', 'hr_manager_corp_members', 'hr_manager_recruitment_landings'] as $table) {
            if (Schema::hasTable($table)) {
                $ids = array_merge($ids, DB::table($table)->distinct()->pluck('corporation_id')
                    ->map(fn ($c) => (int) $c)->all());
            }
        }

        return $this->playerCorporations(array_merge($ids, $this->corporationsWithAStatusSetByHand()));
    }

    /**
     * The corps somebody runs HR for: one with a recruitment page, a webhook,
     * or somebody put on leave or up for purge in it.
     *
     * Narrower than monitoredCorporations(), which follows every corp SeAT has
     * a member list for. A list is there as soon as one director adds a key,
     * and says nothing about whether anybody here looks after that corp.
     *
     * @return array<int>
     */
    public function corporationsInUse(): array
    {
        $ids = $this->corporationsWithAStatusSetByHand();
        foreach (['hr_manager_recruitment_landings', 'hr_manager_webhook_configurations'] as $table) {
            if (Schema::hasTable($table)) {
                $ids = array_merge($ids, DB::table($table)->distinct()->pluck('corporation_id')->all());
            }
        }

        return $this->playerCorporations($ids);
    }

    /**
     * Set by a person. The token watchdog flags accounts in whatever corp they
     * are in, and that does not make it one HR looks after.
     */
    private function corporationsWithAStatusSetByHand(): array
    {
        if (!Schema::hasTable('hr_manager_player_status')) {
            return [];
        }

        return DB::table('hr_manager_player_status')
            ->where('status_set_by', '>', 0)
            ->distinct()->pluck('corporation_id')->all();
    }

    /** NPC corps have no membership to manage, and a webhook for every corp names none. */
    private function playerCorporations(array $ids): array
    {
        $ids = array_filter(array_map('intval', $ids), fn (int $id) => $id > 0 && ($id < 1000000 || $id >= 2000000));

        return array_values(array_unique($ids));
    }

    /**
     * Fast-path join from an MC ESI notification (CorpAppAcceptMsg). Notifies +
     * logs immediately (~2 min) WITHOUT touching the corp_members snapshot — the
     * roster-diff still owns membership state and skips re-notifying via
     * recentlyHandled(). No-op for an untracked corp, an already-known member,
     * or a duplicate notification.
     */
    public function handleJoinNotification(int $corporationId, int $charId): bool
    {
        if ($corporationId <= 0 || $charId <= 0 || !Schema::hasTable('hr_manager_corp_members')) {
            return false;
        }
        // A director's feed can carry other corps; only act on ones HR tracks.
        if (!in_array($corporationId, $this->monitoredCorporations(), true)) {
            return false;
        }

        $known = CorpMember::where('corporation_id', $corporationId)->pluck('character_id')
            ->map(fn ($c) => (int) $c)->all();
        if (in_array($charId, $known, true)
            || $this->recentlyHandled($corporationId, $charId, [MembershipEvent::CHANGE_JOINED])) {
            return false; // already a member, or already handled
        }

        $cls = $this->classifyJoin($corporationId, $charId, array_flip($known));
        $this->dispatchJoin($corporationId, $charId, $cls); // notify + log; snapshot left to the roster-diff
        return true;
    }

    /**
     * Fast-path voluntary leave from an MC ESI notification (CharLeftCorpMsg).
     * A kick generates no notification, so those are caught by the roster-diff
     * only. Notifies + logs without deleting the snapshot row (the roster-diff
     * deletes it once SeAT's member list catches up, skipping the re-notify).
     */
    public function handleLeaveNotification(int $corporationId, int $charId): bool
    {
        if ($corporationId <= 0 || $charId <= 0 || !Schema::hasTable('hr_manager_corp_members')) {
            return false;
        }

        $row = CorpMember::where('corporation_id', $corporationId)->where('character_id', $charId)->first();
        if ($row === null
            || $this->recentlyHandled($corporationId, $charId, [MembershipEvent::CHANGE_LEFT])) {
            return false; // not a tracked member, or already handled
        }

        $currentSet = array_flip(
            CorpMember::where('corporation_id', $corporationId)->where('character_id', '!=', $charId)
                ->pluck('character_id')->map(fn ($c) => (int) $c)->all()
        );
        $late = $this->dispatchLeave($corporationId, $charId, $row->main_character_id !== null ? (int) $row->main_character_id : null, $currentSet, true);
        $this->announceTogether($corporationId, $late !== null ? [$late] : []);
        return true;
    }

    /**
     * Has a change of one of these types for this character been logged recently
     * (default 90 min — generous cover for the gap between the fast notification
     * and SeAT's slower member-list sync)? Keeps the fast path and the
     * roster-diff from double-notifying the same change.
     */
    private function recentlyHandled(int $corporationId, int $charId, array $changeTypes, int $minutes = 90): bool
    {
        if (!Schema::hasTable('hr_manager_membership_events')) {
            return false;
        }
        // When it was logged, not when it happened: a departure found late is
        // dated in the past.
        return MembershipEvent::where('corporation_id', $corporationId)
            ->where('character_id', $charId)
            ->whereIn('change_type', $changeTypes)
            ->where('created_at', '>=', now()->subMinutes(max(1, $minutes)))
            ->exists();
    }

    /**
     * Logged membership changes for the Corp Health → Membership tab: a recent
     * history plus the unreviewed no-application review queue, with resolved
     * character / main names.
     */
    public function corporationLog(int $corporationId, int $recentDays = 90, int $recentLimit = 50): array
    {
        if (!Schema::hasTable('hr_manager_membership_events')) {
            return ['available' => false];
        }

        $recent = MembershipEvent::where('corporation_id', $corporationId)
            ->where('occurred_at', '>=', now()->subDays(max(1, $recentDays)))
            ->orderByDesc('occurred_at')
            ->limit($recentLimit)
            ->get();

        $queue = MembershipEvent::where('corporation_id', $corporationId)
            ->needsReview()
            ->orderByDesc('occurred_at')
            ->get();

        // Current members not yet linked to a SeAT account — auto-clears once
        // they register. Includes pre-existing members surfaced at seed time
        // (unlike the no-application queue, which is forward-only).
        $pending = Schema::hasTable('hr_manager_corp_members')
            ? CorpMember::where('corporation_id', $corporationId)->unregistered()
                ->orderBy('first_seen_at')->get()
            : collect();

        // Who looked at a flagged join, by the main character of their account.
        $reviewers = [];
        $by = $recent->pluck('reviewed_by')->filter()->map(fn ($u) => (int) $u)->unique()->values()->all();
        if (!empty($by)) {
            $reviewers = array_map('intval', array_filter(DB::table('users')->whereIn('id', $by)->pluck('main_character_id', 'id')->all()));
        }

        $ids = $recent->pluck('character_id')
            ->merge($recent->pluck('main_character_id'))
            ->merge($queue->pluck('character_id'))
            ->merge($queue->pluck('main_character_id'))
            ->merge($reviewers)
            ->merge($pending->pluck('character_id'))
            ->filter()->map(fn ($c) => (int) $c)->unique()->all();

        return [
            'available'     => true,
            'recent'        => $recent,
            'review_queue'  => $queue,
            'review_count'  => $queue->count(),
            'pending'       => $pending,
            'pending_count' => $pending->count(),
            'names'         => $this->characterNames($ids),
            'reviewers'     => $reviewers,
            'alts_waiting'  => app(AltJoinService::class)->waiting([$corporationId]),
            'recent_days'   => $recentDays,
        ];
    }

    /** Cheap count of unreviewed no-application flags, for the nav badge. */
    public function reviewCount(int $corporationId): int
    {
        if (!Schema::hasTable('hr_manager_membership_events')) {
            return 0;
        }
        return MembershipEvent::where('corporation_id', $corporationId)->needsReview()->count();
    }

    private function characterNames(array $charIds): array
    {
        $charIds = array_values(array_unique(array_filter(array_map('intval', $charIds))));
        if (empty($charIds)) {
            return [];
        }
        try {
            return app(NameResolutionService::class)->getCharacterNamesWithFallback($charIds);
        } catch (\Throwable $e) {
            return [];
        }
    }

    // -----------------------------------------------------------------

    private function classifyJoin(int $corporationId, int $charId, array $knownSet): array
    {
        $userId = $this->userIdForCharacter($charId);

        // Not linked to any SeAT account = unregistered. The most severe class
        // (no visibility into the character at all), and a precondition the
        // others can't meet — a known alt or an applicant must be registered.
        if ($userId === null) {
            return ['type' => 'unregistered', 'main_character_id' => null];
        }

        $mainId = $this->mainCharacterId($userId);

        // Known alt: another character on the same account is already a member,
        // including one whose own token is gone.
        foreach ($this->presence->linkedCharacterIds($userId) as $altId) {
            if ($altId !== $charId && isset($knownSet[$altId])) {
                return $this->classifyAlt($corporationId, $charId, $mainId);
            }
        }

        if ($this->hasValidApplication($charId, $userId)) {
            return ['type' => 'applied', 'main_character_id' => $mainId];
        }

        return ['type' => 'no_application', 'main_character_id' => $mainId];
    }

    /**
     * A member's alt, with what is on record about its invite. Only in a corp
     * somebody runs HR for: in the ones members keep alts in, nobody would be
     * there to say who let it in.
     */
    private function classifyAlt(int $corporationId, int $charId, ?int $mainId): array
    {
        $plain = ['type' => MembershipEvent::CLASS_KNOWN_ALT, 'main_character_id' => $mainId];
        try {
            $joins = app(AltJoinService::class);
            if (!$joins->available() || !AltJoinService::expected($corporationId) || !in_array($corporationId, $this->corporationsInUse(), true)) {
                return $plain;
            }
            $invite = $joins->onRecord($corporationId, $charId);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] looking up the invite of an alt failed: ' . $e->getMessage());

            return $plain;
        }
        if (!in_array($invite['how'], AltJoinService::SETTLED, true)) {
            $plain['type'] = MembershipEvent::CLASS_ALT_NO_REQUEST;
        }

        return $plain + ['invite' => $invite];
    }

    private function dispatchJoin(int $corporationId, int $charId, array $cls): void
    {
        // Log first so the change is recorded even if the webhook send fails.
        $this->logEvent($corporationId, $charId, MembershipEvent::CHANGE_JOINED, $cls['type'], $cls['main_character_id'], false);

        try {
            if ($cls['type'] === 'unregistered') {
                $this->notifications->notifyMemberUnregistered($corporationId, $charId);
            } elseif ($cls['type'] === 'no_application') {
                $this->notifications->notifyJoinNoApplication($corporationId, $charId, $cls['main_character_id']);
            } else {
                $this->notifications->notifyMemberJoined($corporationId, $charId, $cls['type'], $cls['main_character_id'], $cls['invite'] ?? null);
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] membership join notify failed: ' . $e->getMessage());
        }

        // Queue an onboarding welcome for a genuinely NEW person: an applicant or
        // a join-without-application, both of which are a registered account newly
        // in the corp. Skip an existing member's alt, invited or not, and unregistered
        // (no account to reach). The service dedups to one welcome per account.
        if (in_array($cls['type'], ['applied', 'no_application'], true)) {
            $userId = $this->userIdForCharacter($charId);
            if ($userId !== null) {
                try {
                    app(OnboardingService::class)->enqueue($corporationId, (int) $userId, $charId);
                } catch (\Throwable $e) {
                    Log::warning('[HR Manager] onboarding enqueue failed: ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * Re-check current members still flagged unregistered: when one has since
     * linked a SeAT account (their own main, or as an alt of any account), clear
     * the flag, capture the resolved main, and log a 'registered' event. No
     * webhook — the cleared flag dropping off the pending-registration list is
     * the signal. Returns the number cleared.
     */
    private function clearResolvedRegistrations(int $corporationId, array $currentSet): int
    {
        $cleared = 0;
        $pending = CorpMember::where('corporation_id', $corporationId)->unregistered()->get();

        foreach ($pending as $row) {
            $charId = (int) $row->character_id;
            // Only act on members still in the corp (a leave is handled above).
            if (!isset($currentSet[$charId])) {
                continue;
            }
            $userId = $this->userIdForCharacter($charId);
            if ($userId === null) {
                continue; // still not registered
            }

            $mainId = $this->mainCharacterId($userId);
            $row->update([
                'is_registered'     => true,
                'registered_at'     => now(),
                'main_character_id' => $mainId,
            ]);
            $this->logEvent($corporationId, $charId, MembershipEvent::CHANGE_REGISTERED, null, $mainId, false);
            $cleared++;
        }

        return $cleared;
    }

    /**
     * Record one departure: log it, archive the membership, drop what the corp's
     * figures still hold on them, and announce it.
     *
     * @param  bool  $live  whether SeAT is still updating this corp's member list
     * @return array{character_id:int, main_character_id:?int, still_present:bool, left_at:?Carbon, late:bool}|null
     *         the departure, when it is left to the caller to announce: one found
     *         long after the fact, or in a corp without a working member list,
     *         where a whole backlog can surface in a single pass
     */
    private function dispatchLeave(int $corporationId, int $charId, ?int $mainId, array $currentSet, bool $live, ?int $destination = null): ?array
    {
        // Through the token whatever its state: somebody who revoked on the way
        // out is still the same person, with the same alts and the same purge.
        $userId = $this->presence->accountFor($charId);
        $playerStillPresent = false;
        if ($userId !== null) {
            $mainId = $mainId ?? $this->mainCharacterId($userId);
            foreach ($this->presence->linkedCharacterIds($userId) as $altId) {
                if ($altId !== $charId && isset($currentSet[$altId])) {
                    $playerStillPresent = true;
                    break;
                }
            }
        }

        $stint  = $this->publicStint($charId, $corporationId, $live);
        $leftAt = $stint['left_at'] ?? now();
        $isLate = $leftAt->lt(now()->subDays(self::LATE_AFTER_DAYS));

        $this->logEvent(
            $corporationId, $charId, MembershipEvent::CHANGE_LEFT, null, $mainId, $playerStillPresent,
            $isLate ? $leftAt : null
        );

        // Freeze what we know about them before it stops being knowable. A
        // leaver often revokes their key on the way out, after which syncing
        // stops and their history can be pruned, so anything computed later
        // would silently under-report. Failure here must not stop the leave
        // being logged or notified.
        try {
            app(MemberArchiveService::class)->recordDeparture(
                $charId, $corporationId, $mainId, $leftAt, $stint['joined_at'], $destination ?? $stint['next_corp']
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] member archive on leave failed: ' . $e->getMessage());
        }

        // Then drop the cached per-member rows for this corp, so the corp's
        // health figures stop counting somebody who is no longer in it.
        //
        // Strictly after the archive above, which reads exactly these rows to
        // freeze their tier and contribution: clearing first would archive a
        // blank record. The nightly classifier prunes these too, but a
        // director looking at Corp Health an hour after a kick should not still
        // see the person they kicked.
        $this->clearMembershipCaches($charId, $corporationId, $userId, $playerStillPresent);

        // A purge is over once the last of them is out. After the archive, which
        // reads the open purge to tell a removal from a resignation.
        if ($userId !== null && !$playerStillPresent) {
            try {
                app(PurgeBoardService::class)->closeForDeparture($userId, $corporationId, $destination ?? $stint['next_corp'], $leftAt);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] purge close on leave failed: ' . $e->getMessage());
            }
        }

        if ($isLate || !$live) {
            return [
                'character_id'      => $charId,
                'main_character_id' => $mainId,
                'still_present'     => $playerStillPresent,
                'left_at'           => $stint['left_at'],
                'late'              => $isLate,
            ];
        }

        $this->announceLeave($corporationId, $charId, $mainId, $playerStillPresent);

        return null;
    }

    private function announceLeave(int $corporationId, int $charId, ?int $mainId, bool $playerStillPresent): void
    {
        try {
            $this->notifications->notifyMemberLeft($corporationId, $charId, $mainId, $playerStillPresent);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] membership leave notify failed: ' . $e->getMessage());
        }
    }

    /**
     * Announce what dispatchLeave() handed back: the usual message for somebody
     * who has just left, one message between them for a backlog.
     */
    private function announceTogether(int $corporationId, array $departures): void
    {
        $backlog = count($departures) >= self::GROUP_FROM
            ? $departures
            : array_values(array_filter($departures, fn (array $departure) => $departure['late']));

        if (count($backlog) !== count($departures)) {
            foreach ($departures as $departure) {
                if (!$departure['late']) {
                    $this->announceLeave(
                        $corporationId,
                        $departure['character_id'],
                        $departure['main_character_id'],
                        $departure['still_present']
                    );
                }
            }
        }

        if ($backlog === []) {
            return;
        }

        try {
            $this->notifications->notifyMembersLeftEarlier($corporationId, $backlog);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] late membership leave notify failed: ' . $e->getMessage());
        }
    }

    /**
     * When they joined and left, from CCP's public history.
     *
     * @return array{joined_at:?Carbon, left_at:?Carbon, next_corp:?int}
     */
    private function publicStint(int $charId, int $corporationId, bool $live): array
    {
        $unknown = ['joined_at' => null, 'left_at' => null, 'next_corp' => null];
        if (++$this->historyLookups > self::MAX_HISTORY_LOOKUPS
            || $this->historyFailures >= self::MAX_HISTORY_FAILURES) {
            return $unknown;
        }

        // Everyone asked about has been in the corp, so no stint means the
        // history could not be read.
        $stint = $this->publicLookup->lastStint($charId, $corporationId);
        $this->historyFailures = $stint['joined_at'] === null ? $this->historyFailures + 1 : 0;

        $firstSeen = CorpMember::where('corporation_id', $corporationId)
            ->where('character_id', $charId)->value('first_seen_at');
        if ($live && $stint['left_at'] !== null && $firstSeen !== null
            && $stint['left_at']->lt(Carbon::parse($firstSeen))) {
            // Seen here after that date, so it ended an earlier stint and the
            // public copy does not show this one yet. A list that has stopped
            // moving proves nothing of the kind.
            return $unknown;
        }

        return $stint;
    }

    /**
     * Remove the cached rows that describe this character as a member of this
     * corp.
     *
     * member_assessments is per character, so it always goes. The player
     * classification is per ACCOUNT, so it only goes when the account has no
     * character left in the corp -- somebody who moved one alt out is still a
     * member, and deleting their classification would drop a current member
     * from the corp's health figures instead of a departed one.
     */
    private function clearMembershipCaches(int $charId, int $corporationId, ?int $userId, bool $playerStillPresent): void
    {
        try {
            if (Schema::hasTable('hr_manager_member_assessments')) {
                DB::table('hr_manager_member_assessments')
                    ->where('character_id', $charId)
                    ->where('corporation_id', $corporationId)
                    ->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] assessment cleanup on leave failed: ' . $e->getMessage());
        }

        if ($playerStillPresent) {
            return; // the human is still in this corp on another character
        }

        try {
            if ($userId !== null && Schema::hasTable('hr_manager_player_classifications')) {
                DB::table('hr_manager_player_classifications')
                    ->where('user_id', $userId)
                    ->where('corporation_id', $corporationId)
                    ->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] classification cleanup on leave failed: ' . $e->getMessage());
        }
    }

    private function logEvent(int $corporationId, int $charId, string $changeType, ?string $classification, ?int $mainId, bool $playerStillPresent, ?Carbon $occurredAt = null): void
    {
        try {
            if (!Schema::hasTable('hr_manager_membership_events')) {
                return;
            }
            MembershipEvent::create([
                'corporation_id'       => $corporationId,
                'character_id'         => $charId,
                'main_character_id'    => $mainId,
                'change_type'          => $changeType,
                'classification'       => $classification,
                'player_still_present' => $playerStillPresent,
                'occurred_at'          => $occurredAt ?? now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] membership event log failed: ' . $e->getMessage());
        }
    }

    private function seed(int $corporationId, array $charIds): void
    {
        $now = now();
        foreach (array_chunk($charIds, 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $charId) {
                $userId = $this->userIdForCharacter((int) $charId);
                $registered = $userId !== null;
                $rows[] = [
                    'corporation_id'    => $corporationId,
                    'character_id'      => (int) $charId,
                    'main_character_id' => $registered ? $this->mainCharacterId($userId) : null,
                    'is_registered'     => $registered,
                    'registered_at'     => $registered ? $now : null,
                    'first_seen_at'     => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }
            DB::table('hr_manager_corp_members')->insertOrIgnore($rows);
        }
    }

    private function recordMember(int $corporationId, int $charId, ?int $mainId, bool $registered): void
    {
        CorpMember::updateOrCreate(
            ['corporation_id' => $corporationId, 'character_id' => $charId],
            [
                'main_character_id' => $mainId,
                'is_registered'     => $registered,
                'registered_at'     => $registered ? now() : null,
                'first_seen_at'     => now(),
            ]
        );
    }

    private function rosterSource(int $corporationId): ?string
    {
        foreach (['corporation_members', 'corporation_member_trackings'] as $table) {
            if (Schema::hasTable($table)
                && DB::table($table)->where('corporation_id', $corporationId)->limit(1)->exists()) {
                return $table;
            }
        }
        return null;
    }

    private function currentRoster(int $corporationId, string $source): array
    {
        return DB::table($source)->where('corporation_id', $corporationId)
            ->pluck('character_id')
            ->mapWithKeys(fn ($c) => [(int) $c => true])
            ->all();
    }

    /**
     * Registered characters SeAT's affiliations place in the corp.
     *
     * @return array<int, true>
     */
    private function registeredIn(int $corporationId): array
    {
        try {
            return DB::table('refresh_tokens')
                ->join('character_affiliations', 'refresh_tokens.character_id', '=', 'character_affiliations.character_id')
                ->where('character_affiliations.corporation_id', $corporationId)
                ->whereNull('refresh_tokens.deleted_at')
                ->pluck('refresh_tokens.character_id')
                ->mapWithKeys(fn ($c) => [(int) $c => true])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** The account behind a live token. Registration means HR can see them now. */
    private function userIdForCharacter(int $charId): ?int
    {
        try {
            $uid = DB::table('refresh_tokens')->where('character_id', $charId)
                ->whereNull('deleted_at')->value('user_id');
            return $uid !== null ? (int) $uid : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function mainCharacterId(int $userId): ?int
    {
        try {
            $main = optional(\Seat\Web\Models\User::find($userId))->main_character_id;
            return $main !== null ? (int) $main : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function hasValidApplication(int $charId, ?int $userId): bool
    {
        try {
            $charIds = $userId !== null ? $this->presence->linkedCharacterIds($userId) : [];
            if (!in_array($charId, $charIds, true)) {
                $charIds[] = $charId;
            }
            return Application::whereIn('character_id', $charIds)
                ->whereNotIn('status', ['rejected', 'withdrawn'])
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
