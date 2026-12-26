<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/** A member asking for one of their own characters to be invited to the corp. */
class AltRequest extends Model
{
    public const STATUS_NEW = 'new';
    /** HR sent the invite in EVE and the character has not accepted it yet. */
    public const STATUS_INVITED = 'invited';
    /** Set by HR Manager itself once SeAT shows the character in the corp. */
    public const STATUS_JOINED = 'joined';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_WITHDRAWN = 'withdrawn';

    /** Still going: a character can have one of these at a time. */
    public const OPEN = [self::STATUS_NEW, self::STATUS_INVITED];

    /** What HR can set by hand. */
    public const BY_HR = [self::STATUS_INVITED, self::STATUS_DECLINED];

    /** What HR can still answer. An invite that went out in EVE is not taken back here. */
    public const ANSWERABLE = [self::STATUS_NEW, self::STATUS_DECLINED];

    protected $table = 'hr_manager_alt_requests';

    protected $fillable = [
        'corporation_id', 'user_id', 'character_id', 'main_character_id', 'note', 'status', 'answer',
        'handled_by_user_id', 'handled_by_character_id', 'handled_at', 'member_unread',
    ];

    protected $casts = [
        'corporation_id'          => 'integer',
        'user_id'                 => 'integer',
        'character_id'            => 'integer',
        'main_character_id'       => 'integer',
        'handled_by_user_id'      => 'integer',
        'handled_by_character_id' => 'integer',
        'handled_at'              => 'datetime',
        'member_unread'           => 'boolean',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function canBeAnswered(): bool
    {
        return in_array($this->status, self::ANSWERABLE, true);
    }
}
