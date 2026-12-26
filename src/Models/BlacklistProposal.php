<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Characters a recruiter thinks belong on the blacklist, and what became of it.
 *
 * `characters` is a list of ['id' => int, 'name' => string]. A decision adds
 * 'listed' to each, and what HR knew to be theirs joins them with 'known'.
 */
class BlacklistProposal extends Model
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_WITHDRAWN = 'withdrawn';

    protected $table = 'hr_manager_blacklist_proposals';

    protected $fillable = [
        'user_id', 'main_character_id', 'corporation_id', 'one_player', 'characters', 'severity', 'reason', 'status',
        'answer', 'handled_by_user_id', 'handled_by_character_id', 'handled_at', 'unread',
    ];

    protected $casts = [
        'user_id'                 => 'integer',
        'main_character_id'       => 'integer',
        'corporation_id'          => 'integer',
        'one_player'              => 'boolean',
        'characters'              => 'array',
        'handled_by_user_id'      => 'integer',
        'handled_by_character_id' => 'integer',
        'handled_at'              => 'datetime',
        'unread'                  => 'boolean',
    ];

    public function isWaiting(): bool
    {
        return $this->status === self::STATUS_WAITING;
    }

    /** @return array<int, string> what the recruiter proposed, names by id */
    public function proposed(): array
    {
        return array_column(array_filter($this->characters ?? [], fn ($c) => empty($c['known'])), 'name', 'id');
    }

    /** @return array<int, string> what went on the blacklist, names by id */
    public function listed(): array
    {
        return array_column(array_filter($this->characters ?? [], fn ($c) => !empty($c['listed'])), 'name', 'id');
    }

    /** The main, whose alts the others are. Null when they are separate people. */
    public function mainId(): ?int
    {
        return $this->one_player ? array_key_first($this->proposed()) : null;
    }
}
