<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing that happened to a survey or a report. Written by TimelineService. */
class TimelineEntry extends Model
{
    protected $table = 'hr_manager_timeline';

    protected $fillable = [
        'subject_type', 'subject_id', 'event', 'user_id', 'character_id',
        'old_value', 'new_value', 'reason',
    ];

    protected $casts = [
        'subject_id'   => 'integer',
        'user_id'      => 'integer',
        'character_id' => 'integer',
    ];
}
