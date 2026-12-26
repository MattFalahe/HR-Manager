<?php

namespace HrManager\Models;

use Carbon\Carbon;
use HrManager\Services\VoteValueService;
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
        'answers_dropped', 'roster_at_close',
        'vote_kind', 'vote_max', 'vote_result', 'alt_days',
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
        'answers_dropped'    => 'integer',
        'roster_at_close'    => 'integer',
        'vote_max'           => 'integer',
        'vote_result'        => 'array',
        'alt_days'           => 'integer',
    ];

    public function questions()
    {
        return $this->hasMany(SurveyQuestion::class, 'survey_id')->orderBy('position')->orderBy('id');
    }

    /** How answers count. Equal for everything from before there was a choice. */
    public function voteKind(): string
    {
        return in_array($this->vote_kind, VoteValueService::KINDS, true) ? $this->vote_kind : VoteValueService::EQUAL;
    }

    public function isWeighted(): bool
    {
        return $this->voteKind() !== VoteValueService::EQUAL;
    }

    /**
     * When it opened, or will: what time in the corporation is measured up to.
     * A draft without a date would open now.
     */
    public function openedAt(): Carbon
    {
        if ($this->isWaiting()) {
            return $this->opens_at !== null && $this->opens_at->isFuture() ? $this->opens_at->copy() : Carbon::now();
        }

        return ($this->opens_at ?? $this->opened_notified_at ?? Carbon::now())->copy();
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

    /** When it ends, or when it did for one that was closed by hand before its date. */
    public function endsAt(): ?Carbon
    {
        if (!$this->isClosed() || $this->closed_at === null) {
            return $this->closes_at;
        }

        return $this->closes_at === null || $this->closed_at->lt($this->closes_at) ? $this->closed_at : $this->closes_at;
    }

    /**
     * Not opened yet: a draft, or one that opens by itself at its date. Until
     * then everything about it can still change.
     */
    public function isWaiting(): bool
    {
        return $this->isDraft()
            || ($this->phase() === 'scheduled' && $this->opened_notified_at === null);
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
