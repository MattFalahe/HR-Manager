<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookConfiguration extends Model
{
    protected $table = 'hr_manager_webhook_configurations';

    protected $fillable = [
        'name',
        'type',
        'webhook_url',
        'is_enabled',
        'notify_application_submitted',
        'notify_application_accepted',
        'notify_application_rejected',
        'notify_status_change',
        'notify_inactive_director',
        'notify_silent_wallet_director',
        'notify_handler_note',
        'notify_handler_status',
        'notify_dead_weight',
        'notify_purge_reminder',
        'notify_player_status',
        'notify_loa_marked',
        'notify_marked_for_purge',
        'notify_status_cleared',
        'notify_purge_personal',
        'notify_token_revoked',
        'notify_token_coverage',
        'notify_wallet_stalled',
        'notify_wallet_compliance_dropped',
        'notify_wallet_milestone',
        'notify_member_joined',
        'notify_member_left',
        'notify_survey_opened',
        'notify_survey_closed',
        'notify_issue_reported',
        'notify_technical_reported',
        'notify_incident_reported',
        'notify_alt_requested',
        'notify_leave_requested',
        'notify_board_post',
        'notify_recruiter_post',
        'notify_hostile_transfer',
        'notify_ship_contract',
        'notify_blacklist_proposed',
        'notify_join_no_application',
        'notify_member_unregistered',
        'notify_onboarding_welcome',
        'notify_flagged_applicant',
        'discord_role_id',
        'discord_username',
        'slack_channel',
        'slack_username',
        'corporation_id',
        'success_count',
        'failure_count',
        'last_success_at',
        'last_failure_at',
        'last_error',
    ];

    protected $casts = [
        'is_enabled'                    => 'boolean',
        'notify_application_submitted'  => 'boolean',
        'notify_application_accepted'   => 'boolean',
        'notify_application_rejected'   => 'boolean',
        'notify_status_change'          => 'boolean',
        'notify_inactive_director'      => 'boolean',
        'notify_silent_wallet_director' => 'boolean',
        'notify_handler_note'           => 'boolean',
        'notify_handler_status'         => 'boolean',
        'notify_dead_weight'            => 'boolean',
        'notify_purge_reminder'         => 'boolean',
        'notify_player_status'          => 'boolean',
        'notify_loa_marked'             => 'boolean',
        'notify_marked_for_purge'       => 'boolean',
        'notify_status_cleared'         => 'boolean',
        'notify_purge_personal'         => 'boolean',
        'notify_token_revoked'          => 'boolean',
        'notify_token_coverage'         => 'boolean',
        'notify_wallet_stalled'         => 'boolean',
        'notify_wallet_compliance_dropped' => 'boolean',
        'notify_wallet_milestone'       => 'boolean',
        'notify_member_joined'          => 'boolean',
        'notify_member_left'            => 'boolean',
        'notify_survey_opened'          => 'boolean',
        'notify_survey_closed'          => 'boolean',
        'notify_issue_reported'         => 'boolean',
        'notify_technical_reported'     => 'boolean',
        'notify_incident_reported'      => 'boolean',
        'notify_alt_requested'          => 'boolean',
        'notify_leave_requested'        => 'boolean',
        'notify_board_post'             => 'boolean',
        'notify_recruiter_post'         => 'boolean',
        'notify_hostile_transfer'       => 'boolean',
        'hostile_transfer_since'        => 'datetime',
        'notify_ship_contract'          => 'boolean',
        'notify_blacklist_proposed'     => 'boolean',
        'ship_contract_since'           => 'datetime',
        'notify_join_no_application'    => 'boolean',
        'notify_member_unregistered'    => 'boolean',
        'notify_onboarding_welcome'     => 'boolean',
        'notify_flagged_applicant'      => 'boolean',
        'last_success_at'               => 'datetime',
        'last_failure_at'               => 'datetime',
    ];

    /**
     * Stamp when this webhook starts listening for ISK transfers, wherever it
     * is switched on from. Pointing it at another corp starts it over: that
     * corp's transfers from before are no more news than any others.
     */
    protected static function booted(): void
    {
        static::saving(function (self $webhook) {
            if ($webhook->notify_hostile_transfer && $webhook->is_enabled
                && $webhook->isDirty(['notify_hostile_transfer', 'is_enabled', 'corporation_id'])) {
                $webhook->hostile_transfer_since = now();
            }
            if ($webhook->notify_ship_contract && $webhook->is_enabled
                && $webhook->isDirty(['notify_ship_contract', 'is_enabled', 'corporation_id'])) {
                $webhook->ship_contract_since = now();
            }
        });
    }

    public function scopeEnabled($query)
    {
        return $query->where('is_enabled', true);
    }

    /**
     * Match webhooks targeting a given corp + global (NULL corp) webhooks.
     * NULL-corp webhooks act as the "fires on every corp's events" channel.
     */
    public function scopeForCorporation($query, ?int $corporationId)
    {
        return $query->where(function ($q) use ($corporationId) {
            $q->where('corporation_id', $corporationId)
              ->orWhereNull('corporation_id');
        });
    }

    public function recordSuccess(): void
    {
        $this->forceFill([
            'success_count'   => \Illuminate\Support\Facades\DB::raw('success_count + 1'),
            'last_success_at' => now(),
            'last_error'      => null,
        ])->save();
    }

    public function recordFailure(string $error): void
    {
        $this->forceFill([
            'failure_count'   => \Illuminate\Support\Facades\DB::raw('failure_count + 1'),
            'last_failure_at' => now(),
            'last_error'      => $error,
        ])->save();
    }
}
