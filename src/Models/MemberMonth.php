<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one account's characters did in one corporation in one calendar month.
 * Written only by MemberStatsService; pages read it and never compute it.
 */
class MemberMonth extends Model
{
    protected $table = 'hr_manager_member_months';

    protected $fillable = [
        'user_id', 'corporation_id', 'month',
        'kills', 'final_blows', 'losses',
        'pve_isk', 'mined_m3', 'mined_isk',
        'details', 'computed_at',
    ];

    protected $casts = [
        'user_id'        => 'integer',
        'corporation_id' => 'integer',
        'month'          => 'date',
        'kills'          => 'integer',
        'final_blows'    => 'integer',
        'losses'         => 'integer',
        'pve_isk'        => 'float',
        'mined_m3'       => 'float',
        'mined_isk'      => 'float',
        'details'        => 'array',
        'computed_at'    => 'datetime',
    ];
}
