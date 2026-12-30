<?php

namespace HrManager\Services;

use HrManager\Models\Application;
use HrManager\Models\ApplicationHandler;
use HrManager\Models\Note;
use HrManager\Models\PlayerClassification;
use HrManager\Models\PlayerStatus;
use HrManager\Models\WebhookConfiguration;
use HrManager\Services\CharacterTitleService;
use Illuminate\Support\Facades\Log;
use Seat\Eveapi\Models\Corporation\CorporationInfo;

class NotificationService
{
    private WebhookService $webhookService;

    public function __construct(WebhookService $webhookService)
    {
        $this->webhookService = $webhookService;
    }

    /**
     * The global "Enable Webhooks" master switch (Features tab). When off, no
     * automatic notification is sent regardless of per-webhook config. Manual
     * "Test" sends bypass this (they call WebhookService directly), so an
     * operator can still verify a URL while notifications are paused.
     */
    private function webhooksEnabled(): bool
    {
        // Read every time: this object lives as long as a queue worker does, and
        // one that remembered would keep sending after the switch went off.
        return NotificationCatalog::webhooksOn();
    }

    /**
     * Per-type master switch (Settings → Notifications). When a type is toggled
     * off it never fires on any channel, on top of the global webhook switch and
     * the per-webhook category toggles. Defaults on, so untouched installs are
     * unaffected.
     */
    private function typeActive(string $key): bool
    {
        return NotificationCatalog::isEnabled($key);
    }

    public function notifyApplicationSubmitted(Application $application): void
    {
        if (!$this->typeActive('application_submitted')) {
            return;
        }

        $application->loadMissing(['character', 'template']);

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($application->corporation_id)
            ->where('notify_application_submitted', true)
            ->get();

        $characterName = $application->character->name ?? 'Unknown';

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'submitted', [
                'link'         => $this->applicationLink($application->id),
                'link_label'   => 'View application',
                'character_id' => $application->character_id,
                'description'  => "**{$characterName}** has submitted a new application.",
                'fields'       => [
                    ['name' => 'Applicant', 'value' => $characterName, 'inline' => true],
                    ['name' => 'Status', 'value' => 'Applied', 'inline' => true],
                    ['name' => 'Template', 'value' => $application->template->name ?? 'N/A', 'inline' => true],
                ],
            ]);
        }
    }

    public function notifyStatusChange(Application $application, string $oldStatus, string $newStatus, ?int $actorUserId = null, ?string $comment = null): void
    {
        if (!$this->typeActive('status_change')) {
            return;
        }

        $application->loadMissing(['character']);

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($application->corporation_id)
            ->where(function ($q) use ($newStatus) {
                $q->where('notify_status_change', true);
                if ($newStatus === 'accepted') {
                    $q->orWhere('notify_application_accepted', true);
                }
                if ($newStatus === 'rejected') {
                    $q->orWhere('notify_application_rejected', true);
                }
            })
            ->get();

        $characterName = $application->character->name ?? $this->characterName((int) $application->character_id);
        $event = in_array($newStatus, ['accepted', 'rejected']) ? $newStatus : 'status_change';

        // Who made the change (resolve the SeAT user_id to their main char).
        $actorName = $actorUserId
            ? (app(NameResolutionService::class)->getUserNames([$actorUserId])[$actorUserId] ?? ('User #' . $actorUserId))
            : null;

        // Human-readable status labels (e.g. under_review -> "Under review") used
        // in BOTH the embed description and the fields, so the description never
        // shows raw status keys like "under_review -> rejected".
        $oldLabel = ucfirst(str_replace('_', ' ', $oldStatus));
        $newLabel = ucfirst(str_replace('_', ' ', $newStatus));

        foreach ($webhooks as $webhook) {
            $fields = [
                ['name' => 'Applicant', 'value' => $characterName, 'inline' => true],
                ['name' => 'Old Status', 'value' => $oldLabel, 'inline' => true],
                ['name' => 'New Status', 'value' => $newLabel, 'inline' => true],
            ];
            if ($actorName) {
                $fields[] = ['name' => 'Changed by', 'value' => $actorName, 'inline' => true];
            }
            // Note / reason / comment the recruiter left on the transition.
            $note = trim((string) $comment);
            if ($note !== '') {
                $fields[] = ['name' => 'Note', 'value' => mb_substr($note, 0, 1000), 'inline' => false];
            }

            $this->send($webhook, $event, [
                'link'         => $this->applicationLink($application->id),
                'link_label'   => 'View application',
                'character_id' => $application->character_id,
                'description'  => "**{$characterName}**'s application status changed: **{$oldLabel}** -> **{$newLabel}**"
                    . ($actorName ? " by **{$actorName}**" : ''),
                'fields'       => $fields,
            ]);
        }

        // Audit trail: a status-change notification actually went out, and who
        // triggered it. Attributed to the acting user (not auth(), since this can
        // run deferred).
        if ($webhooks->isNotEmpty()) {
            app(AuditService::class)->action('notification.status_change', AuditService::CAT_NOTIFICATION, [
                'actor_user_id'  => $actorUserId,
                'actor_name'     => $actorName,
                'target_type'    => 'application',
                'target_id'      => (int) $application->id,
                'target_label'   => $characterName,
                'corporation_id' => $application->corporation_id ? (int) $application->corporation_id : null,
                'summary'        => 'Sent status-change notification → ' . $newLabel,
                'context'        => ['event' => $event, 'new_status' => $newStatus, 'webhooks' => $webhooks->count()],
            ]);
        }
    }

    /**
     * A director undid an accidental status change (see
     * ApplicationService::revertLastStatus). Fires to the recruitment channel
     * (notify_status_change category) as a CORRECTION so the team sees the fix,
     * since the erroneous status already fired its own notification and that
     * can't be unsent. The applicant is pull-only, so nothing goes to them.
     */
    public function notifyStatusReverted(Application $application, string $voided, string $restored, ?int $actorUserId, ?string $reason): void
    {
        if (!$this->typeActive('status_change')) {
            return;
        }

        $application->loadMissing(['character']);

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($application->corporation_id)
            ->where('notify_status_change', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $characterName = $application->character->name ?? $this->characterName((int) $application->character_id);
        $actorName = $actorUserId
            ? (app(NameResolutionService::class)->getUserNames([$actorUserId])[$actorUserId] ?? ('User #' . $actorUserId))
            : null;

        $voidedLabel   = ucfirst(str_replace('_', ' ', $voided));
        $restoredLabel = ucfirst(str_replace('_', ' ', $restored));

        $fields = [
            ['name' => 'Applicant', 'value' => $characterName, 'inline' => true],
            ['name' => 'Voided', 'value' => $voidedLabel, 'inline' => true],
            ['name' => 'Restored to', 'value' => $restoredLabel, 'inline' => true],
        ];
        if ($actorName) {
            $fields[] = ['name' => 'By', 'value' => $actorName, 'inline' => true];
        }
        $reasonText = trim((string) $reason);
        if ($reasonText !== '') {
            $fields[] = ['name' => 'Reason', 'value' => mb_substr($reasonText, 0, 1000), 'inline' => false];
        }

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'status_reverted', [
                'link'         => $this->applicationLink($application->id),
                'link_label'   => 'View application',
                'character_id' => $application->character_id,
                'description'  => "[CORRECTION] **{$characterName}**'s application status **{$voidedLabel}** was reverted as a mistake"
                    . ($actorName ? " by **{$actorName}**" : '')
                    . ". Restored to **{$restoredLabel}**, and hidden from the applicant's tracking page.",
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Critical: an L3 director just crossed into inactive/dead_weight.
     * Fires to every webhook with notify_inactive_director enabled for
     * the affected corp.
     */
    public function notifyInactiveDirector(int $userId, int $corporationId, PlayerClassification $classification): void
    {
        if (!$this->typeActive('inactive_director')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_inactive_director', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? '#' . $corporationId;

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'inactive_director', [
                'link'         => $this->playerLink($userId, $corporationId),
                'link_label'   => 'View player',
                'character_id' => $mainCharId,
                'description'  => "[CRITICAL] Director **{$mainName}** in **{$corpName}** is inactive for {$classification->days_inactive} days (threshold {$classification->threshold_days}d). Corp survival depends on active directors.",
                'fields'       => [
                    ['name' => 'Director', 'value' => $mainName, 'inline' => true],
                    ['name' => 'Days Inactive', 'value' => (string) $classification->days_inactive, 'inline' => true],
                    ['name' => 'Threshold', 'value' => $classification->threshold_days . 'd', 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * Somebody wrote a public note on an application — tell its handlers.
     *
     * Deliberately narrow. Joining a handler list is opting in to work an
     * applicant, not to a broadcast, so this @-mentions only the handlers on
     * that application and **suppresses the webhook's role mention** — the
     * channel isn't the audience, the co-handlers are.
     *
     * Whoever wrote the note is never pinged about it, whether or not they are a
     * handler themselves. Private notes never reach here (see the caller) — a
     * private note is a recruiter thinking aloud, and pinging someone about text
     * they may not be able to read is worse than silence.
     *
     * Enable Webhooks and the type's own switch decide whether a new note pings
     * by itself. A ping somebody asked for goes out either way; the webhook
     * category still says where to.
     *
     * @param ?int $askedBy  who pressed Ping handlers, left out like the author
     * @return array{result:string, pinged:int}  result is sent, off, no_webhook, nobody or failed
     */
    public function notifyHandlerNote(Application $application, Note $note, ?int $askedBy = null): array
    {
        if ($askedBy === null && !($this->webhooksEnabled() && $this->typeActive('handler_note'))) {
            return ['result' => 'off', 'pinged' => 0];
        }

        $corporationId = (int) $application->corporation_id;
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_handler_note', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return ['result' => 'no_webhook', 'pinged' => 0];
        }

        // Whoever wrote the note need not be a handler, so a single handler is
        // still somebody to tell.
        $authorUserId = (int) $note->author_id;
        $recipients = $this->handlersOf($application, [$authorUserId, $askedBy]);
        if (empty($recipients)) {
            return ['result' => 'nobody', 'pinged' => 0];
        }

        $authorName = $this->userNamesFor([$authorUserId])[$authorUserId] ?? ('User #' . $authorUserId);
        // hr_manager_applications has no character_name column — read it off the
        // CharacterInfo relation, falling back to the resolver, exactly as the
        // other application notifications do. Reading a non-existent attribute
        // meant this always printed a bare character id.
        $applicant = $application->character->name
            ?? $this->characterName((int) $application->character_id);
        $excerpt    = trim(mb_substr((string) $note->content, 0, 500));
        if (mb_strlen((string) $note->content) > 500) {
            $excerpt .= '…';
        }

        return $this->pingHandlers($webhooks, $recipients, '**' . $authorName . '** added a note on the application for **' . $applicant . '**:' . "\n"
            . '> ' . str_replace("\n", "\n> ", $excerpt) . "\n"
            . $this->applicationLink($application->id));
    }

    /**
     * Ping the people handling an application that its status changed, all but
     * whoever changed it.
     *
     * Its own webhook category next to "status changed", which tells the
     * channel and pings nobody in particular.
     *
     * @param ?int $actorUserId who did it, null when it was the applicant
     * @param bool $undone      a director took back a change made by mistake
     * @return array{result:string, pinged:int}  result is sent, off, no_webhook, nobody or failed
     */
    public function notifyHandlerStatus(
        Application $application,
        string $oldStatus,
        string $newStatus,
        ?int $actorUserId = null,
        ?string $comment = null,
        bool $undone = false
    ): array {
        // These go to the channel without passing send(), which is where Enable
        // Webhooks is checked for everything else.
        if (!$this->webhooksEnabled() || !$this->typeActive('handler_status')) {
            return ['result' => 'off', 'pinged' => 0];
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation((int) $application->corporation_id)
            ->where('notify_handler_status', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return ['result' => 'no_webhook', 'pinged' => 0];
        }

        $recipients = $this->handlersOf($application, [$actorUserId]);
        if (empty($recipients)) {
            return ['result' => 'nobody', 'pinged' => 0];
        }

        $applicant = '**' . ($application->character->name ?? $this->characterName((int) $application->character_id)) . '**';
        $actor = $actorUserId ? '**' . ($this->userNamesFor([$actorUserId])[$actorUserId] ?? ('User #' . $actorUserId)) . '**' : null;
        $label = fn (string $status) => '**' . ucfirst(str_replace('_', ' ', $status)) . '**';

        if ($undone) {
            $says = ($actor ?? 'Somebody') . " undid a status change on the application for {$applicant}: "
                . $label($oldStatus) . ' is back to ' . $label($newStatus) . '.';
        } elseif ($actor !== null) {
            $says = "{$actor} moved the application for {$applicant} from " . $label($oldStatus) . ' to ' . $label($newStatus) . '.';
        } else {
            $says = "The application for {$applicant} went from " . $label($oldStatus) . ' to ' . $label($newStatus) . '.';
        }

        // The applicant writes the reason when they withdraw.
        $comment = trim((string) $comment);
        if ($comment !== '') {
            $short = mb_substr($comment, 0, 500) . (mb_strlen($comment) > 500 ? '…' : '');
            $says .= "\n> " . str_replace("\n", "\n> ", self::typed($short));
        }

        return $this->pingHandlers($webhooks, $recipients, $says . "\n" . $this->applicationLink($application->id));
    }

    /**
     * @param  array<int, ?int> $except accounts that know already
     * @return array<int, int> accounts handling this application
     */
    private function handlersOf(Application $application, array $except): array
    {
        return ApplicationHandler::where('application_id', $application->id)
            ->pluck('user_id')
            ->map(fn ($uid) => (int) $uid)
            ->filter(fn ($uid) => $uid > 0 && !in_array($uid, $except, true))
            ->unique()->values()->all();
    }

    /**
     * Post to each webhook with the handlers mentioned in front. The channel's
     * role is left alone: the handlers are the audience, not the channel.
     *
     * @param  iterable<WebhookConfiguration> $webhooks
     * @param  array<int, int>                $recipients
     * @return array{result:string, pinged:int}
     */
    private function pingHandlers(iterable $webhooks, array $recipients, string $says): array
    {
        // Somebody without a linked Discord is named instead, so the message
        // still says who it is for.
        $connector = app(SeatConnectorService::class);
        $connectorUp = $connector->isAvailable();
        $names = $this->userNamesFor($recipients);

        $mentions = [];
        $named = [];
        $discordIds = [];
        foreach ($recipients as $uid) {
            $name = '**' . ($names[$uid] ?? ('User #' . $uid)) . '**';
            $named[] = $name;
            $identity = $connectorUp ? $connector->getIdentityForUser($uid) : [];
            if (!empty($identity['available']) && !empty($identity['connector_id'])) {
                $discordIds[] = (string) $identity['connector_id'];
                $mentions[] = '<@' . $identity['connector_id'] . '>';
            } else {
                $mentions[] = $name;
            }
        }
        $content = implode(' ', $mentions) . "\n" . $says;

        $delivered = false;
        foreach ($webhooks as $webhook) {
            try {
                if ($webhook->type === 'discord') {
                    // Content-only post: a mention inside an embed renders but
                    // never pings, and the ping IS the feature here.
                    $delivered = app(WebhookService::class)->sendDiscordContent($webhook, $content, $discordIds) || $delivered;
                } elseif ($webhook->type === 'slack') {
                    $delivered = app(WebhookService::class)->sendSlackWebhook($webhook, [
                        // A Discord mention means nothing on Slack, so everybody is named.
                        'text' => WebhookService::forSlack(implode(' ', $named) . "\n" . $says),
                    ]) || $delivered;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[HR Manager] handler ping failed: ' . $e->getMessage());
            }
        }

        return $delivered
            ? ['result' => 'sent', 'pinged' => count($recipients)]
            : ['result' => 'failed', 'pinged' => 0];
    }

    /**
     * A director who IS still logging in but has no corp wallet activity
     * attributed to them over the attribution window. Deliberately says nothing
     * about inactivity: this used to reuse the inactive-director alert, which
     * reported "inactive for 0 days" because days_inactive is 0 on this path by
     * definition. Its own category (default off) so it can be routed to a
     * finance channel and silenced independently of the real inactivity alert.
     *
     * @param int $months The attribution window this was measured over.
     */
    public function notifySilentWalletDirector(int $userId, int $corporationId, int $months = 3): void
    {
        if (!$this->typeActive('silent_wallet_director')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_silent_wallet_director', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? '#' . $corporationId;

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'silent_wallet_director', [
                'link'         => $this->playerLink($userId, $corporationId),
                'link_label'   => 'View player',
                'character_id' => $mainCharId,
                'description'  => "Director **{$mainName}** in **{$corpName}** is still logging in, but has no corp wallet activity attributed to them in the last {$months} months. Worth a look if they are meant to be handling corp finances.",
                'fields'       => [
                    ['name' => 'Director', 'value' => $mainName, 'inline' => true],
                    ['name' => 'Window', 'value' => $months . ' months', 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * A member just crossed into the classifier's **dead-weight** bucket — long
     * inactive with no offsetting engagement. Fires once on the transition to
     * every webhook with notify_dead_weight enabled for the corp. A dead-weight
     * *director* is instead covered by the more specific inactive-director
     * critical alert, so the caller skips this one for them (no double-ping).
     */
    public function notifyDeadWeight(int $userId, int $corporationId, PlayerClassification $classification): void
    {
        if (!$this->typeActive('dead_weight')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_dead_weight', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? '#' . $corporationId;

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'dead_weight', [
                'link'         => $this->playerLink($userId, $corporationId),
                'link_label'   => 'View player',
                'character_id' => $mainCharId,
                'description'  => "**{$mainName}** in **{$corpName}** has dropped to **dead weight** — inactive {$classification->days_inactive} days (threshold {$classification->threshold_days}d) with no offsetting engagement. A candidate for an LOA check-in or a purge review.",
                'fields'       => [
                    ['name' => 'Member', 'value' => $mainName, 'inline' => true],
                    ['name' => 'Days Inactive', 'value' => (string) $classification->days_inactive, 'inline' => true],
                    ['name' => 'Threshold', 'value' => $classification->threshold_days . 'd', 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * Purge milestone notification (T-7d / T-3d / T-48h / T-0). The T-48h
     * notification is the headline — it lists every in-corp character on
     * the account so a human can act before the deadline.
     */
    public function notifyPurgeReminder(PlayerStatus $status, string $milestone, array $charactersInCorp): void
    {
        if (!$this->typeActive('purge_reminder')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($status->corporation_id)
            ->where('notify_purge_reminder', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $userId = $status->user_id;
        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);
        $corpName = CorporationInfo::where('corporation_id', $status->corporation_id)->value('name') ?? '#' . $status->corporation_id;
        $scheduledAt = $status->purge_scheduled_for?->format('Y-m-d') ?? 'unscheduled';

        $milestoneLabel = match ($milestone) {
            't7'  => 'T-7 days',
            't3'  => 'T-3 days',
            't48' => 'T-48 hours',
            't0'  => 'TODAY (T-0)',
            default => $milestone,
        };

        $charsField = empty($charactersInCorp)
            ? 'No characters currently in corp.'
            : implode(', ', array_map(fn($c) => $c['name'], $charactersInCorp));

        // Pull consolidated in-game title/role snapshot across all of
        // this user's alts in the corp so the message lists exactly
        // what the operator needs to strip in the corp management
        // window. EVE applies a 24-hour cooldown on role removal, so
        // the T-48h milestone is the latest reasonable moment to start.
        $charIds = array_map(fn($c) => (int) ($c['character_id'] ?? 0), $charactersInCorp);
        $charIds = array_values(array_filter($charIds));
        $titleSnapshot = !empty($charIds)
            ? app(CharacterTitleService::class)->snapshotForUser($charIds, (int) $status->corporation_id)
            : ['titles' => [], 'roles' => [], 'has_anything' => false];

        $highImpactRoles = array_values(array_intersect($titleSnapshot['roles'], [
            'Director', 'Personnel_Manager', 'Accountant',
            'Junior_Accountant', 'Diplomat', 'Security_Officer',
        ]));
        $rolesField = empty($highImpactRoles)
            ? 'No high-impact in-game roles detected.'
            : implode(', ', array_map(fn($r) => str_replace('_', ' ', $r), $highImpactRoles));
        $titlesField = empty($titleSnapshot['titles'])
            ? 'No in-game titles detected.'
            : implode(', ', array_map(fn($t) => $t['name'], $titleSnapshot['titles']));

        // Per-character strip list. EVE kicks + strips roles ONE CHARACTER at a
        // time, so list each alt's own roles/titles, not just the account
        // aggregate above. (Discord field values cap at 1024 chars.)
        $charNames = [];
        foreach ($charactersInCorp as $c) {
            $charNames[(int) ($c['character_id'] ?? 0)] = $c['name'] ?? ('#' . ($c['character_id'] ?? 0));
        }
        $perCharLines = [];
        foreach ($titleSnapshot['by_character'] ?? [] as $cid => $snap) {
            $bits = [];
            if (!empty($snap['roles'])) {
                $bits[] = implode(', ', array_map(fn($r) => str_replace('_', ' ', $r), $snap['roles']));
            }
            if (!empty($snap['titles'])) {
                $bits[] = 'titles: ' . implode(', ', array_map(fn($t) => $t['name'], $snap['titles']));
            }
            if (!empty($bits)) {
                $perCharLines[] = '**' . ($charNames[(int) $cid] ?? ('#' . $cid)) . '**: ' . implode(' | ', $bits);
            }
        }
        $perCharField = mb_substr(implode("\n", $perCharLines), 0, 1024);

        // Cooldown reminder is loudest at T-48h (latest moment to start
        // stripping for the 24h removal cooldown to clear before T-0).
        // Quiet at T-7/T-3 (still informational), repeated at T-0.
        $cooldownLine = match ($milestone) {
            't48'   => " [ROLE STRIP] EVE applies a 24-hour cooldown on in-game role removal. Strip titles and roles within the next 24h or they will still be effective at kick time.",
            't0'    => " [ROLE STRIP] Verify all in-game titles and roles have been removed before the kick. Anything stripped less than 24h ago is still active.",
            default => '',
        };

        $description = match ($milestone) {
            't48'   => "[T-48h] **{$mainName}** is scheduled for purge on {$scheduledAt}. In-game kick required within 48h.{$cooldownLine}",
            't0'    => "[TODAY] **{$mainName}** purge day. Execute the in-game kick.{$cooldownLine}",
            default => "[{$milestoneLabel}] **{$mainName}** is scheduled for purge on {$scheduledAt}.{$cooldownLine}",
        };

        $fields = [
            ['name' => 'Player', 'value' => $mainName, 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
            ['name' => 'Scheduled', 'value' => $scheduledAt, 'inline' => true],
            ['name' => 'Characters in corp', 'value' => $charsField, 'inline' => false],
        ];

        // Only attach title/role fields when at least one milestone
        // actually needs the operator to act on them (T-48h / T-0) AND
        // the snapshot found something. Keeps T-7/T-3 messages tight.
        if (in_array($milestone, ['t48', 't0'], true) && $titleSnapshot['has_anything']) {
            $fields[] = ['name' => 'High-impact roles to strip', 'value' => $rolesField, 'inline' => false];
            $fields[] = ['name' => 'In-game titles to strip',   'value' => $titlesField, 'inline' => false];
            if (!empty($perCharLines)) {
                $fields[] = ['name' => 'Per character (kick + strip each individually)', 'value' => $perCharField, 'inline' => false];
            }
        }

        $fields[] = ['name' => 'Reason', 'value' => $status->reason ?: '-', 'inline' => false];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'purge_reminder', [
                'link'         => $this->playerLink($status->user_id, $status->corporation_id),
                'link_label'   => 'View player',
                'character_id' => $mainCharId,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Fire the moment a director changes a player's HR status: marks them
     * on LOA, marks them for purge, or clears the status (LOA ended / purge
     * cancelled). Immediate (called inline from the action), so the team
     * hears about it within the request, not on a cron. Each event routes to
     * its OWN webhook category (notify_loa_marked / notify_marked_for_purge /
     * notify_status_cleared) so an operator can point a leadership channel at
     * purge alone without also getting LOA/cleared noise.
     *
     * A marked-for-purge event additionally has a SEPARATE personal category,
     * notify_purge_personal: the same purge notice delivered to a member-facing
     * channel that @-mentions the flagged player directly (instead of the role)
     * so the affected person themselves is nudged. The two are independent — a
     * webhook can carry the leadership alert, the personal notice, or both.
     *
     * @param string $event one of: loa_marked, marked_for_purge, status_cleared
     */
    public function notifyPlayerStatusChange(PlayerStatus $status, string $event, ?int $actorUserId = null): void
    {
        $typeKey = match ($event) {
            'loa_marked', 'marked_for_purge', 'status_cleared' => $event,
            default => null,
        };
        if ($typeKey === null || !$this->typeActive($typeKey)) {
            return;
        }

        $notifyColumn = 'notify_' . $typeKey;

        // General (role-pinged) recipients for this event.
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($status->corporation_id)
            ->where($notifyColumn, true)
            ->get();

        // Personal purge-notice recipients — @-mention the player instead of
        // the role. Only marked_for_purge has a personal form; skipped for
        // LOA / cleared.
        $personalWebhooks = $event === 'marked_for_purge'
            ? WebhookConfiguration::enabled()
                ->forCorporation($status->corporation_id)
                ->where('notify_purge_personal', true)
                ->get()
            : collect();

        if ($webhooks->isEmpty() && $personalWebhooks->isEmpty()) {
            return;
        }

        $userId = (int) $status->user_id;
        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);
        $corpName = CorporationInfo::where('corporation_id', $status->corporation_id)->value('name') ?? ('#' . $status->corporation_id);
        $actorName = null;
        if ($actorUserId) {
            $actorMainId = $this->mainCharacterIdFor((int) $actorUserId);
            $actorName = $actorMainId ? $this->characterName((int) $actorMainId) : ('User #' . $actorUserId);
        }

        $loaUntil = $status->loa_until?->format('Y-m-d');
        $purgeOn  = $status->purge_scheduled_for?->format('Y-m-d');
        $playerLink = $this->playerLink($status->user_id, $status->corporation_id);

        // ── General, leadership-facing alert (role ping) ────────────────────
        if ($webhooks->isNotEmpty()) {
            $description = match ($event) {
                'loa_marked'       => "[LOA] **{$mainName}** is now on leave of absence" . ($loaUntil ? " until **{$loaUntil}**" : '') . ". The activity classifier will hold them as active while on LOA.",
                'marked_for_purge' => "[PURGE SCHEDULED] **{$mainName}** has been marked for purge" . ($purgeOn ? ", scheduled for **{$purgeOn}**" : ' (no date set)') . ". Purge reminders will follow as the date nears.",
                'status_cleared'   => "[STATUS CLEARED] **{$mainName}**'s LOA / purge status has been cleared. They're back to normal classification.",
                default            => "[STATUS] **{$mainName}**'s player status changed.",
            };

            $fields = [
                ['name' => 'Player', 'value' => $mainName, 'inline' => true],
                ['name' => 'Corp',   'value' => $corpName, 'inline' => true],
            ];
            if ($event === 'loa_marked' && $loaUntil) {
                $fields[] = ['name' => 'LOA until', 'value' => $loaUntil, 'inline' => true];
            }
            if ($event === 'marked_for_purge') {
                $fields[] = ['name' => 'Scheduled', 'value' => $purgeOn ?: 'unscheduled', 'inline' => true];
            }
            if ($actorName) {
                $fields[] = ['name' => 'By', 'value' => $actorName, 'inline' => true];
            }
            $fields[] = ['name' => 'Reason', 'value' => $status->reason ?: '-', 'inline' => false];

            foreach ($webhooks as $webhook) {
                $this->send($webhook, 'player_status_' . $event, [
                    'link'         => $playerLink,
                    'link_label'   => 'View player',
                    'character_id' => $mainCharId,
                    'description'  => $description,
                    'fields'       => $fields,
                ]);
            }
        }

        // ── Personal purge notice (member-facing, @-mentions the player) ────
        if ($personalWebhooks->isNotEmpty()) {
            // Resolve the flagged player's Discord identity for the @-mention.
            // Requires seat-connector AND the player having linked Discord;
            // either being absent just means the notice still posts, without a
            // ping — not an error.
            $mentionUserId = null;
            $connector = app(SeatConnectorService::class);
            if ($connector->isAvailable()) {
                $identity = $connector->getIdentityForUser($userId);
                if (!empty($identity['available']) && !empty($identity['connector_id'])) {
                    $mentionUserId = (string) $identity['connector_id'];
                }
            }

            $personalDescription = "[PURGE NOTICE] You have been marked for removal from **{$corpName}**"
                . ($purgeOn ? ", scheduled for **{$purgeOn}**" : '')
                . ". If you believe this is a mistake or need to arrange a leave of absence, speak to your directors as soon as possible.";

            // Lighter, player-facing fields — no "By" (don't name the acting
            // director in a member channel) and no internal HR deep link (a
            // regular member can't open director-gated pages).
            $personalFields = [
                ['name' => 'Player',    'value' => $mainName, 'inline' => true],
                ['name' => 'Corp',      'value' => $corpName, 'inline' => true],
                ['name' => 'Scheduled', 'value' => $purgeOn ?: 'unscheduled', 'inline' => true],
                ['name' => 'Reason',    'value' => $status->reason ?: '-', 'inline' => false],
            ];

            foreach ($personalWebhooks as $webhook) {
                $this->send($webhook, 'purge_personal_notice', [
                    'character_id' => $mainCharId,
                    'description'  => $personalDescription,
                    'fields'       => $personalFields,
                ], $mentionUserId, true);
            }
        }
    }

    /**
     * A known person joined the corp: an existing member's alt, or someone with
     * a valid application. The message names the main, and for an alt who
     * invited it or that nobody is on record for it. Routes to
     * notify_member_joined.
     *
     * @param string $type 'known_alt' | 'alt_no_request' | 'applied'
     * @param array{how: string, by_user_id: ?int, by_character_id: ?int, at: ?\Carbon\Carbon}|null $invite from AltJoinService::onRecord()
     */
    public function notifyMemberJoined(int $corporationId, int $characterId, string $type, ?int $mainCharacterId = null, ?array $invite = null): void
    {
        if (!$this->typeActive('member_joined')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_member_joined', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $mainName = ($mainCharacterId && $mainCharacterId !== $characterId) ? $this->characterName($mainCharacterId) : null;

        $unrequested = $type === 'alt_no_request';
        if ($unrequested) {
            $description = "[ALT WITHOUT A REQUEST] **{$charName}** joined **{$corpName}**" . ($mainName ? ", an alt of **{$mainName}** (an existing member)" : ', on the account of an existing member')
                . '. Nobody is on record as inviting it. If you did, or know who did, please put it on record on Alt Invites.';
        } elseif ($type === 'known_alt' && $mainName) {
            $description = "[MEMBER JOINED] **{$charName}** joined **{$corpName}**, an alt of **{$mainName}** (an existing member).";
        } elseif ($mainName) {
            $description = "[MEMBER JOINED] **{$charName}** joined **{$corpName}** (applied; account main: **{$mainName}**).";
        } else {
            $description = "[MEMBER JOINED] **{$charName}** joined **{$corpName}** (applied).";
        }

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Main', 'value' => $mainName ?: $charName, 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
            ['name' => 'Route', 'value' => $type === 'applied' ? 'Valid application' : 'Alt of a current member', 'inline' => false],
        ];
        if ($invite !== null) {
            $fields[] = ['name' => 'Invite', 'value' => $this->inviteText($invite), 'inline' => false];
        }

        foreach ($webhooks as $webhook) {
            $message = [
                'link'         => $unrequested ? $this->altRequestsLink() : $this->memberLink($characterId),
                'link_label'   => $unrequested ? 'Open alt invites' : 'View character',
                'character_id' => $mainCharacterId ?: $characterId,
                'description'  => $description,
                'fields'       => $fields,
            ];
            if ($unrequested) {
                $this->send($webhook, 'alt_unrequested', $message);
            } else {
                $this->send($webhook, 'member_joined', $message);
            }
        }
    }

    /** What is on record about an alt's invite, in a few words. */
    private function inviteText(array $invite): string
    {
        $by = $invite['by_character_id']
            ? $this->characterName((int) $invite['by_character_id'])
            : ($invite['by_user_id'] ? ($this->userNamesFor([$invite['by_user_id']])[(int) $invite['by_user_id']] ?? 'somebody') : 'somebody');
        $on = $invite['at'] ? ' on ' . $invite['at']->format('j M Y H:i') . ' EVE' : '';

        return match ($invite['how']) {
            AltJoinService::INVITED   => "Sent by {$by}{$on}",
            AltJoinService::ACCEPTED  => "Its application was accepted by {$by}{$on}",
            AltJoinService::ASKED     => "Asked for{$on}, but nobody marked the invite as sent",
            AltJoinService::DECLINED  => "Declined by {$by}{$on}",
            AltJoinService::WITHDRAWN => "The member withdrew their request{$on}",
            default                   => 'No alt request for this character',
        };
    }

    /**
     * A NEW person joined the corp with no valid application — the security
     * flag. Forward-only (current members are never flagged). Routes to
     * notify_join_no_application.
     */
    public function notifyJoinNoApplication(int $corporationId, int $characterId, ?int $mainCharacterId = null): void
    {
        if (!$this->typeActive('join_no_application')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_join_no_application', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $mainName = ($mainCharacterId && $mainCharacterId !== $characterId) ? $this->characterName($mainCharacterId) : null;

        $description = "[NO APPLICATION] **{$charName}** joined **{$corpName}** with **no valid HR application**"
            . ($mainName ? " (account main: **{$mainName}**)" : '')
            . '. Verify this join was expected.';

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
        ];
        if ($mainName) {
            $fields[] = ['name' => 'Account main', 'value' => $mainName, 'inline' => true];
        }
        $fields[] = ['name' => 'zKillboard', 'value' => "https://zkillboard.com/character/{$characterId}/", 'inline' => false];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'join_no_application', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * A NEW member joined who is not linked to any SeAT account (no refresh
     * token) — no ESI data, no assessment, no visibility. Forward-only; the flag
     * clears automatically once they register. Routes to notify_member_unregistered.
     */
    public function notifyMemberUnregistered(int $corporationId, int $characterId): void
    {
        if (!$this->typeActive('member_unregistered')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_member_unregistered', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);

        $description = "[UNREGISTERED] **{$charName}** joined **{$corpName}** but is **not registered in SeAT** — no token, no visibility. Ask them to add the character to SeAT; this clears automatically once they do.";

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
            ['name' => 'zKillboard', 'value' => "https://zkillboard.com/character/{$characterId}/", 'inline' => false],
        ];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'member_unregistered', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Security alert: a new application registered a character that's on the
     * blacklist or flagged in the intel database (matched across the whole
     * applying account). Gated by the per-webhook notify_flagged_applicant
     * toggle so operators can route it to a leadership channel.
     *
     * @param \Illuminate\Support\Collection  $blacklistHits  active blacklist WatchlistEntry rows
     * @param array<int,int>     $intelCharIds
     * @param array<int,string>  $charNames       character_id => name
     */
    public function notifyFlaggedApplicant(Application $application, string $mainName, $blacklistHits, array $intelCharIds, array $charNames, int $autoFlaggedCount): void
    {
        if (!$this->typeActive('flagged_applicant')) {
            return;
        }

        $corporationId = (int) $application->corporation_id;
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_flagged_applicant', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $blNames = $blacklistHits
            ->map(fn ($e) => ($charNames[(int) $e->character_id] ?? ('Character #' . $e->character_id))
                . ($e->reason ? ' — ' . $e->reason : ''))
            ->all();
        $intelNames = array_map(fn ($c) => $charNames[$c] ?? ('Character #' . $c), $intelCharIds);

        $parts = [];
        if (!empty($blNames)) {
            $parts[] = 'on the **blacklist**';
        }
        if (!empty($intelNames)) {
            $parts[] = 'flagged in **intel**';
        }
        $description = "[SECURITY] Application **#{$application->id}** from **{$mainName}** registered a character " . implode(' / ', $parts) . '.';
        if ($autoFlaggedCount > 0) {
            $description .= " {$autoFlaggedCount} other character(s) on the account were auto-flagged.";
        }

        $fields = [
            ['name' => 'Applicant (main)', 'value' => $mainName, 'inline' => true],
            ['name' => 'Application', 'value' => '#' . $application->id, 'inline' => true],
        ];
        if (!empty($blNames)) {
            $fields[] = ['name' => 'On the blacklist', 'value' => implode("\n", $blNames), 'inline' => false];
        }
        if (!empty($intelNames)) {
            $fields[] = ['name' => 'Flagged in intel', 'value' => implode(', ', $intelNames), 'inline' => false];
        }

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'flagged_applicant', [
                'link'         => $this->applicationLink($application->id),
                'link_label'   => 'View application',
                'character_id' => (int) $application->character_id,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * A director accepted an applicant DESPITE an active blacklist match — the
     * "special conditions" override on the acceptance guard. Routes to the same
     * webhooks as the flagged-applicant security category (and rides its master
     * switch), so the security channel always hears about a blacklist bypass:
     * no silent overrides.
     */
    public function notifyBlacklistOverride(Application $application, \HrManager\Models\WatchlistEntry $entry, string $reason, int $actorUserId): void
    {
        if (!$this->typeActive('flagged_applicant')) {
            return;
        }

        $corporationId = (int) $application->corporation_id;
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_flagged_applicant', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $applicantName = $this->characterName((int) $application->character_id);
        $flaggedName   = $entry->character_name ?: $this->characterName((int) $entry->character_id);
        $actorCharId   = $this->mainCharacterIdFor($actorUserId);
        $actorName     = $actorCharId ? $this->characterName($actorCharId) : ('User #' . $actorUserId);
        $corpName      = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $sev           = strtoupper($entry->severity);

        $description = "[SECURITY — BLACKLIST OVERRIDE] **{$actorName}** accepted **{$applicantName}** into **{$corpName}** despite an active {$sev} blacklist entry (on **{$flaggedName}**). Reason: {$reason}";

        $fields = [
            ['name' => 'Accepted',              'value' => $applicantName, 'inline' => true],
            ['name' => 'Approved by',           'value' => $actorName,     'inline' => true],
            ['name' => 'Application',            'value' => '#' . $application->id, 'inline' => true],
            ['name' => 'Blacklisted character', 'value' => $flaggedName,   'inline' => true],
            ['name' => 'Severity',              'value' => $sev,           'inline' => true],
            ['name' => 'Justification',         'value' => $reason,        'inline' => false],
        ];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'flagged_applicant', [
                'link'         => $this->applicationLink($application->id),
                'link_label'   => 'View application',
                'character_id' => (int) $application->character_id,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }

        // Audit trail: the security team was notified of a blacklist override.
        app(AuditService::class)->action('notification.blacklist_override', AuditService::CAT_NOTIFICATION, [
            'actor_user_id'      => $actorUserId,
            'actor_character_id' => $actorCharId ?: null,
            'actor_name'         => $actorName,
            'target_type'        => 'application',
            'target_id'          => (int) $application->id,
            'target_label'       => $applicantName,
            'corporation_id'     => $corporationId,
            'summary'            => 'Sent blacklist-override security notification',
            'context'            => ['severity' => $sev, 'flagged_character' => $flaggedName, 'webhooks' => $webhooks->count()],
        ]);
    }

    /**
     * A character left the corp. Routes to notify_member_left, noting whether
     * the account still has another character in the corp.
     */
    /**
     * A survey has opened. Meant for a channel members read, so it says what
     * the survey is and where to answer, and nothing about who has answered.
     */
    public function notifySurveyOpened(\HrManager\Models\Survey $survey): void
    {
        if (!$this->typeActive('survey_opened')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($survey->corporation_id)
            ->where('notify_survey_opened', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $description = '**' . self::typed($survey->title) . '** is open.';
        if ($survey->intro) {
            $description .= "\n\n" . \Illuminate\Support\Str::limit($survey->intro, 600);
        }
        $fields = [
            ['name' => 'Answers', 'value' => $survey->anonymous ? 'Anonymous' : 'With your name', 'inline' => true],
        ];
        if ($survey->closes_at) {
            $fields[] = ['name' => 'Closes', 'value' => $survey->closes_at->format('j M Y H:i') . ' EVE', 'inline' => true];
        }

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'survey_opened', [
                'link'        => $this->surveyAnswerLink($survey->id),
                'link_label'  => 'Answer the survey',
                'description' => $description,
                'fields'      => $fields,
            ]);
        }
    }

    /**
     * A survey closes soon: for the members who were told that it opened.
     *
     * @return bool whether a webhook took it
     */
    public function notifySurveyClosing(\HrManager\Models\Survey $survey): bool
    {
        if (!$this->typeActive('survey_opened') || !$this->webhooksEnabled()) {
            return false;
        }

        $told = false;
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($survey->corporation_id)
            ->where('notify_survey_opened', true)
            ->get();
        foreach ($webhooks as $webhook) {
            $told = $this->send($webhook, 'survey_closing', [
                'link'        => $this->surveyAnswerLink($survey->id),
                'link_label'  => 'Answer the survey',
                'description' => '**' . self::typed($survey->title) . '** closes soon. If you have not answered yet, now is the time.',
                'fields'      => [
                    ['name' => 'Closes', 'value' => $survey->closes_at->format('j M Y H:i') . ' EVE', 'inline' => true],
                ],
            ]) || $told;
        }

        return $told;
    }

    /** A survey has closed: for directors, with the turnout and a link to the results. */
    public function notifySurveyClosed(\HrManager\Models\Survey $survey, int $responses, int $roster): void
    {
        if (!$this->typeActive('survey_closed')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($survey->corporation_id)
            ->where('notify_survey_closed', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $turnout = $roster > 0 ? " ({$responses} of {$roster} members)" : '';
        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'survey_closed', [
                'link'        => $this->surveyResultsLink($survey->id),
                'link_label'  => 'See the results',
                'description' => '**' . self::typed($survey->title) . "** has closed with {$responses} " . ($responses === 1 ? 'answer' : 'answers') . "{$turnout}.",
            ]);
        }
    }

    /** Whether a new post for them in this corporation would reach a channel. */
    public function boardPostsHeard(int $corporationId, string $audience = BoardService::MEMBERS): bool
    {
        return $this->typeActive(self::POST_TYPES[$audience]) && $this->webhooksEnabled()
            && $this->boardWebhooks($corporationId, $audience)->isNotEmpty();
    }

    /**
     * A new post, for the members or for the recruiters.
     *
     * @return bool whether a webhook took it
     */
    public function notifyBoardPost(\HrManager\Models\BoardPost $post, ?string $writer): bool
    {
        $type = self::POST_TYPES[$post->audience];
        // More people read a channel than are in a squad.
        if ($post->squads_only || !$this->typeActive($type)) {
            return false;
        }
        $forMembers = $post->audience === BoardService::MEMBERS;

        $told = false;
        foreach ($this->boardWebhooks($post->corporation_id, $post->audience) as $webhook) {
            $told = $this->send($webhook, $type, [
                'link'        => $forMembers ? $this->boardLink($post->corporation_id) : $this->dashboardLink(),
                'link_label'  => $forMembers ? 'Read it on My Corp' : 'Read it on the HR Dashboard',
                'description' => '**' . self::typed($post->title) . "**\n\n" . self::typedWithLinks($post->excerpt(self::POST_SHOWN)),
                'fields'      => $writer === null ? [] : [['name' => 'Posted by', 'value' => self::typed($writer), 'inline' => true]],
            ]) || $told;
        }

        return $told;
    }

    /** How much of a post a message shows. The rest is one click away. */
    private const POST_SHOWN = 400;

    /** Two categories, so what recruiters are told never lands in a channel members read. */
    private const POST_TYPES = [BoardService::MEMBERS => 'board_post', BoardService::RECRUITERS => 'recruiter_post'];

    private function boardWebhooks(int $corporationId, string $audience)
    {
        return WebhookConfiguration::enabled()->forCorporation($corporationId)->where('notify_' . self::POST_TYPES[$audience], true)->get();
    }

    /**
     * A member sent a report, or added to one.
     *
     * A channel is read by more people than an incident is for, so its message
     * says that there is one and nothing else: not who, not about whom, not what.
     */
    public function notifyReport(\HrManager\Models\Report $report, string $reporter, bool $followUp): void
    {
        $type = $report->kind . '_reported';
        if (!$this->typeActive($type)) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($report->corporation_id)
            ->where('notify_' . $type, true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        if ($report->isIncident()) {
            $description = $followUp
                ? 'A member added something to an HR incident they reported.'
                : 'A member reported an HR incident.';
            $description .= ' Whoever handles incidents can read it in HR Manager.';
        } else {
            $technical = $report->kind === \HrManager\Models\Report::KIND_TECHNICAL;
            $did = $followUp
                ? 'added to their ' . ($technical ? 'technical issue' : 'issue')
                : 'reported ' . ($technical ? 'a technical issue' : 'an issue');
            $description = '**' . self::typed($reporter) . '** ' . $did
                . ': ' . self::typed($report->subject);
        }

        foreach ($webhooks as $webhook) {
            $this->send($webhook, $type, [
                'link'        => $this->reportLink($report->id),
                'link_label'  => 'Open the report',
                'description' => $description,
            ]);
        }
    }

    /**
     * Somebody in HR answered a report, closed it, or opened it again. For the
     * others who handle them, so nobody works on one that is taken care of. The
     * answer and the reason stay in HR Manager, and an incident names nobody.
     *
     * @param string $what answered, closed or reopened
     */
    public function notifyReportHandled(\HrManager\Models\Report $report, string $what, string $handler, string $reporter): void
    {
        $type = $report->kind . '_reported';
        if (!$this->typeActive($type)) {
            return;
        }

        $description = $report->isIncident()
            ? "An HR incident report was {$what}. Whoever handles incidents can read it in HR Manager."
            : '**' . self::typed($handler) . "** {$what} the "
                . ($report->kind === \HrManager\Models\Report::KIND_TECHNICAL ? 'technical issue' : 'issue')
                . ' **' . self::typed($reporter) . '** reported: ' . self::typed($report->subject);

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($report->corporation_id)
            ->where('notify_' . $type, true)
            ->get();
        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'report_' . $what, [
                'link'        => $this->reportLink($report->id),
                'link_label'  => 'Open the report',
                'description' => $description,
            ], null, self::QUIET);
        }
    }

    /** Good to know, with nothing left to do: posted without pinging the webhook's role. */
    private const QUIET = true;

    /** A member asked for a character of theirs to be invited. */
    public function notifyAltRequested(\HrManager\Models\AltRequest $request, string $main, string $alt): void
    {
        $this->sendAltInvite($request, 'alt_requested', "**{$main}** asks for a corp invite for their alt **{$alt}**.");
    }

    /** Somebody sent the invite, so nobody else needs to. */
    public function notifyAltInvited(\HrManager\Models\AltRequest $request, string $handler, string $main, string $alt): void
    {
        $this->sendAltInvite($request, 'alt_invited', "**{$handler}** sent the corp invite for **{$alt}**, an alt of **{$main}**.");
    }

    /** HR said no. The reason is the member's to read, on My Corp. */
    public function notifyAltDeclined(\HrManager\Models\AltRequest $request, string $handler, string $main, string $alt): void
    {
        $this->sendAltInvite($request, 'alt_declined', "**{$handler}** declined a corp invite for **{$alt}**, an alt of **{$main}**.", self::QUIET);
    }

    public function notifyAltWithdrawn(\HrManager\Models\AltRequest $request, string $main, string $alt): void
    {
        $this->sendAltInvite($request, 'alt_withdrawn', "**{$main}** no longer asks for a corp invite for their alt **{$alt}**.", self::QUIET);
    }

    /** All of them go where the request went: whoever saw it asked for hears what became of it. */
    private function sendAltInvite(\HrManager\Models\AltRequest $request, string $event, string $description, bool $quiet = false): void
    {
        if (!$this->typeActive('alt_requested')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($request->corporation_id)
            ->where('notify_alt_requested', true)
            ->get();
        foreach ($webhooks as $webhook) {
            $this->send($webhook, $event, [
                'link'         => $this->altRequestsLink(),
                'link_label'   => 'Open alt invites',
                'character_id' => $request->character_id,
                'description'  => $description,
            ], null, $quiet);
        }
    }

    /**
     * Leave a member asks for, and what becomes of it. The reason is for whoever
     * decides, on the page: a channel has more readers than that.
     *
     * Two kinds of webhook care when a leave begins or ends: the ones that take
     * leave requests, and the ones that take players going on LOA or having
     * their status cleared, which know nothing of the request. One that takes
     * both hears it once.
     *
     * @param ?string $told a type whose webhooks have had their own message about this
     */
    public function notifyLeave(\HrManager\Models\Leave $leave, string $event, string $member, string $handler, ?string $told = null): void
    {
        $member = self::typed($member);
        $handler = self::typed($handler);
        $from = $leave->starts_on->format('j M Y');
        $to = $leave->ends_on?->format('j M Y');
        $dates = "from **{$from}** to **{$to}**";
        $until = $to === null ? 'without an end date' : "until **{$to}**";
        $says = match ($event) {
            'leave_asked'     => "**{$member}** asks for leave {$dates}, " . $leave->days() . ' ' . ($leave->days() === 1 ? 'day' : 'days') . '.',
            'leave_approved'  => "**{$handler}** approved leave for **{$member}** {$dates}.",
            'leave_declined'  => "**{$handler}** declined leave for **{$member}** {$dates}.",
            'leave_withdrawn' => "**{$member}** no longer wants leave {$dates}.",
            'leave_cancelled' => "**{$handler}** took back the leave of **{$member}** {$dates}.",
            'leave_started'   => "**{$member}** is on leave {$until}. Being away does not count against them until then.",
            'leave_over'      => "The leave of **{$member}** ended on **{$to}**. Inactivity counts again from today.",
            'leave_back'      => "**{$member}** is back from leave. It would have run {$until}.",
            'leave_stopped'   => "**{$handler}** ended the leave of **{$member}**. It would have run {$until}.",
            'leave_lapsed'    => "Nobody answered **{$member}**, who asked for leave {$dates}. The last day has passed.",
        };
        $alsoType = match ($event) {
            'leave_started'                             => 'loa_marked',
            'leave_over', 'leave_back', 'leave_stopped' => 'status_cleared',
            default                                     => null,
        };
        $takes = fn (WebhookConfiguration $webhook, ?string $type) => $type !== null
            && $this->typeActive($type) && $webhook->{'notify_' . $type};

        foreach (WebhookConfiguration::enabled()->forCorporation($leave->corporation_id)->get() as $webhook) {
            $forRequests = $takes($webhook, 'leave_requested');
            if ((!$forRequests && !$takes($webhook, $alsoType)) || $takes($webhook, $told)) {
                continue;
            }
            // Among the request messages only a new one asks somebody to do
            // something, so the rest leave the role alone. A webhook that only
            // hears of status changes keeps the mention those always had.
            $this->send($webhook, $event, [
                'link'         => $forRequests ? $this->leaveLink() : $this->playerLink($leave->user_id, $leave->corporation_id),
                'link_label'   => $forRequests ? 'Open leave requests' : 'View player',
                'character_id' => $leave->main_character_id,
                'description'  => $says,
            ], null, $forRequests && $event !== 'leave_asked');
        }
    }

    /** How many characters a message names before it says how many more there are. */
    private const PROPOSED_LISTED = 5;

    /**
     * Somebody proposed characters for the blacklist, or it was decided or taken
     * back. The reason stays on the page: a channel is no place to accuse
     * somebody, and until it is approved it is one person's opinion.
     */
    public function notifyBlacklistProposal(\HrManager\Models\BlacklistProposal $proposal, string $proposer, string $handler): void
    {
        if (!$this->typeActive('blacklist_proposed')) {
            return;
        }

        [$event, $names, $says] = match ($proposal->status) {
            \HrManager\Models\BlacklistProposal::STATUS_APPROVED => ['proposal_approved', $proposal->listed(),
                '**' . self::typed($handler) . '** approved what **' . self::typed($proposer) . '** proposed. On the blacklist now: %s.'],
            \HrManager\Models\BlacklistProposal::STATUS_DECLINED => ['proposal_declined', $proposal->proposed(),
                '**' . self::typed($handler) . '** declined what **' . self::typed($proposer) . '** proposed for the blacklist: %s.'],
            \HrManager\Models\BlacklistProposal::STATUS_WITHDRAWN => ['proposal_withdrawn', $proposal->proposed(),
                '**' . self::typed($proposer) . '** no longer proposes for the blacklist: %s.'],
            default => ['proposal_made', $proposal->proposed(),
                '**' . self::typed($proposer) . '** proposes for the blacklist, ' . $proposal->severity . ' severity: %s.'],
        };
        $listed = implode(', ', array_map(fn ($n) => '**' . self::typed($n) . '**', array_slice($names, 0, self::PROPOSED_LISTED)));
        if (count($names) > self::PROPOSED_LISTED) {
            $listed .= ' and ' . (count($names) - self::PROPOSED_LISTED) . ' more';
        }

        // One for every corporation still belongs in the channel of whoever
        // made it, or it reaches nobody where each webhook has a corporation.
        $corporationId = $proposal->corporation_id
            ?? (\Illuminate\Support\Facades\DB::table('character_affiliations')->where('character_id', $proposal->main_character_id)->value('corporation_id') ?: null);
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId === null ? null : (int) $corporationId)
            ->where('notify_blacklist_proposed', true)
            ->get();
        foreach ($webhooks as $webhook) {
            $this->sendProposal($webhook, $event, $proposal, str_replace('%s', $listed, $says));
        }
    }

    /** Only a new one is a call to do something, so only that one mentions the role. */
    private function sendProposal(WebhookConfiguration $webhook, string $event, \HrManager\Models\BlacklistProposal $proposal, string $description): void
    {
        $this->send($webhook, $event, [
            'link'         => $this->proposalLink($proposal->id),
            'link_label'   => 'Open the proposal',
            'character_id' => array_key_first($proposal->proposed()),
            'description'  => $description,
        ], null, $event !== 'proposal_made');
    }

    /** How many transfers a message lists before it says how many more there are. */
    private const TRANSFERS_LISTED = 10;

    /** Whether messages about flagged ISK transfers can go out at all. */
    public function hostileTransfersOn(): bool
    {
        return $this->typeActive('hostile_transfer') && $this->webhooksEnabled();
    }

    /**
     * One person's newly flagged ISK transfers, to one webhook.
     *
     * @param  array<int, object> $flags
     * @return bool|null whether it was delivered, null when switched off in Settings
     */
    public function notifyHostileTransfers(WebhookConfiguration $webhook, int $corporationId, array $flags): ?bool
    {
        if (!$this->hostileTransfersOn()) {
            return null;
        }

        [$userId, $mainId] = $this->personBehind((int) $flags[0]->character_id);
        $count = count($flags);

        $lines = [];
        foreach (array_slice($flags, 0, self::TRANSFERS_LISTED) as $flag) {
            $lines[] = '• ' . $this->transferLine($flag, $mainId);
        }
        if ($count > self::TRANSFERS_LISTED) {
            $lines[] = 'and ' . ($count - self::TRANSFERS_LISTED) . ' more on their page.';
        }

        return $this->send($webhook, 'hostile_transfer', [
            'link'         => $this->playerLink($userId ?: null, $corporationId),
            'link_label'   => 'Open player',
            'character_id' => $mainId,
            'description'  => '**' . self::typed($this->characterName($mainId)) . '** has '
                . ($count === 1 ? 'a new flagged ISK transfer' : $count . ' new flagged ISK transfers') . ":\n"
                . implode("\n", $lines) . "\n\nA transfer on its own proves nothing.",
        ]);
    }

    /** @return array{0: int, 1: int} account and main character, or 0 and the character itself */
    private function personBehind(int $characterId): array
    {
        $userId = (int) \Illuminate\Support\Facades\DB::table('refresh_tokens')->where('character_id', $characterId)->value('user_id');
        $mainId = $userId ? (int) $this->mainCharacterIdFor($userId) : 0;

        return [$userId, $mainId ?: $characterId];
    }

    /** Whether messages about forbidden ships on contract can go out at all. */
    public function shipContractsOn(): bool
    {
        return $this->typeActive('ship_contract') && $this->webhooksEnabled();
    }

    /**
     * One person's newly flagged ship contracts, to one webhook, or the ones
     * flagged earlier that somebody has accepted now.
     *
     * @param  array<int, object> $flags
     * @return bool|null whether it was delivered, null when switched off in Settings
     */
    public function notifyShipContracts(WebhookConfiguration $webhook, int $corporationId, array $flags, bool $accepted = false): ?bool
    {
        if (!$this->shipContractsOn()) {
            return null;
        }

        [$userId, $mainId] = $this->personBehind((int) $flags[0]->character_id);
        $count = count($flags);

        $lines = [];
        foreach (array_slice($flags, 0, self::TRANSFERS_LISTED) as $flag) {
            $lines[] = '• ' . $this->shipContractLine($flag, $mainId);
        }
        if ($count > self::TRANSFERS_LISTED) {
            $lines[] = 'and ' . ($count - self::TRANSFERS_LISTED) . ' more on their page.';
        }

        $who = '**' . self::typed($this->characterName($mainId)) . '**';
        $what = $accepted
            ? 'Somebody accepted ' . ($count === 1 ? 'a contract' : $count . ' contracts') . " with a forbidden ship from {$who}"
            : $who . ' has ' . ($count === 1 ? 'a contract' : $count . ' contracts') . ' with a forbidden ship';

        return $this->send($webhook, $accepted ? 'ship_accepted' : 'ship_contract', [
            'link'         => $this->playerLink($userId ?: null, $corporationId),
            'link_label'   => 'Open player',
            'character_id' => $mainId,
            'description'  => $what . ":\n" . implode("\n", $lines),
        ]);
    }

    private function shipContractLine(object $flag, int $mainId): string
    {
        $ships = '**' . self::typed(\HrManager\Models\ShipFlag::shipList($flag->ships)) . '**';
        $other = $flag->counterparty_id ? '**' . self::typed($flag->counterparty_name ?: '#' . $flag->counterparty_id) . '**' : null;
        $isk   = fn ($amount) => (float) $amount > 0 ? number_format((float) $amount) . ' ISK' : 'nothing';
        $on    = fn ($date) => \Carbon\Carbon::parse($date)->format('j M H:i');

        if ($flag->kind === \HrManager\Models\ShipFlag::KIND_ACCEPTED) {
            $line = "Gave {$ships} for " . $isk($flag->price) . " on a contract from {$other}";
        } else {
            $line = $ships . ($flag->contract_type === 'auction'
                ? ' up for auction from ' . $isk($flag->price) . ((float) $flag->buyout > 0 ? ', buyout ' . $isk($flag->buyout) : '')
                : ' for ' . $isk($flag->price))
                . ($other ? ", offered to {$other}" : ', open to everybody');
        }
        if ($other && $flag->flagged_for === \HrManager\Models\ShipFlag::FOR_OUTSIDE) {
            $line .= ' (outside the alliance)';
        }

        $line .= ', ' . $on($flag->issued_at)
            . ((int) $flag->character_id !== $mainId ? ', by ' . self::typed($this->characterName((int) $flag->character_id)) : '')
            . ($flag->for_corporation ? ', in the name of their corp' : '');

        return $line . match (true) {
            $flag->kind === \HrManager\Models\ShipFlag::KIND_ACCEPTED   => '',
            $flag->state === \HrManager\Models\ShipFlag::SOLD           => '. Accepted' . ($flag->buyer_id ? ' by **' . self::typed($flag->buyer_name ?: '#' . $flag->buyer_id) . '**' : '')
                . ($flag->closed_at ? ' on ' . $on($flag->closed_at) : ''),
            $flag->state === \HrManager\Models\ShipFlag::OPEN           => '. Still up' . ($flag->expires_at ? ' until ' . $on($flag->expires_at) : ''),
            default                                                     => '. No longer up, nobody accepted it',
        };
    }

    private function transferLine(object $flag, int $mainId): string
    {
        $out = $flag->direction === \HrManager\Models\DonationFlag::DIRECTION_OUT;
        $who = self::typed($flag->counterparty_name ?: '#' . $flag->counterparty_id);

        if ($flag->flagged_for === \HrManager\Models\DonationFlag::FOR_OUTSIDE) {
            $why = 'outside the alliance';
        } else {
            $why = 'rated ' . \HrManager\Models\StandingEntry::palette((int) $flag->standing)['label'];
            if ($flag->via_type !== null && (int) $flag->via_id !== (int) $flag->counterparty_id) {
                $why .= ' through their ' . $flag->via_type;
            }
        }

        return ($out ? 'Sent' : 'Received') . ' **' . number_format((float) $flag->amount) . ' ISK** '
            . ($out ? 'to' : 'from') . " **{$who}** ({$why})"
            . ($flag->kind === \HrManager\Models\DonationFlag::KIND_TRADE ? ' in a direct trade' : '')
            . ((int) $flag->character_id !== $mainId ? ', on ' . self::typed($this->characterName((int) $flag->character_id)) : '')
            . ', ' . \Carbon\Carbon::parse($flag->occurred_at)->format('j M H:i')
            . ($flag->tier === \HrManager\Models\DonationFlag::TIER_NEUTRAL ? ', before they joined or join date unknown' : '');
    }

    private function proposalLink(int $id): ?string
    {
        try {
            return route('hr-manager.proposals.show', $id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function altRequestsLink(): ?string
    {
        try {
            return route('hr-manager.alt-requests.index');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function boardLink(int $corporationId): ?string
    {
        try {
            return route('hr-manager.my-corp.index', ['corp' => $corporationId, 'tab' => 'board']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function dashboardLink(): ?string
    {
        try {
            return route('hr-manager.dashboard');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function leaveLink(): ?string
    {
        try {
            return route('hr-manager.leave.index');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** What a member typed, so that it can neither ping anybody nor pose as a link. */
    private static function typed(string $text): string
    {
        $text = str_replace(['@', '<', '>'], ["@\u{200B}", '‹', '›'], $text);

        return (string) preg_replace('/([\\\\*_~`|\[\]])/u', '\\\\$1', $text);
    }

    /** The same, but web addresses stay whole: an escaped one leads nowhere. */
    private static function typedWithLinks(string $text): string
    {
        $parts = preg_split('~(https?://[^\s<>]+)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        return implode('', array_map(fn (int $i, string $part) => $i % 2 === 1 ? $part : self::typed($part), array_keys($parts), $parts));
    }

    private function reportLink(int $reportId): ?string
    {
        try {
            return route('hr-manager.reports.show', $reportId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function surveyAnswerLink(int $surveyId): ?string
    {
        try {
            return route('hr-manager.my-corp.survey', $surveyId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function surveyResultsLink(int $surveyId): ?string
    {
        try {
            return route('hr-manager.surveys.results', $surveyId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function notifyMemberLeft(int $corporationId, int $characterId, ?int $mainCharacterId = null, bool $playerStillPresent = false): void
    {
        if (!$this->typeActive('member_left')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_member_left', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $mainName = ($mainCharacterId && $mainCharacterId !== $characterId) ? $this->characterName($mainCharacterId) : null;

        if ($mainName && !$playerStillPresent) {
            $description = "[MEMBER LEFT] **{$charName}** left **{$corpName}** — this was **{$mainName}**'s last character in the corp.";
        } elseif ($mainName && $playerStillPresent) {
            $description = "[MEMBER LEFT] **{$charName}** left **{$corpName}** — an alt of **{$mainName}**, who still has characters in the corp.";
        } else {
            $description = "[MEMBER LEFT] **{$charName}** left **{$corpName}**.";
        }

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Main', 'value' => $mainName ?: $charName, 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
        ];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'member_left', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Departures HR could only find out about afterwards, in one message.
     *
     * They turn up together when a corp's member list had stopped updating, and
     * a message each would bury the channel under old news.
     *
     * @param array<int, array{character_id:int, left_at:?\Carbon\Carbon}> $departures
     */
    public function notifyMembersLeftEarlier(int $corporationId, array $departures): void
    {
        if ($departures === [] || !$this->typeActive('member_left')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_member_left', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $names    = app(NameResolutionService::class)->getCharacterNames(array_column($departures, 'character_id'));

        $lines = [];
        foreach (array_slice($departures, 0, 25) as $departure) {
            $name    = $names[$departure['character_id']] ?? ('#' . $departure['character_id']);
            $lines[] = '• ' . $name . ($departure['left_at'] ? ', ' . $departure['left_at']->toDateString() : '');
        }
        if (count($departures) > count($lines)) {
            $lines[] = '• and ' . (count($departures) - count($lines)) . ' more';
        }

        $count       = count($departures);
        $description = "[MEMBER LEFT] **{$count}** " . ($count === 1 ? 'character' : 'characters')
            . " left **{$corpName}** before HR could see it. Where there is a date, it comes from EVE's public records.\n\n"
            . implode("\n", $lines);

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'member_left', [
                'link'        => $this->corpHealthLink($corporationId),
                'link_label'  => 'Open Corp Health',
                'description' => $description,
                'fields'      => [
                    ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * CWM contribution-stalled notification. character-scoped (the upstream
     * event is per-character), with the character's user resolved for the
     * main-character portrait.
     */
    public function notifyWalletStalled(int $characterId, int $corporationId, string $reason, array $payload = []): void
    {
        if (!$this->typeActive('wallet_stalled')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_wallet_stalled', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'wallet_stalled', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => "[Wallet] **{$charName}** wallet contributions stalled. {$reason}",
                'fields'       => [
                    ['name' => 'Character', 'value' => $charName, 'inline' => true],
                    ['name' => 'Longest gap', 'value' => ($payload['longest_gap_months'] ?? '?') . 'mo', 'inline' => true],
                    ['name' => 'Last active', 'value' => $payload['last_active_period'] ?? 'unknown', 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * CWM tax-compliance-dropped notification — critical severity. Per-webhook
     * notify_wallet_compliance_dropped toggle.
     */
    public function notifyWalletComplianceDropped(int $characterId, int $corporationId, string $reason, array $payload = []): void
    {
        if (!$this->typeActive('wallet_compliance_dropped')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_wallet_compliance_dropped', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'wallet_compliance_dropped', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => "[CRITICAL] **{$charName}** tax compliance dropped. {$reason}",
                'fields'       => [
                    ['name' => 'Character', 'value' => $charName, 'inline' => true],
                    ['name' => 'Compliance %', 'value' => ($payload['compliance_pct'] ?? '?') . '%', 'inline' => true],
                    ['name' => 'Overdue cycles', 'value' => (string) ($payload['consecutive_overdue'] ?? '?'), 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * CWM milestone notification — positive event ("1B contributor club" etc).
     * Per-webhook notify_wallet_milestone toggle.
     */
    public function notifyWalletMilestone(int $characterId, int $corporationId, array $payload = []): void
    {
        if (!$this->typeActive('wallet_milestone')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_wallet_milestone', true)
            ->get();
        if ($webhooks->isEmpty()) {
            return;
        }

        $charName = $this->characterName($characterId);
        $milestoneIsk = $this->formatIsk($payload['milestone_isk'] ?? null);
        $lifetimeIsk  = $this->formatIsk($payload['lifetime_total'] ?? null);

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'wallet_milestone', [
                'link'         => $this->memberLink($characterId),
                'link_label'   => 'View character',
                'character_id' => $characterId,
                'description'  => "**{$charName}** reached a contribution milestone: {$milestoneIsk} ISK (lifetime {$lifetimeIsk} ISK)",
                'fields'       => [
                    ['name' => 'Character', 'value' => $charName, 'inline' => true],
                    ['name' => 'Milestone', 'value' => $milestoneIsk, 'inline' => true],
                    ['name' => 'Lifetime total', 'value' => $lifetimeIsk, 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * Fire a webhook on a new watchlist detection. Three detection
     * types each get a slightly different framing:
     *
     *   joined_managed_corp     -> "blacklisted char joined our corp"
     *                              high-severity alert
     *   joined_managed_alliance -> "blacklisted char joined a corp in
     *                              our alliance" — warning
     *   external_corp_change    -> "blacklisted char moved corps
     *                              (per public ESI)" — informational
     */
    public function notifyWatchlistDetection(\HrManager\Models\WatchlistEntry $entry, string $detectionType, ?int $detectedCorpId, ?int $detectedAllianceId, ?int $previousCorpId): void
    {
        if (!$this->typeActive('watchlist_detection')) {
            return;
        }

        $charName = $entry->character_name ?: $this->characterName((int) $entry->character_id);
        $corpName = $detectedCorpId
            ? (CorporationInfo::where('corporation_id', $detectedCorpId)->value('name') ?? '#' . $detectedCorpId)
            : null;
        $prevCorpName = $previousCorpId
            ? (CorporationInfo::where('corporation_id', $previousCorpId)->value('name') ?? '#' . $previousCorpId)
            : null;

        // Resolve the target corp(s) this notification should go to.
        // Detection happens on a specific corp — that corp gets the
        // alert (or the alliance scope falls through to every corp in
        // the alliance). Always fall back to the entry's scope so
        // global / alliance entries still notify.
        $corpsForNotification = [];
        if ($detectedCorpId !== null) {
            $corpsForNotification[] = $detectedCorpId;
        }
        if ($entry->scope_corporation_id !== null) {
            $corpsForNotification[] = (int) $entry->scope_corporation_id;
        }
        $corpsForNotification = array_unique($corpsForNotification);

        if (empty($corpsForNotification)) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->whereIn('corporation_id', $corpsForNotification)
            ->where(function ($q) {
                $q->where('notify_inactive_director', true)
                  ->orWhere('notify_wallet_compliance_dropped', true);
            })
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $severityLabel = strtoupper($entry->severity ?? 'medium');

        $description = match ($detectionType) {
            'joined_managed_corp'     => "[BLACKLIST ALERT · {$severityLabel}] **{$charName}** has joined **{$corpName}**. This character is on the blacklist with reason: {$entry->reason}",
            'joined_managed_alliance' => "[BLACKLIST WARNING · {$severityLabel}] **{$charName}** has joined **{$corpName}** which is in your alliance. Be vigilant. Original reason: {$entry->reason}",
            'external_corp_change'    => "[BLACKLIST INFO · {$severityLabel}] **{$charName}** has moved from **{$prevCorpName}** to **{$corpName}** (per public ESI). They remain on the blacklist for: {$entry->reason}",
            default                   => "[BLACKLIST] **{$charName}** matched watchlist entry: {$entry->reason}",
        };

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Severity',  'value' => $severityLabel, 'inline' => true],
        ];
        if ($corpName !== null) {
            $fields[] = ['name' => 'Detected in corp', 'value' => $corpName, 'inline' => true];
        }
        if ($prevCorpName !== null) {
            $fields[] = ['name' => 'Previous corp', 'value' => $prevCorpName, 'inline' => true];
        }
        $fields[] = ['name' => 'Reason on file', 'value' => $entry->reason ?: '-', 'inline' => false];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'watchlist_detection', [
                'link'         => $this->memberLink((int) $entry->character_id),
                'link_label'   => 'View character',
                'character_id' => (int) $entry->character_id,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Fire when an intel-flagged character is found inside a corp the
     * operator watches (the note's scope corp, or any tracked corp for
     * a global note). Lighter-weight sibling of the blacklist corp-match
     * alert: intel can be positive OR negative, so the copy is neutral
     * ("an intel note exists for this member"), and the recipient is the
     * detected corp's webhook. Routed via the same security/compliance
     * webhook categories the watchlist uses.
     */
    public function notifyIntelInScopeCorp(\HrManager\Models\IntelNote $note, int $detectedCorpId): void
    {
        if (!$this->typeActive('intel_match')) {
            return;
        }

        $charName = $note->character_name ?: $this->characterName((int) $note->character_id);
        $corpName = CorporationInfo::where('corporation_id', $detectedCorpId)->value('name') ?? ('#' . $detectedCorpId);

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($detectedCorpId)
            ->where(function ($q) {
                $q->where('notify_inactive_director', true)
                  ->orWhere('notify_wallet_compliance_dropped', true);
            })
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $tags = is_array($note->tags) ? array_filter($note->tags) : [];
        $tagLabel = !empty($tags) ? implode(', ', $tags) : '-';
        $excerpt = trim((string) $note->body);
        if (mb_strlen($excerpt) > 280) {
            $excerpt = mb_substr($excerpt, 0, 277) . '...';
        }

        $description = "[INTEL MATCH] An intel note is on file for **{$charName}**, who is currently a member of **{$corpName}**. Review the note before any role or access decisions.";

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'In corp',   'value' => $corpName, 'inline' => true],
            ['name' => 'Tags',      'value' => $tagLabel, 'inline' => true],
            ['name' => 'Note',      'value' => $excerpt !== '' ? $excerpt : '-', 'inline' => false],
        ];

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'intel_scope_match', [
                'link'         => $this->memberLink((int) $note->character_id),
                'link_label'   => 'View character',
                'character_id' => (int) $note->character_id,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * Fire a webhook on SeAT refresh-token revocation. Treated as a
     * security alert — high severity. Reuses the wallet-compliance
     * webhook category since both signal "this person became a risk".
     */
    public function notifyTokenRevoked(int $userId, int $characterId, int $corporationId, string $charName): void
    {
        if (!$this->typeActive('token_revoked')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_token_revoked', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $corpName = CorporationInfo::where('corporation_id', $corporationId)
            ->value('name') ?? ('#' . $corporationId);

        // Resolve the human behind the character — the main account — so the
        // alert points at a person, not a bare "SeAT user #42", and two alts of
        // the same account read as the same human.
        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName   = $mainCharId ? $this->characterName($mainCharId) : null;
        $isMain     = $mainCharId && (int) $mainCharId === (int) $characterId;

        $whose = $isMain
            ? ' (their main account)'
            : ($mainName ? " (an alt of **{$mainName}**)" : '');

        // Director escalation: a character holding the in-game Director role
        // losing its SeAT token is the highest-severity case (full corp access,
        // zero visibility). Distinct event key so the embed reads as a breach.
        $isDirector = app(CharacterTitleService::class)->holdsDirector($characterId, $corporationId);
        $event = $isDirector ? 'token_revoked_director' : 'token_revoked';

        $description = $isDirector
            ? "[SECURITY BREACH] **{$charName}**{$whose} holds the in-game **Director** role and has revoked their SeAT refresh token. Highest-severity token loss: full corp access with NO SeAT visibility. Review immediately and strip in-game roles."
            : "[SECURITY] **{$charName}**{$whose} revoked their SeAT refresh token. Visibility into this character is now lost while they may still hold corp access. Security-policy purge has been scheduled if enabled.";

        $fields = [
            ['name' => 'Character', 'value' => $charName, 'inline' => true],
            ['name' => 'Main', 'value' => $mainName ?? ('User #' . $userId), 'inline' => true],
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
        ];
        if ($isDirector) {
            $fields[] = ['name' => 'In-game role', 'value' => 'Director (full access)', 'inline' => true];
        }

        foreach ($webhooks as $webhook) {
            $this->send($webhook, $event, [
                'link'         => $this->playerLink($userId, $corporationId),
                'link_label'   => 'View player',
                'character_id' => $characterId,
                'description'  => $description,
                'fields'       => $fields,
            ]);
        }
    }

    /**
     * The mirror of notifyTokenRevoked: a member restored their SeAT token
     * coverage, so the Token-loss Watchdog cancelled the security-policy
     * auto-purge. Fires to the same security channel (notify_token_revoked) and
     * rides its type switch, so whoever saw the revocation sees it resolve.
     */
    public function notifyTokenRestored(int $userId, int $corporationId): void
    {
        if (!$this->typeActive('token_revoked')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_token_revoked', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $corpName = CorporationInfo::where('corporation_id', $corporationId)
            ->value('name') ?? ('#' . $corporationId);
        $mainCharId = $this->mainCharacterIdFor($userId);
        $mainName   = $mainCharId ? $this->characterName($mainCharId) : ('User #' . $userId);

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'token_restored', [
                'link'         => $this->playerLink($userId, $corporationId),
                'link_label'   => 'View player',
                'character_id' => $mainCharId,
                'description'  => "[RESOLVED] **{$mainName}** restored SeAT token coverage. The security-policy auto-purge has been cancelled.",
                'fields'       => [
                    ['name' => 'Player', 'value' => $mainName, 'inline' => true],
                    ['name' => 'Corp',   'value' => $corpName, 'inline' => true],
                ],
            ]);
        }
    }

    /**
     * Periodic token-coverage digest for one corp. Opt-in per webhook
     * (notify_token_coverage, default off). Summarises the corp's token + scope
     * health and names who needs attention. No-op when no webhook subscribes or
     * the corp has no roster.
     */
    public function notifyTokenCoverage(int $corporationId): void
    {
        if (!$this->typeActive('token_coverage')) {
            return;
        }

        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_token_coverage', true)
            ->get();

        if ($webhooks->isEmpty()) {
            return;
        }

        $health = app(\HrManager\Services\TokenHealthService::class)->corpTokenHealth($corporationId);
        if (!($health['available'] ?? false) || ($health['total'] ?? 0) === 0) {
            return;
        }

        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);
        $pct = $health['total'] > 0 ? (int) round($health['valid'] / $health['total'] * 100) : 0;

        $sample = function (array $list, int $n = 15): string {
            $names = array_map(fn ($m) => $m['name'], array_slice($list, 0, $n));
            $extra = count($list) - count($names);
            $text  = implode(', ', $names);
            if ($extra > 0) {
                $text .= " (+{$extra} more)";
            }

            return $text !== '' ? $text : '-';
        };

        $fields = [
            ['name' => 'Corp', 'value' => $corpName, 'inline' => true],
            ['name' => 'Valid', 'value' => $health['valid'] . ' / ' . $health['total'] . " ({$pct}%)", 'inline' => true],
        ];
        if ($health['requirement_active']) {
            $fields[] = ['name' => 'Missing scopes', 'value' => (string) $health['insufficient'], 'inline' => true];
        }
        $fields[] = ['name' => 'Lost', 'value' => $health['lost'] . ($health['lost_recent'] > 0 ? " (+{$health['lost_recent']} recent)" : ''), 'inline' => true];
        $fields[] = ['name' => 'Never linked', 'value' => (string) $health['never_linked'], 'inline' => true];

        // Names nobody can act on without knowing what is missing: one scope
        // added to a profile leaves everybody short of the same one.
        if ($health['by_scope']) {
            $top = array_slice($health['by_scope'], 0, 3, true);
            $lines = [];
            foreach ($top as $scope => $n) {
                $lines[] = "`{$scope}` {$n}" . (in_array($scope, $health['plugin_scopes'], true) ? ' (added by a plugin)' : '');
            }
            if (count($health['by_scope']) > count($top)) {
                $lines[] = '+' . (count($health['by_scope']) - count($top)) . ' more';
            }
            $fields[] = ['name' => 'Missed most', 'value' => implode("\n", $lines), 'inline' => false];
        }
        if ($health['tracked']) {
            $lines = array_map(
                fn (array $t) => '**' . self::typed($t['name']) . "**: {$t['covered']} / {$health['linked']} linked (" . ($health['linked'] > 0 ? (int) round($t['covered'] / $health['linked'] * 100) : 0) . '%)',
                array_slice($health['tracked'], 0, 8)
            );
            $fields[] = ['name' => 'Also tracked, not required', 'value' => implode("\n", $lines), 'inline' => false];
        }

        if ($health['requirement_active'] && !empty($health['lists']['insufficient'])) {
            $fields[] = ['name' => 'Members missing scopes', 'value' => $sample($health['lists']['insufficient']), 'inline' => false];
        }
        if (!empty($health['lists']['lost'])) {
            $fields[] = ['name' => 'Token lost', 'value' => $sample($health['lists']['lost']), 'inline' => false];
        }

        $profileNote = $health['requirement_active']
            ? "Measured against profile **{$health['profile_name']}**."
            : 'Token existence only (no requirement profile set).';

        foreach ($webhooks as $webhook) {
            $this->send($webhook, 'token_coverage', [
                'link'         => $this->corpHealthLink($corporationId),
                'link_label'   => 'Open Corp Health',
                'character_id' => null,
                'description'  => "Token coverage for **{$corpName}**: **{$health['valid']}/{$health['total']}** members hold a valid token ({$pct}%). {$profileNote}",
                'fields'       => $fields,
            ]);
        }
    }

    private function characterName(int $characterId): string
    {
        // Resolve through HR's shared NameResolutionService (character_infos
        // -> universe_names -> bulk /universe/names/ ESI -> zKill) so
        // notifications about UNREGISTERED members (CWM fires wallet events for
        // every corp member, not just authed ones) show a real name instead of
        // a bare #id. Falls back to #id only when no source can resolve it.
        return app(NameResolutionService::class)->getCharacterName($characterId)
            ?? ('#' . $characterId);
    }

    private function formatIsk($value): string
    {
        if ($value === null || !is_numeric($value)) return '?';
        $abs = abs((float) $value);
        if ($abs >= 1e12) return number_format($value / 1e12, 2) . 'T';
        if ($abs >= 1e9)  return number_format($value / 1e9, 2)  . 'B';
        if ($abs >= 1e6)  return number_format($value / 1e6, 2)  . 'M';
        if ($abs >= 1e3)  return number_format($value / 1e3, 2)  . 'k';
        return number_format($value, 0);
    }

    private function send(WebhookConfiguration $webhook, string $event, array $data, ?string $mentionUserId = null, bool $suppressRole = false): bool
    {
        // Master switch: when webhooks are disabled, send nothing. Every
        // notify* method funnels through here, so this single guard covers
        // them all.
        if (!$this->webhooksEnabled()) {
            return false;
        }

        try {
            if ($webhook->type === 'discord') {
                $embed = $this->webhookService->buildApplicationEmbed($event, $data);

                return $this->webhookService->sendDiscordWebhook($webhook, $embed, $mentionUserId, $suppressRole);
            }
            if ($webhook->type === 'slack') {
                return $this->webhookService->sendSlackWebhook($webhook, ['text' => $this->webhookService->buildSlackText($event, $data)]);
            }
        } catch (\Exception $e) {
            Log::error("[HR Manager] Notification failed: {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Display names for SeAT users, via each account's main character.
     *
     * @param  array<int> $userIds
     * @return array<int, string> user_id => name
     */
    private function userNamesFor(array $userIds): array
    {
        $out = [];
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if ($uid <= 0) {
                continue;
            }
            $mainId = $this->mainCharacterIdFor($uid);
            $out[$uid] = $mainId ? $this->characterName($mainId) : ('User #' . $uid);
        }

        return $out;
    }

    private function mainCharacterIdFor(int $userId): ?int
    {
        $user = \Seat\Web\Models\User::find($userId);
        return $user?->main_character_id;
    }

    // -----------------------------------------------------------------
    // Deep links. Every alert should be one click from the thing it is
    // about. route() yields an absolute URL (APP_URL), which is what a
    // Discord/Slack reader needs. Wrapped so a mis-configured route never
    // takes a notification down — a missing link just renders no link.
    // -----------------------------------------------------------------

    /** The per-human player profile, scoped to the corp the alert is about. */
    private function playerLink(?int $userId, ?int $corporationId = null): ?string
    {
        if (!$userId) {
            return null;
        }
        try {
            $params = ['id' => $userId];
            if ($corporationId) {
                $params['corporation_id'] = $corporationId;
            }
            return route('hr-manager.players.show', $params);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The per-character member profile. */
    private function memberLink(?int $characterId): ?string
    {
        if (!$characterId) {
            return null;
        }
        try {
            return route('hr-manager.members.show', $characterId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The application detail page. */
    private function applicationLink(?int $applicationId): ?string
    {
        if (!$applicationId) {
            return null;
        }
        try {
            return route('hr-manager.applications.show', $applicationId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Corp Health, for corp-wide digests that have no single subject. */
    private function corpHealthLink(?int $corporationId = null): ?string
    {
        try {
            return route('hr-manager.corp-health.index', $corporationId ? ['corporation_id' => $corporationId] : []);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
