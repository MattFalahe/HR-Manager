<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One member's answers. On an anonymous survey user_id, character_id and both
 * times stay empty and the id is random. member_key is the one way back to the
 * person, a keyed hash that exists only until the survey closes; it is hidden so
 * that no page or export can print it. Laravel's own timestamps are off because
 * a time would give the author away.
 */
class SurveyResponse extends Model
{
    protected $table = 'hr_manager_survey_responses';

    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'id', 'survey_id', 'user_id', 'character_id', 'answers', 'submitted_at', 'changed_at',
        'member_key', 'left_before_close', 'vote_value', 'member_since',
    ];

    protected $hidden = ['member_key'];

    protected $casts = [
        'survey_id'    => 'integer',
        'user_id'      => 'integer',
        'character_id' => 'integer',
        'answers'      => 'array',
        'submitted_at' => 'datetime',
        'changed_at'   => 'datetime',
        'left_before_close' => 'boolean',
        'vote_value'   => 'float',
        'member_since' => 'date',
    ];
}
