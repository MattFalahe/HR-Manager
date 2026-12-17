<?php

namespace HrManager\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A survey for one corporation's members.
 *
 * status is what a director set: draft, open or closed. Whether members can
 * answer right now also depends on the dates, so pages ask isAnswerable()
 * rather than reading status.
 */
class Survey extends Model
{
    public const STATUS_DRAFT  = 'draft';
    public const STATUS_OPEN   = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $table = 'hr_manager_surveys';

    protected $fillable = [
        'corporation_id', 'title', 'intro',
        'anonymous', 'status', 'opens_at', 'closes_at',
        'show_numbers', 'numbers_year', 'share_results',
        'created_by', 'closed_at', 'closed_by',
        'opened_notified_at', 'closed_notified_at', 'numbers_snapshot',
    ];

    protected $casts = [
        'corporation_id'     => 'integer',
        'anonymous'          => 'boolean',
        'opens_at'           => 'datetime',
        'closes_at'          => 'datetime',
        'show_numbers'       => 'boolean',
        'numbers_year'       => 'integer',
        'share_results'      => 'boolean',
        'created_by'         => 'integer',
        'closed_at'          => 'datetime',
        'closed_by'          => 'integer',
        'opened_notified_at' => 'datetime',
        'closed_notified_at' => 'datetime',
        'numbers_snapshot'   => 'array',
    ];

    public function questions()
    {
        return $this->hasMany(SurveyQuestion::class, 'survey_id')->orderBy('position')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /** Published, and its open date has come. */
    public function hasStarted(?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();

        return $this->status === self::STATUS_OPEN
            && ($this->opens_at === null || $this->opens_at->lte($now));
    }

    /** Published, started, and not past its close date. */
    public function isAnswerable(?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();

        return $this->hasStarted($now)
            && ($this->closes_at === null || $this->closes_at->gt($now));
    }

    /**
     * What members are told, in one word: scheduled, open, closing (past its
     * date, waiting for the closing pass), closed or draft.
     */
    public function phase(?Carbon $now = null): string
    {
        $now = $now ?: Carbon::now();

        if ($this->status === self::STATUS_DRAFT) {
            return 'draft';
        }
        if ($this->status === self::STATUS_CLOSED) {
            return 'closed';
        }
        if (!$this->hasStarted($now)) {
            return 'scheduled';
        }

        return $this->isAnswerable($now) ? 'open' : 'closing';
    }
}
