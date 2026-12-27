<?php

namespace HrManager\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One thing said on a report after it was sent, by the member or by HR.
 *
 * visibility decides who may read it, so nothing outside ReportService should
 * read these rows without it.
 */
class ReportMessage extends Model
{
    protected $table = 'hr_manager_report_messages';

    /** Everybody on the report, the member included. */
    public const PUBLIC = 'public';
    /** The people who handle reports. */
    public const TEAM = 'team';
    /** Only whoever wrote it. */
    public const OWN = 'own';

    public const VISIBILITIES = [self::PUBLIC, self::TEAM, self::OWN];

    protected $fillable = ['report_id', 'user_id', 'character_id', 'from_hr', 'body', 'visibility'];

    protected $casts = [
        'report_id'    => 'integer',
        'user_id'      => 'integer',
        'character_id' => 'integer',
        'from_hr'      => 'boolean',
    ];
}
