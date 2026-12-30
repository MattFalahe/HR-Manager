<?php

namespace HrManager\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** One leave of absence, from asking for it to being back. */
class Leave extends Model
{
    public const STATUS_NEW = 'new';
    /** HR said yes and the first day has not come yet. */
    public const STATUS_APPROVED = 'approved';
    public const STATUS_RUNNING = 'running';
    /** The last day passed, or the member said they are back. */
    public const STATUS_OVER = 'over';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_WITHDRAWN = 'withdrawn';
    /** HR ended it, or took it back before it began. */
    public const STATUS_STOPPED = 'stopped';
    /** The last day passed and nobody in HR had answered. */
    public const STATUS_LAPSED = 'lapsed';

    /** Still going: an account's open ones never share a day. */
    public const OPEN = [self::STATUS_NEW, self::STATUS_APPROVED, self::STATUS_RUNNING];

    /** What HR can still say yes to. A no can turn into a yes. */
    public const APPROVABLE = [self::STATUS_NEW, self::STATUS_DECLINED];

    protected $table = 'hr_manager_leaves';

    protected $fillable = [
        'corporation_id', 'user_id', 'main_character_id', 'starts_on', 'ends_on', 'reason', 'status', 'by_hr', 'answer',
        'handled_by_user_id', 'handled_by_character_id', 'handled_at', 'started_at', 'back_on', 'member_unread',
    ];

    protected $casts = [
        'corporation_id'          => 'integer',
        'user_id'                 => 'integer',
        'main_character_id'       => 'integer',
        'starts_on'               => 'date',
        'ends_on'                 => 'date',
        'by_hr'                   => 'boolean',
        'handled_by_user_id'      => 'integer',
        'handled_by_character_id' => 'integer',
        'handled_at'              => 'datetime',
        'started_at'              => 'datetime',
        'back_on'                 => 'date',
        'member_unread'           => 'boolean',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    /** The last day is over. Leave without one never is. */
    public function isPast(): bool
    {
        return $this->ends_on !== null && $this->ends_on->lt(Carbon::today());
    }

    public function canBeApproved(): bool
    {
        return in_array($this->status, self::APPROVABLE, true) && !$this->isPast();
    }

    /** First and last day included. */
    public function days(): ?int
    {
        return $this->ends_on === null ? null : (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }
}
