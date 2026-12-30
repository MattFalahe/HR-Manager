<?php

namespace HrManager\Support;

use Illuminate\Support\Str;

/**
 * Markdown somebody in HR wrote and every member reads: the message from HR
 * and the info board.
 */
class MemberText
{
    /**
     * HTML is stripped and only safe links are kept, since every member opens
     * it. A new line stays a new line, the way everybody knows it from Discord.
     */
    public static function html(string $markdown): string
    {
        return (string) Str::markdown($markdown, [
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
            'renderer'           => ['soft_break' => "<br>\n"],
        ]);
    }
}
