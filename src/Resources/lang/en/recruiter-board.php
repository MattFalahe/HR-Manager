<?php

// The recruiters' board is the same page as the members' info board. Only what
// has to be said differently is here.
return array_replace(require __DIR__ . '/board.php', [
    'title'        => 'Recruiter Board',
    'intro_label'  => 'News for the recruiters',
    'intro_body'   => 'What you post here is at the top of the HR Dashboard, for everybody with the Recruiter permission who belongs to the corporation. Members never see it. Use it for what to look for right now, how to answer applicants, or who to ask.',
    'pinned_help'  => 'It stays above the other posts on the Dashboard.',
    'until_help'   => 'Recruiters see it up to the end of this day, in EVE time. Left empty, it stays until you delete it.',
    'discord_nobody' => 'This post only shows on the HR Dashboard: no Discord webhook takes recruiter board posts yet. An HR admin can tick Recruiter board on one, under Settings.',
    'none'         => 'Nothing posted yet. The HR Dashboard shows the board with the first post.',
    'showed_until' => 'Shown until :date, recruiters no longer see it',
    'delete_confirm' => 'Delete ":title" for good? Recruiters no longer see it, and it can\'t be brought back.',

    'posted'          => 'Posted. Recruiters see it on the HR Dashboard.',
    'posted_not_told' => 'Posted, and recruiters see it on the HR Dashboard. Discord did not take the message, so nobody was told there.',
    'saved'           => 'Saved. Recruiters see the new version.',
    'saved_over'      => 'Saved. Its last day has passed, so recruiters don\'t see it.',

    // On the Dashboard
    'dashboard_title' => 'For recruiters',
    'write'           => 'Write',
    'older'           => '{1} One more post|[2,*] :n more posts',
]);
