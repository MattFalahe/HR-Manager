<?php

/**
 * HR Manager Permissions
 *
 * Permission model:
 *   view      - Base access (help page only)
 *   member    - My Corp: a member's own year and time in the corp, and the
 *               corp's surveys. Separate from view, which some installs give
 *               to people who are not members.
 *   recruiter - View/process applications, manage notes, character checks
 *   personnel - Recruiter + accept/reject applications (mirrors EVE's Personnel
 *               Manager role: the hire/decline decision, no kick). Grant it
 *               alongside recruiter.
 *   surveys   - Make, run and read surveys, live while they are open. An
 *               add-on like personnel, for somebody who is not a director;
 *               directors and admins can do it anyway.
 *   board     - Write on the info board of My Corp. An add-on like surveys, which
 *               directors and admins do not need.
 *   issues    - Read and handle the issues members report. An add-on.
 *   technical - The same for members who need help setting something up.
 *   incidents - The same for HR incidents. No tier brings any of these, not
 *               even director: who reads about somebody's conduct is a choice
 *               of its own. Only admin has them all.
 *   blacklist - Approve or decline what recruiters propose for the blacklist.
 *               An add-on no tier brings either, except admin.
 *   leave     - Approve or decline the leave members ask for. An add-on no
 *               tier brings either, except admin.
 *   director  - Member + player profiles (sensitive data), Corp Health, templates, accept/reject applications
 *   admin     - Full control: settings, webhooks, delete actions
 *
 * Higher tiers inherit all lower tier permissions via controller logic.
 */
return [
    'view' => [
        'label' => 'hr-manager::permissions.view_label',
        'description' => 'hr-manager::permissions.view_description',
        'division' => 'corporation',
    ],

    'member' => [
        'label' => 'hr-manager::permissions.member_label',
        'description' => 'hr-manager::permissions.member_description',
        'division' => 'corporation',
    ],

    'recruiter' => [
        'label' => 'hr-manager::permissions.recruiter_label',
        'description' => 'hr-manager::permissions.recruiter_description',
        'division' => 'corporation',
    ],

    'personnel' => [
        'label' => 'hr-manager::permissions.personnel_label',
        'description' => 'hr-manager::permissions.personnel_description',
        'division' => 'corporation',
    ],

    'surveys' => [
        'label' => 'hr-manager::permissions.surveys_label',
        'description' => 'hr-manager::permissions.surveys_description',
        'division' => 'corporation',
    ],

    'board' => [
        'label' => 'hr-manager::permissions.board_label',
        'description' => 'hr-manager::permissions.board_description',
        'division' => 'corporation',
    ],

    'recruiter_board' => [
        'label' => 'hr-manager::permissions.recruiter_board_label',
        'description' => 'hr-manager::permissions.recruiter_board_description',
        'division' => 'corporation',
    ],

    'issues' => [
        'label' => 'hr-manager::permissions.issues_label',
        'description' => 'hr-manager::permissions.issues_description',
        'division' => 'corporation',
    ],

    'technical' => [
        'label' => 'hr-manager::permissions.technical_label',
        'description' => 'hr-manager::permissions.technical_description',
        'division' => 'corporation',
    ],

    'incidents' => [
        'label' => 'hr-manager::permissions.incidents_label',
        'description' => 'hr-manager::permissions.incidents_description',
        'division' => 'corporation',
    ],

    'blacklist' => [
        'label' => 'hr-manager::permissions.blacklist_label',
        'description' => 'hr-manager::permissions.blacklist_description',
        'division' => 'corporation',
    ],

    'leave' => [
        'label' => 'hr-manager::permissions.leave_label',
        'description' => 'hr-manager::permissions.leave_description',
        'division' => 'corporation',
    ],

    'director' => [
        'label' => 'hr-manager::permissions.director_label',
        'description' => 'hr-manager::permissions.director_description',
        'division' => 'corporation',
    ],

    'admin' => [
        'label' => 'hr-manager::permissions.admin_label',
        'description' => 'hr-manager::permissions.admin_description',
        'division' => 'corporation',
    ],
];
