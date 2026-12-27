<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One corporation's own figures for one calendar month. Written only by
 * MemberStatsService.
 */
class CorpMonth extends Model
{
    protected $table = 'hr_manager_corp_months';

    protected $fillable = [
        'corporation_id', 'month',
        'kills', 'losses', 'isk_in', 'isk_out',
        'pve_isk', 'mined_m3', 'mined_isk', 'active_members',
        'details', 'computed_at',
    ];

    protected $casts = [
        'corporation_id' => 'integer',
        'month'          => 'date',
        'kills'          => 'integer',
        'losses'         => 'integer',
        'isk_in'         => 'float',
        'isk_out'        => 'float',
        'pve_isk'        => 'float',
        'mined_m3'       => 'float',
        'mined_isk'      => 'float',
        'active_members' => 'integer',
        'details'        => 'array',
        'computed_at'    => 'datetime',
    ];
}
