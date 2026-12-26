<?php

namespace HrManager\Services;

use HrManager\Models\MemberHistoryEvent;
use HrManager\Models\MembershipEvent;
use HrManager\Models\OnboardingTemplate;
use HrManager\Models\OnboardingWelcome;
use HrManager\Models\Setting;
use HrManager\Models\WebhookConfiguration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;
use Seat\Eveapi\Models\Corporation\CorporationInfo;

/**
 * Member onboarding welcome (opt-in). A genuinely new person joining the corp
 * queues a member-facing welcome that fires after a delay, so SeAT Connector has
 * time to assign the Discord role that lets them see the channel before the ping
 * lands. The message @-mentions the new member and renders a per-corp Markdown
 * template (with a hardcoded casual default), plus the operator's new-member-care
 * @-mention roles.
 *
 * The switches decide whether that happens on its own. A recruiter can also send
 * the welcome from the application at any time, and whoever was welcomed by hand
 * is not welcomed again by the sweep.
 *
 * Delivery is a plain-content Discord webhook post (mentions only ping from
 * `content`, never an embed). Connector-centric: without a resolvable Discord
 * identity the welcome still posts, just names the member instead of pinging.
 */
class OnboardingService
{
    public const SETTING_ENABLED       = 'onboarding_welcome_enabled';
    public const SETTING_DELAY_MINUTES = 'onboarding_welcome_delay_minutes';

    /** On the player's history once a welcome has reached Discord or Slack. */
    public const EVENT_SENT = 'hr.onboarding.welcome_sent';

    /** Longer than one welcome can take to deliver, retries included. */
    private const CLAIM_SECONDS = 120;

    /**
     * A corp's member list can miss somebody for one refresh and name them again
     * on the next, so a departure this fresh is not yet a reason to give up on
     * greeting them.
     */
    private const DEPARTURE_SETTLE_HOURS = 3;

    /**
     * How long a welcome may keep waiting for its preconditions (a webhook to
     * exist, SeAT to sync, the member to link Discord) before it is abandoned.
     * Long enough to survive a weekend of misconfiguration; short enough that
     * nobody gets greeted a month after joining.
     */
    private const MAX_DEFER_DAYS = 7;

    public function isEnabled(): bool
    {
        return (bool) Setting::getValue(self::SETTING_ENABLED, false);
    }

    /**
     * Is this corp running onboarding? The global toggle arms the feature; a
     * corp then has to be turned on individually.
     *
     * OPT-IN: a corp with no template row is OFF. Flipping the master switch
     * shouldn't quietly start greeting new members of every corp HR can see —
     * an operator picks which corps run onboarding, and the rest stay silent.
     */
    public function isEnabledForCorp(int $corporationId): bool
    {
        if (!Schema::hasTable('hr_manager_onboarding_templates')
            || !Schema::hasColumn('hr_manager_onboarding_templates', 'is_enabled')) {
            return false;
        }

        $row = OnboardingTemplate::where('corporation_id', $corporationId)->first();

        return $row ? (bool) $row->is_enabled : false;
    }

    /** Delay from join to welcome, in minutes. Default 30, capped at 24h. */
    public function delayMinutes(): int
    {
        $m = (int) Setting::getValue(self::SETTING_DELAY_MINUTES, 30);

        return max(0, min($m, 1440));
    }

    /**
     * Queue a welcome for a newly-joined person. ONE per account per corp: skips
     * if a welcome for this user+corp is already pending, or was sent within the
     * last 30 days (so a leave/rejoin blip doesn't re-welcome), or was sent
     * longer ago to somebody who has not left since, which is what a welcome
     * sent by hand before they joined looks like. No-op when the feature is off
     * or the table is absent.
     */
    public function enqueue(int $corporationId, int $userId, int $characterId): void
    {
        if (!$this->isEnabled() || !Schema::hasTable('hr_manager_onboarding_welcomes')) {
            return;
        }

        // Per-corp opt-out. Queuing for a corp that isn't running onboarding
        // just parks a welcome that can never be delivered until it expires.
        if (!$this->isEnabledForCorp($corporationId)) {
            return;
        }

        $last = $this->latest($corporationId, $userId);
        if ($last !== null && ($last->sent_at === null
            || $last->sent_at->gte(now()->subDays(30))
            || !$this->leftSince($corporationId, $userId, $last->sent_at))) {
            return;
        }

        OnboardingWelcome::create([
            'corporation_id' => $corporationId,
            'user_id'        => $userId,
            'character_id'   => $characterId,
            'send_after'     => now()->addMinutes($this->delayMinutes()),
            'sent_at'        => null,
        ]);
    }

    /**
     * Cron sweep over welcomes whose delay has elapsed.
     *
     * Only a welcome that was delivered is marked as sent. One for somebody who
     * left, or that waited past MAX_DEFER_DAYS, is taken off the queue instead,
     * so it never reads as a greeting they had. Everything else — SeAT not
     * synced yet, no webhook subscribing, the member not linked to Discord yet,
     * a webhook that refused it — leaves it pending for the next pass.
     *
     * @return array{sent:int, dropped:int, deferred:int, expired:int}
     */
    public function dispatchDue(): array
    {
        $out = ['sent' => 0, 'dropped' => 0, 'deferred' => 0, 'expired' => 0];

        if (!Schema::hasTable('hr_manager_onboarding_welcomes')) {
            return $out;
        }

        $due = OnboardingWelcome::whereNull('sent_at')
            ->where('send_after', '<=', now())
            ->get();

        foreach ($due as $welcome) {
            $userId = (int) $welcome->user_id;
            $corpId = (int) $welcome->corporation_id;

            // Waiting is only worth doing for so long. Past the window, stop —
            // a month-late "welcome to the corp" is worse than none.
            $stale = $welcome->send_after
                && $welcome->send_after->lt(now()->subDays(self::MAX_DEFER_DAYS));

            // Switched off since it was queued. It waits, so switching back on
            // within the window still greets them.
            if (!$this->isEnabled() || !$this->isEnabledForCorp($corpId)) {
                $this->deferOrExpire($welcome, $stale, $out, 'automatic welcomes are switched off');
                continue;
            }

            // 1. Are they actually in the corp? Tri-state on purpose: SeAT's
            // affiliation table can lag the roster scan that queued this, and
            // "not synced yet" must not be read as "already left".
            $presence = $this->corpPresence($userId, $corpId, (int) $welcome->character_id);
            if ($presence === 'out') {
                $welcome->delete();
                $out['dropped']++;
                continue;
            }
            if ($presence === 'unknown') {
                $this->deferOrExpire($welcome, $stale, $out, 'SeAT does not show them in the corp yet');
                continue;
            }

            // 2. Somewhere to send it.
            if (!NotificationCatalog::webhooksOn()) {
                $this->deferOrExpire($welcome, $stale, $out, 'webhooks are switched off in Settings');
                continue;
            }
            if (!$this->hasSubscriber($corpId)) {
                $this->deferOrExpire($welcome, $stale, $out, 'no webhook subscribes to the onboarding category');
                continue;
            }

            // 3. Can they actually SEE it? The whole point of the delay is to
            // let Connector link them and grant the corp-member role. If they
            // have no Discord identity yet, the ping would resolve to nothing
            // and land in a channel they cannot read — so wait for them.
            if (!$this->discordReady($userId)) {
                $this->deferOrExpire($welcome, $stale, $out, 'no linked Discord identity yet');
                continue;
            }

            // A recruiter may be sending it from the application right now.
            if (!$this->claim($corpId, $userId)) {
                $out['deferred']++;
                continue;
            }

            try {
                // Or have sent it since this pass read the queue.
                if (!OnboardingWelcome::where('id', $welcome->id)->whereNull('sent_at')->exists()) {
                    continue;
                }
                if (!$this->send($corpId, $userId, (int) $welcome->character_id)) {
                    $this->deferOrExpire($welcome, $stale, $out, 'the webhook did not accept it');
                    continue;
                }
                $this->markSent($corpId, $userId, (int) $welcome->character_id, null);
                $out['sent']++;
            } catch (\Throwable $e) {
                // A transient webhook failure shouldn't burn the welcome either.
                $this->deferOrExpire($welcome, $stale, $out, 'send failed: ' . $e->getMessage());
            } finally {
                $this->release($corpId, $userId);
            }
        }

        return $out;
    }

    /**
     * Send the welcome now, because somebody pressed the button. Works with the
     * automatic one switched off; it only needs a webhook to go to. Any queued
     * welcome for the same person is marked as sent with it.
     *
     * @return string  sent, no_account, no_webhook, busy or failed
     */
    public function sendNow(int $corporationId, int $characterId, int $actorUserId): string
    {
        $userId = app(CorpPresenceService::class)->accountFor($characterId);
        if ($userId === null) {
            return 'no_account';
        }
        if (!$this->hasSubscriber($corporationId)) {
            return 'no_webhook';
        }
        if (!$this->claim($corporationId, $userId)) {
            return 'busy';
        }

        try {
            // They may have linked Discord a moment ago, which is often why
            // somebody is pressing the button.
            app(SeatConnectorService::class)->bustCache($userId);

            if (!$this->send($corporationId, $userId, $characterId)) {
                return 'failed';
            }
            $this->markSent($corporationId, $userId, $characterId, $actorUserId);

            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] sending the welcome by hand failed: ' . $e->getMessage());

            return 'failed';
        } finally {
            $this->release($corporationId, $userId);
        }
    }

    /**
     * Where this person's welcome stands, for the application page.
     *
     * state is sent, queued, unconfirmed or none. Unconfirmed is a row marked
     * as sent with nothing on the history to say it arrived: versions before
     * 1.0.2 marked a welcome as sent when they skipped it as well.
     *
     * @return array{state:string, at:mixed, actor_user_id:?int, has_account:bool, in_corp:bool, automatic:bool, webhook:bool, discord_linked:?bool, preview:?string}
     */
    public function statusFor(int $corporationId, int $characterId): array
    {
        $out = [
            'state'          => 'none',
            'at'             => null,
            'actor_user_id'  => null,
            'has_account'    => false,
            'in_corp'        => false,
            'automatic'      => $this->isEnabled() && $this->isEnabledForCorp($corporationId),
            'webhook'        => $this->hasSubscriber($corporationId),
            'discord_linked' => null,
            'preview'        => null,
        ];

        $presence = app(CorpPresenceService::class);
        $userId   = $presence->accountFor($characterId);
        if ($userId === null || !Schema::hasTable('hr_manager_onboarding_welcomes')) {
            return $out;
        }

        $out['has_account'] = true;
        $out['in_corp']     = $presence->isInCorp($userId, $corporationId);
        $out['preview']     = $this->readable($this->compose($corporationId, '@' . $this->memberName($characterId)));

        if (app(SeatConnectorService::class)->isAvailable()) {
            $out['discord_linked'] = $this->discordReady($userId);
        }

        $last = $this->latest($corporationId, $userId);
        if ($last !== null && $last->sent_at === null) {
            return array_merge($out, ['state' => 'queued', 'at' => $last->send_after]);
        }

        $sent = MemberHistoryEvent::where('event_type', self::EVENT_SENT)
            ->where('user_id', $userId)
            ->where('corporation_id', $corporationId)
            ->orderByDesc('id')
            ->first();
        if ($sent !== null) {
            return array_merge($out, [
                'state'         => 'sent',
                'at'            => $sent->occurred_at,
                'actor_user_id' => $sent->actor_user_id !== null ? (int) $sent->actor_user_id : null,
            ]);
        }

        return $last !== null ? array_merge($out, ['state' => 'unconfirmed', 'at' => $last->sent_at]) : $out;
    }

    /** The newest welcome for this account in this corp, sent or not. */
    private function latest(int $corporationId, int $userId): ?OnboardingWelcome
    {
        return OnboardingWelcome::where('corporation_id', $corporationId)
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->first();
    }

    private function leftSince(int $corporationId, int $userId, $since): bool
    {
        return Schema::hasTable('hr_manager_membership_events')
            && MembershipEvent::where('corporation_id', $corporationId)
                ->where('change_type', MembershipEvent::CHANGE_LEFT)
                ->whereIn('character_id', app(CorpPresenceService::class)->linkedCharacterIds($userId))
                ->where('created_at', '>=', $since)
                ->exists();
    }

    /** The sweep and the button can reach the same person at the same moment. */
    private function claim(int $corporationId, int $userId): bool
    {
        return Cache::add($this->claimKey($corporationId, $userId), 1, self::CLAIM_SECONDS);
    }

    private function release(int $corporationId, int $userId): void
    {
        Cache::forget($this->claimKey($corporationId, $userId));
    }

    private function claimKey(int $corporationId, int $userId): string
    {
        return 'hr-onboarding-welcome-' . $corporationId . '-' . $userId;
    }

    /** @param ?int $actorUserId  who pressed the button, null when it went out on its own */
    private function markSent(int $corporationId, int $userId, int $characterId, ?int $actorUserId): void
    {
        $marked = OnboardingWelcome::where('corporation_id', $corporationId)
            ->where('user_id', $userId)
            ->whereNull('sent_at')
            ->update(['sent_at' => now()]);
        if (!$marked) {
            OnboardingWelcome::create([
                'corporation_id' => $corporationId,
                'user_id'        => $userId,
                'character_id'   => $characterId,
                'send_after'     => now(),
                'sent_at'        => now(),
            ]);
        }

        // It has gone out by now, so a history row that fails to write must not
        // make it look undelivered.
        try {
            app(HistoryEventService::class)->record(self::EVENT_SENT, [], [
                'user_id'        => $userId,
                'character_id'   => $characterId,
                'corporation_id' => $corporationId,
                'actor_user_id'  => $actorUserId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] welcome sent, but not recorded on the history: ' . $e->getMessage());
        }
    }

    /** Leave it pending for another pass, or give up once it's too old. */
    private function deferOrExpire(OnboardingWelcome $welcome, bool $stale, array &$out, string $why): void
    {
        if ($stale) {
            $welcome->delete();
            $out['expired']++;
            Log::info('[HR Manager] onboarding welcome expired for user ' . $welcome->user_id . ' (' . $why . ')');
            return;
        }

        $out['deferred']++;
    }

    /**
     * Is the account in this corp? 'in' | 'out' | 'unknown'.
     *
     * Any character on the account counts — someone can join on an alt, and
     * the welcome is for the person.
     *
     * 'out' takes a recorded departure that has held for a while. SeAT's
     * affiliation is refreshed about hourly, so after a join it goes on naming
     * the old corp, and that says nothing about having left. 'in' does wait for
     * the affiliation: SeAT Connector hands out the corp's Discord roles by it,
     * and until then they cannot see the channel.
     */
    private function corpPresence(int $userId, int $corporationId, int $characterId): string
    {
        $presence = app(CorpPresenceService::class);
        $inside   = $presence->charactersInCorp($userId, $corporationId);

        if ($inside === []) {
            $settled = $presence->departedIds($corporationId, [$characterId]) !== []
                && !MembershipEvent::where('corporation_id', $corporationId)
                    ->where('character_id', $characterId)
                    ->where('change_type', MembershipEvent::CHANGE_LEFT)
                    ->where('created_at', '>=', now()->subHours(self::DEPARTURE_SETTLE_HOURS))
                    ->exists();

            return $settled ? 'out' : 'unknown';
        }

        return DB::table('character_affiliations')
            ->whereIn('character_id', $inside)
            ->where('corporation_id', $corporationId)
            ->exists() ? 'in' : 'unknown';
    }

    /** Is any enabled webhook actually listening for this corp's welcomes? */
    private function hasSubscriber(int $corporationId): bool
    {
        return WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_onboarding_welcome', true)
            ->exists();
    }

    /**
     * Ready to be @-mentioned? True when Connector isn't installed at all (we
     * post naming them in plain text and there is nothing to wait for), or
     * when it is installed AND has resolved them to a Discord identity.
     */
    private function discordReady(int $userId): bool
    {
        $connector = app(SeatConnectorService::class);
        if (!$connector->isAvailable()) {
            return true;
        }

        $identity = $connector->getIdentityForUser($userId);

        return !empty($identity['available']) && !empty($identity['connector_id']);
    }

    /**
     * Deliver one welcome to every webhook that takes them. True once at least
     * one of them has accepted it.
     */
    private function send(int $corporationId, int $userId, int $characterId): bool
    {
        $webhooks = WebhookConfiguration::enabled()
            ->forCorporation($corporationId)
            ->where('notify_onboarding_welcome', true)
            ->get();

        // Resolve the new member's Discord @-mention (Connector). Degrade to the
        // bolded character name when there's no linked identity.
        $memberName  = $this->memberName($characterId);
        $memberToken = '**' . $memberName . '**';
        $connector = app(SeatConnectorService::class);
        if ($connector->isAvailable()) {
            $identity = $connector->getIdentityForUser($userId);
            if (!empty($identity['available']) && !empty($identity['connector_id'])) {
                $memberToken = '<@' . $identity['connector_id'] . '>';
            }
        }

        $content = $this->compose($corporationId, $memberToken);

        $delivered = false;
        $webhookService = app(WebhookService::class);
        foreach ($webhooks as $webhook) {
            if ($webhook->type === 'discord') {
                $delivered = $webhookService->sendDiscordContent($webhook, $content) || $delivered;
            } elseif ($webhook->type === 'slack') {
                // Slack can't resolve Discord mention syntax; render it readable.
                $delivered = $webhookService->sendSlackWebhook($webhook, ['text' => $this->plainForSlack($content, $memberName)]) || $delivered;
            }
        }

        return $delivered;
    }

    private function memberName(int $characterId): string
    {
        return app(NameResolutionService::class)->getCharacterName($characterId) ?? ('#' . $characterId);
    }

    /** The corp's welcome with its variables filled in. */
    private function compose(int $corporationId, string $memberToken): string
    {
        $corpName = CorporationInfo::where('corporation_id', $corporationId)->value('name') ?? ('#' . $corporationId);

        [$body, $roleIds] = $this->resolveTemplate($corporationId);
        $careMentions = collect($roleIds)
            ->filter()
            ->map(fn ($id) => '<@&' . preg_replace('/\D/', '', (string) $id) . '>')
            ->implode(' ');

        return strtr($body, [
            '{member}' => $memberToken,
            '{corp}'   => $corpName,
            '{care}'   => $careMentions,
        ]);
    }

    /**
     * The welcome body + care-team role ids for a corp: its own template row if
     * present, otherwise the hardcoded casual default (and no extra mentions).
     *
     * @return array{0:string, 1:array}
     */
    private function resolveTemplate(int $corporationId): array
    {
        if (Schema::hasTable('hr_manager_onboarding_templates')) {
            $row = OnboardingTemplate::where('corporation_id', $corporationId)->first();
            if ($row && trim((string) $row->body) !== '') {
                return [(string) $row->body, is_array($row->mention_role_ids) ? $row->mention_role_ids : []];
            }
        }

        return [(string) trans('hr-manager::onboarding.default_body'), []];
    }

    /** Role mentions by name, for reading the message outside Discord. */
    private function readable(string $content): string
    {
        $names = array_column(DiscordRoleResolver::listRoles(), 'name', 'id');

        return preg_replace_callback(
            '/<@&(\d+)>/',
            fn (array $m) => '@' . ($names[$m[1]] ?? $m[1]),
            $content
        );
    }

    /** Strip Discord mention syntax for the Slack fallback. */
    private function plainForSlack(string $content, string $memberName): string
    {
        $content = preg_replace('/<@&\d+>/', '', $content);   // role mentions
        $content = preg_replace('/<@\d+>/', $memberName, $content); // member mention

        return trim((string) $content);
    }
}
