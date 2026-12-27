<?php

return [
    'hr-manager' => [
        'name'          => 'HR Manager',
        'label'         => 'hr-manager::menu.hr_manager',
        'plural'        => true,
        'icon'          => 'fas fa-user-tie',
        'route_segment' => 'hr-manager',
        // Everybody with an entry below needs the way in: SeAT hides the whole
        // menu from anybody who does not hold one of these. SeAT admins pass
        // every one of them, so Diagnostics needs nothing here.
        'permission'    => ['hr-manager.recruiter', 'hr-manager.personnel', 'hr-manager.surveys', 'hr-manager.issues', 'hr-manager.technical', 'hr-manager.incidents', 'hr-manager.blacklist', 'hr-manager.director', 'hr-manager.admin'],
        'entries'       => [
            [
                'name'       => 'Dashboard',
                'label'      => 'hr-manager::menu.dashboard',
                'icon'       => 'fas fa-tachometer-alt',
                'route'      => 'hr-manager.dashboard',
                'permission' => 'hr-manager.recruiter',
            ],
            [
                'name'       => 'Applications',
                'label'      => 'hr-manager::menu.applications',
                'icon'       => 'fas fa-file-alt',
                'route'      => 'hr-manager.applications.index',
                'permission' => 'hr-manager.recruiter',
            ],
            [
                'name'       => 'Players',
                'label'      => 'hr-manager::menu.players',
                'icon'       => 'fas fa-user-friends',
                'route'      => 'hr-manager.players.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Members',
                'label'      => 'hr-manager::menu.members',
                'icon'       => 'fas fa-users',
                'route'      => 'hr-manager.members.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Former Members',
                'label'      => 'hr-manager::menu.former_members',
                'icon'       => 'fas fa-user-clock',
                'route'      => 'hr-manager.former-members.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Corp Health',
                'label'      => 'hr-manager::menu.corp_health',
                'icon'       => 'fas fa-heartbeat',
                'route'      => 'hr-manager.corp-health.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Corp Year',
                'label'      => 'hr-manager::menu.corp_year',
                'icon'       => 'fas fa-chart-bar',
                'route'      => 'hr-manager.corp-year.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Alt Invites',
                'label'      => 'hr-manager::menu.alt_requests',
                'icon'       => 'fas fa-user-plus',
                'route'      => 'hr-manager.alt-requests.index',
                'permission' => ['hr-manager.recruiter', 'hr-manager.personnel', 'hr-manager.director', 'hr-manager.admin'],
            ],
            [
                'name'       => 'Reports',
                'label'      => 'hr-manager::menu.reports',
                'icon'       => 'fas fa-inbox',
                'route'      => 'hr-manager.reports.index',
                'permission' => ['hr-manager.issues', 'hr-manager.technical', 'hr-manager.incidents', 'hr-manager.admin'],
            ],
            [
                'name'       => 'Surveys',
                'label'      => 'hr-manager::menu.surveys',
                'icon'       => 'fas fa-poll',
                'route'      => 'hr-manager.surveys.index',
                'permission' => ['hr-manager.surveys', 'hr-manager.director', 'hr-manager.admin'],
            ],
            [
                'name'       => 'My Corp Page',
                'label'      => 'hr-manager::menu.member_page',
                'icon'       => 'fas fa-id-badge',
                'route'      => 'hr-manager.member-page.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Recruitment Pages',
                'label'      => 'hr-manager::menu.landings',
                'icon'       => 'fas fa-bullhorn',
                'route'      => 'hr-manager.landings.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Watchlist',
                'label'      => 'hr-manager::menu.watchlist',
                'icon'       => 'fas fa-clipboard-list',
                'route'      => 'hr-manager.watchlist.index',
                'permission' => ['hr-manager.recruiter', 'hr-manager.blacklist', 'hr-manager.admin'],
            ],
            [
                'name'       => 'Intel Database',
                'label'      => 'hr-manager::menu.intel',
                'icon'       => 'fas fa-user-secret',
                'route'      => 'hr-manager.intel.index',
                'permission' => 'hr-manager.recruiter',
            ],
            [
                'name'       => 'Activity Log',
                'label'      => 'hr-manager::menu.audit',
                'icon'       => 'fas fa-history',
                'route'      => 'hr-manager.audit.index',
                'permission' => 'hr-manager.director',
            ],
            [
                'name'       => 'Diagnostics',
                'label'      => 'hr-manager::menu.diagnostics',
                'icon'       => 'fas fa-stethoscope',
                'route'      => 'hr-manager.diagnostic',
                'permission' => 'global.superuser',
            ],
            [
                'name'       => 'Settings',
                'label'      => 'hr-manager::menu.settings',
                'icon'       => 'fas fa-cog',
                'route'      => 'hr-manager.settings.index',
                'permission' => 'hr-manager.admin',
            ],
            [
                'name'       => 'Help & Documentation',
                'label'      => 'hr-manager::menu.help',
                'icon'       => 'fas fa-question-circle',
                'route'      => 'hr-manager.help',
                'permission' => 'hr-manager.view',
            ],
        ],
    ],

    // A menu of its own, outside HR Manager: that menu needs the recruiter
    // permission to show at all, and a member has none of HR's own
    // permissions. A single entry with no sub-menu links straight to the page.
    'hr-manager-my-corp' => [
        'name'          => 'My Corp',
        'label'         => 'hr-manager::menu.my_corp',
        'icon'          => 'fas fa-id-badge',
        'route_segment' => 'my-corp',
        'route'         => 'hr-manager.my-corp.index',
        'permission'    => 'hr-manager.member',
    ],
];
