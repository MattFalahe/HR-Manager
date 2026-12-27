<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

class SurveyQuestion extends Model
{
    /** A heading that groups the questions under it. Takes no answer. */
    public const TYPE_SECTION = 'section';
    /** Tick any number of boxes. */
    public const TYPE_MULTI = 'multi';
    /** Pick one. */
    public const TYPE_SINGLE = 'single';
    /** 1 to 5. */
    public const TYPE_RATING = 'rating';
    public const TYPE_SHORT = 'short';
    public const TYPE_LONG = 'long';

    public const TYPES = [
        self::TYPE_SECTION, self::TYPE_MULTI, self::TYPE_SINGLE,
        self::TYPE_RATING, self::TYPE_SHORT, self::TYPE_LONG,
    ];

    /** Types whose answer is one of a fixed list. */
    public const CHOICE_TYPES = [self::TYPE_MULTI, self::TYPE_SINGLE];

    protected $table = 'hr_manager_survey_questions';

    protected $fillable = [
        'survey_id', 'position', 'type', 'prompt', 'help', 'options', 'required',
    ];

    protected $casts = [
        'survey_id' => 'integer',
        'position'  => 'integer',
        'options'   => 'array',
        'required'  => 'boolean',
    ];

    public function takesAnswer(): bool
    {
        return $this->type !== self::TYPE_SECTION;
    }

    public function isChoice(): bool
    {
        return in_array($this->type, self::CHOICE_TYPES, true);
    }
}
