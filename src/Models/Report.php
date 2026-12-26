<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something a member told HR from My Corp.
 *
 * The kind decides who may read it (see ReportService::kindsFor), so every read
 * on the HR side has to go through that and not only through the corporation.
 */
class Report extends Model
{
    /** Something in the corp that is broken or needs doing. */
    public const KIND_ISSUE = 'issue';
    /** Somebody needs help with a setup: SeAT, Discord, voice, the game. */
    public const KIND_TECHNICAL = 'technical';
    /** How somebody behaved. */
    public const KIND_INCIDENT = 'incident';

    public const KINDS = [self::KIND_ISSUE, self::KIND_TECHNICAL, self::KIND_INCIDENT];

    public const STATUS_NEW = 'new';
    public const STATUS_WORKING = 'in_progress';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_NEW, self::STATUS_WORKING, self::STATUS_CLOSED];

    protected $table = 'hr_manager_reports';

    protected $fillable = [
        'corporation_id', 'kind', 'status', 'user_id', 'character_id',
        'subject', 'about', 'body', 'awaiting_hr', 'member_unread', 'closed_at',
    ];

    protected $casts = [
        'corporation_id' => 'integer',
        'user_id'        => 'integer',
        'character_id'   => 'integer',
        'awaiting_hr'    => 'boolean',
        'member_unread'  => 'boolean',
        'closed_at'      => 'datetime',
    ];

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isIncident(): bool
    {
        return $this->kind === self::KIND_INCIDENT;
    }
}
