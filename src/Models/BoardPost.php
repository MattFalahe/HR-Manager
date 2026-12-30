<?php

namespace HrManager\Models;

use Carbon\Carbon;
use HrManager\Support\MemberText;
use Illuminate\Database\Eloquent\Model;

/** One post on the info board of a corporation, for its members or its recruiters. */
class BoardPost extends Model
{
    protected $table = 'hr_manager_board_posts';

    protected $fillable = [
        'corporation_id', 'audience', 'squads_only', 'title', 'body', 'pinned', 'featured', 'shows_until',
        'created_by_user_id', 'created_by_character_id', 'edited_at', 'edited_by_character_id',
    ];

    protected $casts = [
        'corporation_id'          => 'integer',
        'squads_only'             => 'boolean',
        'pinned'                  => 'boolean',
        'featured'                => 'boolean',
        'shows_until'             => 'date',
        'created_by_user_id'      => 'integer',
        'created_by_character_id' => 'integer',
        'edited_at'               => 'datetime',
        'edited_by_character_id'  => 'integer',
        'created_at'              => 'datetime',
    ];

    /** Its last day has passed, so nobody but HR sees it here any more. */
    public function isOver(): bool
    {
        return $this->shows_until !== null && $this->shows_until->lt(Carbon::today());
    }

    /** The text as it is read. */
    public function html(): string
    {
        return MemberText::html((string) $this->body);
    }

    /** How it begins, as plain text, for where Markdown cut in half would show. */
    public function excerpt(int $most): string
    {
        $text = preg_replace(['~<li>\s*(?:<p>)?~', '~</t[hd]>\s*<t[hd][^>]*>~'], ['• ', ' | '], $this->html());
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5);
        $text = trim((string) preg_replace("/\n\s*\n+/", "\n\n", $text));
        if (mb_strlen($text) <= $most) {
            return $text;
        }

        return rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, $most))) . ' …';
    }
}
