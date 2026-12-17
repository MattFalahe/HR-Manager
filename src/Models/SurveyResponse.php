<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One member's answers. On an anonymous survey user_id, character_id and both
 * times stay empty, and the key is random, so nothing here leads back to the
 * person. Laravel's own timestamps are off for that reason.
 */
class SurveyResponse extends Model
{
    protected $table = 'hr_manager_survey_responses';

    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'id', 'survey_id', 'user_id', 'character_id', 'answers', 'submitted_at', 'changed_at',
    ];

    protected $casts = [
        'survey_id'    => 'integer',
        'user_id'      => 'integer',
        'character_id' => 'integer',
        'answers'      => 'array',
        'submitted_at' => 'datetime',
        'changed_at'   => 'datetime',
    ];
}
