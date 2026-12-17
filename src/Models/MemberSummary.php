<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the nightly member-stats pass knows about an account as a whole: the
 * character set its months were last built from, and how far back each
 * source goes.
 */
class MemberSummary extends Model
{
    protected $table = 'hr_manager_member_summaries';

    protected $fillable = [
        'user_id', 'characters_hash', 'coverage', 'full_build_at', 'computed_at',
    ];

    protected $casts = [
        'user_id'       => 'integer',
        'coverage'      => 'array',
        'full_build_at' => 'datetime',
        'computed_at'   => 'datetime',
    ];
}
