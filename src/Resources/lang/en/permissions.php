<?php

return [
    'view_label'        => 'View',
    'view_description'  => 'Access the HR Manager help page',

    'member_label'       => 'Member',
    'member_description' => 'Open My Corp: your own year and time in the corp, the corp\'s surveys, squads to join, reports to HR, asking for leave and for alt invites. Only ever shows a member their own account. Give it to every member role, directors included.',

    'recruiter_label'       => 'Recruiter',
    'recruiter_description' => 'View and process applications, manage notes, perform character checks, handle alt invites, propose characters for the blacklist',

    'personnel_label'       => 'Personnel Manager',
    'personnel_description' => 'Everything a Recruiter can do, plus accept / reject applications — the hire/decline decision (mirrors EVE\'s in-game Personnel Manager role; no kick, no sensitive-data access). Grant alongside Recruiter.',

    'surveys_label'       => 'Surveys',
    'surveys_description' => 'Make surveys, open and close them, and read the results, live while a survey is still open. On a named survey that includes who said what. Works on its own, without Recruiter. Directors can do all this without it. A closed survey that has answers can only be deleted by a director or an admin.',

    'issues_label'       => 'Handle issues',
    'issues_description' => 'Read the issues members report from My Corp, answer them, change their status and leave notes for the others who handle them. Works on its own. Directors do not have it by themselves.',

    'technical_label'       => 'Handle technical issues',
    'technical_description' => 'The same for technical issues: a member needs help setting something up, such as SeAT, Discord, voice or the game. Works on its own. Directors do not have it by themselves.',

    'incidents_label'       => 'Handle incidents',
    'incidents_description' => 'The same for HR incidents: how somebody behaved. Give it only to people you would trust with a complaint about anybody. Works on its own. Directors do not have it by themselves.',

    'blacklist_label'       => 'Approve blacklist proposals',
    'blacklist_description' => 'Read the characters recruiters propose for the blacklist, put them on it or decline with a reason. Nobody can approve their own proposal. Works on its own, without Recruiter. Directors do not have it by themselves, though they can always add to the blacklist directly.',

    'board_label'       => 'Write on the info board',
    'board_description' => 'Post news on the Info board tab of My Corp, change and delete posts, and send them to Discord. Only for corporations they have a character in. Works on its own, without Recruiter. Directors can do all this without it.',
    'recruiter_board_label'       => 'Write on the recruiter board',
    'recruiter_board_description' => 'Post news for recruiters, which they read at the top of the HR Dashboard, change and delete posts, and send them to Discord. Only for corporations they have a character in. Works on its own, for a head recruiter who is not a director. Directors can do all this without it.',
    'leave_label'       => 'Handle leave requests',
    'leave_description' => 'Read the leave of absence members ask for on My Corp, with the reason, and approve, decline or end it. Nobody can answer their own request. Works on its own. Directors do not have it by themselves, though they can always put somebody on leave on the player page.',

    'director_label'       => 'Director',
    'director_description' => 'View member + player profiles (sensitive data), Corp Health, the corp\'s year, surveys, the message and squads on My Corp, manage templates, assign recruiters, accept/reject applications, refresh assessments',

    'admin_label'       => 'Admin',
    'admin_description' => 'Full control: settings, webhooks, every kind of report, delete applications, templates and reports',
];
