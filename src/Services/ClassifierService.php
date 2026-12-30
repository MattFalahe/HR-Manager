<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\PlayerClassification;
use HrManager\Models\PlayerStatus;
use HrManager\Models\Setting;
use HrManager\Support\TierLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;
use Illuminate\Support\Str;

/**
 * Computes player activity classifications and detects transitions.
 *
 * Algorithm per (user, corp):
 *   1. Resolve tier via TierService (highest-wins across mapped roles)
 *   2. Compute days_inactive = now - max(last_activity across alts)
 *   3. If PlayerStatus.status='loa' AND LOA is currently in effect -> skip,
 *      stay 'active' (sanctioned absence)
 *   4. Categorize against threshold:
 *      - active:      days_inactive < threshold * 0.5
 *      - at_risk:     threshold * 0.5 <= days_inactive < threshold
 *      - inactive:    threshold <= days_inactive < threshold * 2
 *      - dead_weight: days_inactive >= threshold * 2
 *   5. CWM wallet-signal layer (added v1.x, optional — degrades to no-op
 *      when MC / CWM are absent). Fetches contribution trend, activity
 *      gaps, net position, tax compliance and lifetime aggregate via
 *      CrossPluginDataService → MC PluginBridge → CWM, then may step the
 *      category *down* (active → at_risk → inactive) when wallet signals
 *      diverge from login-only activity. A "loyalty modifier" can also
 *      hold a borderline at_risk back at active when lifetime contribution
 *      is large and the recent trend is still positive. Each wallet
 *      signal that fires is recorded as a flag and republished as a
 *      dedicated hr.player.flagged_wallet_* event on transition.
 *   5b. Blueprint engagement layer (added v1.x, optional — no-op when MC /
 *      Blueprint Manager absent). A parallel POSITIVE modifier: recent corp
 *      blueprint sourcing holds a borderline at_risk player back at active
 *      (a builder who's demonstrably engaged), mirroring the loyalty
 *      modifier. Only applies to at_risk — never rescues inactive/dead_weight.
 *      Recorded as a 'blueprint_hold' flag (no event, like loyalty_hold).
 *   5c. Buyback engagement layer (added v1.x, optional — no-op when MC /
 *      Buyback Manager absent). Same shape as 5b: a recent COUNTED buyback
 *      contribution (one the per-corp policy credits — personal / uncounted
 *      buyback never rescues) holds a borderline at_risk player at active.
 *      at_risk only; recorded as a 'buyback_hold' flag (no event).
 *   5d. Voice layer (optional — no-op unless Discord voice tracking and its
 *      classifier switch are on). An hour or more in voice inside the active
 *      window holds an at_risk player at active ('voice_hold'); on an
 *      inactive / dead_weight player it is only an 'on_comms' annotation and
 *      never moves the category.
 *   6. Director special case: any L3 player in 'inactive' or 'dead_weight'
 *      raises is_inactive_director=true (corp survival depends on them).
 *      Wallet-director check: an L3 with zero director attribution rows
 *      against the corp wallet is escalated via the same critical-alert
 *      pathway as the inactive-director case.
 *
 * Transition detection: compare new classification with prior persisted row;
 * publish hr.player.flagged_* events on category changes.
 */
class ClassifierService
{
    /** A character idle longer than this many days counts as a dormant alt. */
    private const DORMANT_ALT_DAYS = 90;

    /**
     * Minimum dormant alts before an otherwise-active account is flagged as
     * "active but carrying dormant alts" (informational; never reclassifies).
     */
    private const DORMANT_ALT_MIN = 2;

    /**
     * Window + ISK floor for the director wallet-attribution check. Named
     * constants so the detection and the alert that reports it can't drift
     * apart (the message quotes the window back to the operator).
     */
    /** Voice time inside the active window that holds an at-risk member at active. */
    private const VOICE_HOLD_MIN_SECONDS = 3600;

    private const WALLET_ATTRIBUTION_MONTHS  = 3;
    private const WALLET_ATTRIBUTION_MIN_ISK = 50_000_000;

    private TierService $tier;
    private PlayerService $player;
    private HistoryEventService $history;
    private NotificationService $notifications;
    private CrossPluginDataService $crossPlugin;

    /**
     * Quiet mode: persist classifications but emit NO transition / flag events
     * (no webhooks, no history-event spam). Set for the one-time init pass so
     * establishing the baseline over a whole roster doesn't blast operators'
     * webhooks; the nightly runs then notify only on genuinely new changes.
     */
    public bool $quiet = false;

    public function setQuiet(bool $quiet = true): self
    {
        $this->quiet = $quiet;
        return $this;
    }

    public function __construct(
        TierService $tier,
        PlayerService $player,
        HistoryEventService $history,
        NotificationService $notifications,
        CrossPluginDataService $crossPlugin
    ) {
        $this->tier = $tier;
        $this->player = $player;
        $this->history = $history;
        $this->notifications = $notifications;
        $this->crossPlugin = $crossPlugin;
    }

    /**
     * Classify every user in the given corp. Returns counts by category for
     * use in cron output / Corp Health summary.
     *
     * @return array{active:int, at_risk:int, inactive:int, dead_weight:int, inactive_directors:int}
     */
    public function classifyCorporation(int $corporationId): array
    {
        // The same list Corp Health narrows its counts to, so every row this
        // pass keeps is one the page shows, and nothing it prunes is counted.
        $userIds = collect(app(CurrentMemberService::class)->userIds($corporationId) ?? []);

        $counts = [
            PlayerClassification::CATEGORY_ACTIVE      => 0,
            PlayerClassification::CATEGORY_AT_RISK     => 0,
            PlayerClassification::CATEGORY_INACTIVE    => 0,
            PlayerClassification::CATEGORY_DEAD_WEIGHT => 0,
            'inactive_directors'                       => 0,
        ];

        // Resolve the whole roster's activity before classifying any of it, so
        // the pass below reads memo entries rather than issuing four queries
        // per character. Characters stay resolved for the rest of the run, so
        // an account that comes round again under another corp is free.
        $this->primeActivitySignals($userIds->map(fn ($id) => (int) $id)->all());

        foreach ($userIds as $userId) {
            $classification = $this->classifyPlayer((int) $userId, $corporationId);
            if (!$classification) {
                continue;
            }
            $counts[$classification->category]++;
            if ($classification->is_inactive_director) {
                $counts['inactive_directors']++;
            }
        }

        // Drop classifications for people who are no longer in this corp.
        //
        // The pass above only ever classifies CURRENT members, so it never
        // adds a stale row -- but it never removed one either, and nothing
        // else did. So somebody classified dead weight last month and gone
        // since kept counting toward this corp's health forever: the figures
        // described a roster that no longer existed, and the longer a corp ran
        // the more wrong they got.
        //
        // Pruned here rather than in a migration because this pass has just
        // built the definitive list of who IS in the corp, and it runs nightly,
        // so the table heals itself without anything extra to schedule.
        try {
            $keep = $userIds->map(fn ($id) => (int) $id)->all();

            // An empty member list means "we could not see the roster", not
            // "the corp is empty". Treating it as authoritative would delete
            // every classification the corp has on the strength of a failed
            // affiliation sync, which is precisely how the inactive-director
            // alert once flagged an entire corp at once.
            if (empty($keep)) {
                Log::info('[HR Manager] corp ' . $corporationId . ' resolved no members; skipping classification prune.');
            } else {
                $pruned = PlayerClassification::forCorporation($corporationId)
                    ->whereNotIn('user_id', $keep)
                    ->delete();

                if ($pruned > 0) {
                    Log::info('[HR Manager] pruned ' . $pruned . ' stale classification(s) for corp ' . $corporationId . '.');
                }
            }
        } catch (\Throwable $e) {
            // A failed prune leaves the old behaviour, which is wrong but not
            // worse than it was; it must not cost the run its results.
            Log::warning('[HR Manager] classification prune failed for corp ' . $corporationId . ': ' . $e->getMessage());
        }

        // Bust the CorpStatusService cache so the Corp Health page reflects
        // the new category counts immediately (without waiting for the
        // 5-min TTL to expire).
        try {
            app(CorpStatusService::class)->bustCache($corporationId);
        } catch (\Throwable $e) {
            // Cache busting is best-effort; classifier output is authoritative
            // regardless. Don't fail the run on cache infra hiccups.
        }

        return $counts;
    }

    /**
     * Drop what is left of people who have gone from corps the run never visits.
     *
     * It goes through the corps somebody has a working key in, and tidies up
     * after each. The last key of a corp takes the corp off that list, and
     * whoever was on file for it stayed on file for good.
     *
     * Only somebody known to be elsewhere goes. A character SeAT cannot place
     * could still be inside.
     *
     * @param  array<int>  $visited  corps this run has been through
     */
    public function pruneUnvisited(array $visited): int
    {
        // No corps at all means the keys could not be read, not that everybody left.
        if ($visited === []) {
            return 0;
        }

        $presence = app(CorpPresenceService::class);
        $pruned   = 0;

        try {
            $onFile = PlayerClassification::whereNotIn('corporation_id', $visited)->get(['id', 'user_id', 'corporation_id']);

            foreach ($onFile->groupBy('corporation_id') as $corporationId => $rows) {
                $inside = $presence->accountsInCorp((int) $corporationId);

                $gone = $rows->filter(function ($row) use ($presence, $inside) {
                    if (isset($inside[(int) $row->user_id])) {
                        return false;
                    }
                    $linked = $presence->linkedCharacterIds((int) $row->user_id);

                    return DB::table('character_affiliations')->whereIn('character_id', $linked)->count() === count($linked);
                });

                if ($gone->isNotEmpty()) {
                    $pruned += PlayerClassification::whereIn('id', $gone->pluck('id')->all())->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not clear classifications of people who left: ' . $e->getMessage());
        }

        if ($pruned > 0) {
            Log::info('[HR Manager] cleared ' . $pruned . ' classification(s) of people who left a corp without a working key.');
        }

        return $pruned;
    }

    /**
     * Pre-resolve the activity reads for every character these accounts own.
     * Best-effort: if it fails the pass still works, it just pays per player
     * again.
     *
     * @param  array<int>  $userIds
     */
    private function primeActivitySignals(array $userIds): void
    {
        if (empty($userIds)) {
            return;
        }

        try {
            // Soft-deleted tokens included, matching the set the activity
            // rollup covers: a revoked token still belonged to the player.
            $characterIds = DB::table('refresh_tokens')
                ->whereIn('user_id', $userIds)
                ->pluck('character_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (!empty($characterIds)) {
                $this->player->primeActivityCache($characterIds);
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] activity prefetch skipped for this corp: ' . $e->getMessage());
        }
    }

    /**
     * Counted from the day they were expected back after a leave, or the first
     * night after a long one would call them dead weight.
     */
    private static function daysInactive(?\Carbon\Carbon $lastActivity, ?\Carbon\Carbon $back): int
    {
        $days = $lastActivity
            ? max(0, (int) $lastActivity->diffInDays(now()))
            : 9999; // never any activity = treat as very inactive

        return $back === null ? $days : min($days, max(0, (int) $back->diffInDays(now(), false)));
    }

    /**
     * Classify one (user, corp). Persists the classification row + detects
     * transition vs prior persisted state + publishes events on change.
     */
    public function classifyPlayer(int $userId, int $corporationId): ?PlayerClassification
    {
        $tierData = $this->tier->resolveTier($userId, $corporationId);
        $tierLevel = $tierData ? $tierData['level'] : null;
        $thresholdDays = $tierData['threshold_days'] ?? null;

        // A registered corp member with no resolved tier (no Discord-role
        // mapping — e.g. SeAT Connector isn't installed) is still a Member.
        // Measure them against the Member (L0) default threshold so Corp Health
        // produces real Active / At Risk / Inactive / Dead Weight buckets that
        // match the login-based "Corp-wide activity" panel, instead of parking
        // everyone at 'active' for lack of an expectation. Only fills the gap
        // when nothing else resolved — a real mapped tier always wins.
        if ($thresholdDays === null) {
            $tierLevel     = TierLevel::MEMBER;
            $thresholdDays = $this->tier->defaultThresholdDays(TierLevel::MEMBER);
        }

        // LOA suppression — sanctioned absence stays "active" for classifier
        $status = PlayerStatus::where('user_id', $userId)
            ->where('corporation_id', $corporationId)
            ->first();
        $loaActive = $status && $status->isLoaActive();

        // Activity signal: max last_activity across the player's alts. The lean
        // read, not getPlayerSummary: the classifier wants three fields and the
        // profile builder computes dozens, including a per-alt CWM rollup and a
        // corp-history walk that nothing here looks at.
        $signals      = $this->player->getClassifierSignals($userId);
        $lastActivity = $signals['last_activity_at'];
        $characters   = $signals['characters'];

        $back = $loaActive ? null : app(LeaveService::class)->backSince($userId, $corporationId);
        $daysInactive = self::daysInactive($lastActivity, $back);

        $baseCategory = $this->categorize($daysInactive, $thresholdDays, $loaActive);

        // CWM wallet-signal pass — purely additive, no-op when MC/CWM absent.
        // LOA suppression still wins (sanctioned absence shouldn't be flagged
        // for wallet stalling). Applicants (no threshold) also skip — they
        // aren't expected to be contributing yet.
        $walletFlags = [];
        $category = $baseCategory;

        $prior = PlayerClassification::where('user_id', $userId)
            ->where('corporation_id', $corporationId)
            ->first();
        $priorFlags = (array) ($prior->wallet_flags ?? []);
        $this->crossPlugin->forgetFailures();

        if (!$loaActive && $thresholdDays && $characters->isNotEmpty()) {
            [$category, $walletFlags] = $this->applyWalletSignals(
                $userId,
                $corporationId,
                $characters,
                $baseCategory,
                $tierLevel,
                $back
            );

            // One bad night at Corp Wallet Manager is not news about the member.
            // Scoring half an answer, or none, clears their flags and calls them
            // active, and the next good night then announces it all again.
            if ($this->crossPlugin->failedToAnswer('corp-wallet-manager')) {
                [$category, $walletFlags] = $this->keepWalletSignals($baseCategory, $priorFlags);
            }
        }

        // Blueprint engagement pass — a POSITIVE signal (Blueprint Manager
        // via MC). A member actively sourcing blueprints from the corp
        // library is engaged in industry; recent engagement holds a
        // borderline at_risk player back at active, mirroring the wallet
        // loyalty modifier. Only runs when the category is at_risk, so it
        // never rescues inactive/dead_weight (a stale request months ago
        // doesn't undo a long absence). No-op when BP/MC absent.
        if (!$loaActive && $thresholdDays
            && $category === PlayerClassification::CATEGORY_AT_RISK
            && $characters->isNotEmpty()) {
            [$category, $blueprintFlags] = $this->applyBlueprintSignal(
                $corporationId,
                $characters,
                $category,
                $thresholdDays
            );
            if ($blueprintFlags === [] && in_array('blueprint_hold', $priorFlags, true)
                && $this->crossPlugin->failedToAnswer('blueprint-manager')) {
                $blueprintFlags = ['blueprint_hold' => true];
                $category = PlayerClassification::CATEGORY_ACTIVE;
            }
            // Fold the engagement flag into the persisted "why" flag set so
            // Corp Health can render the badge. emitWalletFlagEvents ignores
            // it (not in its event map), exactly like loyalty_hold.
            $walletFlags = array_merge($walletFlags, $blueprintFlags);
        }

        // Buyback engagement pass — a POSITIVE signal (Buyback Manager via MC).
        // A member with a recent COUNTED buyback contribution is engaged in the
        // corp economy; like the blueprint modifier, recent engagement holds a
        // borderline at_risk player at active. Personal / uncounted buyback
        // never rescues (the per-corp policy decides what counts). Re-checks
        // at_risk so it never undoes a long absence or redoes a blueprint hold.
        if (!$loaActive && $thresholdDays
            && $category === PlayerClassification::CATEGORY_AT_RISK
            && $characters->isNotEmpty()) {
            [$category, $buybackFlags] = $this->applyBuybackSignal(
                $corporationId,
                $characters,
                $category,
                $thresholdDays
            );
            $walletFlags = array_merge($walletFlags, $buybackFlags);
        }

        // Voice pass — Discord voice time (HR's own voice tracking). A member
        // regularly on comms holds a borderline at_risk at active, like the
        // modifiers above. On someone already inactive or dead weight it only
        // annotates the row: a voice regular who has stopped playing is worth
        // a conversation before a purge, not a free pass.
        if (!$loaActive && $thresholdDays && in_array($category, [
            PlayerClassification::CATEGORY_AT_RISK,
            PlayerClassification::CATEGORY_INACTIVE,
            PlayerClassification::CATEGORY_DEAD_WEIGHT,
        ], true)) {
            [$category, $voiceFlags] = $this->applyVoiceSignal($userId, $category, $thresholdDays);
            $walletFlags = array_merge($walletFlags, $voiceFlags);
        }

        // "Active but carrying dormant alts" annotation. Chosen representation:
        // a flag on the existing ACTIVE row, NOT a 5th category — so the counts,
        // events and Corp Health panels are unchanged. Purely informational: it
        // never moves the category. Counts characters idle > DORMANT_ALT_DAYS
        // (or with no activity signal at all); when an otherwise-active account
        // is carrying multiple, the flag lets a director see the account is
        // alive on its main but lugging unused alts.
        if ($category === PlayerClassification::CATEGORY_ACTIVE) {
            $dormant = 0;
            foreach ($signals['alt_activity'] as $la) {
                if ($la === null || $la->diffInDays(now()) > self::DORMANT_ALT_DAYS) {
                    $dormant++;
                }
            }
            if ($dormant >= self::DORMANT_ALT_MIN) {
                $walletFlags['dormant_alts'] = true;
            }
        }

        // Director attribution is its own pathway — runs independently of
        // category mutation so an active director who's gone quiet on
        // wallet movement still surfaces. We compute the flag here so it
        // can ride alongside the inactive-director critical alert.
        $silentWalletDirector = false;
        if ($tierLevel === TierLevel::DIRECTOR && $characters->isNotEmpty()) {
            $silentWalletDirector = $this->detectSilentWalletDirector($corporationId, $characters);
            if ($silentWalletDirector || (in_array('silent_wallet_director', $priorFlags, true)
                && $this->crossPlugin->failedToAnswer('corp-wallet-manager'))) {
                $walletFlags['silent_wallet_director'] = true;
            }
        }

        // A director is only "inactive" once they've actually been dark PAST
        // their threshold. The category alone is not enough: the wallet-signal
        // pass above can nudge a time-ACTIVE director into inactive/dead_weight,
        // which used to raise a "[CRITICAL] Director X is inactive for 0 days
        // (threshold 14d)" alert — nonsense, and it re-fired whenever that
        // wallet signal flickered on and off.
        $isInactiveDirector = $tierLevel === TierLevel::DIRECTOR
            && $thresholdDays !== null
            && $daysInactive >= $thresholdDays
            && in_array($category, [PlayerClassification::CATEGORY_INACTIVE, PlayerClassification::CATEGORY_DEAD_WEIGHT], true);

        $writeData = [
            'tier_level'           => $tierLevel,
            'category'             => $category,
            'is_inactive_director' => $isInactiveDirector,
            'days_inactive'        => $daysInactive,
            'threshold_days'       => $thresholdDays,
            'last_activity_at'     => $lastActivity,
            // Persist the wallet flag keys that contributed to this
            // category decision so Corp Health can render per-row
            // "why" badges without re-running the classifier.
            'wallet_flags'         => array_values(array_keys(array_filter($walletFlags))),
            'classified_at'        => now(),
        ];

        // Drop wallet_flags from the write if the column is missing on
        // disk (stale install pre-2026_06_01_000002 migration).
        if (!\HrManager\Support\Schema::hasColumn('hr_manager_player_classifications', 'wallet_flags')) {
            unset($writeData['wallet_flags']);
        }

        // Clear the inactive-director ping stamp once a director is no longer
        // flagged, so a later relapse alerts fresh instead of staying muted by a
        // stale timestamp. While they ARE flagged we leave it alone — the
        // notifier below owns that column.
        if (!$isInactiveDirector && Schema::hasColumn('hr_manager_player_classifications', 'inactive_director_notified_at')) {
            $writeData['inactive_director_notified_at'] = null;
        }

        $classification = PlayerClassification::updateOrCreate(
            ['user_id' => $userId, 'corporation_id' => $corporationId],
            $writeData
        );

        // Quiet mode (init baseline pass) persists the classification above but
        // emits nothing, so seeding a whole roster for the first time doesn't
        // blast webhooks. Nightly runs (quiet=false) then notify only on real
        // transitions away from this baseline.
        if (!$this->quiet) {
            if ($prior && $prior->category !== $category) {
                $this->onCategoryTransition($userId, $corporationId, $prior->category, $category, $classification, $walletFlags);
            }

            // Wallet-specific events fire on first occurrence of each flag,
            // independent of category-transition events. The flags the last
            // pass left say what has already been told.
            $this->emitWalletFlagEvents($userId, $corporationId, $classification, $walletFlags, $priorFlags);

            // Inactive director alert: first detection, then re-remind on the
            // operator's chosen cadence for as long as they stay dark.
            if ($isInactiveDirector) {
                $this->maybeNotifyInactiveDirector($userId, $corporationId, $classification, $prior);
            }

            // Silent-wallet-director rides the same critical-alert pathway as
            // inactive-director — both indicate "corp survival risk", just from
            // different angles (one stopped logging in, the other stopped
            // touching the wallet). Fires once per occurrence (idempotency via
            // history event dedup inside emitWalletFlagEvents).
            if ($silentWalletDirector) {
                $this->onSilentWalletDirectorRaised($userId, $corporationId, $classification);
            }
        }

        return $classification;
    }

    /**
     * Map (days_inactive, threshold) -> category. LOA-suppressed players
     * always come back as 'active'.
     */
    private function categorize(int $daysInactive, ?int $thresholdDays, bool $loaActive): string
    {
        if ($loaActive) {
            return PlayerClassification::CATEGORY_ACTIVE;
        }
        if (!$thresholdDays) {
            return PlayerClassification::CATEGORY_ACTIVE; // unmapped / applicant — no expectation
        }
        if ($daysInactive >= $thresholdDays * 2) {
            return PlayerClassification::CATEGORY_DEAD_WEIGHT;
        }
        if ($daysInactive >= $thresholdDays) {
            return PlayerClassification::CATEGORY_INACTIVE;
        }
        if ($daysInactive >= $thresholdDays / 2) {
            return PlayerClassification::CATEGORY_AT_RISK;
        }
        return PlayerClassification::CATEGORY_ACTIVE;
    }

    private function onCategoryTransition(int $userId, int $corporationId, string $from, string $to, PlayerClassification $now, array $walletFlags = []): void
    {
        // Per-day, per-target dedup: never emit the SAME transition (into the
        // same category) for a player more than once a day. The classifier runs
        // nightly, but a manual "Run Now" — or fluctuating CWM wallet signals
        // flip-flopping a borderline player between buckets across re-runs —
        // could otherwise re-fire the same event. Covers both the EventBus event
        // and the dead-weight webhook below, so nothing spams about one change.
        if ($this->transitionAlreadyEmittedToday($userId, $corporationId, $to)) {
            return;
        }

        $eventName = match ($to) {
            PlayerClassification::CATEGORY_AT_RISK     => 'hr.player.flagged_at_risk',
            PlayerClassification::CATEGORY_INACTIVE    => 'hr.player.flagged_inactive',
            PlayerClassification::CATEGORY_DEAD_WEIGHT => 'hr.player.flagged_dead_weight',
            PlayerClassification::CATEGORY_ACTIVE      => 'hr.player.recovered',
            default                                    => 'hr.player.classification_changed',
        };

        $payload = [
            'source_plugin'   => 'hr-manager',
            'schema_version'  => 1,
            'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
            'user_id'         => $userId,
            'corporation_id'  => $corporationId,
            'old_category'    => $from,
            'new_category'    => $to,
            'days_inactive'   => $now->days_inactive,
            'threshold_days'  => $now->threshold_days,
            'tier_level'      => $now->tier_level,
            'wallet_flags'    => array_keys(array_filter($walletFlags)),
        ];

        $this->history->record('hr.player.classification_changed', $payload, [
            'user_id'        => $userId,
            'corporation_id' => $corporationId,
            'occurred_at'    => now(),
        ]);

        $this->publishToEventBus($eventName, $payload);

        // Webhook heads-up when a member drops into dead weight — fired once here
        // on the transition (this method only runs when the category actually
        // changed). A dead-weight DIRECTOR is covered by the more specific
        // inactive-director critical alert raised separately, so skip the generic
        // ping for them to avoid a double notification.
        if ($to === PlayerClassification::CATEGORY_DEAD_WEIGHT && !$now->is_inactive_director) {
            try {
                $this->notifications->notifyDeadWeight($userId, $corporationId, $now);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] notifyDeadWeight failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Setting key for how often the inactive-director alert repeats while the
     * director stays dark. 0 = once per episode (the historic behaviour);
     * otherwise re-remind every N days (1 / 3 / 7 / 14 / 30).
     */
    public const SETTING_DIRECTOR_REPEAT_DAYS = 'inactive_director_repeat_days';

    /**
     * Alert on the first detection, then repeat on the operator's cadence for
     * as long as the director remains flagged. Without a cadence this stays
     * once-per-episode, exactly as before.
     */
    private function maybeNotifyInactiveDirector(int $userId, int $corporationId, PlayerClassification $now, ?PlayerClassification $prior): void
    {
        $firstDetection = !$prior || !$prior->is_inactive_director;
        $hasStamp = Schema::hasColumn('hr_manager_player_classifications', 'inactive_director_notified_at');

        // Stale install without the tracking column: preserve the old
        // fire-once-on-transition behaviour rather than risk repeat spam.
        if (!$hasStamp) {
            if ($firstDetection) {
                $this->onInactiveDirectorRaised($userId, $corporationId, $now);
            }
            return;
        }

        $repeatDays   = (int) Setting::getValue(self::SETTING_DIRECTOR_REPEAT_DAYS, 0);
        $lastNotified = $now->inactive_director_notified_at;

        // Fire on the transition into "dark", then only on the cadence. With
        // cadence 0 (default) this is strictly once per episode — so upgrading
        // never dumps a catch-up burst for directors already flagged.
        $due = $firstDetection
            || ($repeatDays > 0 && (!$lastNotified || $lastNotified->lte(now()->subDays($repeatDays))));

        if (!$due) {
            return;
        }

        $this->onInactiveDirectorRaised($userId, $corporationId, $now);

        $now->forceFill(['inactive_director_notified_at' => now()])->save();
    }

    private function onInactiveDirectorRaised(int $userId, int $corporationId, PlayerClassification $now): void
    {
        $payload = [
            'source_plugin'   => 'hr-manager',
            'schema_version'  => 1,
            'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
            'user_id'         => $userId,
            'corporation_id'  => $corporationId,
            'days_inactive'   => $now->days_inactive,
            'threshold_days'  => $now->threshold_days,
        ];

        $this->history->record('hr.player.inactive_director', $payload, [
            'user_id'        => $userId,
            'corporation_id' => $corporationId,
            'occurred_at'    => now(),
        ]);

        $this->publishToEventBus('hr.player.inactive_director', $payload);

        try {
            $this->notifications->notifyInactiveDirector($userId, $corporationId, $now);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] notifyInactiveDirector failed: ' . $e->getMessage());
        }
    }

    /**
     * A director who's still logging in (so never trips the days_inactive
     * threshold) yet has zero attributed wallet actions. CWM's director
     * attribution surfaces this — corp survival risk shows up here as
     * "director is functionally absent from corp finances".
     *
     * Has its OWN notification + webhook category. It used to reuse the
     * inactive-director alert, which reported "inactive for 0 days (threshold
     * 14d)" — days_inactive is 0 on this path by definition, so the message was
     * always wrong and the two couldn't be routed or silenced separately.
     */
    private function onSilentWalletDirectorRaised(int $userId, int $corporationId, PlayerClassification $now): void
    {
        $payload = [
            'source_plugin'   => 'hr-manager',
            'schema_version'  => 1,
            'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
            'user_id'         => $userId,
            'corporation_id'  => $corporationId,
            'days_inactive'   => $now->days_inactive,
            'threshold_days'  => $now->threshold_days,
        ];

        // Idempotency: only publish + notify once per day (history dedup on
        // event name + entity + date). Otherwise this would re-fire every
        // cron run while the director stays silent on the wallet.
        $alreadyToday = $this->historyEventRecordedToday(
            'hr.player.silent_wallet_director',
            $userId,
            $corporationId
        );
        if ($alreadyToday) {
            return;
        }

        $this->history->record('hr.player.silent_wallet_director', $payload, [
            'user_id'        => $userId,
            'corporation_id' => $corporationId,
            'occurred_at'    => now(),
        ]);

        $this->publishToEventBus('hr.player.silent_wallet_director', $payload);

        try {
            $this->notifications->notifySilentWalletDirector($userId, $corporationId, self::WALLET_ATTRIBUTION_MONTHS);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] notifySilentWalletDirector failed: ' . $e->getMessage());
        }
    }

    /**
     * Apply CWM wallet signals on top of the base login-derived category.
     *
     * Signal weighting (additive — only pushes a category *down* toward
     * at_risk/inactive, never up to active, except for the loyalty
     * modifier which can hold a borderline at_risk back at active):
     *
     *   - Contribution stalled — the account's FRESHEST contribution across
     *     all alts is > 2 months old → 'stalled' flag → push to at_risk. A
     *     dormant alt with no contribution record never trips this on its own.
     *   - Net position negative over 6 months — the account's SUMMED net across
     *     alts is negative (a main's positive net offsets an alt's withdrawals)
     *     and it has paid in less than TAKER_CONTRIBUTION_FLOOR ever →
     *     'negative_contribution' flag → push to at_risk. Same rule as the
     *     wallet anomaly board.
     *   - Tax compliance below 50%, paid against owed over the whole account →
     *     'compliance_low' flag → push to at_risk; below 30% → push to inactive
     *   - Lifetime > 5B AND recent trend slope > 0 → 'loyalty' flag → hold
     *     at active even if other signals were borderline
     *
     * Each flag is recorded so emitWalletFlagEvents can publish a dedicated
     * hr.player.flagged_wallet_* event when the player transitions.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int,\Seat\Eveapi\Models\Character\CharacterInfo>  $characters
     * @return array{0:string, 1:array<string,bool>}  [adjusted category, fired flags]
     */
    private function applyWalletSignals(
        int $userId,
        int $corporationId,
        $characters,
        string $baseCategory,
        ?int $tierLevel,
        ?\Carbon\Carbon $back = null
    ): array {
        $flags = [];
        $category = $baseCategory;

        // Gather per-alt signals and aggregate at the ACCOUNT level. CWM
        // capabilities are character-scoped, but classification is per-account
        // — and contributions can legitimately come from ANY character on the
        // account. So negative signals are weighed holistically (is the account
        // AS A WHOLE stalled / net-negative?) rather than firing whenever a
        // single alt trips; otherwise a dormant cyno / mining alt drags an
        // active, contributing main down to at_risk.
        $mostRecentContribMonths = null; // freshest contribution across alts (min months-since)
        $netSum                  = 0.0;  // summed net ISK across alts (a main's + offsets an alt's)
        $taxOwed                 = 0.0;  // summed across alts, as one human pays for all of them
        $taxPaid                 = 0.0;
        $lifetimeContributed     = 0;
        $recentSlope             = null; // best-case across alts (highest)
        $cwmReachable            = false;
        $paysAlliance            = $this->paysTaxToAlliance($characters);

        foreach ($characters as $char) {
            $characterId = (int) ($char->character_id ?? 0);
            if ($characterId <= 0) {
                continue;
            }

            // Net position — SUM across alts so a main's positive net offsets an
            // alt's withdrawals. The account is "negative" only if the whole
            // account withdrew more than it contributed over the window.
            $net = $this->crossPlugin->getCharacterNetPosition($characterId, $corporationId, 6);
            if ($net['available'] ?? false) {
                $cwmReachable = true;
                $netSum += (float) ($this->fieldVal($net['data'] ?? null, 'net_position') ?? 0);
            }

            // Tax compliance — MM tax pay-rate. Skipped when the underlying
            // signal is null (MM not installed). available=true with
            // data=null means "no MM" — score as no-signal, not zero.
            $tax = $this->crossPlugin->getCharacterTaxCompliance($characterId, $corporationId, 6);
            if ($tax['available'] ?? false) {
                $cwmReachable = true;
                $taxOwed += (float) ($this->fieldVal($tax['data'] ?? null, 'total_owed') ?? 0);
                $taxPaid += (float) ($this->fieldVal($tax['data'] ?? null, 'total_paid') ?? 0);
            }

            // Lifetime aggregate — the loyalty modifier, and the account's
            // FRESHEST contribution. A character with no contribution record
            // adds no signal (it isn't a stall); the account counts as stalled
            // only if even its most recent contributor has gone quiet for > 2
            // months. Taken from the lifetime figures because the month-by-month
            // activity answer looks back a year, so a stall would lift by itself
            // after twelve months of nothing.
            $lifetime = $this->crossPlugin->getCharacterLifetimeSummary($characterId, $corporationId);
            if ($lifetime['available'] ?? false) {
                $cwmReachable = true;
                $lifeData = $lifetime['data'] ?? null;
                $lifetimeContributed += (float) ($this->fieldVal($lifeData, 'lifetime_total_contributed') ?? 0);

                $lastContribAt = $this->safeParse($this->fieldVal($lifeData, 'last_contribution_period'));
                if ($lastContribAt !== null) {
                    $months = (int) $lastContribAt->diffInMonths(now());
                    if ($mostRecentContribMonths === null || $months < $mostRecentContribMonths) {
                        $mostRecentContribMonths = $months;
                    }
                }
            }

            // Trend slope — best across alts. Positive slope = trending up.
            $trend = $this->crossPlugin->getCharacterContributionTrend($characterId, $corporationId, 6);
            if ($trend['available'] ?? false) {
                $cwmReachable = true;
                $trendData = $trend['data'] ?? null;
                if ($trendData !== null) {
                    $slope = $this->fieldVal($trendData, 'slope');
                    if ($slope !== null) {
                        $slope = (float) $slope;
                        if ($recentSlope === null || $slope > $recentSlope) {
                            $recentSlope = $slope;
                        }
                    }
                }
            }
        }

        // If CWM never answered for any alt, nothing to score — return base
        // unchanged. Preserves the "no behavior change when CWM absent"
        // contract.
        if (!$cwmReachable) {
            return [$category, []];
        }

        // Nobody contributes while on leave, so a stall is counted from the end of it.
        if ($back !== null && $mostRecentContribMonths !== null) {
            $mostRecentContribMonths = min($mostRecentContribMonths, max(0, (int) $back->diffInMonths(now(), false)));
        }

        // Compose the flags into category nudges — evaluated on the ACCOUNT
        // aggregate, not per-alt.
        if ($mostRecentContribMonths !== null && $mostRecentContribMonths > 2) {
            $flags['stalled'] = true;
            $category = $this->stepCategoryDown($category, PlayerClassification::CATEGORY_AT_RISK);
        }

        if ($netSum < 0 && $lifetimeContributed < CorpStatusService::TAKER_CONTRIBUTION_FLOOR) {
            $flags['negative_contribution'] = true;
            $category = $this->stepCategoryDown($category, PlayerClassification::CATEGORY_AT_RISK);
        }

        $taxCompliancePct = $paysAlliance ? null : CrossPluginDataService::compliancePct($taxOwed, $taxPaid);
        if ($taxCompliancePct !== null) {
            if ($taxCompliancePct < 30) {
                $flags['compliance_low'] = true;
                $flags['compliance_very_low'] = true;
                $category = $this->stepCategoryDown($category, PlayerClassification::CATEGORY_INACTIVE);
            } elseif ($taxCompliancePct < 50) {
                $flags['compliance_low'] = true;
                $category = $this->stepCategoryDown($category, PlayerClassification::CATEGORY_AT_RISK);
            }
        }

        // Loyalty modifier — strong historical contributor still trending
        // up gets held back from at_risk. Only applies when category just
        // tipped to at_risk (we never override inactive/dead_weight; a
        // long-time contributor who's gone silent for months is still a
        // problem even if their lifetime number is huge).
        if ($category === PlayerClassification::CATEGORY_AT_RISK
            && $lifetimeContributed >= 5_000_000_000
            && $recentSlope !== null && $recentSlope > 0) {
            $flags['loyalty_hold'] = true;
            $category = PlayerClassification::CATEGORY_ACTIVE;
        }

        return [$category, $flags];
    }

    /**
     * The wallet flags the last pass left, applied to today's login category.
     * The same steps as applyWalletSignals, for a night Corp Wallet Manager
     * failed to answer.
     *
     * @param  array<int,string>  $priorFlags
     * @return array{0:string, 1:array<string,bool>}
     */
    private function keepWalletSignals(string $category, array $priorFlags): array
    {
        $flags = [];
        foreach ([
            'stalled'               => PlayerClassification::CATEGORY_AT_RISK,
            'negative_contribution' => PlayerClassification::CATEGORY_AT_RISK,
            'compliance_low'        => PlayerClassification::CATEGORY_AT_RISK,
            'compliance_very_low'   => PlayerClassification::CATEGORY_INACTIVE,
        ] as $flag => $target) {
            if (in_array($flag, $priorFlags, true)) {
                $flags[$flag] = true;
                $category = $this->stepCategoryDown($category, $target);
            }
        }

        if ($category === PlayerClassification::CATEGORY_AT_RISK && in_array('loyalty_hold', $priorFlags, true)) {
            $flags['loyalty_hold'] = true;
            $category = PlayerClassification::CATEGORY_ACTIVE;
        }

        return [$category, $flags];
    }

    /**
     * Blueprint engagement modifier (Blueprint Manager via MC). Recent
     * blueprint sourcing holds a borderline at_risk player back at active —
     * they're demonstrably engaged in industry even if login/wallet signals
     * are soft. Mirrors the wallet loyalty_hold: caller only invokes this
     * when the category is at_risk, so it never rescues inactive/dead_weight.
     *
     * "Engaged" = at least one FULFILLED corp blueprint (a real builder, not
     * just a pending request) AND a request within the tier's activity
     * window. Blueprint requests are SeAT-side and not part of the
     * login-derived last_activity signal, so a recent one is genuinely
     * additional evidence the member is around. No-op when BP/MC is absent
     * or the player has no requests.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int,\Seat\Eveapi\Models\Character\CharacterInfo>  $characters
     * @return array{0:string, 1:array<string,bool>}  [adjusted category, fired flags]
     */
    private function applyBlueprintSignal(int $corporationId, $characters, string $category, int $thresholdDays): array
    {
        $flags = [];

        $characterIds = $characters->pluck('character_id')->map(fn ($id) => (int) $id)->filter()->all();
        if (empty($characterIds)) {
            return [$category, $flags];
        }

        try {
            $bp = app(BlueprintActivityService::class)->getForPlayer($characterIds, $corporationId);
        } catch (\Throwable $e) {
            Log::info('[HR Manager] classifier blueprint signal failed: ' . $e->getMessage());
            return [$category, $flags];
        }

        // BP/MC absent, or installed but the player has no requests — no signal.
        if (!($bp['available'] ?? false) || !($bp['has_data'] ?? false)) {
            return [$category, $flags];
        }

        $fulfilled   = (int) ($bp['fulfilled'] ?? 0);
        $lastRequest = $this->safeParse($bp['last_request'] ?? null);

        if ($fulfilled >= 1
            && $lastRequest !== null
            && $lastRequest->diffInDays(now()) <= $thresholdDays) {
            $flags['blueprint_hold'] = true;
            $category = PlayerClassification::CATEGORY_ACTIVE;
        }

        return [$category, $flags];
    }

    /**
     * Buyback engagement signal (Buyback Manager via MC). A recent COUNTED
     * buyback contribution (one the per-corp policy credits) holds a borderline
     * at_risk player at active, mirroring the blueprint modifier. No-op when
     * BB/MC absent, the player never used buyback, or all their buyback is
     * personal / uncounted.
     */
    private function applyBuybackSignal(int $corporationId, $characters, string $category, int $thresholdDays): array
    {
        $flags = [];

        $characterIds = $characters->pluck('character_id')->map(fn ($id) => (int) $id)->filter()->all();
        if (empty($characterIds)) {
            return [$category, $flags];
        }

        try {
            $bb = app(BuybackContributionService::class)->recentContribution($characterIds, $thresholdDays);
        } catch (\Throwable $e) {
            Log::info('[HR Manager] classifier buyback signal failed: ' . $e->getMessage());
            return [$category, $flags];
        }

        if (!($bb['available'] ?? false) || !($bb['has_recent'] ?? false)) {
            return [$category, $flags];
        }

        $flags['buyback_hold'] = true;
        $category = PlayerClassification::CATEGORY_ACTIVE;

        return [$category, $flags];
    }

    /**
     * Voice signal. "Regularly on comms" = at least VOICE_HOLD_MIN_SECONDS in
     * voice inside the window that would count as active for game activity
     * (half the tier threshold). One hour, so a single poll catching someone
     * passing through a channel never moves anybody.
     *
     * No-op when voice tracking or its classifier switch is off. Tracking has
     * no history before it was switched on, so in the first weeks this can
     * only find less voice than there really was, never more.
     *
     * @return array{0:string, 1:array<string,bool>}
     */
    private function applyVoiceSignal(int $userId, string $category, int $thresholdDays): array
    {
        $flags = [];

        try {
            $tracking = app(ActivityTrackingService::class);
            if (!$tracking->voiceEnabled() || !$tracking->voiceClassifierEnabled()) {
                return [$category, $flags];
            }

            $windowDays = max(1, (int) ceil($thresholdDays / 2));
            $seconds = app(VoiceSessionService::class)->secondsSince($userId, now()->subDays($windowDays));
        } catch (\Throwable $e) {
            Log::info('[HR Manager] classifier voice signal failed: ' . $e->getMessage());
            return [$category, $flags];
        }

        if ($seconds < self::VOICE_HOLD_MIN_SECONDS) {
            return [$category, $flags];
        }

        if ($category === PlayerClassification::CATEGORY_AT_RISK) {
            $flags['voice_hold'] = true;
            $category = PlayerClassification::CATEGORY_ACTIVE;
        } else {
            $flags['on_comms'] = true;
        }

        return [$category, $flags];
    }

    /**
     * Detect a director who is in the corp + logging in (so doesn't trip
     * the inactive-director path) yet has zero director-attributed wallet
     * actions over the trailing window. Operators flagged this as the
     * "silent wallet director" concern — they're around but functionally
     * absent from corp finances. Returns true iff CWM reached an answer
     * AND the player has zero attributed rows.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int,\Seat\Eveapi\Models\Character\CharacterInfo>  $characters
     */
    private function detectSilentWalletDirector(int $corporationId, $characters): bool
    {
        $attribution = $this->crossPlugin->getDirectorAttribution(
            $corporationId,
            self::WALLET_ATTRIBUTION_MONTHS,
            self::WALLET_ATTRIBUTION_MIN_ISK
        );
        if (!($attribution['available'] ?? false)) {
            return false;
        }
        // The people CWM could tie a payment to are under 'directors'. An
        // answer without that list is treated as unknown rather than read as
        // nobody: matching against the wrong level of it finds no character at
        // all, which calls every director silent.
        $rows = $this->fieldVal($attribution['data'] ?? null, 'directors');

        // No attributed rows AT ALL for the corp means we can't tell "this
        // director did nothing" from "there's no attribution data" (CWM not
        // synced yet, or nobody in the corp cleared the ISK floor in the
        // window). Flagging on that fired a false alert for EVERY director at
        // once, so an empty result set is treated as "unknown", not "silent".
        if (!is_array($rows) || $rows === []) {
            return false;
        }

        $playerCharacterIds = $characters->pluck('character_id')->map(fn($id) => (int) $id)->all();
        if (empty($playerCharacterIds)) {
            return false;
        }

        foreach ($rows as $row) {
            $rowCharId = (int) ($this->fieldVal($row, 'character_id') ?? 0);
            if ($rowCharId > 0 && in_array($rowCharId, $playerCharacterIds, true)) {
                // Director has at least one attributed action — not silent.
                return false;
            }
        }

        return true;
    }

    /**
     * Is any character of this account on the alliance-tax list in Settings?
     * The whole account is let off then, as on the wallet anomaly board.
     */
    private function paysTaxToAlliance($characters): bool
    {
        $listed = app(CorpStatusService::class)->allianceTaxExemptChars();

        foreach ($characters as $char) {
            if (isset($listed[(int) ($char->character_id ?? 0)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Step a category down toward the target severity. Never up.
     * Order: active < at_risk < inactive < dead_weight.
     */
    private function stepCategoryDown(string $current, string $target): string
    {
        $rank = [
            PlayerClassification::CATEGORY_ACTIVE      => 0,
            PlayerClassification::CATEGORY_AT_RISK     => 1,
            PlayerClassification::CATEGORY_INACTIVE    => 2,
            PlayerClassification::CATEGORY_DEAD_WEIGHT => 3,
        ];
        $currentRank = $rank[$current] ?? 0;
        $targetRank  = $rank[$target] ?? 0;
        return $targetRank > $currentRank ? $target : $current;
    }

    /**
     * Publish hr.player.flagged_wallet_* events for each wallet flag that
     * just newly fired. A flag the last pass already left on the player has
     * been said: these rest on months of wallet data, so they stand for weeks,
     * and a line a night buries the rest of the member's history. The per-day
     * check on top covers a flag that comes and goes between passes.
     *
     * @param  array<string,bool>  $flags
     * @param  array<string>  $priorFlags  flags the last pass left on the player
     */
    private function emitWalletFlagEvents(
        int $userId,
        int $corporationId,
        PlayerClassification $classification,
        array $flags,
        array $priorFlags = []
    ): void {
        if (empty($flags)) {
            return;
        }

        $eventMap = [
            'stalled'               => 'hr.player.flagged_wallet_stalled',
            'compliance_low'        => 'hr.player.flagged_wallet_compliance_low',
            'negative_contribution' => 'hr.player.flagged_negative_contribution',
        ];

        foreach ($eventMap as $flagKey => $eventName) {
            if (empty($flags[$flagKey])) {
                continue;
            }
            if (in_array($flagKey, $priorFlags, true)) {
                continue;
            }
            if ($this->historyEventRecordedToday($eventName, $userId, $corporationId)) {
                continue;
            }

            $payload = [
                'source_plugin'   => 'hr-manager',
                'schema_version'  => 1,
                'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
                'user_id'         => $userId,
                'corporation_id'  => $corporationId,
                'category'        => $classification->category,
                'tier_level'      => $classification->tier_level,
                'days_inactive'   => $classification->days_inactive,
                'threshold_days'  => $classification->threshold_days,
                'flag'            => $flagKey,
            ];

            $this->history->record($eventName, $payload, [
                'user_id'        => $userId,
                'corporation_id' => $corporationId,
                'occurred_at'    => now(),
            ]);
            $this->publishToEventBus($eventName, $payload);
        }
    }

    /**
     * Check whether the given history event has already been recorded today
     * for (user, corp). Used to dedup wallet-flag events so they fire once
     * per day at most, not every cron run.
     */
    /**
     * Has a classification transition INTO $toCategory already been recorded for
     * this player today? Reads the classification_changed history rows (payload
     * carries new_category) so the dedup needs no schema change and no change to
     * the recorded event type. Fails safe to "not emitted" so a real transition
     * is never silently dropped if the table drifts.
     */
    private function transitionAlreadyEmittedToday(int $userId, int $corporationId, string $toCategory): bool
    {
        try {
            $payloads = DB::table('hr_manager_member_history_events')
                ->where('event_type', 'hr.player.classification_changed')
                ->where('user_id', $userId)
                ->where('corporation_id', $corporationId)
                ->where('occurred_at', '>=', now()->startOfDay())
                ->pluck('payload');

            foreach ($payloads as $payload) {
                $decoded = is_array($payload) ? $payload : json_decode((string) $payload, true);
                if (is_array($decoded) && ($decoded['new_category'] ?? null) === $toCategory) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] transition dedup check failed: ' . $e->getMessage());
        }

        return false;
    }

    private function historyEventRecordedToday(string $eventName, int $userId, int $corporationId): bool
    {
        try {
            return DB::table('hr_manager_member_history_events')
                ->where('event_type', $eventName)
                ->where('user_id', $userId)
                ->where('corporation_id', $corporationId)
                ->where('occurred_at', '>=', now()->startOfDay())
                ->exists();
        } catch (\Throwable $e) {
            // If the table has drifted, fall safe to "not recorded" — would
            // rather re-emit than silently swallow.
            Log::warning('[HR Manager] history dedup check failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Defensive accessor for CWM bridge return shapes. PluginBridge may
     * surface a capability's return as stdClass, associative array, or a
     * mix depending on serialization path — read both forms with one call.
     */
    private function fieldVal($obj, string $key)
    {
        if (is_array($obj)) {
            return $obj[$key] ?? null;
        }
        if (is_object($obj)) {
            return $obj->{$key} ?? null;
        }
        return null;
    }

    /**
     * Parse a date-like value (Carbon, string, or scalar) into a Carbon
     * instance or null on failure. Tolerant — CWM may serialize a Carbon
     * as ISO string, as a {date, timezone_type, timezone} array, or as a
     * UNIX timestamp depending on the bridge transport.
     */
    private function safeParse($value): ?Carbon
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof Carbon) {
            return $value;
        }
        try {
            if (is_array($value) && isset($value['date'])) {
                return Carbon::parse($value['date']);
            }
            if (is_numeric($value)) {
                return Carbon::createFromTimestamp((int) $value);
            }
            return Carbon::parse((string) $value);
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
        // These classifier transitions recur (a player can recover then
        // re-flag), so their registry idempotency templates carry
        // :{detected_at}. Inject it here so every classifier event composes a
        // unique key per transition instead of being deduped forever.
        if (!isset($payload['detected_at'])) {
            $payload['detected_at'] = now()->toIso8601String();
        }
        try {
            \ManagerCore\Topics::publish($eventName, $payload);
        } catch (\Throwable $e) {
            Log::warning("[HR Manager] Topics publish failed for {$eventName}: " . $e->getMessage());
        }
    }
}
