<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the daily member-stats pass knows about an account as a whole: which
 * characters and corporations its finished months count, and how far back each
 * source goes.
 */
class MemberSummary extends Model
{
    protected $table = 'hr_manager_member_summaries';

    protected $fillable = [
        'user_id', 'characters_hash', 'counted_history', 'coverage', 'full_build_at', 'computed_at',
    ];

    protected $casts = [
        'user_id'       => 'integer',
        'counted_history' => 'array',
        'coverage'      => 'array',
        'full_build_at' => 'datetime',
        'computed_at'   => 'datetime',
    ];
}
