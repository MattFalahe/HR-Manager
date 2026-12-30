<?php

return [
    'help_documentation' => 'HR Manager - Help & Documentation',
    'navigation'         => 'Navigation',

    // Sidebar labels
    'overview'           => 'Overview',
    'getting_started'    => 'Getting Started',
    'features'           => 'Features',
    'recruitment_site'   => 'Recruitment Site',
    'applications'       => 'Applications',
    'activity_tiers'     => 'Activity Tiers',
    'corp_health'        => 'Corp Health',
    'purge_workflow'     => 'Purge Workflow',
    'players_members'    => 'Players & Members',
    'notes'              => 'Notes',
    'notifications'      => 'Notifications',
    'integrations'       => 'Integrations',
    'plugins'            => 'Plugins & Ecosystem',
    'my_corp'            => 'My Corp, Surveys & Reports',

    // On what the latest release adds. Change the version here and move the
    // badges with every release.
    'diagnostics'        => 'Diagnostics',
    'diagnostics_intro'  => 'For finding out why something does not work. It changes nothing; the only thing it sends is a test message, when you press the button for it.',
    'diagnostics_where'  => 'It is in the menu above Settings, at <code>/hr-manager/diagnostic</code>. Only SeAT admins see it and can open it, HR Manager\'s own Admin permission is not enough. That goes for this page of Help too.',
    'diagnostics_open'   => 'Open Diagnostics',
    'diagnostics_tabs'   => [
        'Health Checks'     => 'A quick look at everything. Start here.',
        'Master Test'       => 'Runs all checks at once and counts what passed. After an install or an upgrade.',
        'System Validation' => 'Tables, scheduled commands, the link to Manager Core, and what HR did with the events other plugins sent.',
        'Ecosystem Map'     => 'What HR sends to other plugins, and what it gets from them.',
        'Settings Health'   => 'Switches that are on but cannot do anything, the token watchdog among them.',
        'Data Integrity'    => 'Member lists that stopped updating, figures left behind, and surveys, reports, alt invites and blacklist proposals that wait too long.',
        'Notification Test' => 'A test message to a webhook you pick.',
        'Application Trace' => 'One application from start to finish: who did what, and when.',
    ],
    'performance'        => 'Performance',
    'performance_title'  => 'Performance: memory for the database',
    'performance_intro'  => 'A suggestion, not something you have to do: HR Manager and SeAT work without it. MariaDB keeps what it uses most in memory, and takes <strong>128 MB</strong> for that when nobody tells it otherwise. After a few years SeAT\'s data no longer fits, so it reads the same rows from disk over and over, and pages wait for it. Giving it more can make all of SeAT faster.',
    'performance_tests' => '<strong>In my tests HR Manager\'s slow pages took 45 to 90% less time</strong>, with 8 GB in place of 128 MB, a few years of data and nothing else changed. Pages that were quick already stayed about the same. Yours can gain more, less or nothing: it depends on the server, its disk, how much data there is and what else runs on it.',
    'performance_here'   => 'This server',
    'performance_set'    => 'The database may use <strong>:size</strong> of memory.',
    'performance_data'   => 'SeAT has <strong>:size</strong> of data, its lists of old jobs not counted.',
    'performance_ram'    => 'The server has <strong>:size</strong> of RAM.',
    'performance_ram_elsewhere' => 'The database is on another machine, so HR Manager cannot see how much RAM there is. Go by that machine\'s RAM in the table below.',
    'performance_enough' => '<strong>That is enough.</strong> There is nothing to do here.',
    'performance_suggested' => '<strong>Suggested: :size.</strong> The lines further down already have it filled in.',
    'performance_unknown' => 'The database did not say how much it uses. Go by the table below.',
    'performance_how_much' => 'How much to give it',
    'performance_rule'   => '<strong>A quarter of the server\'s RAM</strong>, as long as SeAT, its workers and the database share that server, which is the usual setup. A worker takes about 200 MB, and there are more of them when a lot is going on. With 2 GB it is less than a quarter, because SeAT hardly has enough itself.',
    'performance_col_ram' => 'The server\'s RAM',
    'performance_col_set' => 'For the database',
    'performance_col_left' => 'Left for everything else',
    'performance_no_more' => '<strong>Twice your data is plenty.</strong> Once all of it fits, more brings nothing. On a big server with a small SeAT, take that instead of a quarter.',
    'performance_shared' => '<strong>Something else heavy on the same server?</strong> Take a quarter of what it leaves free, not of all the RAM.',
    'performance_alone'  => '<strong>The database has a machine to itself?</strong> It can have a lot more there, <a href="https://mariadb.com/docs/server/ha-and-performance/mariadb-memory-allocation" target="_blank" rel="noopener">60 to 70% of the RAM</a> by MariaDB\'s own guide.',
    'performance_too_much' => '<strong>More is not safer.</strong> When a server runs out of memory, Linux usually stops the biggest program on it, and that is the database. If you are not sure, start one step lower.',
    'performance_docker' => 'With Docker',
    'performance_docker_file' => 'In the folder SeAT\'s compose files are in, <code>/opt/seat-docker</code> as a rule, put this in <code>docker-compose.override.yml</code>. Make the file if there is none.',
    'performance_docker_merge' => 'If you have that file already, copy it somewhere first and add only the <code>mariadb</code> part, under the <code>services:</code> that is there.',
    'performance_docker_restart' => 'Take SeAT down and start it again, with the new file named too. SeAT is away for a minute or two, and picks up plugin updates as it does on every start.',
    'performance_docker_name_it' => 'With a proxy of your own it is <code>docker-compose.proxy.yml</code> instead of the traefik one. <strong>Keep naming <code>docker-compose.override.yml</code> from now on</strong>: Docker leaves it out when it is not in the command, and the database is back to 128 MB.',
    'performance_check'  => 'Look at <strong>Diagnostics &rarr; Health Checks</strong>, or at the top of this page. Both show what the database has now. The first pages after a start are still slow, until its memory has filled up.',
    'performance_docker_update' => '<strong>Updating SeAT does not undo it.</strong> <code>pull</code> gets new images and leaves your files alone, and SeAT never ships an override file.',
    'performance_bare'   => 'Without Docker',
    'performance_bare_file' => 'On Debian and Ubuntu, put this in a new file, <code>/etc/mysql/mariadb.conf.d/90-seat.cnf</code>. A file of its own stays when MariaDB is updated.',
    'performance_bare_check' => 'Stop SeAT\'s workers, restart MariaDB and start the workers again. Then look at Diagnostics.',
    'performance_watch' => 'Afterwards: watch it for at least 7 days',
    'performance_watch_why' => 'A quick look right after the change says little. The database takes its time to fill the memory, and the busy evenings, the nightly jobs and the weekend each load the server differently. Give it a week before you decide whether it stays.',
    'performance_watch_memory' => '<strong>Free memory and swap</strong>, also during the nightly jobs. Memory that keeps running low, or swap that keeps growing, means the database has too much.',
    'performance_watch_restarts' => '<strong>Restarts nobody asked for.</strong> A database that stops by itself was most likely stopped because the memory ran out.',
    'performance_watch_pages' => '<strong>The pages you use most</strong>, at a quiet hour and at a busy one, compared with how they were before.',
    'performance_watch_back' => 'If the server gets into trouble or nothing gets better, go a step lower or take the lines out again, and start SeAT once more. Your data is the same either way.',

    'new_badge'          => 'New in 1.1.2',

    'permissions'        => 'Permissions',
    'commands'           => 'Commands',
    'faq'                => 'FAQ',

    // Legacy alias kept for older blade refs
    'templates'          => 'Form Templates',
    'member_profiles'    => 'Member Profiles',

    // Misc
    'search_placeholder' => 'Search help...',
    'search_nothing'     => 'Nothing in Help has those words. Try a shorter or a different one.',
    'tip_label'          => 'Tip',

    // ============================================================
    // OVERVIEW
    // ============================================================
    'plugin_info_title' => 'Plugin Information',
    'author'            => 'Author',
    'github_repo'       => 'GitHub Repository',
    'changelog'         => 'Full Changelog',
    'report_issues'     => 'Report Issues',
    'readme'            => 'README',
    'discord'           => 'SeAT Discord',
    'partner_title'     => 'Support my work',
    'partner_desc'      => 'I\'m an EVE Online Partner. HR Manager is free and stays free, but if you want to support my work on it and the other plugins, enter my creator code at checkout when you buy something in the <a href="https://store.eveonline.com/" target="_blank" rel="noopener">EVE Online store</a>. It costs you nothing extra.',
    'partner_copy'      => 'Copy',
    'partner_copied'    => 'Copied',
    'partner_case'      => 'Capitals or not, either works.',
    'support_project'   => 'Support the Project',

    // Version Status card
    'version_status_title'  => 'Version Status',
    'installed'             => 'Installed',
    'latest_release'        => 'Latest release',
    'unknown'               => 'unknown',
    'view_release_notes'    => 'View release notes',
    'upgrade_recipe'        => 'Upgrade recipe (SeAT Docker stack)',
    'upgrade_recipe_note'   => 'Container boot pulls the latest plugin via Composer, runs new migrations, and re-seeds schedules automatically.',
    'version_check_note'    => 'Installed version resolved via Composer when available, falling back to hr-manager.config.php. Latest checked via Packagist (6h cache, safe on outages).',

    // Quick Links + Key Features cards
    'quick_links_title'     => 'Quick Links',
    'key_features_title'    => 'Key Features',
    'feat_public_tracking'      => 'Public tracking link',
    'feat_public_tracking_desc' => 'Applicants bookmark a private URL to check status without logging in.',
    'feat_multi_handler'        => 'Multi-handler tracking',
    'feat_multi_handler_desc'   => 'Multiple recruiters can collaborate on the same application with role labels.',
    'feat_titles_roles'         => 'In-game titles + roles',
    'feat_titles_roles_desc'    => 'Corp titles + direct roles surfaced per character with high-impact callouts.',
    'support_list'      => '<ul style="margin-top: 10px; margin-bottom: 0;">
        <li>⭐ Star the GitHub repository</li>
        <li>🐛 Report bugs and issues</li>
        <li>💡 Suggest new features</li>
        <li>🔧 Contribute code improvements</li>
        <li>🌟 Share with other SeAT users</li>
    </ul>',

    'welcome_title' => 'Welcome to HR Manager — Two Faces',
    'welcome_desc'  => 'The new era of recruitment and corporation management for SeAT v5. One face is for the people who run a corporation, the other for everybody in it, and both read the same data.',

    'what_is_title' => 'What is HR Manager?',
    'what_is_desc'  => 'HR Manager is a plugin for EVE Online corporations on SeAT v5. It helps the people who run a corporation decide <strong>who gets in</strong>, with public recruitment pages, eligibility gates, applications and background checks, and look after <strong>who stays</strong>, with one page per player and all their alts, Corp Health, the purge workflow, surveys and Corp Year. And it gives everybody in the corporation a page of their own, <strong>My Corp</strong>. It runs on its own and shows more when sibling plugins (Manager Core, Mining Manager, Ratting Manager, Corp Wallet Manager, SeAT Connector) are installed.',

    'key_benefit'      => 'Key benefit',
    'key_benefit_desc' => 'It is all in one place. You see the whole history of every human, from the first visit to a landing page through every alt, status change and note, and your members see what they did for the corp, without anybody leaving SeAT.',

    // Two Faces is the plugin's branding: one face for the people who run a
    // corp, one for its members. Promoted to the headline card on the Help
    // Overview tab with a gradient-framed hero treatment.
    'brand_tagline'        => 'HR Manager · The new era of recruitment and corporation management',
    'two_faces_title'      => 'Two Faces',
    'two_faces_intro'      => 'HR Manager began as a tool for the people who run a corp: one half brought people in, the other looked after them. Since version 1.1 that is one face, and the other belongs to <strong>everybody in the corp</strong>. Same data, two faces, one promise.',
    'face_corp_title'      => 'For the corporation',
    'face_corp_body'       => '<strong>Who gets in, who stays.</strong> Public recruitment pages at <code>/recruit/{ticker}/{slug}</code> that need no SeAT account, applications with background checks, and a tracking page for the applicant. Then one row per human with all their alts, Corp Health, the purge workflow with its 24-hour cooldown warnings, surveys, and every year of the corp kept.',
    'face_member_title'    => 'For its members',
    'face_member_body'     => '<strong>What\'s in it for me?</strong> <strong>My Corp</strong> shows members their own months and years in the corp, with all their characters together or each apart. They answer surveys, report a problem and read the answer, ask for an alt to be invited and apply for squads. They only ever see their own account there, and nothing HR keeps about them: no notes, no flags, no intel.',

    'brand_motto_part_1'   => 'Recruit',
    'brand_motto_part_2'   => 'Assess',
    'brand_motto_part_3'   => 'Retain',
    'brand_motto_part_4'   => 'Listen',

    // ============================================================
    // GETTING STARTED
    // ============================================================
    'getting_started_title' => 'Getting Started',
    'getting_started_intro' => 'After installing the package and waiting for SeAT to auto-run migrations, you have an empty plugin. Follow these steps to bring it online for your corp.',

    'first_run_title'         => 'First-run checklist',
    'step_template_title'     => 'Create at least one form template',
    'step_template_body'      => 'Go to <strong>Recruitment Pages &amp; Info &rarr; Form Templates</strong> and create a recruitment form. Tie it to your corp so applications are routed to your recruiters.',
    'step_landing_title'      => 'Create a recruitment landing',
    'step_landing_body'       => 'Open <strong>Recruitment Pages &amp; Info</strong>, create a page, pick a visual template, set eligibility (sec status, SP, age, blacklists, etc.), and publish. The public URL becomes <code>/recruit/{ticker}/{slug}</code>.',
    'step_tiers_title'        => 'Map your activity tiers',
    'step_tiers_body'         => 'Go to <strong>Tiers</strong> and pick the default thresholds for L0 / L1 / L2 / L3, or override them per corp. These thresholds drive Corp Health classification.',
    'step_webhooks_title'     => 'Wire up Discord webhooks',
    'step_webhooks_body'      => 'In <strong>Settings → Webhooks</strong>, add Discord webhook URLs and pick which categories fire to each one. Use the Pick role button if you have Discord role data from SeAT Broadcast or SeAT Connector.',
    'getting_started_tip' =>'You do not have to wire up Manager Core, Mining Manager, or Corp Wallet Manager. HR Manager runs standalone and adds extra signals when they are installed.',

    // ============================================================
    // FEATURES — detailed prose, not tooltip teasers
    // ============================================================
    'features_title' => 'Feature Highlights',
    'features_intro' => 'A walk-through of every feature in HR Manager, organized into ten groups. Each group covers what the feature does, its key capabilities, where to find it in the UI, any heads-up gotchas, and related cross-references. Use the sidebar nav to jump between sections when you only need one.',

    'feat_capabilities'   => 'Key capabilities',
    'feat_where_label'    => 'Where to find it',
    'feat_heads_up_label' => 'Heads up',

    // Legacy keys for the now-replaced feature-item grid (Key Features
    // card on the Overview still uses them).
    'feat_public_landings'      => 'Public landing pages',
    'feat_public_landings_desc' => 'Four visual templates, per-corp ticker URLs, IP-hashed analytics, eligibility gates.',
    'feat_eligibility'          => 'Eligibility engine',
    'feat_eligibility_desc'     => 'Sec status / SP / age / blacklist / whitelist gates with manual-review escape hatch.',
    'feat_tiers'                => 'Activity tiers',
    'feat_tiers_desc'           => 'L-1 Applicant through L3 Director with configurable per-corp thresholds.',
    'feat_corp_health'          => 'Corp Health classifier',
    'feat_corp_health_desc'     => 'Active / at risk / inactive / dead weight buckets with inactive director alerts.',
    'feat_purge'                => 'Purge workflow',
    'feat_purge_desc'           => 'T-7 / T-3 / T-48 / T-0 reminder ladder, blinking 24h cooldown warning.',
    'feat_history'              => 'History timeline',
    'feat_history_desc'         => 'Status changes, purges, notes, milestones, wallet events — survives corp moves.',
    'feat_assessment'           => 'Applicant assessment',
    'feat_assessment_desc'      => 'Automated green / amber / red recruiter verdict from corp-hopping, NPC-parking, age, sec status, watchlist, zKill PvP + SP.',
    'feat_counterintel'         => 'Counter-intelligence',
    'feat_counterintel_desc'    => 'Blacklist / whitelist with account-wide screening on submit — auto-flags a spy\'s other characters, cross-corp / alliance scan, and a full character dossier.',
    'feat_alignment'            => 'Role &amp; title alignment',
    'feat_alignment_desc'       => 'Do a player\'s alts hold the same in-game corp titles + roles as their main? Drift between main and alts (and between SeAT and in-game) is flagged.',
    'feat_activity_log'         => 'Activity log',
    'feat_activity_log_desc'    => 'Opt-in director audit trail — who viewed and did what: page views, privilege grants, decisions, security actions, notifications. 180-day retention.',
    'feat_my_corp'              => 'My Corp, surveys & reports',
    'feat_my_corp_desc'         => 'A page for every member: their year in the corp, a time line of their characters, surveys, squads to join, reports to HR and alt invites.',
    'feat_token_coverage'       => 'ESI token &amp; scope coverage',
    'feat_token_coverage_desc'  => 'Every member\'s ESI key graded OK / missing-scopes / lost / never-linked, with loss alerts and a corp coverage card — spot a dead or delinked key fast.',
    'feat_discord'              => 'Discord identity',
    'feat_discord_desc'         => 'Discord username + role pull via SeAT Connector on every member profile.',
    'feat_pvp'                  => 'Recent PvP',
    'feat_pvp_desc'             => 'zKillboard summary card on each member profile (30-min cache).',
    'feat_notifications'        => 'Group notifications',
    'feat_notifications_desc'   => 'Per-category Discord routing with role mention support.',

    // 1. Recruitment funnel
    'feat_recruitment_funnel'      => 'Recruitment Funnel',
    'feat_recruitment_funnel_desc' => 'The public-facing half of HR Manager. Prospective members never need a SeAT account: they hit a landing page, submit an application, get a bookmarkable tracking link, and can come back to check status without ever logging in. Eligibility gates filter weak applications before they reach you, and IP-hashed analytics tell you which landings perform.',
    'feat_rf_cap_1' => '<strong>Four visual templates</strong> — Classic (hero + body + CTA), Showcase (image-heavy), Minimal (text-only, fast-loading), Industrial (utility-style). Pick per landing.',
    'feat_rf_cap_2' => '<strong>Per-corp ticker URLs</strong> in the form <code>/recruit/{ticker}/{slug}</code>. Multiple landings per corp allowed (e.g. one for PvP recruits, one for industrial).',
    'feat_rf_cap_3' => '<strong>Eligibility engine</strong>: security status min/max, total SP minimum, character age in days, blacklist / whitelist corps and alliances, SeAT Connector requirement. Applicants who fail can still submit via a manual-review escape hatch — the recruiter sees which checks failed.',
    'feat_rf_cap_4' => '<strong>Four post-submission modes</strong>: show a Discord invite, hand off to SeAT Connector for auto-roling, render custom Markdown, or a deliberate None (show nothing extra). Pair any of them with the always-visible <em>Next steps notes</em> field for free-form director-authored messages.',
    'feat_rf_cap_5' => '<strong>IP-hashed analytics</strong> dashboard per landing: visits, conversion to apply-click, conversion to submission, top referrers. No raw IPs stored; analytics survive privacy audits.',
    'feat_rf_cap_6' => '<strong>Register-all-characters on the apply form</strong>: the applicant sees which characters recruiters will review and is told to link <em>every</em> character and alt (not just their main) via SeAT\'s add-character SSO. A <strong>returning member</strong> who has characters HR already knows (from the player-identity record) but has not re-authed gets a blinking red warning listing the missing ones, so they re-add everything before submitting. A warning, never a hard gate.',
    'feat_rf_where' => 'Sidebar &rarr; <strong>Recruitment Pages &amp; Info</strong> for the pages, and its <strong>Form Templates</strong> tab for the application forms they use. The public URL is shown at the top of every landing edit page.',

    // 2. Application workflow
    'feat_app_workflow'      => 'Application Workflow',
    'feat_app_workflow_desc' => 'Submitted applications enter a six-state lifecycle (Applied &rarr; Under Review &rarr; Interview &rarr; Accepted / Rejected / Withdrawn) with a full audit trail. Multi-handler tracking lets several recruiters collaborate on one application, re-applicant detection surfaces prior history, and watchlist matches flag known good or bad actors on arrival.',
    'feat_aw_cap_1' => '<strong>Status state machine</strong> with role-gated transitions. Recruiters can move to Under Review / Interview; directors can Accept / Reject. Every transition is logged with actor, timestamp, and optional comment.',
    'feat_aw_cap_2' => '<strong>Multi-handler tracking</strong>: any recruiter can <em>Join as handler</em> on an application. Auto-tracks anyone who changes status. Optional role labels ("Reviewer", "Interviewer", "Background check"). Whoever joins first is the <strong>main handler</strong>, the others help. The applications index shows both, + a green check if you\'re one, and <em>Handled by me</em> lists only yours.',
    'feat_aw_cap_3' => '<strong>Re-applicant prior history</strong>: when an applicant has a previously accepted application to the same corp, a card surfaces above the answers showing prior accepted apps + lifetime contribution + percentile rank via CWM (when installed). Helps recruiters judge "should we accept this person back".',
    'feat_aw_cap_4' => '<strong>Watchlist banners</strong> at the top of the detail page: red for blacklist match, green for whitelist match. Carries the reason, severity, and added-by info inline so the recruiter sees it before reading any answers.',
    'feat_aw_cap_5' => '<strong>URL auto-linkification</strong> in answers: when applicants paste zKill / Discord / forum URLs into text or textarea answers, they render as clickable links automatically. Same goes for the public tracking page.',
    'feat_aw_cap_6' => '<strong>Undo an accidental status change</strong> (director-only): revert the last status change on an application. The mistake is <em>voided</em> rather than deleted &mdash; it stays in the internal history struck-through with who reverted it and why, but is <strong>hidden from the applicant\'s tracking timeline</strong>, and the status is restored to what it was. So a misclicked <em>Rejected</em> never lingers on the applicant\'s page. Requires a written reason (audited), works on terminal states too (that is the main case), and undoes one step at a time. Reverting an <em>Accepted</em> warns first: it restores the status but does NOT roll back what the acceptance already triggered (Discord onboarding, access grants, notifications already sent).',
    'feat_aw_where' => 'Sidebar &rarr; <strong>Applications</strong> for the index + detail view. Joining as handler is a button on the detail-page sidebar.',

    // 3. Members & Players views
    'feat_member_player_views'      => 'Members & Players Views',
    'feat_member_player_views_desc' => 'Two complementary views of your corp roster. Members is per-character (one row per character including unregistered alts); Players is per-human (one row per SeAT user, aggregating their alts). Both are gated to <strong>director</strong> access because the profiles expose sensitive per-character ESI and assessment data; the page intro banners on each explain when to use which.',
    'feat_mpv_members_heading' => 'Members — per-character roster',
    'feat_mpv_members_body'    => 'Reads SeAT\'s authoritative <code>corporation_members</code> table (populated by a director-scoped <code>read_corporation_membership.v1</code> ESI token) so it shows EVERY character in the corp, registered or not. Names fall back through <code>character_infos</code> &rarr; <code>universe_names</code> cache &rarr; <code>"Character #N"</code> so even unregistered alts show real names when SeAT has resolved them. Each row links to a detail page with assessment data, wallet activity, in-game titles + roles, recent PvP, Discord identity, and notes. <strong>No director token?</strong> The roster is sparse — an opt-in <strong>EveWho back-fill</strong> (<em>Settings &rarr; Features</em>) fills the gap from EveWho\'s public corp list: name-only rows badged <em>EveWho</em>, de-duplicated against anyone SeAT already knew, seeded on first view and refreshed by a daily cron. A character SeAT can\'t resolve has no profile page, so its View button is hidden. EveWho is a third-party aggregator (can list departed members, miss recent joins), so the authoritative fix is still a director token.',
    'feat_mpv_players_heading' => 'Players — per-human rollup',
    'feat_mpv_players_body'    => 'One row per SeAT user account, aggregating every linked character. Tier resolved from the highest-tier registered alt; activity, wallet flags, and Corp Health verdicts roll up across the whole person. The alt grid badges each character <strong>active / idle / inactive (a dormant alt) / unknown</strong> beside its token badge — with an account roll-up (N active / idle / dormant) — so you can see which alts are actually used. The history timeline names the specific character each event is about, and director-tier actions (LOA, mark for purge, clear status) sit alongside. A separate amber panel flags <strong>possible alt links</strong> &mdash; a claim by a director that this player is (or has) somebody else\'s alt &mdash; shown whether or not anyone here is blacklisted, with its verdict and a marker when the character on the other end is itself blacklisted. That one informs rather than accuses; it stays unproven until the nightly reconciler settles it. An <strong>active blacklist entry on any character of the account</strong> raises a warning banner above everything else on the profile, with the severity, scope, reason and a link to the dossier — the one status that should stop a director before they act on the rest. Blacklist only, and active only: a cleared entry is history and appears on the timeline instead. The heavy per-alt panels are cached and can be <strong>pre-warmed in the background</strong> (opt-in, <em>Settings &rarr; Features</em>) so a many-alt profile opens fast. Use this for HR decisions about a person rather than one alt at a time.<br><br><strong>Player identity + merging.</strong> Each account also has an HR <em>player identity</em> — HR\'s own record of the human, which survives account-takeover reassignments. When one person has accidentally made <em>two</em> SeAT accounts you can <strong>merge</strong> their identities from the target\'s profile, which re-points every character mapping and makes HR treat them as one human (alt-link claims, for instance, then resolve as confirmed). <strong>It changes nothing in SeAT:</strong> SeAT still holds two accounts, so both keep a row on the Players list — the merged one is badged and its profile banners where its characters went, who merged it and when. To consolidate for real, a server admin moves the characters onto one account in <em>SeAT &rarr; Users &rarr; edit user &rarr; Transfer</em>; HR follows on its own once they share an account.',
    'feat_mpv_titles_heading' => 'In-game titles + roles surfacing',
    'feat_mpv_titles_body'    => 'When SeAT has director-scope sync data, member and player profiles show the in-game corp titles and direct corporation roles each character holds. High-impact roles (Director / Personnel Manager / Accountant / Junior Accountant / Diplomat / Security Officer) get a red warning tint and an exclamation icon so they stand out for the purge role-strip checklist.',
    'feat_mpv_token_heading'  => 'Token + scope compliance',
    'feat_mpv_token_body'     => 'Each member row carries a token-health badge: <strong>Token OK</strong>, <strong>Missing scopes</strong>, <strong>Token lost</strong>, or <strong>Never linked</strong>. Pick a SeAT SSO scope profile as your corp requirement under <em>Settings &rarr; SSO &amp; Scopes &rarr; Member token requirement</em> and HR measures every member token against it (the Missing scopes badge names the exact scopes a token lacks). Members see the same on My Corp, with the way to fix it. The corp-wide rollup, with a coverage bar and the lost / never-linked lists, lives on the <em>Corp Health &rarr; Overview</em> Token &amp; scope coverage card, and an opt-in weekly digest (<code>hr-manager:token-coverage-digest</code>) can post the summary to a webhook. Leave the profile as None to check only that a token exists.',
    'feat_mpv_where' => 'Sidebar &rarr; <strong>Members</strong> (per-character). Sidebar &rarr; <strong>Players</strong> (per-human). Both pages have a corporation picker dropdown that defaults to your main\'s corp.',

    // 4. Corp Health & classification
    'feat_corp_health_section'      => 'Corp Health & Classification',
    'feat_corp_health_section_desc' => 'A director-tier dashboard that classifies every player in your corp nightly. Activity tiers define what "active" means at each level of responsibility; the classifier buckets players into Active / At Risk / Inactive / Dead Weight; wallet signals from Corp Wallet Manager (when installed) sharpen the verdict with contribution and tax data.',
    'feat_ch_tiers_heading' => 'Activity tiers (L-1 through L3)',
    'feat_ch_tiers_body'    => 'Five tiers map players to responsibility levels: <strong>L-1 Applicant</strong> (excluded from classification), <strong>L0 Member</strong>, <strong>L1 Junior Officer</strong>, <strong>L2 Senior Officer</strong>, <strong>L3 Director</strong>. Each tier has an activity threshold in days; cross it and the classifier downgrades the player. Defaults are 90/30/14/14 days respectively. Configure per-corp overrides in <strong>Settings &rarr; Tiers</strong>, or — <strong>only with the SeAT Connector framework installed</strong> — map a Discord role to a tier so new senior officers auto-pick up the right threshold. Connector is optional: without it, set tiers manually or skip them and the classifier uses the L0 default.',
    'feat_ch_classifier_heading' => 'The classifier',
    'feat_ch_classifier_body'    => 'A nightly cron (<code>hr-manager:classify-players</code>) walks every active player and buckets them: <strong>Active</strong> (within threshold), <strong>At Risk</strong> (inside threshold but trending down), <strong>Inactive</strong> (past threshold), <strong>Dead Weight</strong> (significantly past threshold with no positive signals). Inactive directors get a separate critical-tier alert because corp survival depends on responsive leadership. Click "Run Now" on the Corp Health page to re-run on demand. Classification is <strong>per human</strong> (one verdict per SeAT account), and the whole console — the at-risk table, Director roster, Economy cards and access map — folds a person\'s characters into one row headed by their main, expandable to the per-character detail. <strong>Any active character makes the person active</strong>: activity is the most recent signal across every character on the account, so the days-inactive figure is the <em>lowest</em> of their alts, not the highest. Someone flying their main daily is never classified inactive (or alerted on) because a spare alt has sat unused for months. The same rule governs the <strong>Inactive directors</strong> panel — an active account is not an absent director, however dusty one of its director characters is, and each row reports that person\'s most recently flown director character. Director characters skipped that way are counted in a note above the table so a genuinely dormant one stays visible.',
    'feat_ch_signals_heading' => 'Wallet signals (CWM round-3)',
    'feat_ch_signals_body'    => 'When Corp Wallet Manager is installed, the classifier folds in wallet flags: <code>STL</code> stalled, <code>NEG</code> net negative, <code>TAX</code> tax compliance &lt;50%, <code>VTX</code> tax compliance &lt;30%, <code>SWD</code> silent wallet director (a director still logging in but with no corp wallet activity attributed to them — its own notification category, off by default, and suppressed entirely when CWM reports no attributed data for the corp, since "no data" cannot be told apart from "did nothing"), <code>LYL</code> loyalty hold (a large contributor still paying in more each month), <code>ALT</code> active but carrying dormant alts. Signals are weighed on the <strong>account, not the alt</strong> — <code>STL</code> / <code>NEG</code> fire only when the whole account\'s freshest contribution is stale or its summed net is negative, and <code>TAX</code> / <code>VTX</code> go by what the whole account paid of what it was billed, so one quiet or forgetful alt can\'t drag an active, contributing main down to At Risk. Plus the Wallet Activity panel on member profile shows lifetime contribution, contribution percentile in corp, top contribution categories, recent entries, monthly trend, and tax compliance bar.',
    'feat_ch_heads_up' => 'Last-login signals require a director-scoped ESI token with <code>esi-corporations.track_members.v1</code>. Without it, the classifier uses what activity it can detect (wallet / mining / login from registered characters) but quality degrades.',
    'feat_ch_where'    => 'Sidebar &rarr; <strong>Corp Health</strong>. Click any player\'s row to drill into their player profile. Run-now button in the page header. Tier mappings in <strong>Settings &rarr; Tiers</strong>.',

    // Role & title alignment
    'feat_alignment_section'      => 'Role & Title Alignment (SeAT ↔ in-game, main ↔ alts)',
    'feat_alignment_section_desc' => 'An optional check: do <strong>all of a player\'s characters carry the same in-game corp titles + roles as their main</strong>? It compares each registered alt against the account\'s main and surfaces the drift — the exact thing that lets a forgotten alt keep (or lack) access nobody intended. Off by default; enable it in <strong>Settings &rarr; Features</strong>. Because it needs to know which characters belong to one human, it only covers <strong>registered</strong> characters (an unlinked member has no account to compare against).',
    'feat_alignment_missing'      => '<strong>Missing</strong> — the main holds a title or role an alt lacks (e.g. an alt never got the <em>Member</em> title, so a Connector role or a doctrine grant silently skips it).',
    'feat_alignment_extra'        => '<strong>Extra</strong> — an alt holds a title or role the main does not (e.g. an alt still carrying a Director or Personnel Manager role after a reshuffle — an access-creep / awox risk worth a look).',
    'feat_alignment_where'        => 'Enable in <strong>Settings &rarr; Features</strong>. When on: a <strong>Corp Health &rarr; Alignment</strong> tab (corp-wide summary, misaligned accounts first, lazy-loaded) and an <strong>Alignment panel on the player profile</strong>.',

    // ESI token & scope coverage
    'feat_token_section'      => 'ESI Token & Scope Coverage (active-key tracking)',
    'feat_token_section_desc' => 'HR grades <strong>every member\'s ESI key</strong> so you can see at a glance whose data is actually flowing. Pick a required scope profile (<strong>Settings &rarr; SSO &amp; Scopes &rarr; Member token requirement</strong>) and each member is classified <strong>Token OK / Missing scopes / Token lost / Never linked</strong> — a badge on the Members roster (the insufficient ones name the exact scopes they lack), a <strong>Token &amp; scope coverage</strong> card on Corp Health (counts, coverage bar, lost-this-week, drill-down lists), and an opt-in <strong>weekly digest</strong> to a webhook. Leave the profile as <em>None</em> to only check a token exists at all. It is a pure read of SeAT\'s <code>refresh_tokens</code> against the global scope profiles — no ESI calls, no changes to SeAT.',
    'feat_token_loss_heading' => 'Token-loss Watchdog (security)',
    'feat_token_loss_body'    => 'A member who revokes their SeAT refresh token (delinked, or rejected by CCP after a password change or app de-authorisation, which soft-deletes it either way) severs HR\'s visibility into them while they may still hold corp access. A 10-minute cron (<code>hr-manager:detect-token-loss</code>) turns that into a closed-loop security response: it <strong>always</strong> fires the <strong>SeAT Token Revoked</strong> webhook and records a critical history event, and (opt-in) auto-schedules a security purge that <strong>cancels itself</strong> if the token comes back. Everything below is off by default; switch on the parts you want under <strong>Settings &rarr; Features &rarr; Security Policy</strong>.',
    'feat_tw_cap_1' => '<strong>Choose the trigger</strong>: the account\'s <em>main</em> character losing its token, <em>any</em> character, or a share of the account\'s in-corp characters (25 / 50 / 75 / 100%). A single-character account always triggers, whatever the mode, so a one-character alt can\'t slip through a percentage gate. The default (<em>any</em>) matches the previous behaviour.',
    'feat_tw_cap_2' => '<strong>Director escalation</strong>: a character holding the in-game <strong>Director</strong> role losing its token always triggers (it can\'t hide under a percentage) and fires a distinct dark-red <em>SECURITY BREACH: Director token revoked</em> alert. Full corp access with zero visibility is the worst case.',
    'feat_tw_cap_3' => '<strong>Auto-cancel on restore</strong>: the safety net that makes it safe to leave on. Every run, any auto-purge whose account has re-linked enough to no longer trip the policy is cleared back to active with a green <em>token restored</em> alert. A director\'s manual purge is never auto-cancelled, and somebody who has left the corp in the meantime is recorded as a departure, not as a restored token.',
    'feat_tw_cap_4' => '<strong>HR Watchdog notes</strong>: the arc (revoked, auto-scheduled, restored) is narrated as shield-badged <em>HR Watchdog</em> notes on the player\'s notes panel, so the story reads on the profile, not only in the history log.',
    'feat_tw_cap_5' => '<strong>Access reduction</strong> (opt-in): after a grace window from the token-loss event (or immediately, for a director), drop the member from their <strong>manual / hidden</strong> squads so their Connector Discord roles cascade off before the kick. Auto squads and your never-touch exclusions are left alone. HR only <em>removes</em>: a dropped squad is <strong>not</strong> re-added if the token returns, so a director re-adds by hand once cleared (which is why the grace window exists).',
    'feat_tw_cap_6' => '<strong>Accountable override</strong>: cancelling an auto-purge by hand is director-only and requires a written reason, recorded as an override note on the player and in the history. A director countermanding the Watchdog is always on the record.',
    'feat_token_where'        => 'Requirement in <strong>Settings &rarr; SSO &amp; Scopes</strong>; badges on the <strong>Members</strong> roster; coverage card on <strong>Corp Health</strong>; the <strong>SeAT Token Revoked</strong> category + weekly <strong>Token Coverage Digest</strong> in <strong>Settings &rarr; Notifications</strong>. The Token-loss Watchdog\'s auto-response toggles are under <strong>Settings &rarr; Features &rarr; Security Policy</strong>.',

    // 5. Purge workflow
    'feat_purge_section'      => 'Purge Workflow',
    'feat_purge_section_desc' => 'Structured offboarding for inactive or unwanted members. Schedule a purge date, the system fires a four-step reminder ladder (T-7 / T-3 / T-48 / T-0), shows the operator a blinking warning when the EVE 24-hour role-removal cooldown is about to bite, and lists the exact titles + high-impact roles to strip across all of the player\'s alts.',
    'feat_p_cap_1' => '<strong>Mark for Purge</strong> action on the player profile (director permission). Set a target date and leave a reason.',
    'feat_p_cap_2' => '<strong>Reminder ladder</strong>: T-7d, T-3d, T-48h, T-0. Each fires a Discord notification (configurable per webhook). T-48h and T-0 messages also list the in-game titles + high-impact roles to strip across the player\'s entire roster — pulled from <code>corporation_member_titles</code> and <code>corporation_roles</code>.',
    'feat_p_cap_3' => '<strong>Blinking warning banner</strong> on the player profile when the purge is within 24 hours. Tier ramp: critical red gradient + pulsing animation (&lt;= 24h), warning amber (24-72h), info teal (72h+ / unscheduled). Respects <code>prefers-reduced-motion</code>.',
    'feat_p_cap_4' => '<strong>Discord roles are handled by your SeAT Connector</strong>, not HR. When the player loses corp access the Connector drops their corp role automatically; HR focuses on the in-game kick checklist.',
    'feat_p_cap_5' => '<strong>History event</strong> recorded at every step (scheduled / cancelled / reminder_t7 / t3 / t48 / t0 / executed) so the player timeline carries the full audit trail forever, even if they\'re kicked and re-recruited years later.',
    'feat_p_cap_7' => '<strong>Closes itself when the player actually leaves.</strong> HR watches for the departure, through EVE\'s public records when the player has taken their ESI key back; once confirmed, the purge is closed automatically — it drops off the purge board and the role-strip banner disappears from the profile — without waiting for anyone to tick it off by hand. It also <strong>writes the whole arc to the player</strong>: who scheduled the purge and when, the date it was due against the date they actually went (flagged on time, N days early, or N days late), which corp they went to, whether it came from the security auto-purge, the reason, and whatever was written in the purge notes. That lands as a history event and as a plain-English <strong>HR Purge log</strong> note on the profile, so "who kicked this person, and why?" still has an answer months later.',
    'feat_p_cap_6' => '<strong>Squad cleanup</strong>: the player profile and the purge board list the account\'s SeAT squad memberships, split three ways: <strong>removable</strong> (manual / hidden), <strong>kept</strong> (on your never-touch exclusions list), and <strong>auto</strong> (managed by SeAT). A one-button <em>Remove from these squads</em> clears only the removable ones, mirroring SeAT\'s native kick, so with SeAT Connector installed the matching Discord roles drop immediately. <strong>Opt-in auto cleanup</strong> (Settings &rarr; Squad cleanup, off by default) can clear a purged member\'s removable squads automatically: immediately once they are detected as having left the corp, otherwise at a configurable T-24h / T-12h before the kick date. A <strong>never-touch exclusions list</strong> protects keep-in-touch squads such as Former Member or Alliance access. Auto squads are never touched (SeAT would re-add an eligible member from filters) and resolve once the player no longer matches. Director-only, recorded on the history timeline. The <strong>Token-loss Watchdog</strong> can trigger this same removal earlier on its own opt-in schedule (see its section above); both paths share one fire-once marker, so a member is never double-dropped.',
    'feat_p_heads_up' => 'HR Manager <strong>does not</strong> kick characters from the corp in-game. The director must perform the kick action. HR records the outcome and updates the player\'s history. EVE\'s 24-hour cooldown on role REMOVAL means the operator should strip in-game roles at least 24 hours before the kick, or the kicked character will still have role access during that window.',
    'feat_p_where'    => 'Player profile &rarr; <strong>Mark for Purge</strong> button (director only). The Corp Health page surfaces a count of players currently marked for purge.',

    // 6. Watchlist (blacklist + whitelist)
    'feat_watchlist'      => 'Watchlist — Blacklist & Whitelist',
    'feat_watchlist_desc' => 'A two-sided watchlist that surfaces during application review. Add characters by NAME or character ID even when they\'ve never authed in SeAT — start typing to search by name, and the plugin resolves the other half via SeAT\'s cache and CCP ESI. Visible to recruiters; managed by directors. Entries can be scoped per-corporation or set global for cross-corp lists.',
    'feat_w_blacklist_heading' => 'Blacklist',
    'feat_w_blacklist_body'    => 'Known troublemakers, spies, scammers, bad-faith applicants. When an applicant matches a blacklist entry, a <strong>red gradient banner</strong> renders at the top of the application detail page with the reason, severity (low / medium / high), and added-by info. A <strong>HIGH</strong>-severity entry also <strong>guards acceptance</strong>: the applicant cannot be moved to Accepted until a director clears the entry or overrides with a written justification (folded into the timeline + sent to your security channel). The application still flows in either way, so you keep gathering intel; the guard toggles in Settings &rarr; General. Add by character name or ID, attach a free-text reason, optional auto-expiry date. <strong>Screening runs automatically on submit</strong>: every new application is checked against the blacklist + intel across the WHOLE applying account (main + registered alts), so a blacklisted alt added under a clean main is caught. A hit fires the <strong>Flagged applicant</strong> notification, records it on the history timeline, and &mdash; with the opt-in auto-flag setting (Settings &rarr; General, off by default) &mdash; also blacklists the account\'s other characters so a later corp/alliance scan catches every alt. Those auto-created entries are attributed to <strong>HR Counter-Intelligence</strong> (with a bot icon), not a blank User #0.',
    'feat_w_dossier_heading' => 'Character dossier',
    'feat_w_dossier_body'    => 'Click any character name on the Watchlist page (or the <em>open dossier</em> link on a clipped reason) to open <code>/watchlist/character/{id}</code> &mdash; one page that gathers everything HR holds on that character: the full, untruncated watchlist reasons (active AND cleared), every intel note you are allowed to see, and &mdash; for directors &mdash; the history timeline. Each section honours its own visibility: watchlist entries are scoped to what you can access, the intel section shows only notes visible to you (so a recruiter without intel access simply sees nothing hidden), and history is director-only. Also linked from the Intel page. The <strong>watchlist lifecycle is preserved on that timeline</strong> &mdash; when a character was added, when an application hit, and when it was cleared (each with who did it and the reason) &mdash; so the story survives even after the entry drops off the active list. Re-listing a character who was previously cleared starts a fresh episode and is labelled as a re-listing on the timeline, naming the date the last one ended.<br><br>The dossier resolves the <strong>whole human</strong>, not one character &mdash; following the SeAT account <em>and</em> HR\'s player identity &mdash; so every entry and note across their alts is on one page. An <strong>Alt links</strong> section lists any claim that this character is (or has) an alt, with its current verdict, and a <strong>possible missing alts</strong> panel names characters on that account which nobody has listed &mdash; the alts a director did not know about when the original block was filed. Both appear only when there is something to show. The same missing-alts panel is on the player profile.',
    'feat_w_clear_account_heading' => 'Clearing an account\'s alts together',
    'feat_w_clear_account_body'    => 'When you clear a character whose account has more than one active watchlist entry (a spy whose alts are all listed), HR asks whether to clear <strong>only that character</strong> or <strong>all of them on the account</strong> before prompting for the required reason. Clearing all wipes the whole footprint in one action; each character still gets its own cleared entry + history record, and any entries outside your scope are left untouched.',
    'feat_w_whitelist_heading' => 'Whitelist',
    'feat_w_whitelist_body'    => 'Former members who left on good terms — 5-year veterans gone for IRL, retired corp leaders, friends from other corps you want to prioritize. When their character applies, a <strong>green "welcome back" gradient banner</strong> renders so recruiters fast-track them. Mutually exclusive with the blacklist for the same scope: adding to one list removes any existing entry on the other.',
    'feat_w_resolution_heading' => 'Name ↔ ID resolution',
    'feat_w_resolution_body'    => 'The resolution chain runs in four steps: (1) SeAT <code>character_infos</code> for registered chars, (2) <code>universe_names</code> cache, (3) 24h self-cache, (4) CCP ESI public endpoint (<code>/universe/ids/</code> or <code>/universe/names/</code>, which knows deleted characters too) with a 5-second timeout. The resolved (id, name) pair is snapshotted on the entry so it survives even if SeAT loses the row later or the character is renamed in-game.',
    'feat_w_where' => 'Sidebar &rarr; <strong>Watchlist</strong>. Tabs at the top for the blacklist, the whitelist, cleared entries and proposals. Add Entry card is director-only.',

    // 7. History timeline
    'feat_history_section'      => 'History Timeline',
    'feat_history_section_desc' => 'An append-only timeline of everything that ever happened to a player across all their characters and corporation moves. Survives corp leaves and re-applications — re-applicants get their full prior history visible to recruiters reviewing their new application. Each entry shows who took the action: the director for a manual action, or HR (automated) for cron / classifier / EventBus events.',
    'feat_h_event_types_heading' => 'Event types HR records',
    'feat_h_ev_1' => '<strong>Application events</strong>: submitted, status changes, accepted, rejected, withdrawn, joined corp, prior application history',
    'feat_h_ev_2' => '<strong>Classifier transitions</strong>: flagged_at_risk, flagged_inactive, flagged_dead_weight, recovered, milestone_reached',
    'feat_h_ev_3' => '<strong>Wallet events from CWM</strong> (when installed): stalled, milestone, compliance_dropped, contribution_drop, unusual_recipient',
    'feat_h_ev_4' => '<strong>Purge milestones</strong>: scheduled, reminder_t7 / t3 / t48 / t0, cancelled, executed',
    'feat_h_ev_5' => '<strong>LOA + status</strong>: loa_marked, loa_cleared, mark_for_purge',
    'feat_h_ev_6' => '<strong>Director-only</strong>: silent_wallet_director, inactive_director — the critical-tier alerts that drive operator action',
    'feat_h_where' => 'Player profile &rarr; <strong>History</strong> card below Notes. Each event renders with a semantic icon, timestamp, source plugin badge, and payload summary.',

    // 8. Public tracking + corp-join detection
    'feat_public_tracking_section'      => 'Public Tracking & Corp-Join Detection',
    'feat_public_tracking_section_desc' => 'Two features that close the recruitment loop: applicants can bookmark a private link to check their status without logging into SeAT, and the system detects when accepted applicants actually appear in the corp (vs ghosting after acceptance).',
    'feat_pt_tracking_heading' => 'Public tracking link',
    'feat_pt_tracking_body'    => 'Every application gets an unguessable 48-character base62 slug at submit time. The no-auth URL <code>/recruit/track/{token}</code> shows the applicant: their character portrait + name, the corp they applied to, current status badge, a clean status timeline (transitions + timestamps only, NO recruiter comments, and any transition a director has reverted as a mistake is hidden here), the joined-corp outcome panel once decided, and their own submitted answers. When <strong>SeAT Connector</strong> is installed but the applicant has not linked their Discord yet, the page also surfaces a <strong>Link your Discord</strong> step so they see that outstanding action while the application is live rather than discovering it at accept time (hidden once linked, and never shown on a rejected / withdrawn application). Notes / handlers / eligibility internals are never shown. When the corp enables self-withdrawal (Settings → General), the applicant also gets a <strong>Withdraw application</strong> button while their application is still open (a CSRF-protected, token-authenticated POST). The corp can optionally <strong>ask for a withdrawal reason</strong> &mdash; and make it required &mdash; which is saved to the director-side application timeline for context and is never shown on this public page. The post-submission confirmation page surfaces the URL in a copy-friendly input.',
    'feat_pt_join_heading' => 'Corp-join detection',
    'feat_pt_join_body'    => 'A background cron (<code>hr-manager:detect-corp-joins</code>, every 30 minutes) confirms accepted applicants actually joined. It reads the join date from the most recent corp-history record for the target corp (so a member who was already in the corp before applying is dated correctly), and falls back to SeAT\'s fresher <code>character_affiliations</code> when the corp-history endpoint has not caught up yet. <code>joined_corp_at</code> is flipped (and corrected if an approximate date was stamped first), and an <code>hr.application.joined_corp</code> event is published to EventBus. Bounded to a 90-day window. The Corp Health page surfaces an "accepted but never joined" backlog count.',
    'feat_pt_where' => 'The tracking URL surfaces on the post-submission confirmation page and on the admin Application detail sidebar (copy-to-clipboard input). The Corp-join outcome shows in the Info sidebar of any accepted application.',

    // 9. Notifications
    'feat_notifications_section'      => 'Notifications',
    'feat_notifications_section_desc' => 'Per-category Discord / Slack / mail routing with role-mention support. Webhooks are configured under Settings; each one opts in to specific categories independently so general-purpose channels stay quiet by default and critical alerts go to the right people.',
    'feat_n_cap_1' => '<strong>Per-webhook category toggles</strong>, grouped into labelled boxes (Applications, Security, Corp health / retention &amp; purge, Corp membership, Wallet &amp; tax): application submitted / accepted / rejected / status change, classifier flags (at_risk / inactive / dead_weight), inactive director critical alert, purge reminders (T-7 / T-3 / T-48 / T-0), player status (LOA / marked for purge / <strong>marked for purge, notify the player</strong> / cleared, fired the moment a director sets it), <strong>SeAT token revoked</strong> (security), <strong>token coverage digest</strong> (opt-in weekly), wallet signals (stalled / compliance_dropped / milestone). Each toggle independent. The <em>notify the player</em> purge category @-mentions the flagged player directly instead of the role, for a member-facing channel (needs SeAT Connector to resolve the Discord identity).',
    'feat_n_cap_2' => '<strong>Discord role mentions</strong>: per-category mention input that the warlof seat-connector / SeAT Broadcast Discord role picker can populate. Multi-role mentions per binding so one message can ping multiple roles.',
    'feat_n_cap_3' => '<strong>Webhook scoping</strong>: per-corp webhooks via the <code>corporation_id</code> on the webhook row. Events fired for that corp route to that webhook; other corps see other channels.',
    'feat_n_cap_4' => '<strong>EventBus publishing</strong>: HR publishes a documented event family (<code>hr.application.*</code>, <code>hr.player.*</code>, <code>hr.purge.*</code>) so SeAT Broadcast and other Manager Core subscribers can react. Subscribers get the full payload shape including <code>handler_user_ids</code> on application transitions.',
    'feat_n_cap_5' => '<strong>Failure isolation</strong>: notification dispatches run inside try/catch/log so a webhook outage (Discord 500, expired token, network blip) cannot poison the upstream event chain. The application still saves; the notification just logs a warning.',
    'feat_n_cap_6' => '<strong>Token-loss security alert</strong>: the <code>hr-manager:detect-token-loss</code> cron (every 10 minutes) watches SeAT for tracked members whose refresh token has gone, fires the <em>SeAT Token Revoked</em> category to your security channel, and records a critical history event. Because SeAT removes a token both when a member delinks it AND when CCP permanently rejects it (password change, app de-authorization), this catches passive token death, not just deliberate delinks. A character holding the <strong>Director</strong> role gets a louder <em>SECURITY BREACH</em> alert. The alert works on its own; the opt-in <strong>Token-loss Watchdog</strong> (<em>Settings &rarr; Features &rarr; Security Policy</em>) adds the closed-loop auto-purge (with auto-cancel on restore) and optional squad-drop detailed in the Token &amp; scope feature section. The Members page already shows who currently holds a working token via its registered / unregistered count.',
    'feat_n_where' => 'Sidebar &rarr; <strong>Settings &rarr; Webhooks</strong> (admin only). Each webhook has its own row of category toggles. Test buttons send a sample message per category.',

    // 10. Cross-plugin integrations
    'feat_integrations_section'      => 'Cross-Plugin Integrations',
    'feat_integrations_section_desc' => 'HR Manager runs standalone — none of these are required. When installed alongside, each one lights up extra signals via Manager Core\'s PluginBridge capability registry or EventBus subscriptions. Every integration is gated by <code>class_exists</code> / <code>Schema::hasTable</code> at runtime, so the plugin degrades gracefully when sibling plugins are missing.',
    'feat_i_cwm_heading' => 'Corp Wallet Manager',
    'feat_i_cwm_body'    => 'HR reads what Corp Wallet Manager knows about a member through Manager Core: what they paid in over their lifetime, month by month and by category, what they took out, the gaps, and what directors moved. It also listens for contribution milestones, drops and stalls, tax falling behind, and payments to unusual recipients. Surfaces as the wallet flags on a player, the Wallet Activity panel and the Wallet Audit on their profile, the wallet cards and the Financial Pulse on Corp Health, and entries on the player\'s History.',
    'feat_i_mm_heading' => 'Mining Manager',
    'feat_i_mm_body'    => 'HR reads Mining Manager\'s ledger and tax bills directly, so this works without Manager Core. With Manager Core it also subscribes to the <code>mining.*</code> events, which put bills, payments and theft incidents on the player\'s History. Drives the Mining Statistics block on member profiles, the tax compliance percentage on assessments, and ore-preference signals on player history. Tax compliance is the share paid of the bills that are paid in full or past their due date: a bill still inside its time to pay does not count yet, and nothing a director waived is counted as owed.',
    'feat_i_mc_heading' => 'Manager Core',
    'feat_i_mc_body'    => 'The optional integration hub. Provides PluginBridge capability registry (HR registers its own publish-side capabilities here for other plugins), EventBus pub/sub (HR publishes <code>hr.application.*</code> / <code>hr.player.*</code> / <code>hr.purge.*</code> and subscribes to what the other plugins publish), and the ESI fast-poll for joins and leaves. Without MC, HR runs on its own: nothing comes from the other plugins except what it reads directly, and every page still renders.',
    'feat_i_bp_heading' => 'Blueprint Manager',
    'feat_i_bp_body'    => 'A two-channel integration through Manager Core. HR subscribes to <code>blueprint.request.*</code> on the EventBus (each created / approved / rejected / fulfilled request lands on the requester history timeline) and reads Blueprint Manager\'s <code>blueprint.getCharacterStats</code> / <code>getCorpSummary</code> capabilities on demand. Surfaces as a Blueprint Activity panel on the player profile (requests / fulfilled / rejected / pending, rejection-rate badge, favourite blueprint types, aggregated across alts) and a Blueprint Engagement card on Corp Health Economy. Fulfilled corp sourcing also strengthens the Industrialist role badge and acts as a positive engagement modifier.',
    'feat_i_buyback_heading' => 'Buyback Manager',
    'feat_i_buyback_body'    => 'HR subscribes to <code>buyback.contract.matched</code> and <code>.flagged</code> (engagement: a contract that found its quote) and <code>buyback.contract.completed</code> (realized contribution) on the EventBus, keyed on the issuer (the contributing member). Each corp\'s buyback is valued through a <strong>per-corp policy</strong> (Settings → Buyback Contribution): counted? / tier (<strong>Direct corp / Community / Personal</strong>) / weight / which corp it is credited to — so an alt or holding corp\'s buyback can count as main-corp support. The default is read from Buyback Manager\'s own target model (own-corp → community, target-corp → direct credited to that corp, designated-character → personal). <strong>Contributions are valued per era</strong>: changing a policy freezes the contributions made so far at their old weights and applies the new policy to new ones (both count), unless you tick <em>Also re-value existing</em> to re-value all history. Surfaces as a buyback panel on the player profile, a buyback card on Corp Health Economy (ISK credited + top contributors), and a positive <code>buyback_hold</code> classifier signal that holds a borderline at-risk member at active. Run <code>hr-manager:backfill-buyback</code> once to seed history.',
    'feat_i_sm_heading' => 'Structure Manager',
    'feat_i_sm_body'    => 'HR reads Structure Manager\'s <code>compliance.getForCorporation</code> capability through Manager Core (pull-only, on demand) and renders the result on the Corp Health structure-compliance tab: each corp Upwell structure verdicted against the alliance-recommended fit, with a slot-by-slot diff and Copy / Appraise buttons. Structure Manager owns the doctrines, the EFT editor, and the compute; HR only displays the report, and the Manage doctrines button links into Structure Manager. When Structure Manager is absent the tab shows a required notice (no local fallback, since Structure Manager owns structure data for the suite).',
    'feat_i_broadcast_heading' => 'SeAT Broadcast',
    'feat_i_broadcast_body'    => 'HR subscribes to two EventBus topics: <code>pings.broadcast.sent</code> (reactive fleet broadcasts) and <code>pings.formup.scheduled</code> (proactive form-up planning), accumulating each into its own table (forward-only, no backfill). Drives the FC Activity panel on the player profile (broadcasts led, per-week cadence, active span, type mix, plus a planning block) and the Corp Health fleet-commander roster (active / faded / new FCs) with an Organizers section ranking who plans ops. Also lights the FC role badge in the character role classifier. HR in turn publishes its own <code>hr.*</code> events that SeAT Broadcast can consume.',
    'feat_i_connector_heading' => 'warlof/seat-connector',
    'feat_i_connector_body'    => 'When installed, the member profile Quick Info panel surfaces the linked Discord username + the Discord role list. The cached identity lookup is bypassed on Refresh Data so admins can verify role rebinds without waiting for the 10-minute TTL. Role data also feeds the Discord role picker on the notification webhook configuration form.',
    'feat_i_zkill_heading' => 'zKillboard',
    'feat_i_zkill_body'    => 'Public ESI integration (no key required). Each member profile shows a Recent PvP card with kills, losses, ISK destroyed / lost, danger ratio, and a click-through link to the character\'s zKill page. Cached 30 minutes per character. Renders a graceful "zKillboard unreachable" message when the API is down — the rest of the profile is unaffected.',
    'feat_i_standalone_label' => 'Standalone mode',
    'feat_i_standalone_body'  => 'HR Manager fully functions without any of these. Sibling plugins are <strong>additive</strong>: install them when you want the extra signals; the existing data and workflows keep working either way. The Help Overview\'s "What is HR Manager?" card calls this out — the plugin\'s standalone story is part of its design.',

    // ============================================================
    // RECRUITMENT SITE
    // ============================================================
    'recruitment_title' => 'Public Recruitment Site',
    'recruitment_intro' => 'Each corp can publish multiple landing pages. The public URL is shareable, mobile-friendly, and does not require the visitor to be logged into SeAT.',

    'url_pattern_title' => 'URL pattern',
    'url_pattern_body'  => 'The <code>ticker</code> segment must match an existing corporation ticker in SeAT. The <code>slug</code> is per-landing and is set when you publish.',

    'visual_templates_title' => 'Visual templates',
    'tpl_classic_desc'    => 'Standard hero + body + CTA. Safe default.',
    'tpl_showcase_desc'   => 'Image-heavy layout for corps with art assets.',
    'tpl_minimal_desc'    => 'Plain, fast-loading, copy-focused.',
    'tpl_industrial_desc' => 'Industry-themed accent colors and iconography.',

    'post_submission_title' => 'Post-submission modes',
    'psm_discord_desc'   => 'Show a Discord invite link after the form succeeds.',
    'psm_connector_desc' => 'Hand the applicant off to SeAT Connector to link their Discord. The link is built automatically from your SeAT address (no config needed) and only shows when Connector is installed.',
    'psm_custom_desc'    => 'Display a custom HTML/Markdown message you author.',
    'psm_none_desc'      => 'No Discord step at all. Pick this deliberately when this corp does not onboard via Discord; the applicant just sees the confirmation (plus any Next steps notes you wrote).',
    'psm_connector_perm_title' => 'Connector mode needs the Connector view permission',
    'psm_connector_perm_body'  => 'The SeAT Connector identity page is permission-gated (<code>seat-connector.view</code>), so a brand-new applicant cannot reach the "link Discord" button on their own. The easy fix: turn on <strong>Settings &rarr; Recruiter Access &rarr; Auto-grant Connector link access to applicants</strong> and HR Manager mints that permission for each applicant automatically (a temporary, auto-managed role) until they join the corp. Prefer to manage it yourself? Set up a squad that grants the <code>seat-connector.view</code> permission to everyone who lands in your SeAT server. Either way HR only grants the page-view permission, never a Discord role.',

    'override_title' => 'Custom visual overrides',
    'override_body'  => 'You can publish a Blade override of any template via vendor:publish. Your published copy is loaded ahead of the bundled one.',

    'eligibility_title' => 'Eligibility engine',
    'eligibility_intro' => 'Applications can be gated before they reach your recruiters. The visitor sees a friendly explanation of which check they failed.',
    'elig_sec_status'      => '<strong>Security status</strong> minimum / maximum',
    'elig_total_sp'        => '<strong>Total SP</strong> minimum (pulled from the applicant\'s registered character)',
    'elig_age_days'        => '<strong>Character age</strong> minimum in days',
    'elig_blacklist_corps' => '<strong>Blacklist</strong> of past corporations (applications from anybody who was in one are blocked)',
    'elig_whitelist_alliances' => '<strong>Whitelist</strong> of alliances (only applicants from these alliances allowed)',
    'elig_connector'       => '<strong>SeAT Connector</strong> linked-Discord requirement',

    'elig_search' => 'Search for the corporations and alliances by name, or put one name or ID on each line. Part of a name finds whoever SeAT has come across. For anybody else type the whole name and choose <em>Look up in EVE</em>. The same search is on every other field that takes names.',
    'elig_escape_hatch' => 'An escape hatch lets borderline applicants explain why they fail a check. Recruiters see the reason alongside the application.',

    // ============================================================
    // DISCORD ROLES (handled by SeAT Connector)
    // ============================================================
    'discord_connector_title' => 'Discord roles',
    'discord_connector_intro' => 'HR Manager does <strong>not</strong> assign Discord roles itself. Discord role membership is owned by your SeAT Connector (warlof/seat-connector): HR runs the recruitment and assessment workflow, while how a registered character maps to a Discord role is configured once in the Connector and applies across your whole install. This page covers how to prepare the Connector so applicants and members get the right roles.',

    'discord_connector_members_title' => 'Members get their role automatically',
    'discord_connector_members_body' => 'If your SeAT Connector has a corporation mapping (the standard setup: a Discord set bound to your corp), members get their corp Discord role the moment they join the corp in EVE. HR Manager does nothing here and needs no configuration. Accepting an application and the applicant joining the corp is enough for the Connector to grant the role on its next sync.',

    'discord_connector_applicants_title' => 'Let applicants reach the "link Discord" button',
    'discord_connector_applicants_body' => 'The Connector identity page (<code>/seat-connector/identities</code>) is gated by the <code>seat-connector.view</code> permission, which a brand-new applicant does not hold. You have two ways to give it to them:',
    'discord_connector_applicants_step1' => '<strong>Recommended &mdash; let HR do it automatically</strong>: turn on <em>Settings &rarr; Recruiter Access &rarr; Auto-grant Connector link access to applicants</em>. On apply, HR attaches a temporary, auto-managed SeAT role carrying <code>seat-connector.view</code> to the applicant (no Discord re-sync is triggered) and removes it once they join the corp. Zero Access-Management setup, and the link button just works.',
    'discord_connector_applicants_step2' => '<strong>Or grant it yourself</strong>: set up a squad that grants the <code>seat-connector.view</code> permission to everyone who lands in your SeAT server, so every logged-in user can reach the link button.',
    'discord_connector_applicants_step3' => '<strong>No Connector?</strong> Set the <em>Discord invite URL</em> on the landing instead. The apply flow then shows a "Join our Discord server" button and a recruiter assigns roles manually. (Either way, the applicant must link their identity before the Connector has a Discord ID to push a role to.)',

    'discord_connector_prospect_title' => 'Optional: a distinct @Prospect role',
    'discord_connector_prospect_body' => 'If you want applicants to carry a separate <code>@Prospect</code> Discord role before they are accepted, create that role in Discord, bind a Connector set to it, and key the set off whatever SeAT entity you assign to applicants (for example a permission-light SeAT role you grant on apply and revoke on accept). HR Manager does not wire SeAT Squads for this; role assignment and removal is configured entirely in your Connector.',

    // ============================================================
    // RECRUITER ACCESS — temporary SeAT role grants
    // ============================================================
    'access_title' => 'Temporary recruiter access',
    'access_intro' => 'When a recruiter joins an application\'s handler list, HR Manager can attach a temporary SeAT role granting them view access to the applicant\'s character data &mdash; the pages you choose, from wallet and mail through to any SeAT character page &mdash; in SeAT\'s own UI. The role is scoped strictly to the applicant\'s whole account (main + alts, resolved live from the shared SeAT account); your existing Director and other roles are not touched. Auto-revoked on leave / application close / expiry.',

    'access_lifecycle_title' => 'Lifecycle',
    'access_lifecycle_join'  => '<strong>On handler join</strong>: SeAT role <code>hr-mgr:apply:{id}</code> attached, scoped to the applicant\'s character IDs (+ alts if enabled). Expires after the configured max duration (default 7 days).',
    'access_lifecycle_use'   => '<strong>While active</strong>: a panel on the application detail page shows the handler\'s active grant with <strong>one deep-link button per granted permission</strong> (the button set tracks the permission set you configured) into SeAT\'s native character pages, plus a <strong>Re-sync characters</strong> button that refreshes the grant when the applicant registers a new alt or you change the permission set. Each link opens in a new tab; SeAT enforces the permission transparently.',
    'access_lifecycle_close' => '<strong>On application close</strong> (accepted / rejected / withdrawn) <strong>or handler leave</strong>: role detached for the affected recruiter(s). When the last handler leaves, the role itself is deleted &mdash; the audit record stays.',
    'access_lifecycle_sweep' => '<strong>Daily cron sweeper</strong>: catches any grant whose <code>expires_at</code> passed without a lifecycle hook revoking it. Defensive backstop &mdash; should never actually fire if hooks ran cleanly.',

    'access_setup_title' => 'Enabling the feature',
    'access_setup_body'  => 'Off by default. Two-click opt-in from <strong>Settings &rarr; Recruiter Access</strong>:',
    'access_setup_step1' => 'Tick <strong>Enable temporary SeAT access for handlers</strong>.',
    'access_setup_step2' => 'Pick the <strong>permission set</strong> you want each grant to include &mdash; the default is sheet + journal + transactions + asset + mail + skill (the "due diligence" floor).',
    'access_setup_step3' => 'Set the <strong>maximum grant duration</strong> (1-30 days, default 7). Grants auto-revoke when the application closes regardless of this limit; this is just the safety net for stalled applications.',
    'access_setup_step4' => 'Decide whether to <strong>include alts via PlayerIdentity link</strong>. Recommended on &mdash; otherwise the handler only sees the main character, not the rest of the applicant\'s account.',

    'access_permissions_title' => 'Permission catalogue',
    'access_permissions_body'  => 'Each permission below maps directly to a SeAT character page. Tick the ones you want granted; everything else stays inaccessible to the handler.',
    'access_perm_col'          => 'Permission',
    'access_what_col'          => 'What the handler can see',
    'access_perm_sheet'        => 'Character overview, security status, employment history, attribute scores',
    'access_perm_journal'      => 'Wallet journal — every transaction (donations, ratting bounties, market fees, etc.)',
    'access_perm_transactions' => 'Market transactions — buy/sell history with item details and venue',
    'access_perm_mail'         => 'Sent + received mail, including bodies and recipient lists',
    'access_perm_asset'        => 'Every asset the character owns and where it\'s located',
    'access_perm_skill'        => 'Skill queue, current SP per skill, total SP, attribute mappings',
    'access_perm_contract'     => 'Contracts created or received (auctions, courier, exchange, etc.)',
    'access_perm_industry'     => 'Industry jobs — current and completed, with blueprint and runs detail',
    'access_perm_killmail'     => 'Kills and losses with full fitting + damage breakdown',
    'access_perm_notification' => 'In-game CCP notifications (structure attacks, contract status, etc.)',
    'access_perms_footnote'    => 'Full menu of 20 SeAT character permissions is selectable in Settings. The table above shows the most commonly granted set. Everything not ticked stays blocked.',

    'access_safety_title'     => 'Safety guarantees',
    'access_safety_isolated'  => '<strong>Your existing roles are never modified.</strong> The HR-managed role is purely additive. Removing it never touches your Director or other roles.',
    'access_safety_scope'     => '<strong>Scope is per-character, never wider.</strong> The role\'s affiliation filter lists exact character IDs only &mdash; never a corp or alliance wildcard. Handlers can\'t see other applicants, random pilots, or wider corp data through this role.',
    'access_safety_namespace' => '<strong>Strict <code>hr-mgr:apply:</code> namespace.</strong> HR Manager only ever creates, modifies, or deletes roles whose title starts with this prefix. Operator-managed roles named something else are never touched, even if grant data has been corrupted.',
    'access_safety_pivot'     => '<strong>Detach-by-pivot, never delete-by-role-id-alone.</strong> Revoke = <code>DELETE FROM role_user WHERE user_id=X AND role_id=Y</code>. Surgical; other roles each recruiter has stay attached.',
    'access_safety_concurrent' => '<strong>Multi-handler applications:</strong> each handler\'s pivot is detached independently. The role itself is only deleted when ZERO handlers remain attached.',
    'access_safety_audit'     => '<strong>Every grant + revoke logged</strong> to <code>hr_manager_recruiter_access_grants</code> with reason. Auditable trail: who got access to which applicant, from when to when, and why access ended.',

    'access_caveat_title'  => 'Caveats worth knowing',
    'access_caveat_sso'    => '<strong>Depends on the applicant having granted ESI scopes during SSO.</strong> If your recruitment SSO scope config requests only <code>publicData</code>, SeAT has no wallet / mail / asset data to show the recruiter. <strong>Settings &rarr; SSO &amp; Scopes</strong> tells you exactly which of these scopes your chosen profile carries; bump the profile in <strong>SeAT &rarr; Settings &rarr; SSO Scopes</strong> to include the ones you want recruiters to be able to see.',
    'access_grant_now_note' => 'The per-join grant only fires going forward. If you enabled Recruiter Access <em>after</em> some recruiters already joined applications, enabling it grants every current handler retroactively, and any handler missing a grant can also self-grant with a one-click <strong>Grant access now</strong> button on the application page (no need to leave and re-join).',
    'access_caveat_manual' => '<strong>Don\'t manually attach yourself to <code>hr-mgr:apply:*</code> roles via SeAT&apos;s Access Management.</strong> HR Manager\'s revoke detaches by pivot &mdash; if you manually attached yourself, the revoke would still remove you. If you need permanent access to a specific applicant\'s data, create your own role outside the <code>hr-mgr:*</code> namespace.',

    // SSO & Scopes help card
    'sso_help_title'   => 'SSO scope profile (Settings → SSO & Scopes)',
    'sso_help_intro'   => 'When a brand-new applicant logs in through your recruitment page, the ESI scopes they grant are decided by a SeAT SSO scope profile. This tab lets you pick which profile the funnel uses and verifies it carries the scopes HR needs. SeAT still owns the scope profiles themselves (SeAT → Settings → SSO Scopes); HR only selects one and checks it. The verdict is one of:',
    'sso_help_broken'  => '<strong>Broken</strong>: the required <code>publicData</code> scope is missing. SeAT normally forces it, so this points to a malformed profile.',
    'sso_help_minimal' => '<strong>Minimal works, more needed</strong>: applicants can apply and you can see their public info, but the listed assessment features (skills / wallet / assets / mail) have no data because the profile does not request those scopes.',
    'sso_help_full'    => '<strong>Full</strong>: the profile carries every scope HR uses, so the recruiter-access deep links have real data to read.',
    'sso_help_optional' => 'Beyond the required (<code>publicData</code>) and recommended (skills / wallet / assets / mail) tiers, the profile can also request an <strong>optional intel tier</strong> (clones / implants, corp roles, killmails, standings, contacts). These are never needed to apply: they light up extra <strong>applicant assessment</strong> signals when granted (implants, current-corp roles, standings), and a missing one counts as an unlit signal, never a problem. When a scope IS granted but the data has not synced yet, the assessment shows <em>not synced yet</em> (distinct from <em>scope not granted</em>) with a <strong>Refresh</strong> button on the panel to re-queue the ESI sync.',
    'sso_help_note'    => 'Only the first application login is steered through the chosen profile. A profile you picked that later gets deleted in SeAT self-heals to the SeAT default.',
    'sso_overwrite_title' => 'Important: SeAT overwrites scopes on every login',
    'sso_overwrite_body'  => 'SeAT <strong>replaces</strong> a character\'s ESI scopes every time they log in (it never merges). So if you point the recruitment funnel at a profile that is <em>narrower</em> than your SeAT default, and an <strong>existing</strong> character logs in fresh through recruitment, they lose any scope that profile does not request, and that character\'s ESI updates for the dropped data stop. The SSO &amp; Scopes tab shows a red warning listing the exact scopes at risk whenever this is the case. Fix: make your recruitment profile a <strong>superset</strong> of your default (request at least as much), or leave the funnel on the SeAT default. Brand-new applicants are never affected, this only matters for characters that already exist in SeAT with broader scopes (for example, a member of one corp applying to another corp in the same alliance SeAT).',
    'sso_updates_title' => 'Does any of this affect SeAT\'s character updates?',
    'sso_updates_body'  => 'No, with the single exception above. HR Manager\'s recruitment + auth flow does not interfere with how SeAT keeps characters updated:',
    'sso_updates_buckets' => '<strong>Update buckets</strong> (SeAT spreads character ESI updates across time): untouched. New applicant tokens are created and assigned to buckets by SeAT\'s own login controller, exactly like any other character. HR never writes the bucket tables.',
    'sso_updates_tokens'  => '<strong>Refresh tokens</strong>: HR only ever reads them, it never creates, edits, or deletes a token. Logging in / linking is handled entirely by SeAT.',
    'sso_updates_recruiter' => '<strong>Recruiter Access</strong> grants only touch SeAT\'s permission tables (roles), which are about who can see which page, completely separate from ESI scopes and tokens. They have zero effect on updates.',
    'sso_updates_caveat'  => '<strong>The one caveat</strong> is the scope overwrite described above, and it only happens if you deliberately route the funnel through a narrower profile. The tab warns you before it can.',

    'access_recruiter_ux_title' => 'What the handler sees',
    'access_recruiter_ux_body'  => 'A pinned panel at the top of the application detail page titled <strong>Your temporary SeAT access</strong>, with an "expires in" badge in the header. Each of the applicant\'s characters &mdash; main and alts &mdash; gets its own row with one deep-link button per granted permission (so the buttons match the set you configured). A <strong>Re-sync characters</strong> link refreshes the panel if the applicant registered a new alt or you changed the permission set after the grant was created. Clicking a link opens SeAT\'s native page in a new tab &mdash; the recruiter does their due diligence in SeAT\'s own UI, not a copy in HR Manager. The panel disappears when the grant is revoked.',

    // Activity Log (director-only, opt-in accountability trail)
    'audit_help_title'  => 'Activity Log (director-only, opt-in)',
    'audit_help_intro'  => 'A sidebar page &mdash; visible only to directors &mdash; recording who did, and viewed, what inside HR Manager, so a corp keeps an accountable trail. It is <strong>off by default</strong>; enable it in <strong>Settings &rarr; Features</strong>. Nothing is recorded before you turn it on.',
    'audit_help_views'        => '<strong>Views</strong> &mdash; every internal page a recruiter or director opens is logged with actor, time, and target: which application, player, member, dossier or intel record they looked at, and which Corp Health corp + tab. One middleware over the whole plugin captures this, so there are no per-page hooks to miss.',
    'audit_help_actions'      => '<strong>Every action</strong> &mdash; the same middleware records <em>every</em> successful add / edit / delete: applications, players, members, notes, watchlist, intel, templates, recruitment pages, webhooks, tiers and settings. Only failed requests (validation errors, denied) are skipped. Routine changes land under a <strong>Management</strong> category; the important ones below add richer detail.',
    'audit_help_privilege'    => '<strong>Privilege + security</strong> &mdash; recruiter data-access and Connector-link grants + revokes (subject, permissions, expiry, and <em>why</em> on revoke), plus blacklist / whitelist add + clear and intel add + delete &mdash; each naming the character and reason, with deletes snapshotted before the record is gone.',
    'audit_help_decision'     => '<strong>Decisions</strong> &mdash; every application status change (the whole recruitment process), snapshotting the applicant name so the row survives a later purge, every player-lifecycle action (LOA / mark-for-purge / clear / merge / reassign), a distinct entry whenever a HIGH-severity blacklist match is consciously overridden to accept, with the written justification, and every <strong>reverted</strong> status change (which transition was voided, what it was restored to, and the director\'s written reason).',
    'audit_help_notification' => '<strong>Notifications</strong> &mdash; the action-driven notifications that go out (status change, blacklist override), attributed to the acting user. Filter by category / action / actor / date / text, export the current filter to CSV, and jump back to any referenced record.',
    'audit_help_retention_title' => 'Retention',
    'audit_help_retention_body'  => 'Entries are append-only and pruned after <strong>180 days</strong> by a daily job (<code>hr-manager:prune-audit-log</code>), which runs even when the feature is off so a disabled log still drains. IP addresses are stored only as a daily-rotating salted hash &mdash; traceable within a day, never kept raw.',

    // ============================================================
    // APPLICATIONS
    // ============================================================
    'applications_title' => 'Application Workflow',
    'applications_intro' => 'Submitted applications land in an inbox scoped to the recruiter\'s corp. Each application progresses through a fixed set of statuses.',

    'workflow_title' => 'Status ladder',
    'status_applied_desc'      => 'Initial state when the application is submitted.',
    'status_under_review_desc' => 'A recruiter is reviewing the application.',
    'status_interview_desc'    => 'Applicant is scheduled for or in an interview.',
    'status_accepted_desc'     => 'Application approved. Recruiter can hand off via Discord / Connector / custom.',
    'status_rejected_desc'     => 'Application denied. A rejection notification fires if enabled.',
    'status_withdrawn_desc'    => 'Applicant withdrew their own application.',

    'transitions_body' => 'Every status change is logged in the application history with timestamp, actor, and optional note. The applicant receives an in-SeAT notification when their status changes if they have a SeAT account.',

    'templates_title' => 'Form Templates',
    'templates_intro' => 'Form templates define the questions asked in application forms. They are a tab under <strong>Recruitment Pages &amp; Info</strong>, next to the pages that use them. Directors can create custom templates for different recruitment scenarios (PvP, industrial, alliance probationer, etc.).',
    'template_lock_title' => 'Editing a template that has been used',
    'template_lock_body'  => 'Once a template has collected any application, its <strong>questions lock</strong>. The details (name, active, corp) stay editable, but the questions become read-only. This is deliberate: each answer snapshots its question text at submit time, so past applications always keep their original Q&A no matter what, and locking avoids a confusing record where the live template no longer matches what applicants saw. To change the questions, use <strong>Duplicate</strong> to make a fresh editable copy and point your landing at it. Used templates can\'t be deleted either (deactivate or duplicate instead); a hard delete is also blocked at the database level so it can never remove applications.',
    'question_types_title' => 'Supported question types',
    'type_text'     => 'short text input',
    'type_textarea' => 'multi-line text input',
    'type_select'   => 'dropdown with predefined options',
    'type_checkbox' => 'multiple choice selection',
    'type_radio'    => 'single choice from predefined options',
    'type_number'   => 'numeric input',
    'type_url'      => 'link input',

    // ============================================================
    // ACTIVITY TIERS
    // ============================================================
    'tiers_title' => 'Activity Tiers',
    'tiers_intro' => 'Activity tiers categorize members by responsibility. Each tier has its own activity threshold (in days since last activity) that the classifier uses to decide whether a member is active, at risk, inactive, or dead weight.',

    'col_tier'              => 'Tier',
    'col_label'             => 'Label',
    'col_default_threshold' => 'Default threshold',
    'col_description'       => 'Description',
    'no_threshold'          => 'n/a',

    'tier_applicant_desc' => 'Pre-acceptance only. Excluded from classification.',
    'tier_member_desc'    => 'Standard member. Largest population.',
    'tier_junior_desc'    => 'Junior officers, squad leads, FC trainees.',
    'tier_senior_desc'    => 'Senior officers, line FCs, department heads.',
    'tier_director_desc'  => 'In-game directors. Inactive director alerts apply.',

    'tier_resolution_body' => 'A player\'s effective tier is resolved by their highest-tier registered character. If you haven\'t mapped a user to a tier, the classifier defaults to <code>L0 Member</code>.',

    // ============================================================
    // CORP HEALTH
    // ============================================================
    'corp_health_title' => 'Corp Health Classifier',
    'corp_health_intro' => 'The Corp Health view buckets every player in the corp into one of four categories based on their tier threshold + activity signals. Each bucket gets its own count and drill-down. Buckets are per <strong>person</strong>: a player counts as active if any one of their characters is, and their days-inactive figure is the lowest across their alts &mdash; an unused alt never pulls an active human into a worse bucket. The <strong>Composition</strong> tab additionally carries an <strong>active vs dormant characters</strong> bar, which is deliberately per <strong>character</strong>: it measures how much of the character base is sitting idle (dormant-alt load), not how many people are around, so the two figures answer different questions and will not match.',

    'categories_title'         => 'Buckets',
    'cat_active_desc'          => 'Within their tier threshold and contributing.',
    'cat_at_risk_desc'         => 'Inside threshold but trending down (stalled wallet, no recent activity, etc.).',
    'cat_inactive_desc'        => 'Past threshold. Candidate for follow-up or purge.',
    'cat_dead_weight_desc'     => 'Significantly past threshold AND no positive signals at all.',

    'wallet_signals_title' => 'Wallet signals (when Corp Wallet Manager is installed)',
    'wallet_signals_intro' => 'Each player carries a set of compact wallet flags rendered as colored badges:',
    'flag_stalled_desc'    => 'None of their characters has paid into the corp wallet for more than two months, however long ago the last time was. Somebody who never paid anything in is not flagged. Moves an active member to At Risk.',
    'flag_negative_desc'   => 'Over the last six months the account took more out of the corp wallet than it paid in, all characters together, and it has paid in less than 1B ISK ever. Directors who move corp ISK and long-time contributors are over that, so they are not flagged. Moves an active member to At Risk.',
    'flag_tax_desc'        => 'Tax compliance below 50% over the last six months: what the whole account paid of what it was billed, counting Mining Manager bills that are paid or past their due date. Moves an active member to At Risk. Members on the alliance-tax list in Settings, and anybody on leave, are not flagged.',
    'flag_vtx_desc'        => 'Tax compliance below 30% — escalated warning. Moves the member to Inactive, even if they play every day.',
    'flag_swd_desc'        => 'Silent wallet director: a director who is still logging in but has no payment of 50M ISK or more out of the corp wallet attributed to them in the last three months. Its own notification category (off by default), separate from the Inactive Director alert, and never reports a days-inactive figure — they are not inactive, just absent from corp finances.',
    'flag_loyalty_desc'    => 'Loyalty hold: the account has paid in 5B ISK or more ever and its monthly contributions are still rising, so At Risk is softened to Active.',

    'inactive_director_label' => 'Inactive director alert',
    'inactive_director_body'  => 'A separate critical-severity alert fires when an in-game director crosses their L3 threshold. Directors with the keys to your wallet should not be inactive without anyone noticing. A <strong>second, distinct</strong> alert covers the opposite case: a director who <em>is</em> still logging in but has no corp wallet activity attributed to them (needs Corp Wallet Manager). That one has its own category, is off by default, and never reports a days-inactive figure &mdash; the director is not inactive, just absent from corp finances.',

    // Wallet Insights cluster
    'wi_title'  => 'Wallet Insights (director-tier)',
    'wi_intro'  => 'When Corp Wallet Manager is installed, the Corp Health page surfaces a cluster of director-only cards that roll up the per-member wallet data HR caches into corp-wide radar. Each card self-hides when the underlying data is absent, and the whole cluster vanishes if no card has anything to show. Reads from the 5-minute-cached status struct so it adds no per-render query cost.',
    'wi_card_col' => 'Card',
    'wi_what_col' => 'What it surfaces',
    'wi_untaxed'    => 'Members who earned 100M+ ISK in the last six months, from what they mined plus what ratting and missions paid them since they joined the corp, but pay under 50% tax. The clearest tax-dodge signal — affirmative evidence rather than mere silence. A miner who never paid the corp anything is listed too. Cross-check each on their member profile.',
    'wi_anomalies'  => 'Members who took out more than they gave or whose compliance is under 50%. NEG / VTX / LOW chips, by the same rules as the flags on the player table. The "which 5 of 200 need a second look" radar.',
    'wi_freeloaders' => 'Current members with near-zero lifetime contribution. An EARNING chip flags anyone who mined 100M+ in the last six months but contributed almost nothing: active but not paying. Ratting does not set it, because the corp takes its share before the pilot is paid.',
    'wi_loyalty'    => 'Top positive net-position members over 6 months. The counterweight to the punitive sections: who to thank, who to promote.',
    'wi_outflows'   => 'Where the corp wallet\'s ISK is going, grouped by recipient, over the last 3 months. Top 10 destinations + an unattributed bucket (CCP rarely structures the acting director on outgoing entries).',
    'wi_footnote'   => 'Cards 1-4 list the people in the corp now, a player\'s characters counted as one. They read Corp Wallet Manager\'s figures for the whole corp through Manager Core\'s PluginBridge, registered or not. Without either of the two only cards 1 and 2 stay, for the tax of registered members, and a card with nothing to check is left out. Tax comes from Mining Manager\'s bills, the same count every compliance figure in HR uses. Corporations the wallet paid are on card 5 (outflows). All five are gated behind the <code>hr-manager.director</code> permission.',

    // Character roles + FC activity
    'roles_title'      => 'Character roles & FC activity',
    'roles_intro'      => 'Every character profile carries role badges inferred from <strong>observed activity</strong> — never guessed. A PI colony existing means the character does PI; ratting income means it ratted; an industry job means it builds. The badges report what the character demonstrably did over the last 6 months. A multibox main can carry several. The <strong>Corp Health → Composition</strong> tab aggregates these into a per-character activity distribution across the whole roster.',
    'roles_badge_col'  => 'Badge',
    'roles_signal_col' => 'Signal (what earns it)',
    'roles_ratter'     => 'What they got from ratting, bounties and ESS — Ratting Manager\'s figure where it tracks the corp, the character\'s own wallet otherwise. 100M+ ISK over the window.',
    'roles_miner'      => 'Mining Manager ore value — 100M+ over the window.',
    'roles_trader'     => 'SeAT market transactions — 40+ in the window with at least one sell (filters out "bought a few ships").',
    'roles_industry'   => 'SeAT character_planets (active colonies) / character_industry_jobs (jobs split manufacturing / science / reactions). Both work standalone — no Manager Core needed.',
    'roles_pvper'      => 'zKillboard — 20+ lifetime kills. Read via a cache peek (never a cold fetch), so bulk profile rendering can\'t hammer zKill.',
    'roles_fc'         => 'SeAT Broadcast — 3+ fleet broadcasts. Human-level (resolved via the character\'s owner account).',
    'roles_standalone' => 'PI, Industry, Trader and PvP badges work on a fully standalone install. Ratter / Miner / FC need their source plugin (CWM / MM / SeAT Broadcast via Manager Core).',

    'fc_title'  => 'FC activity (via SeAT Broadcast)',
    'fc_body'   => 'When SeAT Broadcast is installed, HR subscribes to its <code>pings.broadcast.sent</code> EventBus topic and accumulates each broadcast into its own table. The <strong>player profile</strong> shows a fleet-command profile: broadcasts led, per-week cadence, active span, and a type mix. Automated structure-defense pings are excluded from the fleet counts.',
    'fc_roster' => 'The <strong>Corp Health → Composition</strong> tab carries a fleet-commander roster: <strong>active</strong> FCs ranked by broadcasts (with cadence), <strong>faded</strong> FCs who led before but went quiet 30+ days, and <strong>new</strong> FCs who just started. <em>Forward-only</em>: the picture builds from when HR subscribed — there is no backfill of pre-existing broadcast history, so the "new FC" tag is noisy in the first ~30 days after install.',

    // ============================================================
    // PURGE WORKFLOW
    // ============================================================
    'purge_title' => 'Purge Workflow',
    'purge_intro' => 'Purge is the structured process for removing inactive members. HR Manager schedules a purge date and fires four reminder pings on the way to it so the affected player has time to react or appeal.',

    'reminder_ladder_title' => 'Reminder ladder',
    't7_desc'  => 'First warning, 7 days out.',
    't3_desc'  => 'Second warning, 3 days out.',
    't48_desc' => 'Final warning, 48 hours out.',
    't0_desc'  => 'Purge day. Operator confirms in-game kick; HR records the outcome.',

    'purge_no_auto_kick' => 'HR Manager <strong>never</strong> kicks players from your corp in-game. The CEO / Director must perform the kick action. HR records the outcome and updates the player\'s history.',

    // ============================================================
    // PLAYERS / MEMBERS
    // ============================================================
    'players_title' => 'Players View',
    'players_intro' => 'The Players page rolls every human up into a single row. One person with five alts shows up once. Director access only (the profile carries sensitive per-character data).',
    'players_summary_1' => '<strong>Tier</strong> resolved from highest-tier registered character.',
    'players_summary_2' => '<strong>Health bucket</strong> from the classifier (active / at risk / inactive / dead weight).',
    'players_summary_3' => '<strong>Activity sparkline</strong> for the last 12 weeks of contribution.',
    'players_summary_4' => '<strong>Wallet flags</strong> (when Corp Wallet Manager is installed).',
    'players_keys' => '<strong>Somebody without a working key stays on the list</strong>, marked <em>No working key</em>, or with how many are lost while some still work. Their notes and history stay on their page. HR follows whether they are still in the corporation without a key, from its member list and EVE\'s public record, so they leave the list when they leave the corporation, and their purge closes then too.',

    'members_title' => 'Members View',
    'members_intro' => 'The Members page lists every character (registered or unregistered) visible to ESI corp-member tracking. Use this when you need character-level detail. Director access only (the profile carries sensitive per-character data).',
    'members_features_1' => '<strong>Corp picker</strong> drops down to your accessible corps; defaults to your main\'s corp.',
    'members_features_2' => '<strong>Display names</strong> fall back to universe_names cache for unregistered alts (no more "Unknown" rows).',
    'members_features_3' => '<strong>Registration column</strong> shows which characters have a SeAT refresh token.',
    'members_features_4' => '<strong>Member profile</strong> pulls Discord identity, recent PvP via zKillboard, and wallet activity when sibling plugins are installed.',

    // ============================================================
    // NOTES
    // ============================================================
    'notes_title' => 'Notes',
    'notes_intro' => 'Notes are polymorphic — you can attach them to applications, members, or players. Notes survive across status changes and corp moves so the recruiting history of a person is never lost.',

    'notes_scopes_title' => 'Scopes',
    'notes_scope_player'      => 'Note attached to the human. Persists across alts, corp moves, and re-applications.',
    'notes_scope_member'      => 'Note attached to a specific character within a corporation.',
    'notes_scope_application' => 'Note attached to a specific application. Visible during review.',

    'privacy_title' => 'Privacy',
    'privacy_body'  => '<strong>Private notes</strong> are visible only to the author. Even directors and admins cannot read them. <strong>Public notes</strong> are visible to all users with recruiter+ access to the parent entity.',

    // ============================================================
    // NOTIFICATIONS
    // ============================================================
    // ── New-member onboarding (own Help section, added 1.0.1) ───────────────
    'onboarding_nav'   => 'Onboarding',
    'onboarding_title' => 'New-member onboarding welcome',
    'onboarding_intro' => 'The step straight after someone is accepted and actually joins. HR posts a <strong>member-facing</strong> greeting to a Discord channel that <strong>@-mentions the new member</strong> and walks them through your first steps — where home is, which intel channels to join, where the trade hub is, how to load your bookmarks, and who to ask for help. Every other notification HR sends is written for staff; this one is written for the newcomer. Sending it automatically is <strong>opt-in and off by default</strong>, per corporation; a recruiter can send it by hand at any time.',

    'onboarding_who_title' => 'Who gets one',
    'onboarding_who_body'  => 'Genuinely new people only, <strong>once per account</strong>. The joining character can be any of theirs — main or alt — but an existing member\'s alt joining does not trigger it, because that is not a new person. Someone with no SeAT account at all is skipped too: there is no linked identity to @-mention. A leave-and-rejoin inside 30 days will not re-welcome anybody, and neither will the automatic welcome greet somebody a recruiter has already welcomed by hand.',

    'onboarding_manual_title' => 'Sending it by hand',
    'onboarding_manual_body'  => 'The <strong>Welcome message</strong> card on an application shows whether the applicant has been welcomed, by whom and when, and has a <strong>Send welcome</strong> button. It appears once the application is accepted or the applicant is in the corp. The button shows you the message first, works with the automatic welcome on or off, and only needs a webhook that takes the category. If an automatic one was waiting for the same person, it is skipped. Every welcome that goes out is on the player\'s History.',

    'onboarding_when_title' => 'When it actually fires',
    'onboarding_when_body'  => 'Not on a fixed timer. HR waits your configured delay (default 30 minutes) and then holds the welcome until the newcomer is genuinely <em>reachable</em>: shown in the corp by SeAT, a webhook subscribing to the category, and — with SeAT Connector installed — a linked Discord identity, so they can actually see the channel the ping lands in. SeAT refreshes which corp a character is in about once an hour, and SeAT Connector gives out the corp\'s roles by it, so a welcome can take an hour or so longer than the delay. Someone who links Discord a day late still gets welcomed properly. If they leave during the wait the welcome is dropped; if it never becomes deliverable it is abandoned after 7 days. Delivery runs every 5 minutes (<code>hr-manager:send-onboarding-welcomes</code>).',

    'onboarding_setup_title' => 'Setting it up',
    'onboarding_setup_1' => '<strong>Settings &rarr; Onboarding</strong> — turn on the master switch if you want welcomes to go out on their own. On its own this greets nobody. To only ever send them by hand, leave it off and skip the next step.',
    'onboarding_setup_2' => 'Pick a corporation and turn on <strong>Send welcomes automatically for this corporation</strong>. Every corp is off until you enable it individually, so this can never start welcoming people somewhere you did not intend.',
    'onboarding_setup_3' => 'Edit that corp\'s message and tick the Discord roles your <strong>new-member care team</strong> holds.',
    'onboarding_setup_4' => '<strong>Settings &rarr; Webhooks</strong> — turn on the <strong>New-member onboarding welcome</strong> category on the webhook pointing at your welcome channel. Each corp on the Onboarding tab tells you whether a webhook currently covers it.',

    'onboarding_template_title' => 'Writing the message',
    'onboarding_template_body'  => 'Per corporation, in Discord markdown, with a friendly built-in default you can edit or replace. Three variables are filled in for you: <code>{member}</code> @-mentions the newcomer (or names them in plain text when Connector is absent), <code>{corp}</code> is the corporation name, and <code>{care}</code> expands to the @-mentions of the care-team roles you ticked. Leave a corp\'s message at the default and it simply uses the shared default.',

    'onboarding_length_note' => '<strong>Discord caps a message at 2,000 characters</strong> and anything past that is cut off mid-sentence. Remember the variables expand — a mention is roughly 21 characters, and <code>{care}</code> multiplies by the number of roles — so leave headroom. If you are adapting a long in-game mail, expect to cut it down by about half.',

    'onboarding_troubleshoot' => '<strong>Nothing arriving?</strong> Run <code>hr-manager:send-onboarding-welcomes</code> and read the counts. <em>Still waiting</em> is normal for a member who has not linked Discord yet; it also means no webhook subscribes, which is the usual cause. <em>Given up on</em> means welcomes waited 7 days without their conditions being met — check the webhook category first. A welcome counts as sent only once Discord or Slack has accepted it; otherwise it stays queued until the member has left or it expires.',
    // ── Handler-note pings (1.0.1) + pointer to the Onboarding section ──────
    'handler_status_title' => 'Status change, ping its handlers',
    'handler_status_body'  => 'When an application <strong>changes status</strong>, a director <strong>undoes a change</strong> or the applicant <strong>withdraws</strong>, HR @-mentions the people handling it and nobody else: not the webhook\'s role, and not whoever made the change. An application you handle alone therefore only pings you when somebody else moves it. The message says who moved it, from what to what, and the comment they left. It goes quiet once the application is decided. <strong>Status Changed</strong> is the category that tells the whole channel; tick both on a webhook to get both messages. Off by default on every webhook. Without SeAT Connector, or for a handler who has not linked Discord, it still posts and names them in plain text.',

    'handler_note_title' => 'Handler note on an application',
    'handler_note_body'  => 'Adding a <strong>public</strong> note to an application @-mentions the <strong>handlers on that application</strong> — and deliberately <strong>suppresses the webhook\'s role mention</strong>, because the channel is not the audience, the handlers are. Whoever wrote the note is never pinged and does not have to be a handler: anybody\'s note pings whoever is handling the application, and a lone handler writing their own notes pings nobody. After saving, HR says how many handlers were pinged, or that there was nobody to ping. <strong>Ping handlers</strong> on a note pings them about it again, or for the first time when the automatic ping is switched off under Settings &rarr; Notifications. <strong>Private notes never notify</strong> — a private note is a recruiter thinking aloud, and pinging somebody about text they may not be allowed to read is worse than silence. Off by default on every webhook; without SeAT Connector it still posts, naming the handlers in plain text.',

    'onboarding_notif_pointer' => 'The one <strong>member-facing</strong> category — a greeting posted to a Discord channel for the newcomer, not for staff. It has its own section: see <strong>Onboarding</strong> in the menu on the left for who gets one, when it actually fires, how to set it up per corporation, and how to write the message.',

    // ── Whole-account listing + suspected alt claims (1.0.1) ────────────────
    'feat_w_altclaims_heading' => 'Listing a whole account, and alt claims',
    'feat_w_altclaims_body'    => 'A spy is a person, not a character, so both forms take a <strong>main plus their possible alts</strong> and file an entry for each with the same reason, severity, scope and alerts.<br><br>Where HR can <em>prove</em> the link — a shared SeAT account, or an HR player identity — an <strong>also add this character\'s known alts</strong> option expands the account for you. It only ever uses proven links, never name similarity or a shared corp, so it cannot span different people, and a character reassigned away in an account takeover is excluded.<br><br>For an outsider there is nothing to expand: <strong>EVE\'s API exposes no account concept at all</strong>, so nothing can prove two characters are one person and the names you supply are recorded as <strong>claims</strong> rather than facts. A nightly pass (<code>hr-manager:reconcile-suspected-alts</code>) then settles them once both characters appear in SeAT — the same account <strong>confirms</strong> the link, two different accounts <strong>refute</strong> it. Refutation is the point: without it a wrong guess leaves somebody blocked forever with nothing to surface the error. A verdict can also change later if the underlying accounts are merged or a character is reassigned.<br><br>Claims live in their own table and are <strong>never</strong> written into HR\'s authoritative player-identity mappings, so an unproven suspicion cannot leak into surfaces that assume certainty. State badges show on the watchlist rows, the verdict is written to the main\'s profile, and a <strong>possible missing alts</strong> panel names characters on the account that nobody has listed.',
    'notifications_title' => 'Notification Categories',
    'notifications_intro' => 'HR Manager fires notifications through Discord / Slack webhooks, controlled on two independent axes. The <strong>Notifications console</strong> (Settings &rarr; Notifications) lists every type in one place, grouped by area, each with a <strong>master on/off</strong> &mdash; off means the type is never sent on ANY channel. The <strong>Webhooks</strong> tab then decides WHICH webhook fires each type. <strong>Watchlist Detection</strong> and <strong>Intel Match</strong> have their own master switches in the console (they used to ride other categories and could not be silenced on their own), and the recurring wallet-alert cadence &mdash; how often HR re-pings while a condition persists &mdash; lives there beside its types. Every type is on by default.',

    'toggle_categories_title'  => 'Categories you can toggle',
    'toggle_app_submitted'     => 'New application submitted',
    'toggle_app_accepted'      => 'Application accepted',
    'toggle_app_rejected'      => 'Application rejected',
    'toggle_status_change'     => 'Application status change',
    'toggle_handler_note' => 'Handler note on an application — pings only the handlers on that application, never its author or the channel role (public notes only; off by default)',
    'toggle_handler_status' => 'Status change, ping its handlers — pings only the people handling that application, never whoever made the change or the channel role (off by default)',
    'toggle_silent_wallet_director' => 'Director with no wallet activity — still logging in, but nothing attributed to them (needs Corp Wallet Manager; off by default)',
    'toggle_inactive_director' => 'Inactive director alert (critical)',
    'toggle_dead_weight'       => 'Dead-weight member detected',
    'toggle_purge_reminder'    => 'Purge reminder ladder (T-7 / T-3 / T-48 / T-0)',
    'toggle_loa_marked'        => 'Player marked on LOA',
    'toggle_marked_for_purge'  => 'Player marked for purge',
    'toggle_status_cleared'    => 'Player status cleared',
    'toggle_purge_personal'    => 'Player marked for purge — notify the player (@-mentions the flagged member instead of the role, for a member-facing channel; needs SeAT Connector)',
    'toggle_token_revoked'     => 'SeAT token revoked (security)',
    'toggle_token_coverage'    => 'Weekly token + scope coverage digest',
    'toggle_member_joined'     => 'Member joined (alt of a member, or applied; names the main, and who sent the invite or that nobody is on record)',
    'toggle_member_left'       => 'Member left the corp',
    'toggle_join_no_application' => 'Joined without a valid application (security flag)',
    'toggle_member_unregistered' => 'Joined while unregistered — no SeAT account (security flag, auto-clears on registration)',
    'toggle_onboarding_welcome' => 'New-member onboarding welcome (opt-in, member-facing greeting held until the newcomer can actually see the channel)',
    'toggle_flagged_applicant' => 'Flagged applicant — a new application registered a blacklisted / intel-flagged character (security)',
    'toggle_watchlist_detection' => 'Watchlist detection — a blacklisted character found inside a watched corp / alliance (its own switch)',
    'toggle_intel_match'       => 'Intel match — a character with an intel note on file is a current member of a watched corp (its own switch)',
    'toggle_wallet_stalled'    => 'Wallet stalled (via CWM)',
    'toggle_wallet_compliance' => 'Wallet tax compliance breach (via CWM)',
    'toggle_wallet_milestone'  => 'Wallet milestone (via CWM)',

    'discord_role_picker_body' => 'When you have SeAT Broadcast or SeAT Connector installed and Discord roles synced, a <strong>Pick role</strong> button replaces the plain text input. Roles are merged and deduped across providers so you get one consistent picker.',

    // ============================================================
    // INTEGRATIONS
    // ============================================================
    'integrations_title' => 'Plugin Integrations',
    'integrations_intro' => 'HR Manager runs on its own and shows more when the other plugins are installed. It never depends on one of them.',

    'integrations_principle' => 'The plugin always renders. If a service is missing, its card shows a graceful "unavailable" badge and the rest of the page works.',

    // ============================================================
    // PERMISSIONS
    // ============================================================
    'permissions_title' => 'Permission Model',
    'permissions_intro' => 'HR Manager uses a 5-tier permission model. Higher tiers inherit all lower-tier access, except <strong>Personnel Manager</strong> — a targeted add-on you grant <em>alongside</em> Recruiter to hand out the accept/reject decision without the full Director role. <strong>Surveys</strong> is an add-on too, and works on its own. Role permissions only gate page access — data is further scoped by corporation_id at the controller level.',

    'permission_level'   => 'Permission Level',
    'permission_access'  => 'Access',
    'perm_view_desc'      => 'Help page only.',
    'perm_member_desc'    => 'My Corp: their own year, time line and characters, the corp\'s surveys, squads to join, their own reports to HR and asking for leave and for alt invites. Only ever their own account. Give it to every member role.',
    'perm_recruiter_desc' => 'View and process applications (move through interview stages), manage own notes, character checks, watchlist + intel, proposing characters for the blacklist, alt invites. The final accept/reject needs Personnel Manager or Director. (Member + player profiles are director-only.)',
    'perm_personnel_desc' => 'Everything a Recruiter can do, <strong>plus accept / reject applications</strong> — the hire/decline decision. Mirrors EVE\'s in-game <em>Personnel Manager</em> role: no member/player profiles, no kicks, no sensitive data. Grant it <strong>alongside</strong> Recruiter to a senior recruiter who should close applications but doesn\'t need Director.',
    'perm_surveys_desc'   => 'Make surveys, open and close them, and read the results, live while one is open. On a named survey that includes who said what. Works on its own, for somebody who should run surveys but not see applications or player profiles. Deleting a closed one that has answers takes a director.',
    'perm_board_desc'     => 'Post news for members on the Info board tab of My Corp, change and delete posts, and send them to Discord. Only for corporations they have a character in. Works on its own, without Recruiter. Directors can do it without it.',
    'perm_recruiter_board_desc' => 'Post news for recruiters at the top of the HR Dashboard, change and delete posts, and send them to Discord. Only for corporations they have a character in. Works on its own, without Recruiter. Directors can do it without it.',
    'perm_issues_desc'    => 'Read the issues members report from My Corp, answer them, change their status and leave notes for the others who handle them. Works on its own. Directors do not have it by themselves.',
    'perm_technical_desc' => 'The same for technical issues: a member needs help setting something up, such as SeAT, Discord, voice or the game. For whoever does your tech support. Works on its own. Directors do not have it by themselves.',
    'perm_incidents_desc' => 'The same for HR incidents, how somebody behaved. Only for people you would trust with a complaint about anybody. Works on its own. Directors do not have it by themselves.',
    'perm_seat_admin_desc' => 'Not a permission you can give: it is the Administrator tick on a SeAT account. It opens everything, and only it opens Diagnostics. Nobody else sees that page, or this row.',
    'perm_leave_desc'     => 'Approve, decline or end the leave members ask for from My Corp. They read who, when and why, and nothing else about the player. Works on its own. Directors do not have it by themselves.',
    'perm_blacklist_desc' => 'Approve or decline the characters recruiters propose for the blacklist. Works on its own, without Recruiter. Directors do not have it by themselves.',
    'perm_director_desc'  => 'All recruiter access + member + player profiles (sensitive data), Corp Health, Corp Year, surveys, the info board, the recruiter board, the message and squads on My Corp, manage templates, assign recruiters, accept/reject applications, schedule purges, Activity Log.',
    'perm_admin_desc'     => 'Full control: settings, webhooks, every kind of report, leave requests, delete applications, templates and reports.',

    'coherence_recommendation' => 'Recommended: grant <strong>recruiter</strong> to your recruitment team, add <strong>Personnel Manager</strong> to the senior recruiters who close applications, and <strong>director</strong> to corp leadership. Reserve <strong>admin</strong> for SeAT site admins who own the install. HR flags a mismatch on Corp Health when someone can accept applications but lacks the in-game role to complete the invite (or vice-versa).',

    // ============================================================
    // COMMANDS
    // ============================================================
    'commands_title' => 'Artisan Commands',
    'commands_intro' => 'HR Manager ships a set of artisan commands. Most run on cron via SeAT\'s scheduler and need no hand-invocation; a couple are one-time setup commands you run by hand (see init and backfill-buyback below).',

    'cmd_init'              => 'Guided first-run setup: a readiness check (prerequisites + the setup steps to complete) then a sequenced load that populates every dashboard at once instead of waiting for the nightly crons. It deliberately skips the notification passes so a first run is quiet. Run by hand; <code>--check</code> runs the readiness pass only, <code>--force</code> skips the prompt.',
    'cmd_cache_assessments' => 'Refresh the cached MemberAssessment rows for every tracked character. Runs every 2 hours.',
    'cmd_cleanup'           => 'Permanently delete long-soft-deleted applications and orphaned notes, and drop game and comms sessions older than the retention set under Settings, Activity Tracking. Runs nightly.',
    'cmd_classify'          => 'Run the Corp Health classifier across every active player. Runs nightly.',
    'cmd_purge'             => 'Dispatch due purge reminders (T-7 / T-3 / T-48 / T-0) and run the opt-in auto squad cleanup. Runs every 12 hours.',
    'cmd_detect_corp_joins' => 'Detect accepted applicants who actually joined the corp by watching SeAT corp histories, and flag accepted-but-never-joined. Runs every 30 minutes.',
    'cmd_detect_membership' => 'Diff the corp roster for joins and leaves and notify (classified: alt of a member / applied / no application). Forward-only — the first run per corp seeds the roster silently, so existing members are never announced. A member who has revoked their ESI key is still followed: where SeAT can no longer see them, or has no Director token to read the corp\'s member list, HR checks EVE\'s public records, which need no key. Departures found late are listed in one message with the day each one left. Runs every 30 minutes.',
    'cmd_scan_contracts' => 'Flags forbidden ships members put on contract, follows what becomes of them, and announces new ones to the webhooks that ask for it.',
    'cmd_scan_watchlist'    => 'Scheduled blacklist match check across registered characters, plus the intel scope-corp pass. Runs every 15 minutes.',
    'cmd_reconcile_suspected_alts' => 'Settles "possible alt of X" claims made on the blacklist / whitelist / intel forms. HR cannot prove an alt link for someone who was never in SeAT (EVE\'s API exposes no account concept), so those claims are recorded as suspicions. Once BOTH characters appear in SeAT this pass decides: same account confirms the link, different accounts <strong>refute</strong> it and flag the entry that was filed on that assumption. Claims stay open until there is enough data, so most runs decide nothing.',
    'cmd_sync_external_rosters' =>'Refreshes the EveWho roster back-fill: the full multi-page pull a page-load seed can\'t afford, for corps already using it. Fills the gap left when SeAT has no director token for a corp, so the Members page isn\'t near-empty. Opt-in (Settings &rarr; Features &rarr; EveWho roster back-fill); no-ops when off. EveWho is a third-party aggregator, so it can list departed members and miss recent joins — a director token is still the authoritative fix.',
    'cmd_warm_player_profiles' =>'<strong>Why it exists:</strong> a player profile is an end-to-end assessment of a whole account, and building it means fanning out across every alt — per-character activity summaries, role profiles, in-game titles, role alignment, and the blueprint / buyback panels. Doing that fan-out on every page view is what makes a profile feel slow, especially for someone with a lot of alts. This command pre-computes that expensive half and caches it, so opening a profile reads a ready-made bundle instead of rebuilding it.<br><br><strong>Where it fits:</strong> it is the last step of <code>hr-manager:init</code> (when the feature is on), warming a first batch so profiles are fast straight after setup. From there the 30-minute schedule keeps them fresh: each pass rebuilds only the accounts whose data has actually moved, detected with a cheap change-fingerprint, so re-warming a whole roster costs a few indexed queries per unchanged account rather than a full rebuild. Unchanged accounts are still rebuilt at least every 12 hours, so a change the fingerprint cannot see reconciles on its own.<br><br><strong>It is optional</strong> (Settings &rarr; Features &rarr; Pre-warm player profiles, off by default). With it off nothing breaks — the profile builds its bundle on first view and caches it for 5 minutes, so the first open is slow and the next few are quick. With it on, bundles live 24 hours because the schedule owns freshness.<br><br><strong>Expect some load time regardless.</strong> The panels a director <em>acts</em> on — access depth, Discord roles, squads, notes, history — are deliberately never cached, because stale data there would be misleading. They are rebuilt live on every view. So on a modest server, a large account can still take a few seconds to open even fully warmed; pre-warming removes the heavy read-only half, not the whole page.',
    'cmd_send_onboarding_welcomes' => 'Posts queued new-member onboarding welcomes whose delay has elapsed. A welcome is marked as sent only once a webhook has accepted it, and taken off the queue if the member has left or it waited 7 days. Not-synced-yet, no webhook subscribing, no linked Discord identity and transient webhook failures all leave it pending for the next pass, so a welcome is never silently thrown away. Reports sent / dropped / still waiting / given up on. No-op when the feature is off or nothing is due.',
    'cmd_detect_token_loss' =>'The Token-loss Watchdog pass: detects members whose ESI refresh token has gone, fires the security alert + history event, applies the configured auto-purge policy, cancels any of its own purges whose token has been restored, and runs the opt-in squad-drop when due. Runs every 10 minutes.',
    'cmd_sweep_access_grants' => 'Revoke expired recruiter and applicant access grants (a defensive backstop for the lifecycle hooks), and add the character names to temporary handler roles that miss them. Runs nightly.',
    'cmd_token_coverage'     => 'Opt-in weekly summary of each corp token + scope coverage to any webhook with the Token Coverage Digest category on. Runs Mondays at 09:00. No-op when no webhook subscribes.',
    'cmd_prune_audit_log'   => 'Delete Activity Log entries past the 180-day retention window (override with <code>--days=N</code>). Runs daily at 04:45, and runs even when the Activity Log feature is off so a disabled log still drains rather than lingering. Cheap when there is nothing to remove.',
    'cmd_diagnose'          => 'Print a self-test summary to stdout for support tickets. Run on demand.',
    'cmd_backfill_buyback'  => 'One-time seed of historical Buyback Manager offers and completed contracts into HR\'s buyback activity, so the contribution panels have history immediately. It only adds what is missing and never changes a row already recorded. Needs Buyback Manager 1.0.0 or newer. Run by hand after enabling the Buyback integration; live data flows via the EventBus thereafter.',
    'cmd_backfill_member_archives' => 'Rebuilds Former Member records for people who left <strong>before</strong> that page existed, from SeAT\'s corporation histories. Departures from here on are captured on the day they happen and need nothing run by hand. Everything this writes is badged <em>reconstructed</em>, because it holds only what survived in SeAT: contribution figures and the reason somebody left are usually gone, so it is a pointer rather than a full account. It never overwrites a record that was captured properly, and re-running it is safe.',
    'cmd_member_stats'      => 'Builds the figures on My Corp: kills, losses, PvE ISK and mining for each member and corporation, by month. Each account is brought up to date once a day: the last three months are worked out again, and older ones are kept as they are. A run stops starting new accounts after five minutes and the next one carries on, so the first days after installing fill in gradually.',
    'cmd_leaves'            => 'Begins approved leave on its first day and ends it the day after its last one, in EVE time. Closes requests nobody answered before their last day passed.',
    'cmd_surveys'           => 'Announces surveys whose open date has come, reminds members a day before one closes and closes those past their close date, freezing the corp figures shown above them.',
    'cmd_record_eve_sessions' => 'Copies EVE logins and logouts out of the online status SeAT keeps for each character into HR\'s own session history, which the profile and Corp Health game and comms views read. Makes no ESI calls; SeAT refreshes that status about once an hour, so running this more often than every 15 minutes gains nothing.',
    'cmd_poll_voice'        => 'Asks Discord, through SeAT Connector\'s bot, which linked members are in a voice channel. Each run covers one slice of the members, so everybody is asked once per poll interval, and the actual polling happens on the queue so a slow Discord never holds up SeAT\'s scheduler. Stops early and says why if Discord asks it to slow down.',

    'commands_schedule_note' => 'Cron schedules are registered by HR Manager\'s ScheduleSeeder and visible in <strong>Settings → Schedules</strong>.',

    // ============================================================
    // Custom Styling
    // ============================================================
    'custom_styling' => 'Custom Styling',
    'custom_styling_guide' => 'CSS Overrides Guide',
    'custom_styling_intro' => 'HR Manager wraps every page in CSS hook classes and drives its whole look from a small palette of CSS variables, so you can retheme any part of the plugin from SeAT\'s custom stylesheet without editing the plugin\'s files (which are overwritten on every update).',
    'css_class_hierarchy' => 'CSS Class Hierarchy',
    'css_class_hierarchy_desc' => 'HR Manager uses a small, deliberate set of hook classes:',
    'css_base_class' => '<code>.hr-manager-wrapper</code> — present on EVERY plugin page. The global hook: style this (or redefine the palette variables on it) to affect all of HR Manager at once.',
    'css_diagnostic_class' => '<code>.diagnostic-page</code> — added alongside the wrapper on the admin Diagnostics page only (<code>class="hr-manager-wrapper diagnostic-page"</code>), so you can target that one page without touching the rest.',
    'css_vars_title' => 'Theme Colour Variables',
    'css_vars_desc' => 'The cleanest way to retheme: every colour, radius and transition is a CSS variable defined on the wrapper. Redefine any of them inside <code>.hr-manager-wrapper</code> and the whole plugin follows, because the cards, buttons and badges all read these variables.',
    'css_var_primary' => '<code>--hr-primary-start</code> / <code>--hr-primary-end</code> — the indigo accent gradient used by primary buttons, headers and highlights.',
    'css_var_surface' => '<code>--hr-dark-bg</code> / <code>--hr-dark-card</code> / <code>--hr-border</code> — the page, card and border surfaces.',
    'css_var_text' => '<code>--hr-text-white</code> / <code>--hr-text-light</code> / <code>--hr-text-muted</code> — the three text tones.',
    'css_var_status' => '<code>--hr-success</code> / <code>--hr-warning</code> / <code>--hr-danger</code> / <code>--hr-info</code> — semantic status colours (callout boxes, badges, status pills).',
    'css_components_title' => 'Reusable Component Classes',
    'css_components_desc' => 'Most of the plugin\'s chrome is built from a few shared component classes — target these to restyle a widget everywhere it appears:',
    'css_component_card' => '<code>.card-dark</code> — the dark card chrome (header + body) used on every page.',
    'css_component_cardtitle' => '<code>.card-title</code> — the heading inside a card header.',
    'css_component_box' => '<code>.info-box</code> / <code>.warning-box</code> / <code>.success-box</code> — the tinted callout panels (each with a leading icon).',
    'css_component_btn' => '<code>.btn-hr-primary</code> / <code>.btn-hr-secondary</code> — the primary (indigo gradient) and secondary buttons.',
    'css_example_title' => 'Example Overrides',
    'css_example_vars' => '/* Retheme the whole plugin by redefining the palette */',
    'css_example_vars_code' => ".hr-manager-wrapper {\n    --hr-primary-start: #0ea5e9;\n    --hr-primary-end:   #2563eb;\n    --hr-dark-bg:       #0d1117;\n}",
    'css_example_global' => '/* Tint the background of every HR Manager page */',
    'css_example_global_code' => '.hr-manager-wrapper { background-color: #0d0d12; }',
    'css_example_specific' => '/* Restyle the cards on the Diagnostics page only */',
    'css_example_specific_code' => '.diagnostic-page .card-dark { border-color: #667eea; }',
    'css_where_to_add' => 'Where to Add Custom CSS',
    'css_where_to_add_desc' => 'SeAT auto-loads <code>custom-layout.css</code> from its <code>public/</code> directory app-wide if the file exists. On a bare-metal install, drop it at <code>/var/www/seat/public/custom-layout.css</code>. On SeAT Docker, place it in your custom mount (for example <code>/opt/seat-docker/custom/</code>) and map it to <code>/var/www/seat/public/custom-layout.css</code> via <code>docker-compose.override.yml</code>, then bring the stack back up. It is detected automatically — there is no SeAT setting to toggle. Never edit the plugin\'s own files; they are overwritten on every update. Full guide: <a href="https://eveseat.github.io/docs/styling/" target="_blank" rel="noopener">SeAT styling docs</a>.',
    'custom_styling_note' => 'HR Manager\'s own stylesheet is written for the standard SeAT layout. If you run a custom SeAT theme, keep your tweaks in your theme\'s CSS (or the variable overrides above) rather than editing the plugin — that way the plugin and your theme survive updates independently.',

    // ============================================================
    // FAQ
    // ============================================================
    'faq_title' => 'Frequently Asked Questions',

    'q_no_mc' => 'Do I need Manager Core installed?',
    'a_no_mc' => 'No. HR Manager runs standalone. Recruitment, profiles, purges and Discord messages all work without it. What the other plugins add to a member\'s page mostly comes through Manager Core, though, so wallet, ratting, blueprint, buyback and fleet data stay away without it. <strong>Plugins &amp; Ecosystem</strong> shows what this server has and what each missing plugin would add.',

    'q_director_token' => 'Why is my Corp Health view showing stale last-login dates?',
    'a_director_token' => 'HR Manager pulls login / logoff timestamps from <code>corporation_member_trackings</code>, which is only populated when an ESI token with the in-game <code>Director</code> role is present. Add a director token under <strong>Seat → Settings → API → Refresh tokens</strong>.',

    'q_unmapped_tier' => 'A player is showing tier "L0 Member" but they\'re actually a Junior Officer. How do I fix it?',
    'a_unmapped_tier' => 'Go to <strong>Tiers</strong> and assign the user to the correct tier; the classifier defaults to <code>L0 Member</code> when no explicit mapping exists. Automatic resolution from Discord roles needs the <strong>SeAT Connector</strong> framework — if you don\'t use Connector, assigning tiers by hand here is all you need (or skip tiers entirely and live with the L0 default).',

    'q_zkill_slow' => 'The Recent PvP card is slow / showing "unreachable".',
    'a_zkill_slow' => 'zKillboard is rate-limited and occasionally unavailable. HR Manager caches results for 30 minutes per character and renders a graceful unavailable badge when the API is down. Click Refresh Data on the profile to force a re-fetch.',

    'q_unregistered_alts' => 'Why do I see characters with no SeAT data?',
    'a_unregistered_alts' => 'Those are unregistered alts visible to ESI corp-member tracking. The plugin shows them with a friendly fallback name (from universe_names) so you can chase them to register. The Registered column marks who has a refresh token.',

    'q_member_count_mismatch' => 'The Members page shows a different count than my in-game corporation window.',
    'a_member_count_mismatch' => 'Member tracking lags a few minutes behind in-game state. Somebody who leaves drops out of the count as soon as HR records the departure, even if SeAT\'s own list still names them. If the gap stays for hours, the corp probably has no Director token left in SeAT to read its members with. HR still notices departures there, but a new member only shows up once they register.',
    'a_member_count_mismatch_admin' => '<em>Diagnostics &rarr; Data Integrity &rarr; Corp member lists</em> names every such corp.',

    // ============================================================
    // LEGACY KEYS (older blade compatibility)
    // ============================================================
    'overview_text'     => 'HR Manager is a comprehensive recruitment and member management tool for EVE Online corporations using SeAT.',
    'overview_features' => 'Key features include:',
    'feature_applications'      => 'Application forms with customizable templates for new recruits',
    'feature_notes'             => 'Private and public notes system for recruiters and directors',
    'feature_member_assessment' => 'Member assessment dashboard with cross-plugin data integration',
    'feature_character_checks'  => 'ESI-based character checks (employment history, security status, skill points)',
    'feature_cross_plugin'      => 'Integration with Mining Manager and Corp Wallet Manager for activity tracking',

    'applications_text'    => 'Applications are the core of the recruitment process. Prospective members fill out application forms and recruiters review them.',
    'application_workflow' => 'Application Workflow',
    'workflow_text'        => 'Each application progresses through the following statuses:',
    'status_applied'       => 'Applied',
    'status_under_review'  => 'Under Review',
    'status_interview'     => 'Interview',
    'status_accepted'      => 'Accepted',
    'status_rejected'      => 'Rejected',
    'status_withdrawn'     => 'Withdrawn',

    'members_text'         => 'Member profiles provide a comprehensive view of each corporation member, aggregating data from multiple sources.',
    'members_data_sources' => 'Data sources include:',
    'data_mining'  => 'Mining Manager: mining activity, ore values, tax payments',
    'data_ratting' => 'Ratting Manager and Corp Wallet Manager: what they got from ratting and what the corp took of it',
    'data_tax'     => 'Tax compliance: percentage paid of the mining tax bills that are paid or past due',
    'data_esi'     => 'ESI data: employment history, security status, skill points',

    'notes_text'         => 'Notes can be attached to both applications and member profiles.',
    'notes_private'      => 'Private notes',
    'notes_private_desc' => 'Visible ONLY to the author. No one else can see private notes, not even directors or admins.',
    'notes_public'       => 'Public notes',
    'notes_public_desc'  => 'Visible to all recruiters and directors who have access to the application or member profile.',

    'templates_text' => 'Form templates define the questions asked in application forms. Directors can create custom templates for different recruitment scenarios.',
    'templates_recruiting_corp_intro' => 'Each template can be tied to a specific recruiting corporation. Applications submitted via a corp-tied template are routed to recruiters in that corp. Global templates (no corp set) only surface in the admin inbox when the applicant is outside the recruiter\'s corp.',
    'templates_question_types' => 'Supported question types:',

    'permissions_text' => 'HR Manager uses a 4-tier permission model. Higher tiers inherit all lower tier access.',
];
