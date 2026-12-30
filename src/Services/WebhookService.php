<?php

namespace HrManager\Services;

use HrManager\Models\WebhookConfiguration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebhookService
{
    /**
     * @param ?string $mentionUserId Discord snowflake of a specific person to
     *   @-mention (e.g. the player just marked for purge).
     * @param bool $suppressRole When true, skip the configured role ping and
     *   only @-mention the person — used by the personal purge notice, whose
     *   whole point is to reach the affected player, not the leadership role.
     */
    public function sendDiscordWebhook(WebhookConfiguration $config, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
    {
        $payload = [
            'username' => $config->discord_username ?? 'HR Manager',
            'embeds'   => [$embed],
        ];

        $mentions = [];
        if ($config->discord_role_id && !$suppressRole) {
            $mentions[] = "<@&{$config->discord_role_id}>";
        }
        if ($mentionUserId) {
            $mentions[] = "<@{$mentionUserId}>";
        }
        if (!empty($mentions)) {
            $payload['content'] = implode(' ', $mentions);
        }

        return $this->sendPayload($config, $payload);
    }

    /**
     * Post a plain-content Discord message (not an embed). Used by the onboarding
     * welcome, whose whole point is to @-mention the new member and the care team
     * — and mentions only trigger a notification from `content`, never an embed.
     * Discord caps content at 2000 chars.
     *
     * @param array<int, string>|null $onlyPing Discord user ids that may be
     *        pinged, whatever the text says. Null leaves it to the text, so pass
     *        a list whenever somebody else typed part of it: "@everyone" in a
     *        note would ping everyone.
     */
    public function sendDiscordContent(WebhookConfiguration $config, string $content, ?array $onlyPing = null): bool
    {
        $payload = [
            'username' => $config->discord_username ?? 'HR Manager',
            'content'  => mb_substr($content, 0, 2000),
        ];
        if ($onlyPing !== null) {
            // Discord takes a hundred at most and refuses the message over that.
            $payload['allowed_mentions'] = ['parse' => [], 'users' => array_slice(array_values($onlyPing), 0, 100)];
        }

        return $this->sendPayload($config, $payload);
    }

    public function sendSlackWebhook(WebhookConfiguration $config, array $data): bool
    {
        $payload = [
            'username' => $config->slack_username ?? 'HR Manager',
            'channel'  => $config->slack_channel,
            'text'     => $data['text'] ?? '',
            'attachments' => $data['attachments'] ?? [],
        ];

        return $this->sendPayload($config, $payload);
    }

    /**
     * Send a test message. v1.0.0 only supports discord + slack — the
     * 'custom' type was removed.
     */
    public function testWebhook(WebhookConfiguration $config): bool
    {
        if ($config->type === 'discord') {
            return $this->sendDiscordWebhook($config, [
                'title'       => 'HR Manager - Test Webhook',
                'description' => 'This is a test message from HR Manager. If you see this, the webhook is configured correctly.',
                'color'       => 0x667eea,
                'timestamp'   => now()->toIso8601String(),
                'footer'      => ['text' => 'HR Manager'],
            ]);
        }

        if ($config->type === 'slack') {
            return $this->sendSlackWebhook($config, [
                'text' => 'HR Manager - Test Webhook. If you see this, the webhook is configured correctly.',
            ]);
        }

        Log::warning('[HR Manager] testWebhook called with unsupported type: ' . $config->type);
        return false;
    }

    public function buildApplicationEmbed(string $event, array $data): array
    {
        $colors = [
            'submitted' => 0x17a2b8,
            'accepted'  => 0x28a745,
            'rejected'  => 0xdc3545,
            'status_change' => 0xffc107,
            'status_reverted' => 0xfd7e14,
            'inactive_director' => 0xdc3545,
            'silent_wallet_director' => 0xfd7e14,
            'dead_weight' => 0xfd7e14,
            'purge_reminder' => 0xe83e8c,
            'intel_scope_match' => 0x17a2b8,
            'player_status_loa_marked' => 0x17a2b8,
            'player_status_marked_for_purge' => 0xe83e8c,
            'purge_personal_notice' => 0xe83e8c,
            'player_status_status_cleared' => 0x28a745,
            'token_revoked' => 0xdc3545,
            'token_revoked_director' => 0x8b0000,
            'token_restored' => 0x28a745,
            'token_coverage' => 0x17a2b8,
            'survey_opened' => 0x667eea,
            'survey_closing' => 0xfd7e14,
            'survey_closed' => 0x764ba2,
            'issue_reported' => 0x17a2b8,
            'technical_reported' => 0x667eea,
            'incident_reported' => 0xdc3545,
            'report_answered' => 0x28a745,
            'report_closed' => 0x6c757d,
            'report_reopened' => 0x17a2b8,
            'alt_requested' => 0x17a2b8,
            'alt_invited' => 0x28a745,
            'alt_declined' => 0x6c757d,
            'alt_withdrawn' => 0x6c757d,
            'board_post' => 0x667eea,
            'recruiter_post' => 0x667eea,
            'leave_asked' => 0x17a2b8,
            'leave_approved' => 0x28a745,
            'leave_declined' => 0x6c757d,
            'leave_withdrawn' => 0x6c757d,
            'leave_cancelled' => 0x6c757d,
            'leave_started' => 0xe0a800,
            'leave_over' => 0x28a745,
            'leave_back' => 0x28a745,
            'leave_stopped' => 0x6c757d,
            'leave_lapsed' => 0xfd7e14,
            'alt_unrequested' => 0xffc107,
            'hostile_transfer' => 0xfd7e14,
            'ship_contract' => 0xdc3545,
            'ship_accepted' => 0x8b0000,
            'proposal_made' => 0xfd7e14,
            'proposal_approved' => 0xdc3545,
            'proposal_declined' => 0x6c757d,
            'proposal_withdrawn' => 0x6c757d,
        ];

        // Human-readable embed titles. The raw event key (e.g.
        // player_status_marked_for_purge) is an internal identifier, not
        // something to show an operator. Fall back to a humanised key for any
        // event not mapped here.
        $titles = [
            'submitted'                      => 'New application',
            'accepted'                       => 'Application accepted',
            'rejected'                       => 'Application rejected',
            'status_change'                  => 'Application status changed',
            'status_reverted'                => 'Application status corrected',
            'inactive_director'              => 'Inactive director',
            'silent_wallet_director'         => 'Director with no wallet activity',
            'dead_weight'                    => 'Dead-weight member',
            'purge_reminder'                 => 'Purge reminder',
            'intel_scope_match'              => 'Watchlist match',
            'player_status_loa_marked'       => 'Player marked on LOA',
            'player_status_marked_for_purge' => 'Player marked for purge',
            'purge_personal_notice'          => 'Purge notice',
            'player_status_status_cleared'   => 'Player status cleared',
            'token_revoked'                  => 'Security: SeAT token revoked',
            'token_revoked_director'         => 'SECURITY BREACH: Director token revoked',
            'token_restored'                 => 'Resolved: SeAT token restored',
            'token_coverage'                 => 'Token coverage digest',
            'survey_opened'                  => 'New survey',
            'survey_closing'                 => 'Survey closes soon',
            'survey_closed'                  => 'Survey closed',
            'issue_reported'                 => 'Issue report',
            'technical_reported'             => 'Technical issue report',
            'incident_reported'              => 'HR incident report',
            'report_answered'                => 'Report answered',
            'report_closed'                  => 'Report closed',
            'report_reopened'                => 'Report reopened',
            'alt_requested'                  => 'Alt invite asked for',
            'alt_invited'                    => 'Alt invite sent',
            'alt_declined'                   => 'Alt invite declined',
            'alt_withdrawn'                  => 'Alt invite no longer wanted',
            'board_post'                     => 'New on the info board',
            'recruiter_post'                 => 'New for recruiters',
            'leave_asked'                    => 'Leave asked for',
            'leave_approved'                 => 'Leave approved',
            'leave_declined'                 => 'Leave declined',
            'leave_withdrawn'                => 'Leave no longer wanted',
            'leave_cancelled'                => 'Leave taken back',
            'leave_started'                  => 'On leave',
            'leave_over'                     => 'Leave over',
            'leave_back'                     => 'Back from leave',
            'leave_stopped'                  => 'Leave ended by HR',
            'leave_lapsed'                   => 'Leave request never answered',
            'alt_unrequested'                => 'Alt joined without a request',
            'hostile_transfer'               => 'Flagged ISK transfer',
            'ship_contract'                  => 'Forbidden ship on contract',
            'ship_accepted'                  => 'Forbidden ship contract accepted',
            'proposal_made'                  => 'Proposed for the blacklist',
            'proposal_approved'              => 'Blacklist proposal approved',
            'proposal_declined'              => 'Blacklist proposal declined',
            'proposal_withdrawn'             => 'Blacklist proposal withdrawn',
        ];
        $title = $titles[$event]
            ?? ucfirst(trim(str_replace(['player_status_', '_'], ['', ' '], $event)));

        // Deep link to whatever the alert is about (the application, the player
        // profile, the character page…). Discord makes the embed title a
        // hyperlink when `url` is set; we also append an explicit line so the
        // link is obvious rather than something you have to discover by hover.
        $link = $data['link'] ?? null;
        // Discord refuses a message over its limits, and the ones that are tried
        // again until they arrive would be refused for good.
        $description = self::fits((string) ($data['description'] ?? ''), 3500);
        if ($link) {
            $description = trim($description) . "\n\n[" . ($data['link_label'] ?? 'Open in HR Manager') . "]({$link})";
        }

        $embed = [
            'title'       => $title,
            'description' => $description,
            'color'       => $colors[$event] ?? 0x667eea,
            'fields'      => array_map(
                fn (array $field) => ['value' => self::fits((string) $field['value'], 1000)] + $field,
                array_slice($data['fields'] ?? [], 0, 25)
            ),
            'timestamp'   => now()->toIso8601String(),
            'footer'      => ['text' => 'HR Manager'],
            'thumbnail'   => isset($data['character_id']) ? [
                'url' => "https://images.evetech.net/characters/{$data['character_id']}/portrait?size=64",
            ] : null,
        ];

        if ($link) {
            $embed['url'] = $link;
        }

        return $embed;
    }

    private static function fits(string $text, int $most): string
    {
        return mb_strlen($text) > $most ? mb_substr($text, 0, $most - 1) . '…' : $text;
    }

    /** The same message for Slack: title, text, fields and link, in Slack's own markup. */
    public function buildSlackText(string $event, array $data): string
    {
        $embed = $this->buildApplicationEmbed($event, ['link' => null] + $data);

        $lines = ['*' . self::forSlack($embed['title']) . '*', self::forSlack($embed['description'])];
        foreach ($embed['fields'] as $field) {
            $lines[] = '*' . self::forSlack((string) $field['name']) . ':* ' . self::forSlack((string) $field['value']);
        }
        if (!empty($data['link'])) {
            $lines[] = "<{$data['link']}|" . self::forSlack($data['link_label'] ?? 'Open in HR Manager') . '>';
        }

        return implode("\n", array_filter($lines, fn (string $line) => $line !== ''));
    }

    /**
     * Discord's markup in Slack's. Slack makes a word bold with one asterisk,
     * shows an escaping backslash as it is, and reads <!everyone> as a ping, so
     * what comes from a member must not reach it with its brackets on. It has no
     * way to escape an asterisk either: one somebody typed would end the bold
     * around it, so it becomes a sign that only looks like one.
     */
    public static function forSlack(string $text): string
    {
        $text = str_replace(['&', '<', '>', '\\*'], ['&amp;', '&lt;', '&gt;', '∗'], $text);
        $text = (string) preg_replace('/(?<!\\\\)\*\*(.+?)(?<!\\\\)\*\*/su', '*$1*', $text);

        return (string) preg_replace('/\\\\([\\\\*_~`|\[\]])/u', '$1', $text);
    }

    /**
     * Send payload to webhook URL.
     * Uses explicit connect + total timeouts to avoid blocking queue workers
     * (SeAT v5 queue retry_after=960s — must finish well inside).
     */
    private function sendPayload(WebhookConfiguration $config, array $payload): bool
    {
        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->retry(2, 500, function ($exception) {
                    if ($exception instanceof \Illuminate\Http\Client\ConnectionException) {
                        return true;
                    }
                    if ($exception instanceof \Illuminate\Http\Client\RequestException) {
                        $status = $exception->response->status();
                        return in_array($status, [429, 500, 502, 503, 504]);
                    }
                    return false;
                }, throw: false)
                ->post($config->webhook_url, $payload);

            if ($response->successful()) {
                $config->recordSuccess();
                return true;
            }

            $body = \Illuminate\Support\Str::limit($response->body(), 500);
            $config->recordFailure("HTTP {$response->status()}: {$body}");
            return false;
        } catch (\Exception $e) {
            Log::error("[HR Manager] Webhook delivery failed: {$e->getMessage()}");
            $config->recordFailure(\Illuminate\Support\Str::limit($e->getMessage(), 500));
            return false;
        }
    }
}
