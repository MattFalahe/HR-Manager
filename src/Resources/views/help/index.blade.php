@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::help.help_documentation'))
@section('page_header', trans('hr-manager::help.help_documentation'))

@push('head')
@include('hr-manager::partials._stylesheet')
<style>
    /* While searching, every section is open, so a match anywhere shows. */
    .hr-manager-wrapper .help-content.help-searching .help-section {
        display: block;
    }

    /* What's New is the whole version. Recent changes is what the latest update
       after it did, so it is only there once there has been one. They sit on the
       page itself, not inside a dark card, so the tints are opaque: a
       see-through one turns pale on a light SeAT theme and the light text on it
       can hardly be read. */
    .hr-manager-wrapper .whats-new-box,
    .hr-manager-wrapper .recent-changes-box {
        border-radius: 8px;
        padding: 15px 20px;
        margin: 0 0 20px;
        color: #d1d5db !important;
    }

    .hr-manager-wrapper .whats-new-box {
        background: linear-gradient(135deg, #2c4848 0%, #2c4650 100%);
        border-left: 4px solid #28a745;
    }

    .hr-manager-wrapper .recent-changes-box {
        background: linear-gradient(135deg, #36425f 0%, #343951 100%);
        border-left: 4px solid #667eea;
    }

    .hr-manager-wrapper .whats-new-box h4,
    .hr-manager-wrapper .recent-changes-box h4 {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin: 0 0 10px;
        font-size: 1.25rem;
    }

    .hr-manager-wrapper .whats-new-box h4 { color: #51cf66 !important; }
    .hr-manager-wrapper .recent-changes-box h4 { color: #8b9cf7 !important; }

    .hr-manager-wrapper .whats-new-tag,
    .hr-manager-wrapper .recent-changes-tag {
        font-size: 0.6em;
        font-weight: 600;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        border-radius: 20px;
        padding: 3px 12px;
    }

    .hr-manager-wrapper .whats-new-tag {
        color: #b7f7c8 !important;
        background: rgba(40, 167, 69, 0.22);
        border: 1px solid rgba(81, 207, 102, 0.4);
    }

    .hr-manager-wrapper .recent-changes-tag {
        color: #c7d2fe !important;
        background: rgba(102, 126, 234, 0.22);
        border: 1px solid rgba(139, 156, 247, 0.4);
    }

    .hr-manager-wrapper .whats-new-box h5 {
        color: #8ce99a !important;
        font-size: 1rem;
        font-weight: 600;
        margin: 20px 0 8px;
    }

    .hr-manager-wrapper .whats-new-box h5 i {
        width: 1.4em;
        text-align: center;
    }

    .hr-manager-wrapper .whats-new-box .whats-new-more {
        margin: 18px 0 0;
    }

    .hr-manager-wrapper .recent-changes-box h5 {
        color: #8b9cf7 !important;
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        margin: 18px 0 6px;
    }

    .hr-manager-wrapper .whats-new-box ul,
    .hr-manager-wrapper .recent-changes-box ul {
        margin-bottom: 0;
        padding-left: 20px;
    }

    .hr-manager-wrapper .whats-new-box li,
    .hr-manager-wrapper .whats-new-box p,
    .hr-manager-wrapper .recent-changes-box li,
    .hr-manager-wrapper .recent-changes-box p {
        color: #d1d5db !important;
    }

    .hr-manager-wrapper .whats-new-box li,
    .hr-manager-wrapper .recent-changes-box li {
        margin-bottom: 8px;
    }

    .hr-manager-wrapper .whats-new-box strong,
    .hr-manager-wrapper .recent-changes-box strong {
        color: #e2e8f0 !important;
    }

    .hr-manager-wrapper .whats-new-box a,
    .hr-manager-wrapper .recent-changes-box a {
        color: #a5b4fc !important;
    }

    .hr-manager-wrapper .recent-changes-box details {
        margin-top: 18px;
        padding-top: 10px;
        border-top: 1px solid rgba(139, 156, 247, 0.25);
    }

    .hr-manager-wrapper .recent-changes-box summary {
        color: #8b9cf7 !important;
        font-weight: 600;
        cursor: pointer;
    }

    /* Marks what the latest release adds. The next release takes these off and
       puts its own on. */
    .hr-manager-wrapper .hr-new-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        background: #1e7e34;
        color: #ffffff !important;
        font-size: 0.7rem;
        font-weight: 700;
        line-height: 1.4;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        vertical-align: middle;
        white-space: nowrap;
    }

    /* Features and plugins that need another plugin. Red: a crucial plugin is
       missing. Yellow: only an optional one is missing. Each pulses a few times
       as it comes into view and then stays marked, so it is noticed without
       blinking beside the text being read. */
    .hr-manager-wrapper .help-card h4.eco-heading {
        margin-top: 30px;
    }

    .hr-manager-wrapper .eco-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(250px, 100%), 1fr));
        gap: 15px;
        margin: 20px 0 0;
    }

    .hr-manager-wrapper .eco-box {
        overflow: hidden;
        padding: 15px;
        border-radius: 8px;
        border: 1px solid rgba(102, 126, 234, 0.3);
        background: rgba(102, 126, 234, 0.1);
    }

    .hr-manager-wrapper .eco-box > i {
        font-size: 2rem;
        color: #667eea;
        margin-bottom: 10px;
    }

    .hr-manager-wrapper .eco-box h5 {
        margin: 0 0 8px;
        font-size: 1.05rem;
    }

    .hr-manager-wrapper .eco-box p {
        font-size: 0.9rem;
        margin: 0;
    }

    .hr-manager-wrapper .eco-box p + p {
        margin-top: 10px;
    }

    .hr-manager-wrapper .eco-hub {
        grid-column: 1 / -1;
    }

    .hr-manager-wrapper .eco-on {
        border-color: rgba(28, 200, 138, 0.55);
    }

    .hr-manager-wrapper .eco-red {
        border: 2px solid #dc3545;
        background: rgba(220, 53, 69, 0.12);
    }

    .hr-manager-wrapper .eco-yellow {
        border: 2px solid #ffc107;
        background: rgba(255, 193, 7, 0.1);
    }

    .hr-manager-wrapper .eco-red > i { color: #f87171; }
    .hr-manager-wrapper .eco-yellow > i { color: #fbbf24; }

    /* The tint darkens the box enough that the usual grey falls below readable
       contrast, on yellow most of all. */
    .hr-manager-wrapper .eco-red h5,
    .hr-manager-wrapper .eco-yellow h5 {
        color: #f9fafb !important;
    }

    .hr-manager-wrapper .eco-red p,
    .hr-manager-wrapper .eco-yellow p,
    .hr-manager-wrapper .eco-box p.eco-note {
        color: #f3f4f6 !important;
    }

    .hr-manager-wrapper .eco-box p.eco-note {
        font-weight: 600;
    }

    .hr-manager-wrapper .eco-banner {
        display: block;
        margin: -15px -15px 12px;
        padding: 5px 15px;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .hr-manager-wrapper .eco-red .eco-banner {
        background: #dc3545;
        color: #ffffff !important;
    }

    .hr-manager-wrapper .eco-yellow .eco-banner {
        background: #ffc107;
        color: #1f2937 !important;
    }

    .hr-manager-wrapper .eco-tag {
        margin-top: 10px;
        white-space: normal;
        text-align: left;
    }

    .hr-manager-wrapper .eco-group {
        margin-top: 10px;
    }

    .hr-manager-wrapper .help-card p.eco-group-line {
        color: #9ca3af !important;
        margin-top: -4px;
    }

    .hr-manager-wrapper .eco-divider {
        border: 0;
        border-top: 2px dashed rgba(139, 156, 247, 0.35);
        margin: 28px 0 18px;
    }

    .hr-manager-wrapper .eco-plugin {
        background: rgba(0, 0, 0, 0.2);
        border: 1px solid rgba(102, 126, 234, 0.25);
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 12px;
    }

    .hr-manager-wrapper .eco-plugin-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
    }

    .hr-manager-wrapper .eco-plugin-head > i {
        color: #667eea;
        width: 20px;
        text-align: center;
    }

    .hr-manager-wrapper .eco-plugin-head strong {
        font-size: 1.05rem;
    }

    .hr-manager-wrapper .eco-badges {
        margin-left: auto;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .hr-manager-wrapper .eco-badges .badge {
        font-size: 0.8rem;
    }

    .hr-manager-wrapper .eco-plugin p {
        margin-bottom: 6px;
    }

    .hr-manager-wrapper .eco-link {
        color: #8b9cf7 !important;
        font-size: 0.9rem;
    }

    .hr-manager-wrapper .eco-red.eco-pulsing,
    .hr-manager-wrapper .badge-danger.eco-pulsing {
        animation: hr-eco-pulse-red 1.6s ease-out 3;
    }

    .hr-manager-wrapper .eco-yellow.eco-pulsing {
        animation: hr-eco-pulse-yellow 1.6s ease-out 3;
    }

    @keyframes hr-eco-pulse-red {
        0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.75); }
        70% { box-shadow: 0 0 0 12px rgba(220, 53, 69, 0); }
        100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
    }

    @keyframes hr-eco-pulse-yellow {
        0% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0.75); }
        70% { box-shadow: 0 0 0 12px rgba(255, 193, 7, 0); }
        100% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0); }
    }

    @media (prefers-reduced-motion: reduce) {
        .hr-manager-wrapper .eco-pulsing {
            animation: none !important;
        }
    }
</style>
@endpush

@section('full')
<div class="hr-manager-wrapper">

    <div class="help-wrapper">
        {{-- Sidebar Navigation --}}
        <div class="help-sidebar">
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-compass"></i>
                        {{ trans('hr-manager::help.navigation') }}
                    </h3>
                </div>
                <div class="card-body p-0">
                    <ul class="nav nav-pills flex-column help-nav">
                        <li class="nav-item">
                            <a href="#" class="nav-link active" data-section="overview">
                                <i class="fas fa-home"></i> {{ trans('hr-manager::help.overview') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="getting-started">
                                <i class="fas fa-rocket"></i> {{ trans('hr-manager::help.getting_started') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="plugins">
                                <i class="fas fa-puzzle-piece"></i> {{ trans('hr-manager::help.plugins') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="features">
                                <i class="fas fa-star"></i> {{ trans('hr-manager::help.features') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="recruitment">
                                <i class="fas fa-bullhorn"></i> {{ trans('hr-manager::help.recruitment_site') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="applications">
                                <i class="fas fa-file-alt"></i> {{ trans('hr-manager::help.applications') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="onboarding">
                                <i class="fas fa-hand-holding-heart"></i> {{ trans('hr-manager::help.onboarding_nav') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="tiers">
                                <i class="fas fa-layer-group"></i> {{ trans('hr-manager::help.activity_tiers') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="corp-health">
                                <i class="fas fa-heartbeat"></i> {{ trans('hr-manager::help.corp_health') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="purge">
                                <i class="fas fa-user-times"></i> {{ trans('hr-manager::help.purge_workflow') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="players">
                                <i class="fas fa-user-friends"></i> {{ trans('hr-manager::help.players_members') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="my-corp">
                                <i class="fas fa-id-badge"></i> {{ trans('hr-manager::help.my_corp') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="notes">
                                <i class="fas fa-sticky-note"></i> {{ trans('hr-manager::help.notes') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="notifications">
                                <i class="fas fa-bell"></i> {{ trans('hr-manager::help.notifications') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="integrations">
                                <i class="fas fa-plug"></i> {{ trans('hr-manager::help.integrations') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="permissions">
                                <i class="fas fa-shield-alt"></i> {{ trans('hr-manager::help.permissions') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="commands">
                                <i class="fas fa-terminal"></i> {{ trans('hr-manager::help.commands') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="custom-styling">
                                <i class="fas fa-paint-brush"></i> {{ trans('hr-manager::help.custom_styling') }}
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" data-section="faq">
                                <i class="fas fa-question-circle"></i> {{ trans('hr-manager::help.faq') }}
                            </a>
                        </li>
                        @can('global.superuser')
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="diagnostics">
                                    <i class="fas fa-stethoscope"></i> {{ trans('hr-manager::help.diagnostics') }}
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="performance">
                                    <i class="fas fa-tachometer-alt"></i> {{ trans('hr-manager::help.performance') }}
                                </a>
                            </li>
                        @endcan
                    </ul>
                </div>
            </div>
        </div>

        {{-- Content Area --}}
        <div class="help-content">

            {{-- Search Box --}}
            <div class="search-box">
                <input type="text" id="helpSearch" placeholder="{{ trans('hr-manager::help.search_placeholder') }}" class="form-control">
                <i class="fas fa-search"></i>
            </div>
            <p id="helpNothing" class="text-muted" hidden>{{ trans('hr-manager::help.search_nothing') }}</p>

            {{-- ============================================================
                 OVERVIEW — canonical card order:
                   1. Plugin Information, then the EVE Partner card
                   2. Version Status
                   3. Welcome to HR Manager
                   4. What's New in v1.1
                   5. In this update, what the latest update of v1.1 changed
                   6. Two Faces (brand hero)
                   7. What is HR Manager?
                   8. Key Features
                   9. Quick Links + Support
                 ============================================================ --}}
            <div id="overview" class="help-section active">

                {{-- 1. Plugin Information — identity only.
                     Quick links + Support moved to a dedicated card at
                     the bottom of the overview. --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-info-circle"></i>
                        {{ trans('hr-manager::help.plugin_info_title') }}
                    </h3>
                    <p>
                        Version:
                        <img src="https://img.shields.io/packagist/v/mattfalahe/hr-manager?label=release&color=667eea" alt="Version" style="vertical-align: middle;">
                        <img src="https://img.shields.io/badge/SeAT-5.0-764ba2" alt="SeAT 5.0" style="vertical-align: middle;">
                    </p>
                    <p>License: GPL-2.0</p>
                    <p>
                        <i class="fas fa-user"></i> <strong>{{ trans('hr-manager::help.author') }}:</strong> Matt Falahe<br>
                        <i class="fas fa-envelope"></i> <a href="mailto:mattfalahe@gmail.com" style="color: #667eea;">mattfalahe@gmail.com</a>
                    </p>
                </div>

                @include('hr-manager::help.partials.partner-card')

                {{-- 2. Version Status — installed vs latest on Packagist.
                     VersionChecker handles caching, fallbacks, dev-branch
                     awareness; the badge color/label keys off the
                     resolved status. --}}
                @php
                    $vs = $versionStatus ?? ['current' => '?', 'current_source' => 'config', 'is_dev_branch' => false, 'latest' => null, 'status' => 'unknown', 'message' => '', 'release_url' => null];
                    $statusBadgeClass = [
                        'current'    => 'badge-success',
                        'outdated'   => 'badge-warning',
                        'ahead'      => 'badge-info',
                        'dev_branch' => 'badge-info',
                        'unknown'    => 'badge-secondary',
                    ][$vs['status']] ?? 'badge-secondary';
                    $statusLabel = [
                        'current'    => '✓ Up to date',
                        'outdated'   => '⚠ Update available',
                        'ahead'      => '🚀 Pre-release',
                        'dev_branch' => '🌱 Development branch',
                        'unknown'    => '— Unable to check',
                    ][$vs['status']] ?? '— Unknown';
                    $installedDisplay = $vs['is_dev_branch'] ? $vs['current'] : ('v' . $vs['current']);
                    $sourceHint = $vs['current_source'] === 'composer'
                        ? "resolved via Composer's installed.json"
                        : 'resolved via hr-manager.config.php (fallback, Composer metadata unavailable)';
                @endphp
                <div class="help-card">
                    <h3><i class="fas fa-tag"></i> {{ trans('hr-manager::help.version_status_title') }}</h3>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; margin: 0.5rem 0;">
                        <div>
                            <strong>{{ trans('hr-manager::help.installed') }}:</strong>
                            <span class="badge badge-secondary" style="font-size: 0.9rem;" title="{{ $sourceHint }}">{{ $installedDisplay }}</span>
                        </div>
                        <div>
                            <strong>{{ trans('hr-manager::help.latest_release') }}:</strong>
                            @if($vs['latest'])
                                <span class="badge badge-secondary" style="font-size: 0.9rem;">v{{ $vs['latest'] }}</span>
                            @else
                                <span class="badge badge-secondary" style="font-size: 0.9rem;">{{ trans('hr-manager::help.unknown') }}</span>
                            @endif
                        </div>
                        <div>
                            <span class="badge {{ $statusBadgeClass }}" style="font-size: 0.9rem;">{{ $statusLabel }}</span>
                        </div>
                        @if($vs['release_url'])
                            <div>
                                <a href="{{ $vs['release_url'] }}" target="_blank" rel="noopener" class="btn btn-sm btn-sm-primary">
                                    <i class="fas fa-external-link-alt"></i> {{ trans('hr-manager::help.view_release_notes') }}
                                </a>
                            </div>
                        @endif
                    </div>
                    <small class="text-muted">{{ $vs['message'] }}</small>
                    @if($vs['status'] === 'outdated')
                        <div class="info-box" style="margin-top: 0.75rem;">
                            <i class="fas fa-arrow-circle-up"></i>
                            <strong>{{ trans('hr-manager::help.upgrade_recipe') }}:</strong>
                            <pre style="margin-top: 0.4rem; margin-bottom: 0;"><code>docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml down
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d</code></pre>
                            <small class="text-muted" style="display: block; margin-top: 0.4rem;">{{ trans('hr-manager::help.upgrade_recipe_note') }}</small>
                        </div>
                    @endif
                    <small class="text-muted" style="display: block; margin-top: 0.4rem; font-size: 0.75rem;">
                        <i class="fas fa-info-circle"></i>
                        {{ trans('hr-manager::help.version_check_note') }}
                    </small>
                </div>

                {{-- 3. Welcome --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-users"></i>
                        {{ trans('hr-manager::help.welcome_title') }}
                    </h3>
                    <p>{{ trans('hr-manager::help.welcome_desc') }}</p>
                </div>

                {{-- 4. What's New in v1.1 is the picture of the whole version and
                     never names a point release. The box under it does, and the
                     changelog keeps the full record. --}}
                <div class="whats-new-box">
                    <h4>
                        <span><i class="fas fa-id-badge"></i> What's New in v1.1</span>
                        <span class="whats-new-tag">Year in Review</span>
                    </h4>
                    <p><strong>Two Faces, evolved.</strong> Until now both faces of HR Manager were for the people who run a corp: one brought people in, the other looked after them. Version 1.1 makes them one, and gives the second face to everybody else. It is the first version your line members use too. They get a page of their own, answer you and write to you from it, and every year is kept so you can all look back on it.</p>

                    <h5><i class="fas fa-user"></i> A page for every member</h5>
                    <ul>
                        <li><strong>My Corp</strong> shows a member what they did in the last months, their year in the corp, their history with a time line of when each of their characters joined, and which characters still have a working key. Nothing HR keeps about them is on it: no notes, no flags, no intel.</li>
                        <li><strong>All their characters count together</strong>, and each can be looked at apart. Ratting Manager's and Mining Manager's figures are used where they are installed, and SeAT's own where they are not.</li>
                        <li>It opens on what is waiting for them, like a survey, an answer from HR or a key that stopped working, and on a message from you.</li>
                        <li>It needs the new <strong>Member</strong> permission, so give that to your member roles. Directors write the message and pick the squads under HR Manager &rarr; Member Content. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                    </ul>

                    <h5><i class="fas fa-poll"></i> Ask the whole corp</h5>
                    <ul>
                        <li><strong>Surveys</strong> are anonymous or named, and start from a Year in Review template or from a blank page. They open and close by themselves on the dates you set, with each member's own year above the questions. What they see of the corp's is up to you: only kills and losses, unless you pick more under Settings &rarr; My Corp.</li>
                        <li>Results are live while a survey is open. The written answers of an anonymous one wait until it has closed.</li>
                        <li>Only people still in the corp when it closes count, and the questions are locked once it opens.</li>
                        <li><strong>Vote value</strong>: everybody counts the same, or by how many characters they have in the corp, or by what they bring it. Alts brought in for a survey add nothing to a vote, and named results mark new members.</li>
                        <li>The new <strong>Surveys</strong> permission lets somebody run them without being a director.</li>
                    </ul>

                    <h5><i class="fas fa-inbox"></i> Members can reach you</h5>
                    <ul>
                        <li><strong>Reports</strong>: a member tells you about an issue, a technical issue they need help with, or an HR incident, and reads your answer in the same place. Each kind has a permission of its own: <strong>Handle issues</strong>, <strong>Handle technical issues</strong> and <strong>Handle incidents</strong>. Only admins have them until you give them out, so not even a director reads about an incident by default.</li>
                        <li>You can write to the member, leave a note for the others who handle reports, or one only you see. Changing the status takes a reason, and the report keeps what happened to it.</li>
                        <li><strong>Alt invites</strong>: a member asks for one of their own alts to be invited, and the request closes by itself once the alt is in the corp. One that joins without a request is flagged, until somebody puts on record who let it in.</li>
                        <li><strong>Squads</strong>: you choose which SeAT squads members see, and they apply with one click. SeAT's own rules and moderators still decide.</li>
                    </ul>

                    <h5><i class="fas fa-hand-paper"></i> Recruiters can propose, somebody else decides</h5>
                    <ul>
                        <li><strong>Blacklist proposals</strong>: a recruiter names a player and their alts, or a list of characters, and says why. Nobody is on the blacklist until somebody approves it.</li>
                        <li>Whoever decides sees the other characters HR knows are theirs, chooses who goes on it, or declines with a reason the recruiter reads.</li>
                        <li>The new <strong>Approve blacklist proposals</strong> permission is not part of any other, Director included. See <a href="#features" data-goto="features">Features</a>.</li>
                    </ul>

                    <h5><i class="fas fa-chart-bar"></i> Every year stays</h5>
                    <ul>
                        <li><strong>Corp Year</strong>, for directors, is what the corp did in any year from 2026 on, month by month: ships, ISK, mining and how many people were active.</li>
                        <li>One year can be held against another, there and on My Corp. Only months both years have in full are compared.</li>
                        <li>A month more than two months old is kept for good, even if SeAT later loses what it was made from.</li>
                    </ul>

                    <h5><i class="fas fa-user-secret"></i> A closer eye on ISK and capital ships</h5>
                    <ul>
                        <li><strong>ISK transfer flags</strong>, called donation flags before, can tell Discord about new ones and count anybody outside your alliance. You can list who never counts. ISK handed over in a trade window counts too, and a member's own alts never do.</li>
                        <li><strong>Forbidden ship contracts</strong>: tick the capital ships members may not sell, and HR flags a contract that hands one over while it is still up.</li>
                        <li>Both are off until you switch them on under Settings &rarr; Standings. See <a href="#applications" data-goto="applications">Applications</a>.</li>
                    </ul>

                    <h5><i class="fas fa-balance-scale"></i> Fairer figures</h5>
                    <ul>
                        <li><strong>Corp-wide activity on Corp Health counts people</strong>, not characters, so parked alts no longer read as people going quiet. The numbers are lower than you are used to.</li>
                        <li><strong>Require a minimum of ESI scopes and track the rest.</strong> Members no longer count as missing scopes because a plugin added one: pick a small SSO profile as the requirement, and track your full one beside it. Corp Health says which scopes are missed most. See <a href="#getting-started" data-goto="getting-started">Getting Started</a>.</li>
                        <li><strong>Untaxed Earners shows what ratters really made</strong>, not only the corp's cut of it, so more of them turn up there.</li>
                        <li><strong>Pages say what another plugin would add.</strong> Directors and admins find a box at the bottom of the player, member, Corp Health, Corp Year and My Corp pages that names each missing plugin, what it brings there and where to get it.</li>
                        <li><strong>What HR cannot know is left out.</strong> Without Manager Core or Corp Wallet Manager, Corp Health no longer lists members as its lowest contributors and nobody is called a net giver. The pages say which plugin is missing.</li>
                        <li><strong>The player page shows how somebody mines your moons</strong>: how many, how often and when last. That needs Manager Core and Mining Manager 3.0.1 or newer.</li>
                        <li><strong>Pages load faster on a server with years of data</strong>, Corp Health and Players most of all.</li>
                        <li><strong>Former Members</strong> opens on the corps you use HR for, with a picker for the others, and names people who deleted their character. See <a href="#players" data-goto="players">Players &amp; Members</a>.</li>
                    </ul>

                    <h5><i class="fas fa-bell"></i> Discord hears about all of it</h5>
                    <ul>
                        <li>Surveys, reports, alt invites, blacklist proposals, ISK transfers and ship contracts have webhook categories of their own.</li>
                        <li><strong>Status change, ping its handlers</strong> tells the others on an application when one of you moves it.</li>
                        <li>Every one of them is off until you tick it. See <a href="#notifications" data-goto="notifications">Notifications</a>.</li>
                    </ul>

                    <h5><i class="fas fa-map-signs"></i> Moved in the menu</h5>
                    <ul>
                        <li><strong>Templates</strong> is a tab under <strong>Recruitment Pages &amp; Info</strong> now, called Form Templates, next to the pages that use them. Links to the old address still open it.</li>
                    </ul>

                    @can('global.superuser')
                        <h5><i class="fas fa-stethoscope"></i> For SeAT admins: Diagnostics and Performance</h5>
                        <ul>
                            <li><strong>Only SeAT admins can open Diagnostics now</strong>, and they have it in the menu. HR's own Admin permission does not open it any more; a webhook can still be tested from Settings.</li>
                            <li>It says whether the token watchdog is armed, and what HR did with the events other plugins sent it.</li>
                            <li><strong>A suggestion for more speed:</strong> how much memory your database could have, worked out for your server. It is optional, and what it brings depends on the server. See <a href="#performance" data-goto="performance">Performance</a>.</li>
                        </ul>
                    @endcan

                    <p class="whats-new-more"><a href="https://github.com/MattFalahe/HR-Manager/blob/main/CHANGELOG.md" target="_blank" rel="noopener">The changelog</a> has the complete record.</p>
                </div>

                {{-- 5. What the latest update of v1.1 changed that shows on screen.
                     Earlier updates of v1.1 fold away inside it, until the next
                     What's New is written. --}}
                <div class="recent-changes-box">
                    <h4>
                        <span><i class="fas fa-history"></i> In this update (1.1.2)</span>
                        <span class="recent-changes-tag">Notice Board</span>
                    </h4>
                    <p>
                        The changes in this release you will notice without going looking.
                        <a href="https://github.com/MattFalahe/HR-Manager/blob/main/CHANGELOG.md" target="_blank" rel="noopener">The changelog</a>
                        has the complete record.
                    </p>
                    <ul>
                        <li><strong>My Corp has an info board.</strong> Post news under <strong>HR Manager &rarr; Member Content</strong>, pin it, give it a last day, show it on Overview too, keep it to some <strong>squads</strong>, and send it to Discord if you like. Members see which posts are new to them. Directors can write, and the new <strong>Write on the info board</strong> permission is for anybody else who should. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                        <li><strong>Recruiters have a board of their own</strong> at the top of the HR Dashboard. Write it under <strong>HR Manager &rarr; Recruitment Pages &amp; Info</strong>. Directors can, and the new <strong>Write on the recruiter board</strong> permission is for a head recruiter who is not one. See <a href="#applications" data-goto="applications">Applications</a>.</li>
                        <li><strong>Every application has a main handler</strong>: whoever joined first. The others help. The lists show it, <em>Top recruiters</em> counts by it, and the Dashboard has <strong>Handled by me</strong> with your open applications and your past ones. See <a href="#applications" data-goto="applications">Applications</a>.</li>
                        <li><strong>The Dashboard has two charts</strong>: who joined and left a corporation, by character or by player, and <strong>My stats</strong>, with how many of the people you got in are still here. See <a href="#applications" data-goto="applications">Applications</a>.</li>
                        <li><strong>The menu is shorter.</strong> Alt Invites, Leave Requests and Reports are tabs of <strong>Member Requests</strong>. The message and squads (My Corp Page), the info board and Surveys are tabs of <strong>Member Content</strong>. Everybody gets the tabs they have a permission for, and old links still work.</li>
                        <li><strong>Formatting buttons and a preview</strong> for the message from HR and both boards. A new line in the message stays a new line now, also in the one you have.</li>
                        <li><strong>Members ask for leave themselves.</strong> My Corp has a Leave tab where they say from when to when. Somebody with the new <strong>Handle leave requests</strong> permission answers it under <strong>HR Manager &rarr; Member Requests</strong>, and it begins and ends by itself. No other permission brings it, not even Director. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                        <li><strong>Leave you set on a player page ends by itself too</strong>, the day after its last day. Leave from before this update stays as it is, but the badge goes once its last day has passed.</li>
                        <li><strong>A status you set on a player page shows at once.</strong> After marking somebody on LOA or for purge, the page could stay on the old status for a while, without the button to undo it.</li>
                        <li><strong>Players without a working key stay on the Players list</strong> for as long as they are in the corporation, marked <em>No working key</em>. They used to disappear from it with their last key, purge or no purge. Corp Health &rarr; Access and the recruitment access map keep them as well, with the roles they still have. See <a href="#players" data-goto="players">Players View</a>.</li>
                        <li><strong>Corp Health has a Security tab</strong>: lost keys, joins without an application, blacklist hits and the like, by month, with the 10 people it happened with most. Ten keys taken back at once count as one. The player page has a <em>Security issues</em> box with every one of theirs by date. See <a href="#corp-health" data-goto="corp-health">Corp Health</a>.</li>
                        <li><strong>ISK between two characters of the same player is never flagged</strong>, in your alliance or outside it, nor is ISK with a corporation one of them is CEO of. The ones that were flagged by mistake are gone from the player page and Corp Health.</li>
                        <li><strong>Search by name instead of typing IDs.</strong> Every field that takes characters, corporations or alliances finds them by a part of their name: <em>Never flag</em> and the standings list in Settings, the blacklist, intel, proposals, recruitment pages and the identity forms on a player page.</li>
                        <li><strong>Inactivity counts from the day somebody is back.</strong> Corp Health took a long leave for months of silence as soon as it was over.</li>
                        <li><strong>Members see which scopes their keys are missing.</strong> My Corp says so on Overview and names them under Characters, with the way to fix it. It goes by the scope profile you require, so look at that one first. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                        <li><strong>January shows the year that just ended</strong> on My Corp and Corp Year, until February. The new one is a click away.</li>
                        <li><strong>Earlier years on Corp Year can go up once.</strong> People who left before HR began counting are in them now, with what they ratted and mined. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                        <li><strong>The corporation dropdown on Corp Health is short now.</strong> Admins get the ones HR looks after, like on Corp Year, and no longer every corporation SeAT knows.</li>
                    </ul>
                    <details>
                        <summary>Earlier in v1.1: 1.1.1 Small Fixes</summary>
                        <ul>
                        <li><strong>Settings &rarr; My Corp is short now.</strong> It lists only the corporations you set up. Add one when it needs something else than the defaults, and <em>Back to the defaults</em> takes it off again. What you picked before is kept. See <a href="#my-corp" data-goto="my-corp">My Corp, Surveys &amp; Reports</a>.</li>
                        <li><strong>Open the report</strong>, the link in Discord messages, always opens HR's page now. It took you to My Corp when you had sent the report yourself.</li>
                        </ul>
                    </details>
                </div>

                {{-- 6. Two Faces — brand hero. Gradient frame, side-by-side
                     face cards, four-beat motto strip. --}}
                <div class="help-card two-faces-hero">
                    <div class="two-faces-tagline">
                        <i class="fas fa-theater-masks"></i>
                        <i class="fas fa-balance-scale" style="margin: 0 0.25rem;"></i>
                        {{ trans('hr-manager::help.brand_tagline') }}
                    </div>
                    <h3 class="two-faces-title">
                        <i class="fas fa-balance-scale" style="margin-right: 0.4rem;"></i>{{ trans('hr-manager::help.two_faces_title') }}
                    </h3>
                    <p class="two-faces-intro">{!! trans('hr-manager::help.two_faces_intro') !!}</p>

                    <div class="two-faces-grid">
                        <div class="face-card face-corp">
                            <div class="face-icon"><i class="fas fa-balance-scale"></i></div>
                            <h4>{{ trans('hr-manager::help.face_corp_title') }}</h4>
                            <p>{!! trans('hr-manager::help.face_corp_body') !!}</p>
                        </div>
                        <div class="face-card face-member">
                            <div class="face-icon"><i class="fas fa-id-badge"></i></div>
                            <h4>{{ trans('hr-manager::help.face_member_title') }}</h4>
                            <p>{!! trans('hr-manager::help.face_member_body') !!}</p>
                        </div>
                    </div>

                    <div class="two-faces-motto">
                        <i class="fas fa-circle"></i> {{ trans('hr-manager::help.brand_motto_part_1') }}
                        <i class="fas fa-circle"></i> {{ trans('hr-manager::help.brand_motto_part_2') }}
                        <i class="fas fa-circle"></i> {{ trans('hr-manager::help.brand_motto_part_3') }}
                        <i class="fas fa-circle"></i> {{ trans('hr-manager::help.brand_motto_part_4') }}
                    </div>
                </div>

                {{-- 7. What is HR Manager? --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-flag"></i>
                        {{ trans('hr-manager::help.what_is_title') }}
                    </h3>
                    <p>{!! trans('hr-manager::help.what_is_desc') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-lightbulb"></i>
                        <strong>{{ trans('hr-manager::help.key_benefit') }}:</strong>
                        {{ trans('hr-manager::help.key_benefit_desc') }}
                    </div>
                </div>

                {{-- 8. Key Features — curated grid of the biggest capabilities
                     so operators get the at-a-glance pitch without scrolling
                     to the Features sidebar section. Twelve items, two columns:
                     recruitment funnel + counter-intel on the left, the director
                     assessment console + ops on the right. What needs another
                     plugin has boxes of its own under them. --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-star"></i>
                        {{ trans('hr-manager::help.key_features_title') }}
                    </h3>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-bullhorn"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_public_landings') }}</strong><br><small>{{ trans('hr-manager::help.feat_public_landings_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-filter"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_eligibility') }}</strong><br><small>{{ trans('hr-manager::help.feat_eligibility_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-clipboard-check"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_assessment') }}</strong><br><small>{{ trans('hr-manager::help.feat_assessment_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-user-secret"></i></span>
                                <div><strong>{!! trans('hr-manager::help.feat_counterintel') !!}</strong><br><small>{{ trans('hr-manager::help.feat_counterintel_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-link"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_public_tracking') }}</strong><br><small>{{ trans('hr-manager::help.feat_public_tracking_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-user-friends"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_multi_handler') }}</strong><br><small>{{ trans('hr-manager::help.feat_multi_handler_desc') }}</small></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-heartbeat"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_corp_health') }}</strong><br><small>{{ trans('hr-manager::help.feat_corp_health_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-user-tag"></i></span>
                                <div><strong>{!! trans('hr-manager::help.feat_alignment') !!}</strong><br><small>{{ trans('hr-manager::help.feat_alignment_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-key"></i></span>
                                <div><strong>{!! trans('hr-manager::help.feat_token_coverage') !!}</strong><br><small>{{ trans('hr-manager::help.feat_token_coverage_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-user-times"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_purge') }}</strong><br><small>{{ trans('hr-manager::help.feat_purge_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-id-badge"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_titles_roles') }}</strong><br><small>{{ trans('hr-manager::help.feat_titles_roles_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-history"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_activity_log') }}</strong><br><small>{{ trans('hr-manager::help.feat_activity_log_desc') }}</small></div>
                            </div>
                            <div class="feature-item">
                                <span class="feature-icon"><i class="fas fa-poll"></i></span>
                                <div><strong>{{ trans('hr-manager::help.feat_my_corp') }}</strong><br><small>{{ trans('hr-manager::help.feat_my_corp_desc') }}</small></div>
                            </div>
                        </div>
                    </div>

                    @include('hr-manager::help.partials.ecosystem-features')
                </div>

                {{-- 9. Quick Links + Support — standalone card so the
                     buttons get their own visual real-estate at the end
                     of the overview. --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-link"></i>
                        {{ trans('hr-manager::help.quick_links_title') }}
                    </h3>
                    <div class="quick-links" style="margin-top: 15px;">
                        <a href="https://github.com/MattFalahe/HR-Manager" class="quick-link" target="_blank" style="padding: 12px;">
                            <i class="fab fa-github" style="font-size: 1.1rem; margin-bottom: 4px;"></i>
                            {{ trans('hr-manager::help.github_repo') }}
                        </a>
                        <a href="https://github.com/MattFalahe/HR-Manager/blob/main/CHANGELOG.md" class="quick-link" target="_blank" style="padding: 12px;">
                            <i class="fas fa-list" style="font-size: 1.1rem; margin-bottom: 4px;"></i>
                            {{ trans('hr-manager::help.changelog') }}
                        </a>
                        <a href="https://github.com/MattFalahe/HR-Manager/issues" class="quick-link" target="_blank" style="padding: 12px;">
                            <i class="fas fa-bug" style="font-size: 1.1rem; margin-bottom: 4px;"></i>
                            {{ trans('hr-manager::help.report_issues') }}
                        </a>
                        <a href="https://github.com/MattFalahe/HR-Manager/blob/main/README.md" class="quick-link" target="_blank" style="padding: 12px;">
                            <i class="fas fa-book" style="font-size: 1.1rem; margin-bottom: 4px;"></i>
                            {{ trans('hr-manager::help.readme') }}
                        </a>
                    </div>

                    <div class="success-box" style="margin-top: 20px;">
                        <i class="fas fa-heart"></i>
                        <div>
                            <strong>{{ trans('hr-manager::help.support_project') }}:</strong>
                            {!! trans('hr-manager::help.support_list') !!}
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 GETTING STARTED
                 ============================================================ --}}
            <div id="getting-started" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-rocket"></i> {{ trans('hr-manager::help.getting_started_title') }}</h3>
                    <p>{!! trans('hr-manager::help.getting_started_intro') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-id-badge"></i>
                        <strong>Requires a Director ESI token (you almost certainly already have one).</strong> HR reads your corporation's members, roles, titles and login activity from SeAT's synced data, which needs at least one <strong>character holding the in-game Director role</strong> with an ESI token in SeAT (with the corporation scopes). Without it the Members roster falls back to a sparse list and Corp Health has very little to classify.
                    </div>

                    <h4>{{ trans('hr-manager::help.first_run_title') }}</h4>
                    <ol class="step-by-step">
                        <li>
                            <strong>Assign permissions</strong><br>
                            In SeAT's <strong>Access Management</strong>, grant the HR roles to the right people: <code>hr-manager.recruiter</code> (Applications + applicant assessment + watchlist/intel), <code>hr-manager.personnel</code> (Personnel Manager — grant <em>alongside</em> Recruiter to let a senior recruiter accept/reject without the full Director role), <code>hr-manager.director</code> (member / player profiles, Corp Health, purge, Activity Log), <code>hr-manager.admin</code> (Settings). Higher tiers inherit the lower ones; Personnel Manager is an add-on you pair with Recruiter. <code>hr-manager.issues</code>, <code>hr-manager.technical</code> and <code>hr-manager.incidents</code> decide who handles the reports members send, and come with no tier but Admin. Members themselves need <code>hr-manager.member</code> for My Corp.
                        </li>
                        <li>
                            <strong>Pick your recruitment SSO scope profile</strong> — do this <em>before</em> you collect applications<br>
                            <strong>Settings &rarr; SSO &amp; Scopes</strong> chooses which SeAT SSO profile the apply flow sends applicants through, and that single choice decides what the <strong>Applicant Assessment</strong> can see. Scopes are tiered: <strong>required</strong> (<code>publicData</code> — applications don't work without it), <strong>recommended</strong> (skills / wallet / assets / mail — lights up the core assessment signals), and <strong>optional intel</strong> (clones &amp; implants, corp roles, killmails, standings, contacts — the deeper recruiter-intel signals). HR shows a sufficiency verdict (<em>broken / minimal / full</em>) so you can tell at a glance whether the profile carries enough. A missing scope is just an unlit signal, never an error.
                        </li>
                        <li>
                            <strong>Set the member token requirement</strong> (optional)<br>
                            Same screen, <strong>Member token requirement</strong>: pick a profile every existing member's token is graded against — <em>Token OK / Missing scopes / Token lost / Never linked</em> — surfaced on the Members roster and a Corp Health coverage card. Leave it as <em>None</em> to only check that a token exists at all.<br>
                            <strong>Keep the requirement small.</strong> Make an SSO profile in SeAT with only the scopes you can't do without, and pick that one. Otherwise everybody who logged in before a plugin added a scope to your login profile counts as missing scopes. Don't make the small one the default in SeAT, because then members log in with fewer scopes. Tick your full profile and any others under <strong>Also track, without requiring them</strong>: Corp Health and the weekly digest say how many members cover each and which scopes are missed most, and mark the ones a plugin added.
                        </li>
                        <li>
                            <strong>{{ trans('hr-manager::help.step_template_title') }}</strong><br>
                            {!! trans('hr-manager::help.step_template_body') !!}
                        </li>
                        <li>
                            <strong>{{ trans('hr-manager::help.step_landing_title') }}</strong><br>
                            {!! trans('hr-manager::help.step_landing_body') !!}
                        </li>
                        <li>
                            <strong>{{ trans('hr-manager::help.step_tiers_title') }}</strong><br>
                            {!! trans('hr-manager::help.step_tiers_body') !!}
                            <div class="info-box info-box-warning" style="margin-top:0.5rem;">
                                <i class="fas fa-plug"></i>
                                <strong>Needs SeAT Connector.</strong> Auto-resolving Discord roles to tiers only works with the SeAT Connector framework installed. <strong>No Connector? Skip this step</strong> — set tiers manually or leave members at the <code>L0 Member</code> default; Corp Health still works.
                            </div>
                        </li>
                        <li>
                            <strong>{{ trans('hr-manager::help.step_webhooks_title') }}</strong><br>
                            {!! trans('hr-manager::help.step_webhooks_body') !!} The <strong>Notification Routing Map</strong> tab then shows, read-only, which webhook fires for every category and which role it pings.
                        </li>
                        <li>
                            <strong>Configure purge squad cleanup</strong> — before you ever schedule a purge<br>
                            <strong>Settings &rarr; Squad Cleanup</strong>: HR can clear a purged member's SeAT squads so any Connector-bound Discord roles drop off with them. <strong>Set the never-touch exclusions list first</strong> — add keep-in-touch squads such as <em>Former Member</em> or <em>Alliance</em> access so both the button and the automation always skip them. Only <code>manual</code> / <code>hidden</code> squads are ever removed; <code>auto</code> squads SeAT recomputes are never touched. Cleanup is <strong>off by default</strong> — a human clicks <em>Remove from these squads</em> on the purge board. Opt in here to have it run automatically at <strong>T-24h / T-12h</strong> before the kick date (or immediately once the member is detected as having left the corp). The full reminder ladder is on the <strong>Purge Workflow</strong> page.
                        </li>
                        <li>
                            <strong>Run the guided initializer</strong> — <code>php artisan hr-manager:init</code><br>
                            This populates every dashboard at once instead of waiting for the nightly crons. <strong>Skip it and the first load of Corp Health / Members is slow</strong>, because the assessment cache, the classifications and corp-join detection are all computed on demand. <code>init</code> runs a readiness check then a sequenced load (cache &rarr; classify &rarr; detect joins, plus a buyback backfill when Buyback Manager is present); it deliberately <strong>skips the notification passes</strong>, so running it before your webhooks are wired gives a quiet first load. Add <code>--check</code> to only print the readiness report.
                            <div class="info-box" style="margin-top:0.5rem;">
                                <i class="fas fa-terminal"></i>
                                <code>docker exec -it seat-docker-front-1 php artisan hr-manager:init</code>
                            </div>
                        </li>
                    </ol>

                    <div class="info-box info-box-success">
                        <i class="fas fa-bolt"></i>
                        <strong>Faster detection with Manager Core.</strong> HR works standalone, but if <strong>Manager Core</strong> is installed it rides MC's <strong>ESI fast-poll</strong>: new corp joins (<code>CorpAppAcceptMsg</code>) and <em>voluntary</em> leaves (<code>CharLeftCorpMsg</code>) are picked up within <strong>~2 minutes</strong> from the director notification feed instead of waiting on the 30-minute roster diff. (A kick sends no EVE notification, so those still come from the diff.) Manager Core also unlocks the cross-plugin wallet / mining / blueprint / structure / buyback signals throughout Corp Health.
                    </div>

                    <div class="success-box">
                        <i class="fas fa-check-circle"></i>
                        <strong>{{ trans('hr-manager::help.tip_label') }}:</strong>
                        {{ trans('hr-manager::help.getting_started_tip') }}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 PLUGINS & ECOSYSTEM
                 ============================================================ --}}
            <div id="plugins" class="help-section">
                @include('hr-manager::help.partials.ecosystem-plugins')
            </div>

            {{-- ============================================================
                 FEATURES — proper documentation, one card per feature
                 group with what / how / where / related, not just info
                 tooltips.
                 ============================================================ --}}
            <div id="features" class="help-section">

                {{-- Intro --}}
                <div class="help-card">
                    <h3><i class="fas fa-star"></i> {{ trans('hr-manager::help.features_title') }}</h3>
                    <p>{!! trans('hr-manager::help.features_intro') !!}</p>
                </div>

                {{-- 1. Recruitment funnel --}}
                <div class="help-card">
                    <h3><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::help.feat_recruitment_funnel') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_recruitment_funnel_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_capabilities') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_rf_cap_6') !!}</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_rf_where') !!}
                    </div>
                </div>

                {{-- 2. Application workflow --}}
                <div class="help-card">
                    <h3><i class="fas fa-file-alt"></i> {{ trans('hr-manager::help.feat_app_workflow') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_app_workflow_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_capabilities') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_aw_cap_6') !!}</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_aw_where') !!}
                    </div>
                </div>

                {{-- 3. Members & Players views --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-friends"></i> {{ trans('hr-manager::help.feat_member_player_views') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_member_player_views_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_mpv_members_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_mpv_members_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_mpv_players_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_mpv_players_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_mpv_titles_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_mpv_titles_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_mpv_token_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_mpv_token_body') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_mpv_where') !!}
                    </div>
                </div>

                {{-- 4. Corp Health & classification --}}
                <div class="help-card">
                    <h3><i class="fas fa-heartbeat"></i> {{ trans('hr-manager::help.feat_corp_health_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_corp_health_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_ch_tiers_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_ch_tiers_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_ch_classifier_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_ch_classifier_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_ch_signals_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_ch_signals_body') !!}</p>

                    <div class="warning-box">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>{{ trans('hr-manager::help.feat_heads_up_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_ch_heads_up') !!}
                    </div>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_ch_where') !!}
                    </div>
                </div>

                {{-- Role & title alignment (SeAT vs in-game, main vs alts) --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-tag"></i> {{ trans('hr-manager::help.feat_alignment_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_alignment_section_desc') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_alignment_missing') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_alignment_extra') !!}</li>
                    </ul>
                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_alignment_where') !!}
                    </div>
                </div>

                {{-- ESI token & scope coverage (active-key tracking) --}}
                <div class="help-card">
                    <h3><i class="fas fa-key"></i> {{ trans('hr-manager::help.feat_token_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_token_section_desc') !!}</p>
                    <h4>{{ trans('hr-manager::help.feat_token_loss_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_token_loss_body') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_tw_cap_6') !!}</li>
                    </ul>
                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_token_where') !!}
                    </div>
                </div>

                {{-- 5. Purge workflow --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-times"></i> {{ trans('hr-manager::help.feat_purge_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_purge_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_capabilities') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_p_cap_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_6') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_p_cap_7') !!}</li>
                    </ul>

                    <div class="warning-box">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>{{ trans('hr-manager::help.feat_heads_up_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_p_heads_up') !!}
                    </div>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_p_where') !!}
                    </div>
                </div>

                {{-- 6. Watchlist (blacklist + whitelist) --}}
                <div class="help-card">
                    <h3><i class="fas fa-clipboard-list"></i> {{ trans('hr-manager::help.feat_watchlist') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_watchlist_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_w_blacklist_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_w_blacklist_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_w_whitelist_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_w_whitelist_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_w_resolution_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_w_resolution_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_w_dossier_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_w_dossier_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_w_clear_account_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_w_clear_account_body') !!}</p>

                    <h4>
                        {{ trans('hr-manager::help.feat_w_altclaims_heading') }}
                    </h4>
                    <p>{!! trans('hr-manager::help.feat_w_altclaims_body') !!}</p>

                    <h4>Proposals</h4>
                    <p>Adding to the blacklist takes a director. A recruiter can propose somebody instead, on the <strong>Proposals</strong> tab, or with <strong>Propose for the blacklist</strong> on the blacklist, a dossier, an intel page or an application.</p>
                    <ul>
                        <li><strong>One player or several</strong>: a main with the alts the recruiter knows about, or a list of characters who have nothing to do with each other, fifty at most. Names or character IDs both work, for somebody who was never in SeAT too. Every proposal says why, and suggests a severity and a corporation.</li>
                        <li><strong>Already known</strong>: somebody who is on the blacklist or proposed already is left out, and the recruiter is told who.</li>
                        <li><strong>Who decides</strong>: people with the <strong>Approve blacklist proposals</strong> permission, for the corporations they can see in SeAT, and HR and SeAT admins. Directors need it too, though they can always add an entry themselves. Nobody decides their own proposal.</li>
                        <li><strong>Deciding</strong>: each character has a tick box, with the corporation they are in now and whether they are on the blacklist or the whitelist. Under them are other characters HR knows belong to the same player, which the recruiter did not name. Severity, corporation, reason and an expiry can be set before it goes on the blacklist. Approving takes a character off the whitelist.</li>
                        <li><strong>Declining</strong> takes a reason, and the recruiter reads it. They can propose the same person again.</li>
                        <li><strong>What a recruiter sees</strong>: their own proposals and what became of them, with a line on the HR dashboard when one was decided. Never those of others, because one can be about a fellow recruiter.</li>
                        <li><strong>On an application</strong>: a notice when somebody on that account is proposed and nobody has decided yet. It names the character, not the reason or who proposed them, and does not stop you from accepting.</li>
                        <li><strong>Webhook</strong>: <em>Blacklist proposals</em> says who proposes which characters, and then who approved or declined it. The reason is only on the page. Off until you bind it under Settings &rarr; Notifications.</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_w_where') !!}
                    </div>
                </div>

                {{-- 7. History timeline --}}
                <div class="help-card">
                    <h3><i class="fas fa-history"></i> {{ trans('hr-manager::help.feat_history_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_history_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_h_event_types_heading') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_h_ev_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_h_ev_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_h_ev_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_h_ev_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_h_ev_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_h_ev_6') !!}</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_h_where') !!}
                    </div>
                </div>

                {{-- 8. Public tracking + corp-join detection --}}
                <div class="help-card">
                    <h3><i class="fas fa-link"></i> {{ trans('hr-manager::help.feat_public_tracking_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_public_tracking_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_pt_tracking_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_pt_tracking_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_pt_join_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_pt_join_body') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_pt_where') !!}
                    </div>
                </div>

                {{-- 9. Notifications --}}
                <div class="help-card">
                    <h3><i class="fas fa-bell"></i> {{ trans('hr-manager::help.feat_notifications_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_notifications_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_capabilities') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.feat_n_cap_1') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_n_cap_2') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_n_cap_3') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_n_cap_4') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_n_cap_5') !!}</li>
                        <li>{!! trans('hr-manager::help.feat_n_cap_6') !!}</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-map-marker-alt"></i>
                        <strong>{{ trans('hr-manager::help.feat_where_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_n_where') !!}
                    </div>
                </div>

                {{-- 10. Cross-plugin integrations --}}
                <div class="help-card">
                    <h3><i class="fas fa-plug"></i> {{ trans('hr-manager::help.feat_integrations_section') }}</h3>
                    <p>{!! trans('hr-manager::help.feat_integrations_section_desc') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_cwm_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_cwm_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_mm_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_mm_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_mc_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_mc_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_bp_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_bp_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_buyback_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_buyback_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_sm_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_sm_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_broadcast_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_broadcast_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_connector_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_connector_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.feat_i_zkill_heading') }}</h4>
                    <p>{!! trans('hr-manager::help.feat_i_zkill_body') !!}</p>

                    <div class="success-box">
                        <i class="fas fa-check-circle"></i>
                        <strong>{{ trans('hr-manager::help.feat_i_standalone_label') }}:</strong>
                        {!! trans('hr-manager::help.feat_i_standalone_body') !!}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 RECRUITMENT SITE
                 ============================================================ --}}
            <div id="recruitment" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::help.recruitment_title') }}</h3>
                    <p>{!! trans('hr-manager::help.recruitment_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.url_pattern_title') }}</h4>
                    <pre><code>/recruit/{corp_ticker}/{slug}</code></pre>
                    <p>{!! trans('hr-manager::help.url_pattern_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.visual_templates_title') }}</h4>
                    <ul>
                        <li><strong>Classic</strong>: {!! trans('hr-manager::help.tpl_classic_desc') !!}</li>
                        <li><strong>Showcase</strong>: {!! trans('hr-manager::help.tpl_showcase_desc') !!}</li>
                        <li><strong>Minimal</strong>: {!! trans('hr-manager::help.tpl_minimal_desc') !!}</li>
                        <li><strong>Industrial</strong>: {!! trans('hr-manager::help.tpl_industrial_desc') !!}</li>
                    </ul>

                    <h4>{{ trans('hr-manager::help.post_submission_title') }}</h4>
                    <ul>
                        <li><strong>Discord invite</strong>: {!! trans('hr-manager::help.psm_discord_desc') !!}</li>
                        <li><strong>SeAT Connector</strong>: {!! trans('hr-manager::help.psm_connector_desc') !!}</li>
                        <li><strong>Custom</strong>: {!! trans('hr-manager::help.psm_custom_desc') !!}</li>
                        <li><strong>None</strong>: {!! trans('hr-manager::help.psm_none_desc') !!}</li>
                    </ul>

                    <div class="info-box info-box-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>{{ trans('hr-manager::help.psm_connector_perm_title') }}</strong>
                        <p>{!! trans('hr-manager::help.psm_connector_perm_body') !!}</p>
                    </div>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>{{ trans('hr-manager::help.override_title') }}:</strong>
                        <p>{!! trans('hr-manager::help.override_body') !!}</p>
                        <pre><code>php artisan vendor:publish --tag=hr-manager-recruit-views</code></pre>
                    </div>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-filter"></i> {{ trans('hr-manager::help.eligibility_title') }}</h3>
                    <p>{!! trans('hr-manager::help.eligibility_intro') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.elig_sec_status') !!}</li>
                        <li>{!! trans('hr-manager::help.elig_total_sp') !!}</li>
                        <li>{!! trans('hr-manager::help.elig_age_days') !!}</li>
                        <li>{!! trans('hr-manager::help.elig_blacklist_corps') !!}</li>
                        <li>{!! trans('hr-manager::help.elig_whitelist_alliances') !!}</li>
                        <li>{!! trans('hr-manager::help.elig_connector') !!}</li>
                    </ul>
                    <p><span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span> {!! trans('hr-manager::help.elig_search') !!}</p>
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.elig_escape_hatch') !!}
                    </div>
                </div>

                {{-- =====================================================
                     Discord roles — handled by your SeAT Connector.
                     ===================================================== --}}
                <div class="help-card">
                    <h3><i class="fab fa-discord"></i> {{ trans('hr-manager::help.discord_connector_title') }}</h3>
                    <p>{!! trans('hr-manager::help.discord_connector_intro') !!}</p>

                    <div class="info-box info-box-success">
                        <h4><i class="fas fa-users"></i> {{ trans('hr-manager::help.discord_connector_members_title') }}</h4>
                        <p>{!! trans('hr-manager::help.discord_connector_members_body') !!}</p>
                    </div>

                    <div class="info-box">
                        <h4><i class="fas fa-link"></i> {{ trans('hr-manager::help.discord_connector_applicants_title') }}</h4>
                        <p>{!! trans('hr-manager::help.discord_connector_applicants_body') !!}</p>
                        <ol class="step-by-step">
                            <li>{!! trans('hr-manager::help.discord_connector_applicants_step1') !!}</li>
                            <li>{!! trans('hr-manager::help.discord_connector_applicants_step2') !!}</li>
                            <li>{!! trans('hr-manager::help.discord_connector_applicants_step3') !!}</li>
                        </ol>
                    </div>

                    <div class="info-box info-box-purple">
                        <h4><i class="fas fa-user-tag"></i> {{ trans('hr-manager::help.discord_connector_prospect_title') }}</h4>
                        <p>{!! trans('hr-manager::help.discord_connector_prospect_body') !!}</p>
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 APPLICATIONS
                 ============================================================ --}}
            <div id="applications" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-file-alt"></i> {{ trans('hr-manager::help.applications_title') }}</h3>
                    <p>{!! trans('hr-manager::help.applications_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.workflow_title') }}</h4>
                    <ol class="step-by-step">
                        <li><span class="badge badge-hr badge-applied">Applied</span> - {{ trans('hr-manager::help.status_applied_desc') }}</li>
                        <li><span class="badge badge-hr badge-under-review">Under Review</span> - {{ trans('hr-manager::help.status_under_review_desc') }}</li>
                        <li><span class="badge badge-hr badge-interview">Interview</span> - {{ trans('hr-manager::help.status_interview_desc') }}</li>
                        <li><span class="badge badge-hr badge-accepted">Accepted</span> - {{ trans('hr-manager::help.status_accepted_desc') }}</li>
                        <li><span class="badge badge-hr badge-rejected">Rejected</span> - {{ trans('hr-manager::help.status_rejected_desc') }}</li>
                        <li><span class="badge badge-hr badge-withdrawn">Withdrawn</span> - {{ trans('hr-manager::help.status_withdrawn_desc') }}</li>
                    </ol>
                    <p>{!! trans('hr-manager::help.transitions_body') !!}</p>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-user-check"></i> Who handles an application <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>Any recruiter can press <strong>Join as handler</strong> on an application, and whoever changes its status is put on the list by HR.</p>
                    <ul>
                        <li><strong>The first to join is the main handler</strong>: the application is theirs. Everybody after that is a helper. When the main handler leaves, the one who joined next takes over.</li>
                        <li><strong>Where you see it</strong>: the applications list has a column for the main handler and one for the helpers, the Dashboard names the main handler, and the application itself marks who is which.</li>
                        <li><strong>Handled by me</strong> on the Dashboard has the open applications you are on, the longest waiting first, and the last ones that were decided, as main handler or helper. The button with the same name on the applications list has all of them, and works together with a status and the search.</li>
                        <li><strong>Top recruiters</strong> under Corp Health counts an application decided in the last 90 days for its main handler, whoever pressed the last button. If nobody is on the list, it counts for whoever decided it.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-chart-bar"></i> The charts on the Dashboard <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>Both cover the last 12 months and have the figures as a table underneath. They use what HR already has on record.</p>
                    <ul>
                        <li><strong>Joined and left</strong> is about one corporation. <em>Characters</em> counts every character. <em>Players</em> counts a person when their first character joins and when their last one leaves, so alts change nothing. A character without a SeAT account counts as a player of its own, because HR can't tell whose it is.</li>
                        <li><strong>My stats</strong> is about the people you got in, in every corporation you can see. <em>As main handler</em> has the applications that are yours, <em>Helped too</em> all you were on. <em>Still here</em> means at least one of their characters is in the corporation, <em>Left again</em> that they joined and none is any more, and <em>Not joined</em> that they were accepted and HR has not seen them in it. Somebody accepted twice counts once.</li>
                        <li>The numbers of <strong>My stats</strong> are everybody you got in, the chart the last 12 months, by the month they were accepted.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-chalkboard"></i> Recruiter board <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>News for the people who recruit, at the top of the HR Dashboard: what to look for right now, how to answer applicants, who to ask. Write it under <strong>HR Manager &rarr; Recruitment Pages &amp; Info &rarr; Recruiter Board</strong>. Directors and admins can, and so can anybody with the <strong>Write on the recruiter board</strong> permission, for the corporations they have a character in.</p>
                    <ul>
                        <li><strong>Who reads it</strong>: everybody with the Recruiter permission, for the corporations they belong to. Admins read all of them. Members never see it.</li>
                        <li><strong>Pin, last day, formatting and corrections</strong> work like on the <a href="#my-corp" data-goto="my-corp">info board</a>. The first three posts are open, the rest is folded.</li>
                        <li><strong>Webhook</strong>: <em>Recruiter board</em> under Settings &rarr; Notifications, best to a channel only recruiters read. It is apart from <em>Info board</em>, off until you bind it, and each new post has the box <strong>Also tell Discord</strong>.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-clipboard-list"></i> {{ trans('hr-manager::help.templates_title') }}</h3>
                    <p>{!! trans('hr-manager::help.templates_intro') !!}</p>
                    <h4>{{ trans('hr-manager::help.question_types_title') }}</h4>
                    <ul>
                        <li><strong>Text</strong>: {{ trans('hr-manager::help.type_text') }}</li>
                        <li><strong>Textarea</strong>: {{ trans('hr-manager::help.type_textarea') }}</li>
                        <li><strong>Select</strong>: {{ trans('hr-manager::help.type_select') }}</li>
                        <li><strong>Checkbox</strong>: {{ trans('hr-manager::help.type_checkbox') }}</li>
                        <li><strong>Radio</strong>: {{ trans('hr-manager::help.type_radio') }}</li>
                        <li><strong>Number</strong>: {{ trans('hr-manager::help.type_number') }}</li>
                        <li><strong>URL</strong>: {{ trans('hr-manager::help.type_url') }}</li>
                    </ul>

                    <div class="info-box">
                        <i class="fas fa-lock"></i>
                        <strong>{{ trans('hr-manager::help.template_lock_title') }}</strong>
                        <p>{!! trans('hr-manager::help.template_lock_body') !!}</p>
                    </div>
                </div>

                {{-- =====================================================
                     Recruiter Access — temporary SeAT role grants.
                     ===================================================== --}}
                <div class="help-card">
                    <h3><i class="fas fa-key"></i> {{ trans('hr-manager::help.access_title') }}</h3>
                    <p>{!! trans('hr-manager::help.access_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.access_lifecycle_title') }}</h4>
                    <ol class="step-by-step">
                        <li>{!! trans('hr-manager::help.access_lifecycle_join') !!}</li>
                        <li>{!! trans('hr-manager::help.access_lifecycle_use') !!}</li>
                        <li>{!! trans('hr-manager::help.access_lifecycle_close') !!}</li>
                        <li>{!! trans('hr-manager::help.access_lifecycle_sweep') !!}</li>
                    </ol>
                    <p>{!! trans('hr-manager::help.access_grant_now_note') !!}</p>

                    <h4>{{ trans('hr-manager::help.access_setup_title') }}</h4>
                    <p>{!! trans('hr-manager::help.access_setup_body') !!}</p>
                    <ol>
                        <li>{!! trans('hr-manager::help.access_setup_step1') !!}</li>
                        <li>{!! trans('hr-manager::help.access_setup_step2') !!}</li>
                        <li>{!! trans('hr-manager::help.access_setup_step3') !!}</li>
                        <li>{!! trans('hr-manager::help.access_setup_step4') !!}</li>
                    </ol>

                    <h4>{{ trans('hr-manager::help.access_permissions_title') }}</h4>
                    <p>{!! trans('hr-manager::help.access_permissions_body') !!}</p>
                    <table class="table table-dark">
                        <thead>
                            <tr>
                                <th>{{ trans('hr-manager::help.access_perm_col') }}</th>
                                <th>{{ trans('hr-manager::help.access_what_col') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><code>character.sheet</code></td><td>{{ trans('hr-manager::help.access_perm_sheet') }}</td></tr>
                            <tr><td><code>character.journal</code></td><td>{{ trans('hr-manager::help.access_perm_journal') }}</td></tr>
                            <tr><td><code>character.transactions</code></td><td>{{ trans('hr-manager::help.access_perm_transactions') }}</td></tr>
                            <tr><td><code>character.mail</code></td><td>{{ trans('hr-manager::help.access_perm_mail') }}</td></tr>
                            <tr><td><code>character.asset</code></td><td>{{ trans('hr-manager::help.access_perm_asset') }}</td></tr>
                            <tr><td><code>character.skill</code></td><td>{{ trans('hr-manager::help.access_perm_skill') }}</td></tr>
                            <tr><td><code>character.contract</code></td><td>{{ trans('hr-manager::help.access_perm_contract') }}</td></tr>
                            <tr><td><code>character.industry</code></td><td>{{ trans('hr-manager::help.access_perm_industry') }}</td></tr>
                            <tr><td><code>character.killmail</code></td><td>{{ trans('hr-manager::help.access_perm_killmail') }}</td></tr>
                            <tr><td><code>character.notification</code></td><td>{{ trans('hr-manager::help.access_perm_notification') }}</td></tr>
                        </tbody>
                    </table>
                    <small style="color: var(--hr-text-muted);">{!! trans('hr-manager::help.access_perms_footnote') !!}</small>

                    <h4 class="mt-3">{{ trans('hr-manager::help.access_safety_title') }}</h4>
                    <ul>
                        <li>{!! trans('hr-manager::help.access_safety_isolated') !!}</li>
                        <li>{!! trans('hr-manager::help.access_safety_scope') !!}</li>
                        <li>{!! trans('hr-manager::help.access_safety_namespace') !!}</li>
                        <li>{!! trans('hr-manager::help.access_safety_pivot') !!}</li>
                        <li>{!! trans('hr-manager::help.access_safety_concurrent') !!}</li>
                        <li>{!! trans('hr-manager::help.access_safety_audit') !!}</li>
                    </ul>

                    <div class="info-box info-box-warning">
                        <h4><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::help.access_caveat_title') }}</h4>
                        <p>{!! trans('hr-manager::help.access_caveat_sso') !!}</p>
                        <p>{!! trans('hr-manager::help.access_caveat_manual') !!}</p>
                    </div>

                    <h4>{{ trans('hr-manager::help.access_recruiter_ux_title') }}</h4>
                    <p>{!! trans('hr-manager::help.access_recruiter_ux_body') !!}</p>
                </div>

                {{-- =====================================================
                     Activity Log — director-only accountability trail.
                     ===================================================== --}}
                <div class="help-card">
                    <h3><i class="fas fa-history"></i> {{ trans('hr-manager::help.audit_help_title') }}</h3>
                    <p>{!! trans('hr-manager::help.audit_help_intro') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.audit_help_views') !!}</li>
                        <li>{!! trans('hr-manager::help.audit_help_actions') !!}</li>
                        <li>{!! trans('hr-manager::help.audit_help_privilege') !!}</li>
                        <li>{!! trans('hr-manager::help.audit_help_decision') !!}</li>
                        <li>{!! trans('hr-manager::help.audit_help_notification') !!}</li>
                    </ul>
                    <div class="info-box">
                        <h4><i class="fas fa-info-circle"></i> {{ trans('hr-manager::help.audit_help_retention_title') }}</h4>
                        <p>{!! trans('hr-manager::help.audit_help_retention_body') !!}</p>
                    </div>
                </div>

                {{-- =====================================================
                     SSO & Scopes — which scope profile the funnel uses.
                     ===================================================== --}}
                <div class="help-card">
                    <h3><i class="fas fa-id-badge"></i> {{ trans('hr-manager::help.sso_help_title') }}</h3>
                    <p>{!! trans('hr-manager::help.sso_help_intro') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.sso_help_broken') !!}</li>
                        <li>{!! trans('hr-manager::help.sso_help_minimal') !!}</li>
                        <li>{!! trans('hr-manager::help.sso_help_full') !!}</li>
                    </ul>
                    <p>{!! trans('hr-manager::help.sso_help_optional') !!}</p>
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.sso_help_note') !!}
                    </div>

                    <div class="info-box info-box-warning">
                        <h4><i class="fas fa-triangle-exclamation"></i> {{ trans('hr-manager::help.sso_overwrite_title') }}</h4>
                        <p>{!! trans('hr-manager::help.sso_overwrite_body') !!}</p>
                    </div>

                    <h4>{{ trans('hr-manager::help.sso_updates_title') }}</h4>
                    <p>{!! trans('hr-manager::help.sso_updates_body') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.sso_updates_buckets') !!}</li>
                        <li>{!! trans('hr-manager::help.sso_updates_tokens') !!}</li>
                        <li>{!! trans('hr-manager::help.sso_updates_recruiter') !!}</li>
                        <li>{!! trans('hr-manager::help.sso_updates_caveat') !!}</li>
                    </ul>
                </div>

                {{-- Applicant Assessment (recruiter intel on the application view) --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-check"></i> Applicant Assessment</h3>
                    <p>Every application opens with an automated <strong>assessment</strong> panel: a green / amber / red verdict plus the signals behind it. It's <strong>intel for the recruiter, not a gate</strong>: eligibility rules still decide who can apply; the assessment just surfaces what's worth a second look.</p>
                    <p><strong>Always-on signals</strong> (no extra scopes, from public + already-synced data):</p>
                    <ul>
                        <li><strong>Corp-hopping</strong>: many corporations joined in a short window, or a low average tenure (instability, or a possible intel alt).</li>
                        <li><strong>NPC-corp parking</strong>: currently sitting in an NPC corp a long time (inactive, or parked for intel).</li>
                        <li><strong>Character age</strong> and <strong>security status</strong> for context.</li>
                        <li><strong>Watchlist cross-check</strong>: a hit on your blacklist is the one hard red flag.</li>
                        <li><strong>zKillboard</strong> PvP summary (kills / losses / danger ratio).</li>
                    </ul>
                    <p><strong>Progressive signals</strong> (light up only when the applicant granted the optional scope):</p>
                    <ul>
                        <li><strong>Skill points</strong> (skills scope) against a guideline.</li>
                        <li><strong>Implants</strong> (clones scope): an established main vs a throwaway clean clone.</li>
                        <li><strong>Current-corp roles</strong> (corp-roles scope): a Director elsewhere is flagged amber (awox / intel risk + seniority).</li>
                        <li><strong>Standings</strong> (contacts scope): flags an applicant <strong>blue to an entity you rate badly</strong>. Configured in <strong>Settings &rarr; Standings</strong> (see below). Inert until you pick a source.</li>
                    </ul>
                    <p>Tune the thresholds in <strong>Settings &rarr; Assessment</strong> (hopper count, NPC-park days, min tenure, age, SP, security floor). The optional scopes themselves are requested through your <strong>recruitment SSO profile</strong> (Settings &rarr; SSO &amp; Scopes lists which are present, alongside the optional intel-scope tier).</p>
                </div>

                {{-- Standings — own settings tab since 1.0.2, and now numeric --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-handshake-slash"></i> Standings
                    </h3>
                    <p><strong>Settings &rarr; Standings</strong> holds your corp's view of who is hostile <em>and how hostile</em>, on EVE's own scale: <strong>-10 terrible, -5 bad, 0 neutral, +5 good, +10 excellent</strong>. It feeds the assessment's contact check, and anything else in HR that needs to know what you think of an entity.</p>
                    <p>Standings used to be a sub-form on the Assessment tab holding four flat lists of IDs, which could only ever answer <em>hostile: yes or no</em>. They now carry a real value, and have their own tab.</p>

                    <h4>Where the values come from</h4>
                    <ul>
                        <li><strong>Off</strong> — nothing is rated and the standings check does not run.</li>
                        <li><strong>SeAT</strong> — a Standings Builder profile (SeAT's own <em>Tools &rarr; Standings</em>), used exactly as it stands.</li>
                        <li><strong>HR</strong> — the list on this tab only.</li>
                        <li><strong>Hybrid</strong> — SeAT as the baseline with HR overriding it <em>per entity</em>. This is the useful shape for most corps: you are not maintaining a parallel list, only the handful of entities where your corp's view differs from your alliance's. Overrides work <strong>downward</strong> too, so something your alliance rates terrible can be set neutral locally and stop generating flags.</li>
                    </ul>
                    <p>Two precedences, and they are easy to confuse. The <strong>source</strong> precedence is HR over SeAT, and only applies in hybrid mode. The <strong>conflict</strong> precedence (also on this tab) is about one entity: when a corp and its alliance are rated differently, which verdict wins for a member of that corp.</p>

                    <h4>Building the list</h4>
                    <ul>
                        <li>Paste entities <strong>one per line</strong>, IDs and names mixed freely, and they all take the value you pick. Names must match exactly (case does not matter) — a standings list built from fuzzy matches would be quietly wrong in exactly the way that matters.</li>
                        <li>Type is <strong>auto-detected</strong>. Pick one manually only for IDs that cannot be looked up, for instance while ESI is unreachable. If you pick a type and the entity turns out to be something else, it is filed under what it really is and the save message tells you — an entry filed under the wrong category silently never matches anything.</li>
                        <li>Adding an entity that is already listed <strong>changes its value</strong> rather than duplicating it.</li>
                        <li>Select rows to <strong>revalue or remove in bulk</strong>. The filter box narrows the table, and "select all" only takes the rows currently shown.</li>
                        <li>In hybrid mode each row shows the <strong>SeAT baseline</strong> beside your value, marked when you have overridden it.</li>
                    </ul>

                    <h4>Upgrading from the old lists</h4>
                    <p>Your four existing lists were carried over automatically the first time HR ran after the update: <strong>hostile entries became -10</strong> and <strong>friendly entries became +10</strong>, on the reasoning that typing an entity into a list called <em>hostile</em> is a deliberate act rather than a shrug. Nothing you had set by hand was overwritten, and the old settings were left in place untouched. Entries arrive with an ID and no name; the <strong>Resolve missing names</strong> button on the tab fills them in.</p>
                </div>

                {{-- ISK transfer flags --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-user-secret"></i> ISK transfer flags
                    </h3>
                    <p>Once standings are set up, HR can watch for <strong>direct ISK transfers</strong> between your members and hostile entities. Off by default; the switch is on the <strong>Standings</strong> tab.</p>

                    <h4>What counts</h4>
                    <p>ISK handed from one side to the other: a donation (<code>player_donation</code>) or ISK put into a trade window (<code>player_trading</code>). Contracts and market trades are deliberately excluded, because trading with a hostile entity is ordinary commerce and would bury the signal in noise. Someone handing ISK to an entity you rate terrible is a small, specific thing worth a look.</p>
                    <p>You set the <strong>ISK floor</strong> for each tier and <strong>which ratings count</strong> (terrible only, or bad and worse). Only the hostile steps are offered: flagging transfers to entities you rate neutral or better would flag ordinary trade.</p>

                    <h4>Who counts as hostile</h4>
                    <ul>
                        <li><strong>Entities you rate badly</strong> &mdash; by name, or through their corp or alliance. Needs a standings source.</li>
                        <li><strong>Anybody outside your alliance</strong>, and entities you rate badly &mdash; needs no standings, but expect a lot more flags. A corp without an alliance counts only itself as inside.</li>
                    </ul>
                    <p>A member's <strong>own characters never count</strong>, whoever they fly for, and neither does a corporation one of them is CEO of. They have to be linked in SeAT, or HR can't tell. Put friends on the <strong>Never flag</strong> list: corporations, alliances or characters, one name or ID per line. Members of a listed corporation or alliance are left out as well, even if you rate them badly.</p>

                    <h4>Hearing about new ones</h4>
                    <p>Tick <strong>ISK transfer flagged</strong> on a webhook under Settings &rarr; Webhooks. After the nightly scan it gets one message per person with what is new. It only hears of transfers made after you ticked it, and each one is sent once, even when you change the settings and the scan reads everything again. If Discord does not take the message, the next night tries again.</p>

                    <h4>The two tiers</h4>
                    <ul>
                        <li><strong>Before they joined</strong> &mdash; a fact on the record, not something they did to you. Shown plainly, and usually worth a higher ISK floor to keep old noise out.</li>
                        <li><strong>Since they joined</strong> &mdash; highlighted in amber. This is the one that means something.</li>
                    </ul>
                    <p>The join date is <strong>account-level</strong>, taken the same way the profile takes tenure: the longest current stint across the whole account. Someone who joined on their main a year ago and brings an alt in today has been inside for a year, and grading that alt's transfers as though they were a fresh recruit would read the timeline backwards. A transfer with no known join date stays in the lower tier, because guessing the accusing tier from missing data is the wrong way to be wrong.</p>

                    <h4>Reading a flag</h4>
                    <p>Flags appear on the <strong>player profile</strong>, and they are an <strong>observation, not an accusation</strong>. Members trade with people the corp dislikes for entirely ordinary reasons; the value is in seeing a pattern, not in any single row. A character is rarely on a standings list by name, so where the rating was inherited the badge says whether it came from their <em>corp</em> or their <em>alliance</em>.</p>
                    <p>Each row also freezes <strong>what HR knew when it looked</strong>. EVE's API exposes who someone is affiliated with <em>now</em> and never who they flew for on the day of a transfer, so a standing resolved today cannot honestly be re-applied to a two-year-old donation. Rather than silently rewriting its own history every time an alliance changes hands, a flag records the value it was judged against and when that judgement was made.</p>

                    <h4>Cost, and the first run</h4>
                    <p>A nightly scan writes the findings and every surface reads them. Nothing touches the wallet journal on a page render, which on a real corp is one of the largest tables SeAT holds. Each pass reads only journal rows newer than the last one, so the steady state is a handful of indexed queries per member with a wallet token.</p>
                    <p>The exception is the <strong>first pass after switching it on</strong>, which reads each member's journal from the beginning once. On a large corp that takes a while. Run <code>hr-manager:scan-donations</code> by hand to start it, and pass <code>--limit</code> to spread it over several nights. The tab shows how many members are still on their first pass, so a half-built list is never mistaken for a finished one.</p>

                    <h4>When you change the rules</h4>
                    <p>The scan never revisits a transfer it has already declined to flag, which is what keeps it cheap. So changing what counts <strong>rebuilds</strong> rather than patches: raise a floor, change who counts or edit the Never flag list, and the existing findings are cleared so the next scan re-derives everything under the new rules. Otherwise one list would hold findings from two different sets of criteria with no way to tell which row followed which.</p>
                    <p>Editing the <strong>standings list itself</strong> has the same effect but happens on a different form, so HR cannot detect it. Use <strong>Rescan all history</strong> on the Standings tab after adding entities you want applied to past transfers.</p>
                    <p>If ESI is unreachable mid-scan and it is unclear who a counterparty is or who they fly for, the scan <strong>holds its position</strong> for that member and retries on the next pass, rather than moving past transfers it was never able to judge.</p>
                </div>

                {{-- Forbidden ship contracts --}}
                <div class="help-card">
                    <h3>
                        <i class="fas fa-file-signature"></i> Forbidden ship contracts
                    </h3>
                    <p>If your corp or alliance does not let members sell capital ships, HR can watch their contracts for them. Off by default; the switch is on the <strong>Standings</strong> tab, under the ISK transfer flags.</p>

                    <h4>What gets flagged</h4>
                    <ul>
                        <li><strong>The ships you tick</strong>: titans, supercarriers, dreadnoughts, carriers, force auxiliaries, capital industrials and freighters.</li>
                        <li><strong>A contract that offers one</strong>, as an item exchange or an auction. A contract in the name of the corp counts too, and says so.</li>
                        <li><strong>Giving one to somebody who asked for it</strong> on their own contract. Asking for a ship does not count.</li>
                    </ul>

                    <h4>What members may do with them</h4>
                    <ul>
                        <li><strong>Contract them inside your alliance only</strong> &mdash; a public contract is flagged, and so is one to a character, corporation or alliance outside yours. A corp without an alliance counts only itself as inside.</li>
                        <li><strong>Not contract them at all</strong> &mdash; every contract with one of these ships is flagged.</li>
                    </ul>
                    <p>A contract to a member's <strong>own character never counts</strong>. When ESI cannot say who the other side flies for, HR waits and asks again on the next pass.</p>

                    <h4>When</h4>
                    <p>HR looks every 15 minutes, and SeAT asks ESI for contracts about as often, so expect to hear within half an hour or so. Switching it on or changing the rule <strong>starts over from that moment</strong>: what was finished before then is left alone, and what is still up counts, because somebody can still accept it.</p>

                    <h4>Where it shows</h4>
                    <p>On the player page, with what became of the contract: still up, accepted and by whom, expired or withdrawn. Tick <strong>Forbidden ship on contract</strong> on a webhook under Settings &rarr; Webhooks to get one message per person with what is new.</p>

                    <h4>What it cannot see</h4>
                    <p>Members without a working ESI key, unless SeAT gets the contract through their corp. And a ship handed over in a <strong>trade window</strong>: ESI never reports what was in it, only the ISK, which the ISK transfer flags do watch.</p>
                </div>
            </div>

            {{-- ============================================================
                 NEW-MEMBER ONBOARDING  (1.0.1)
                 Sits right after Applications: it is the step immediately
                 after someone is accepted and joins, and the only
                 MEMBER-facing thing HR does — every other notification
                 category is written for staff.
                 ============================================================ --}}
            <div id="onboarding" class="help-section">
                <div class="help-card">
                    <h3>
                        <i class="fas fa-hand-holding-heart"></i> {{ trans('hr-manager::help.onboarding_title') }}
                    </h3>
                    <p>{!! trans('hr-manager::help.onboarding_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.onboarding_who_title') }}</h4>
                    <p>{!! trans('hr-manager::help.onboarding_who_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.onboarding_when_title') }}</h4>
                    <p>{!! trans('hr-manager::help.onboarding_when_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.onboarding_manual_title') }}</h4>
                    <p>{!! trans('hr-manager::help.onboarding_manual_body') !!}</p>

                    <h4>{{ trans('hr-manager::help.onboarding_setup_title') }}</h4>
                    <ol>
                        <li>{!! trans('hr-manager::help.onboarding_setup_1') !!}</li>
                        <li>{!! trans('hr-manager::help.onboarding_setup_2') !!}</li>
                        <li>{!! trans('hr-manager::help.onboarding_setup_3') !!}</li>
                        <li>{!! trans('hr-manager::help.onboarding_setup_4') !!}</li>
                    </ol>

                    <h4>{{ trans('hr-manager::help.onboarding_template_title') }}</h4>
                    <p>{!! trans('hr-manager::help.onboarding_template_body') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.onboarding_length_note') !!}
                    </div>

                    <div class="info-box">
                        <i class="fas fa-question-circle"></i>
                        {!! trans('hr-manager::help.onboarding_troubleshoot') !!}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 ACTIVITY TIERS
                 ============================================================ --}}
            <div id="tiers" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-layer-group"></i> {{ trans('hr-manager::help.tiers_title') }}</h3>
                    <p>{!! trans('hr-manager::help.tiers_intro') !!}</p>

                    <div class="info-box info-box-warning">
                        <i class="fas fa-plug"></i>
                        <strong>Tier auto-resolution requires SeAT Connector.</strong> Mapping a Discord role to a tier only auto-resolves with the SeAT Connector framework installed (<code>warlof/seat-connector</code> + a Discord driver). <strong>If you don't use SeAT Connector, you can skip tier mapping entirely</strong> — assign tiers by hand, or leave everyone at the <code>L0 Member</code> default. The classifier and the rest of Corp Health work regardless; the only difference is the tier column reads <em>Unmapped</em> until you set one.
                    </div>

                    <table class="table table-dark">
                        <thead>
                            <tr>
                                <th>{{ trans('hr-manager::help.col_tier') }}</th>
                                <th>{{ trans('hr-manager::help.col_label') }}</th>
                                <th>{{ trans('hr-manager::help.col_default_threshold') }}</th>
                                <th>{{ trans('hr-manager::help.col_description') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><code>L-1</code></td><td>Applicant</td><td>{{ trans('hr-manager::help.no_threshold') }}</td><td>{{ trans('hr-manager::help.tier_applicant_desc') }}</td></tr>
                            <tr><td><code>L0</code></td><td>Member</td><td>90 days</td><td>{{ trans('hr-manager::help.tier_member_desc') }}</td></tr>
                            <tr><td><code>L1</code></td><td>Junior Officer</td><td>30 days</td><td>{{ trans('hr-manager::help.tier_junior_desc') }}</td></tr>
                            <tr><td><code>L2</code></td><td>Senior Officer</td><td>14 days</td><td>{{ trans('hr-manager::help.tier_senior_desc') }}</td></tr>
                            <tr><td><code>L3</code></td><td>Director</td><td>14 days</td><td>{{ trans('hr-manager::help.tier_director_desc') }}</td></tr>
                        </tbody>
                    </table>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.tier_resolution_body') !!}
                    </div>
                </div>

                {{-- Why map, what it affects, and WHEN it takes effect. --}}
                <div class="help-card">
                    <h3><i class="fas fa-link"></i> Why map Discord roles to tiers &mdash; and when it takes effect</h3>

                    <p><strong>What the mapping is for.</strong> A tier is really just an <strong>inactivity expectation</strong>. A Director who goes quiet for two weeks is a corp-survival risk; a casual member idle for two weeks is fine. Mapping your Discord roles to tiers lets the classifier hold each person to the <em>right</em> standard automatically &mdash; without a mapping, everyone is measured against the <code>L0 Member</code> default (90 days), so officers and directors who should be watched closely look "active" far too long.</p>

                    <p><strong>What a mapping changes:</strong></p>
                    <ul>
                        <li>The <strong>tier badge</strong> (e.g. <code>L3 Director &middot; 7d</code>) shown on the player and Members views, and the <strong>sort order</strong> of the Access tab.</li>
                        <li>The <strong>inactivity threshold</strong> used to bucket a member into <em>Active / At Risk / Inactive / Dead Weight</em>.</li>
                        <li>Whether a director triggers the <strong>inactive-director alert</strong> (only an <code>L3</code> who is genuinely past their threshold).</li>
                        <li>When someone holds several mapped roles, they take the <strong>highest tier</strong> for their badge but the <strong>strictest threshold</strong> across all of them.</li>
                    </ul>

                    <p><strong>When the plugin applies it &mdash; two different clocks:</strong></p>
                    <ul>
                        <li>The <strong>tier badge is resolved live</strong> on every page load, so a mapping you just saved shows on the badge <em>immediately</em>.</li>
                        <li>The <strong>Active / Inactive bucket</strong> (and the threshold actually applied to it) comes from the stored classification, which only updates when the classifier runs: <strong>nightly at 02:00</strong>, or on demand via <strong>Corp Health &rarr; Run now</strong>. So right after adding a mapping you may briefly see the new tier on the badge while the bucket still reflects the old one, until a classify run reconciles them.</li>
                    </ul>

                    <div class="info-box info-box-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Ran <code>init</code> before setting up your mappings?</strong> Then the stored classifications were computed against the un-mapped (L0) tiers. You do <strong>not</strong> need to run a full <code>init</code> again &mdash; just re-classify, any of:
                        <ul class="mb-0 mt-1">
                            <li><strong>Corp Health &rarr; Run now</strong> &mdash; re-tiers the corp you're viewing, instantly.</li>
                            <li><code>php artisan hr-manager:classify-players</code> &mdash; re-tiers every corp (or add <code>--corporation_id=ID</code> for one).</li>
                            <li><code>php artisan hr-manager:init --corporation="Corp Name"</code> &mdash; re-runs the assessment + classification for just that corp (accepts a name, ticker, or numeric ID). Handy when you also want the assessment cache and profile pre-warm refreshed for that corp, not only the classification.</li>
                            <li>Do nothing &mdash; the <strong>nightly 02:00 run</strong> picks up the mappings on its own.</li>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 CORP HEALTH
                 ============================================================ --}}
            <div id="corp-health" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-heartbeat"></i> {{ trans('hr-manager::help.corp_health_title') }}</h3>
                    <p>{!! trans('hr-manager::help.corp_health_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.categories_title') }}</h4>
                    <ul>
                        <li><strong>Active</strong>: {{ trans('hr-manager::help.cat_active_desc') }}</li>
                        <li><strong>At Risk</strong>: {{ trans('hr-manager::help.cat_at_risk_desc') }}</li>
                        <li><strong>Inactive</strong>: {{ trans('hr-manager::help.cat_inactive_desc') }}</li>
                        <li><strong>Dead Weight</strong>: {{ trans('hr-manager::help.cat_dead_weight_desc') }}</li>
                    </ul>

                    <h4>{{ trans('hr-manager::help.wallet_signals_title') }}</h4>
                    <p>{!! trans('hr-manager::help.wallet_signals_intro') !!}</p>
                    <ul>
                        <li><strong>STL</strong> Stalled: {{ trans('hr-manager::help.flag_stalled_desc') }}</li>
                        <li><strong>NEG</strong> Negative contribution: {{ trans('hr-manager::help.flag_negative_desc') }}</li>
                        <li><strong>TAX</strong> Compliance &lt; 50%: {{ trans('hr-manager::help.flag_tax_desc') }}</li>
                        <li><strong>VTX</strong> Compliance &lt; 30%: {{ trans('hr-manager::help.flag_vtx_desc') }}</li>
                        <li><strong>SWD</strong> Silent wallet director: {{ trans('hr-manager::help.flag_swd_desc') }}</li>
                        <li><strong>LYL</strong> Loyalty hold: {{ trans('hr-manager::help.flag_loyalty_desc') }}</li>
                    </ul>

                    <div class="warning-box">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>{{ trans('hr-manager::help.inactive_director_label') }}:</strong>
                        {!! trans('hr-manager::help.inactive_director_body') !!}
                    </div>
                </div>

                {{-- Structure Compliance (provided by Structure Manager) --}}
                <div class="help-card">
                    <h3><i class="fas fa-clipboard-check"></i> Structure Compliance <span style="font-size:0.7rem; opacity:0.7;">(needs Structure Manager)</span></h3>
                    <p>The <strong>Structure Compliance</strong> tab compares your corp's Upwell structures against the alliance-recommended fit (rigs + service modules) for each structure type and security band, verdicting each one <strong>Compliant / Compliant + upgraded / Partial / Non-compliant / No doctrine / No data</strong> with a slot-by-slot diff and Copy / Appraise buttons.</p>
                    <p>This feature is <strong>owned by Structure Manager</strong>: HR reads its report through Manager Core's PluginBridge and renders it here. <strong>Manage doctrines</strong> opens Structure Manager, where the recommended fits are defined. When Structure Manager isn't installed, the tab shows a "Structure Manager required" notice. Director-tier.</p>
                </div>

                {{-- Membership changes (Corp Health → Membership tab) --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-plus"></i> Membership changes <span style="font-size:0.7rem; opacity:0.7;">(director-tier)</span></h3>
                    <p>The <strong>Membership</strong> tab logs corp roster changes detected by <code>hr-manager:detect-membership-changes</code> (every 30 minutes). It is <strong>forward-only</strong>: the first scan of a corp seeds the roster silently, so existing members are never flagged — only later joins and leaves appear. With <strong>Manager Core</strong> installed, joins and <em>voluntary</em> leaves are also picked up ~2 minutes from the director ESI notification feed (<code>CorpAppAcceptMsg</code> / <code>CharLeftCorpMsg</code>) rather than waiting for the diff; a kick sends no EVE notification, so those stay on the 30-minute diff, which dedups the fast path so nothing fires twice.</p>
                    <p>Each join is classified: an <strong>alt of a current member</strong> (the message names the main and who sent the invite, or says that nobody is on record, see <a href="#my-corp" data-goto="my-corp">Alt invites</a>), a member with a <strong>valid application</strong>, a newcomer who joined with <strong>no valid application</strong> (security), or — most severe — a character with <strong>no SeAT account at all</strong> (<strong>unregistered</strong>: no token, no ESI data, no visibility). The no-application joins form a <strong>review queue</strong> a director acknowledges with an optional note (the tab carries a red unreviewed count). Unregistered members appear in a <strong>Pending registration</strong> list that <strong>auto-clears</strong> the moment they register the character — as their own main, or as an alt of any account. These map to the Member Joined / Member Left / Joined Without Application / Joined Unregistered webhook categories.</p>
                </div>

                {{-- Access depth (Corp Health → Access tab + profile boxes) --}}
                <div class="help-card">
                    <h3><i class="fas fa-key"></i> Access depth <span style="font-size:0.7rem; opacity:0.7;">(director-tier)</span></h3>
                    <p>The <strong>Access</strong> tab answers a single question: <em>who holds real power in this corp, and is any of it sitting on someone who has checked out?</em> It's <strong>one row per registered account, with that person's SeAT access and Discord access side by side</strong>, sorted by activity tier (highest first; accounts with no tier mapping fall back to superuser → in-game Director → HR grant → the rest). <strong>SeAT access</strong> lists everyone with elevated access — <strong>superusers</strong> (the <code>users.admin</code> flag), <strong>in-game Directors</strong> (from the corp director token), explicit <strong>HR Director / Admin</strong> grants, and <strong>every SeAT role each account holds</strong>. Roles are detected from <strong>both</strong> grant paths SeAT honours: a role assigned directly through <em>Access Management</em>, and a role carried by a <strong>squad</strong> the member belongs to. Squad-granted roles are shown in <strong>teal</strong> with a users icon and a "via squad: name" tooltip; directly-assigned roles are gray. A legend spells this out, and the <em>via squad</em> / <em>direct</em> count badges filter the list by grant path — so you can see at a glance whether your access comes through squads or through direct Access Management assignments. HR Director/Admin badges likewise include permissions inherited through a squad — so if you grant access via squads, it shows up here. <strong>Discord access</strong> lists every linked member with <strong>every</strong> Discord role they hold.</p>
                    <p>Both are cross-referenced against the classifier, so the tab <strong>leads with risk call-outs</strong>: a superuser, Director, or sensitive-Discord-role holder who is currently <em>At Risk / Inactive / Dead Weight</em> is the classic dormant-with-power gap, and it's shown first. Every row links to the player profile to act on it. <strong>Click any of the count badges</strong> at the top (superusers, HR directors, sensitive-role holders, and so on) to filter the list down to just those people; click it again or hit <em>Clear filter</em> to reset. Long rosters are paginated (25 / 50 / 100 / 250 / 500 per page). The <strong>Alignment</strong> tab works the same way — click <em>Aligned</em> or <em>Misaligned</em> to filter, with the same pagination.</p>
                    <p><strong>Mark which roles matter</strong> under <em>Settings → Features → Sensitive Discord roles</em>: tick the leadership / FC / wallet roles. Those show <strong>red</strong> in the Discord section (everything else stays neutral), and the same split appears per-person as a <strong>Discord access depth</strong> box on the player profile (beside the <strong>SeAT access depth</strong> box). One honest limit: SeAT only sees <strong>connector-managed</strong> Discord roles — manually-assigned roles and channel permissions are invisible to it, so this is the floor on Discord power, never the ceiling. The Discord section needs <strong>SeAT Connector</strong>; without it the SeAT section still works on its own.</p>
                    <p><strong>Where each Discord role comes from.</strong> HR resolves Discord roles the way SeAT Connector actually grants them — a role (a "set") tied to your <strong>user</strong>, your characters' <strong>corp / alliance</strong>, one of your <strong>SeAT roles</strong>, a <strong>squad</strong> you're in, or a <strong>public</strong> set. Hover any Discord role to see <em>why</em> the account holds it (<em>"via squad: Leadership"</em>, <em>"via SeAT role: Director"</em>, corp / alliance / direct / public); squad-tied roles get a squad icon. Read across a row and you can trace the whole <strong>SeAT squad → SeAT role → Discord role</strong> chain.</p>
                    <p><strong>Filtering, stacking &amp; gaps.</strong> Every count badge is a toggle — including <em>no Discord link</em> and <em>unregistered</em> — and they <strong>stack</strong> (click several to widen the view, click again or <em>Clear filter</em> to reset). <strong>Unregistered characters</strong> (in the corp, but with no SeAT account at all) are listed too, with blinking <em>"No SeAT account"</em> + <em>"No Discord link"</em> badges — so the biggest oversight gap is one click away, not just a number.</p>
                    <p><span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span> <strong>Taking a key back takes no access away</strong>, so somebody without a working key keeps their row here, marked <em>No working key</em> or with how many are lost, next to the in-game, SeAT and Discord roles they still have. Click <em>with lost keys</em> to see only them. The <strong>Recruitment access map</strong> on the Composition tab names them too.</p>
                </div>

                {{-- Security issues (Corp Health → Security tab + player page) --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-shield"></i> Security issues <span style="font-size:0.7rem; opacity:0.7;">(director-tier)</span> <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>The <strong>Security</strong> tab shows how often something happens that you should know about, by month for the last 12 months, the 10 people it happened with most, and the latest ones. The <strong>player page</strong> has the same for one person, over all their characters and as far back as HR goes.</p>
                    <ul>
                        <li><strong>Keys lost</strong>: a key that was working is gone. <em>Given back</em> means all of those characters have a working one again.</li>
                        <li><strong>No application</strong>: joined without a valid one.</li>
                        <li><strong>Blacklist</strong>: somebody on it applied, was accepted in spite of it, or was seen in the corporation.</li>
                        <li><strong>ISK with hostiles</strong> and <strong>Forbidden ships</strong>: what <em>Settings &rarr; Features</em> has HR look for. Only what happened after they joined.</li>
                        <li><strong>Unusual payments</strong>: the corporation paid somebody it does not usually pay. Needs Manager Core and Corp Wallet Manager. Nobody is on record for it, so it is in the months but not with a person.</li>
                        <li><strong>ISK with outsiders</strong> and <strong>No SeAT account</strong>: left out until you press them. The first is mostly ordinary trade. Without an account HR can't tell which characters belong to the same person.</li>
                    </ul>
                    <p><strong>It counts people, not records.</strong> What the same person does of the same kind within 24 hours is one issue. Ten characters whose keys go at once are one. Press a kind to count it or leave it out, and the figures, the chart and the list of people follow. <em>Not watched</em> on a kind means HR is not looking for it right now, so a zero there says nothing.</p>
                    <p>An issue is something to look at, not a verdict: a changed password loses a key as well.</p>
                </div>

                {{-- Buyback contribution (Economy card + classifier signal; needs Buyback Manager) --}}
                <div class="help-card">
                    <h3><i class="fas fa-balance-scale"></i> Buyback contribution <span style="font-size:0.7rem; opacity:0.7;">(needs Buyback Manager)</span></h3>
                    <p>With Buyback Manager installed, the <strong>Economy</strong> tab carries a buyback card (ISK credited to the corp + top contributors) and the player profile a buyback panel. Each corp's buyback is valued by a <strong>per-corp policy</strong> (Settings → Buyback Contribution): <strong>Direct corp / Community / Personal</strong> with a weight, and an alt or holding corp's buyback can be credited to your main corp as support. A recent counted contribution also acts as a positive classifier signal — a <code>buyback_hold</code> badge that holds a borderline at-risk member at active, like the blueprint modifier.</p>
                </div>

                {{-- Game and comms tracking (EVE sessions always; voice needs SeAT Connector) --}}
                <div class="help-card">
                    <h3><i class="fas fa-headset"></i> Game and comms tracking <span style="font-size:0.7rem; opacity:0.7;">(voice needs SeAT Connector)</span></h3>
                    <p>HR keeps a history of when members play EVE and when they sit in Discord voice. The player profile gets a <strong>Game and comms time</strong> panel (last in EVE, last in voice, hours in each over 7 and 30 days), and the Corp Health <strong>Composition</strong> tab splits the roster into <strong>playing and on comms</strong>, <strong>playing, not on comms</strong>, <strong>on comms, not playing</strong>, and <strong>neither</strong>, with the two middle groups listed by name. Everything is per human: all of a player's characters count together, so time on an alt is time played.</p>

                    <h4>Where the data comes from</h4>
                    <ul>
                        <li><strong>EVE</strong> is copied out of the online status SeAT already keeps for each character, so it costs no ESI calls of its own. A character needs the <code>esi-location.read_online.v1</code> scope. SeAT refreshes that status about once an hour, so a short session between two refreshes can be missed, and a session's end is the last time the character was seen online, not the exact logout. On by default.</li>
                        <li><strong>Discord voice</strong> is read by asking Discord, once per interval for every member linked through SeAT Connector, whether they are in a voice channel. It borrows the bot SeAT Connector already runs, so there is no second bot to set up. Off by default: switch it on under <strong>Settings &rarr; Activity Tracking</strong>. Members are not told individually, so say in your corp rules that voice presence is recorded.</li>
                    </ul>

                    <h4>Choosing a poll interval</h4>
                    <p>The bot token is shared with SeAT Connector, so HR holds itself to <strong>10 requests a second</strong>, a fifth of Discord's 50-a-second limit for a bot, and each minute's slice of members has to finish inside 50 seconds. The table keeps 40% of that in reserve. Discord does not publish the limit for this endpoint; after the first poll HR reads the figure Discord reports and uses it if it is lower, and the Settings page shows the advice for your own member count.</p>
                    <table class="table table-dark">
                        <thead>
                            <tr><th>Interval</th><th>Linked Discord accounts it handles</th><th>Typical fit</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>5 minutes</td><td>up to 1,500</td><td>A corp, or a small alliance. The default.</td></tr>
                            <tr><td>10 minutes</td><td>up to 3,000</td><td>A mid-sized alliance</td></tr>
                            <tr><td>15 minutes</td><td>up to 4,500</td><td>A large alliance</td></tr>
                            <tr><td>20 / 30 / 60 minutes</td><td>up to 6,000 / 9,000 / 18,000</td><td>Coalition-sized SeAT installs</td></tr>
                        </tbody>
                    </table>
                    <p>A longer interval makes voice hours coarser (each sample stands for one interval), not wrong. A member in voice for less than one interval can be missed entirely.</p>

                    <div class="warning-box">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Give the bot View Channel and Connect on your voice channels.</strong>
                        In a channel the bot cannot see, Discord still says the member is in voice but refuses to say which channel, and every refusal counts toward Discord's limit of 10,000 refused requests per ten minutes, past which it temporarily bans the server's IP. That ban would stop SeAT Connector as well. HR counts refusals and pauses polling at half that limit, and inside the intervals above it cannot reach it even if every member were hidden, but granting the permissions keeps channel names visible and the count at zero.
                    </div>

                    <h4>Classification</h4>
                    <p>Logins read with each member's own token count as activity too, so a corp without a director token no longer looks idle to the classifier. With <strong>Let voice time count</strong> on (the default once voice is enabled), an hour or more in voice in the recent half of a tier's threshold holds an at-risk member at active, shown as a <strong>VC</strong> badge, the same way the blueprint and buyback signals do. On an inactive or dead-weight member, recent voice time only adds a <strong>COM</strong> note so you can see they are still around on comms; it never changes their category.</p>

                    <p class="text-muted"><small>Sessions are kept for 180 days by default (90 days to two years, in Settings) and pruned by the daily <code>hr-manager:cleanup</code> run. @can('global.superuser') Diagnostics &rarr; Settings Health shows the last poll, the measured Discord limit and anything that stopped a run. @endcan</small></p>
                </div>

                {{-- Wallet Insights cluster --}}
                <div class="help-card">
                    <h3><i class="fas fa-coins"></i> {{ trans('hr-manager::help.wi_title') }}</h3>
                    <p>{!! trans('hr-manager::help.wi_intro') !!}</p>

                    <table class="table table-dark">
                        <thead>
                            <tr>
                                <th>{{ trans('hr-manager::help.wi_card_col') }}</th>
                                <th>{{ trans('hr-manager::help.wi_what_col') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><i class="fas fa-fire text-danger"></i> <strong>{{ trans('hr-manager::corp-health.untaxed_earners_heading') }}</strong></td><td>{{ trans('hr-manager::help.wi_untaxed') }}</td></tr>
                            <tr><td><i class="fas fa-exclamation-triangle text-warning"></i> <strong>{{ trans('hr-manager::corp-health.wallet_anomalies_heading') }}</strong></td><td>{{ trans('hr-manager::help.wi_anomalies') }}</td></tr>
                            <tr><td><i class="fas fa-couch"></i> <strong>{{ trans('hr-manager::corp-health.freeloaders_heading') }}</strong></td><td>{{ trans('hr-manager::help.wi_freeloaders') }}</td></tr>
                            <tr><td><i class="fas fa-medal text-success"></i> <strong>{{ trans('hr-manager::corp-health.loyalty_heading') }}</strong></td><td>{{ trans('hr-manager::help.wi_loyalty') }}</td></tr>
                            <tr><td><i class="fas fa-sign-out-alt"></i> <strong>{{ trans('hr-manager::corp-health.outflows_heading') }}</strong></td><td>{{ trans('hr-manager::help.wi_outflows') }}</td></tr>
                        </tbody>
                    </table>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.wi_footnote') !!}
                    </div>
                </div>

                {{-- Character roles + FC activity --}}
                <div class="help-card">
                    <h3><i class="fas fa-user-tag"></i> {{ trans('hr-manager::help.roles_title') }}</h3>
                    <p>{!! trans('hr-manager::help.roles_intro') !!}</p>
                    <table class="table table-dark">
                        <thead><tr><th>{{ trans('hr-manager::help.roles_badge_col') }}</th><th>{{ trans('hr-manager::help.roles_signal_col') }}</th></tr></thead>
                        <tbody>
                            <tr><td><i class="fas fa-crosshairs"></i> <strong>Ratter</strong> / <i class="fas fa-scroll"></i> Mission Runner</td><td>{{ trans('hr-manager::help.roles_ratter') }}</td></tr>
                            <tr><td><i class="fas fa-gem"></i> <strong>Miner</strong></td><td>{{ trans('hr-manager::help.roles_miner') }}</td></tr>
                            <tr><td><i class="fas fa-balance-scale"></i> <strong>Trader</strong></td><td>{{ trans('hr-manager::help.roles_trader') }}</td></tr>
                            <tr><td><i class="fas fa-globe"></i> <strong>PI</strong> / <i class="fas fa-industry"></i> Industrialist</td><td>{{ trans('hr-manager::help.roles_industry') }}</td></tr>
                            <tr><td><i class="fas fa-skull-crossbones"></i> <strong>PvPer</strong></td><td>{{ trans('hr-manager::help.roles_pvper') }}</td></tr>
                            <tr><td><i class="fas fa-broadcast-tower"></i> <strong>FC</strong></td><td>{{ trans('hr-manager::help.roles_fc') }}</td></tr>
                        </tbody>
                    </table>
                    <div class="info-box info-box-success">
                        <h4><i class="fas fa-broadcast-tower"></i> {{ trans('hr-manager::help.fc_title') }}</h4>
                        <p>{!! trans('hr-manager::help.fc_body') !!}</p>
                        <p>{!! trans('hr-manager::help.fc_roster') !!}</p>
                    </div>
                    <p class="text-muted"><small>{!! trans('hr-manager::help.roles_standalone') !!}</small></p>
                </div>
            </div>

            {{-- ============================================================
                 PURGE WORKFLOW
                 ============================================================ --}}
            <div id="purge" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-user-times"></i> {{ trans('hr-manager::help.purge_title') }}</h3>
                    <p>{!! trans('hr-manager::help.purge_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.reminder_ladder_title') }}</h4>
                    <ol class="step-by-step">
                        <li><strong>T-7d</strong> - {{ trans('hr-manager::help.t7_desc') }}</li>
                        <li><strong>T-3d</strong> - {{ trans('hr-manager::help.t3_desc') }}</li>
                        <li><strong>T-48h</strong> - {{ trans('hr-manager::help.t48_desc') }}</li>
                        <li><strong>T-0</strong> - {{ trans('hr-manager::help.t0_desc') }}</li>
                    </ol>

                    <div class="warning-box">
                        <i class="fas fa-exclamation-triangle"></i>
                        {!! trans('hr-manager::help.purge_no_auto_kick') !!}
                    </div>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-people-arrows"></i> Squad cleanup &amp; Discord roles <span style="font-size:0.7rem; opacity:0.7;">(timing)</span></h3>
                    <p>HR <strong>never touches Discord directly</strong>, and it <strong>never kicks anyone in-game</strong> (ESI can't). What it <em>can</em> do at purge time is clear a member's <strong>SeAT squads</strong> — and that is where Discord roles come off. If your <strong>SeAT Connector</strong> binds a Discord role to a SeAT squad, removing the member from that squad makes the Connector drop the bound Discord role automatically — it's SeAT's own native-kick cascade, exactly as if you kicked them from the squad by hand. Only <code>manual</code> / <code>hidden</code> squads are ever removed; <code>auto</code> squads and anything on your never-touch list are left alone.</p>

                    <h4>Two ways squads get cleared — and when</h4>
                    <table class="table table-dark">
                        <thead><tr><th>Mode</th><th>When it happens</th></tr></thead>
                        <tbody>
                            <tr>
                                <td><strong>Manual button</strong><br><small class="text-muted">always available</small></td>
                                <td><strong>Immediately</strong>, when a director clicks <em>Remove from these squads</em> on the player profile or the purge board. Works whether or not auto cleanup is enabled.</td>
                            </tr>
                            <tr>
                                <td><strong>Opt-in auto cleanup</strong><br><small class="text-muted">Settings &rarr; Squad cleanup, off by default</small></td>
                                <td>Fired by <code>hr-manager:dispatch-purge-reminders</code> (every 12h) and stamped once per purge:<br>&bull; <strong>Immediately</strong> once the member is detected as having <strong>left the corp</strong> (no cancellation risk once they're gone); otherwise<br>&bull; at <strong>T-24h</strong> or <strong>T-12h</strong> before the kick date (your choice), so a scheduled purge never leaves stale Discord access behind.</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="info-box info-box-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>The in-game kick is still on you.</strong> Squad cleanup handles Discord (when Connector binds the roles), but ESI cannot remove a character from a corp — a director must do the actual kick. The T-48h / T-0 reminders list every in-corp character and their high-impact roles so nothing is missed.
                    </div>
                    <p class="text-muted"><small>No SeAT Connector, or no Discord roles bound to squads? Then squad cleanup just clears the SeAT squad membership with no Discord effect — you can ignore this entirely. Either way, every removal (manual or automatic) lands on the player's history timeline.</small></p>
                </div>
            </div>

            {{-- ============================================================
                 PLAYERS / MEMBERS
                 ============================================================ --}}
            <div id="players" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-user-friends"></i> {{ trans('hr-manager::help.players_title') }}</h3>
                    <p>{!! trans('hr-manager::help.players_intro') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.players_summary_1') !!}</li>
                        <li>{!! trans('hr-manager::help.players_summary_2') !!}</li>
                        <li>{!! trans('hr-manager::help.players_summary_3') !!}</li>
                        <li>{!! trans('hr-manager::help.players_summary_4') !!}</li>
                        <li><span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span> {!! trans('hr-manager::help.players_keys') !!}</li>
                        <li><strong>Two badge sets per character</strong>: alongside the <strong>in-corp / not-in-corp</strong> badge, each alt now carries a <strong>token status</strong> badge &mdash; a green key (<em>active</em>), amber (<em>expired / revoked</em>), or grey (<em>missing</em>). Lets a director spot an alt whose data has gone stale because its ESI token died. Characters with a revoked token stay listed (they don't vanish), so the token badge is meaningful.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-users"></i> {{ trans('hr-manager::help.members_title') }}</h3>
                    <p>{!! trans('hr-manager::help.members_intro') !!}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.members_features_1') !!}</li>
                        <li>{!! trans('hr-manager::help.members_features_2') !!}</li>
                        <li>{!! trans('hr-manager::help.members_features_3') !!}</li>
                        <li>{!! trans('hr-manager::help.members_features_4') !!}</li>
                        <li><strong>"View in SeAT" deep-links</strong>: one-click <em>Sheet / Wallet / Mail / Assets / Skills</em> buttons under the character header open SeAT's own character pages in a new tab. Unlike the recruiter-access panel on applications, <strong>no temporary grant is attached</strong> &mdash; the Members profile is already director-tier, and SeAT's own permission middleware governs each page on click. Shown for registered characters only.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-user-clock"></i> {{ trans('hr-manager::former.title') }}</h3>
                    <p>Everybody who used to be in your corporations, one row per person with their characters inside it. Directors find it in the menu next to Members and Players.</p>
                    <ul>
                        <li><strong>The corp picker</strong> opens on the corps you use HR for: those with a recruitment page, a webhook, or somebody put on leave or up for purge. Leavers are recorded for every corp SeAT has a member list for, and those are in the picker too, along with <em>All corps</em>. The page lists the 500 people who left last and says so when there are more; a search goes through all of them in the corps you picked.</li>
                        <li><strong>Kept as it was on the day they left.</strong> Leavers often take their ESI key back on the way out, so the record is taken then and never worked out again: how long they were in, where they went, whether they left or were purged, their tier and status, and what they paid into the corp wallet and mined while they were there. It says so when the key was already gone.</li>
                        <li><strong>Somebody who comes back</strong> drops off the page and shows under Members and Players again. The old record stays, so a third stint has three of them.</li>
                        <li><strong>Notes and intel</strong> about them are on the same page.</li>
                        <li><strong>People who left before this page existed</strong> are not on it until you run <code>hr-manager:backfill-member-archives</code>. It puts together what SeAT still has and marks each one as reconstructed, because most figures are usually gone by then.</li>
                    </ul>
                    <p><strong>Leaving is noticed without a key.</strong> SeAT's member list only moves while a director of the corp has a working key. For members SeAT can no longer follow, HR asks EVE's public corporation history, so somebody who took their key back and then left is recorded with the day it really happened. Several found at once arrive as one message.</p>
                </div>
            </div>

            {{-- ============================================================
                 MY CORP & SURVEYS
                 ============================================================ --}}
            <div id="my-corp" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-id-badge"></i> My Corp</h3>
                    <p>The one page in HR that is for every member rather than the people running the corp. It needs the <strong>Member</strong> permission, which is separate from View because some servers give View to people who are not members. Give it to every member role, directors included. It only ever shows somebody their own account: nothing HR keeps about people, notes, flags, categories or intel, reaches it.</p>
                    <ul>
                        <li><strong>Overview</strong>, the tab it opens on: a new post on the info board, a survey they have not answered, an answer from HR to a report, an alt invite or a leave request, the leave they are on and any character in the corp whose key stopped working or is missing scopes, then the message from HR and the posts marked for Overview, then their year so far. The page shows one corporation at a time, so somebody with characters in two also sees here that news, a survey or an answer waits in the other one, with a button to go there. It is the same page for directors: what they put on it is set under HR Manager &rarr; Member Content.</li>
                        <li><strong>Info board</strong> <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span>: what HR posted for the corporation, with a mark on the posts that are new to them. The tab is only there when there is a post.</li>
                        <li><strong>Activity</strong>: the last six months of all their characters in the corp together, what the corp got from them and where they took part. It has the figures the player page has, so a member and a director read the same.</li>
                        <li><strong>Your year.</strong> Days in the corp, kills and final blows, losses, PvE ISK (bounties, ESS and missions) and what they mined. The best month for each, the biggest kill and worst loss, where they ratted and mined most, which alts joined that year and the anniversary if there is one. Any year they have figures for can be picked, and held against another one month by month. Only months both years have in full are compared, so a year that is still running is not made to look bad.</li>
                        <li><strong>Where they stand.</strong> Next to their kills, PvE ISK and mining for the year it says how they compare, like <em>Top 12% in the corp</em>, or <em>Most in the corp</em> for whoever has more than anybody else. Only the upper half sees it. Everybody else reads just their own figure, so nobody is told they are at the bottom. This year is measured against everybody in the corp who is in SeAT, a past year against whoever did something for the corp in it, and with fewer than five people it says nothing. It also shows above a survey.</li>
                        <li><strong>By character.</strong> Activity, Your year and History add all their characters up, with a table under the totals that has each one apart. Months worked out before HR kept them apart are in the row <em>Not split</em>.</li>
                        <li><strong>History</strong>: all-time totals, then the last 24 months of kills, losses, PvE ISK and mining with the best month marked, as charts or as a table.</li>
                        <li><strong>A time line</strong> under History, of when the main and each alt joined and left, where they came from and where they went. It is read from EVE's corporation history, so it goes back further than SeAT does. The first kill in the corp, the biggest kill and the best months are on it too.</li>
                        <li><strong>Characters</strong>: which are in the corp, whether each still has a working key and which required scopes that key is missing, with a button to link one again. For one outside the corp they can ask for an invite.</li>
                        <li><strong>Squads</strong>: the ones directors picked, with where the member stands in each and a button to apply. The tab is only there when there is one.</li>
                        <li><strong>Surveys</strong>: the open ones, and closed ones whose results are shared. The tab is only there when there is one.</li>
                        <li><strong>Leave</strong> <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span>: tell HR they will be away, from when to when, and see what became of it.</li>
                        <li><strong>Reports</strong>: tell HR about an issue or an incident, and read what they answered. It, Info board, Leave, Surveys and Characters carry a count while something needs the member.</li>
                    </ul>
                    <h4>Keys with missing scopes <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h4>
                    <p>A key can work and still lack scopes you ask for. A member then reads <em>Working, but 2 scopes are missing</em> on the character, with the names of them, and gets a line on Overview. This goes by the profile under <strong>Settings &rarr; SSO &amp; Scopes &rarr; Member token requirement</strong>, the same one the Members page and Corp Health go by. With none picked, nothing is said. Characters outside the corp are left alone.</p>
                    <ul>
                        <li><strong>Require only what you need.</strong> Every scope in that profile is one your members are asked to fix. If one of them is only nice to have, make a smaller profile in SeAT and require that one, and track the bigger one beside it.</li>
                        <li><strong>How a member fixes it.</strong> While somebody is signed in, SeAT asks EVE for the scopes their main has. With all of them on the main, linking the character again is enough. With some missing on the main, they have to sign out and in again with the main first, and the page says so and has a button for it. They come back to the same page.</li>
                    </ul>
                    <h4>Where the figures come from</h4>
                    <p>From the plugin that knows best, and from SeAT for the rest. With Ratting Manager installed the ratting is its figure, and with Mining Manager the ore has its value, so both match what members see there. Without them HR reads the bounties and ESS in each character's own wallet and SeAT's mining ledger, so no other plugin is needed. The months need Manager Core and Ratting Manager 1.0.2 for the first, and the page says whose figures it shows. PvE ISK is what the member got, after the corp's cut.</p>
                    <p>Kills and losses go by the corporation on the killmail. PvE ISK and mining go by the corporation the character was in that day, so ratting done before they joined never counts for you. A kill two of their characters were on counts once, and a kill on somebody in the same corporation does not count. Hulls, and ore Mining Manager has no price for, are valued at SeAT's average prices, so those values are estimates.</p>
                    <p>Each figure says how far back SeAT's data goes for that member, so a short history is not mistaken for a quiet one. The figures are built once a day per account by <code>hr-manager:member-stats</code>, never when the page opens. Each time it works out the last three months again.</p>
                    <h4>Old years stay</h4>
                    <p>A month older than that is finished and kept for good, at the prices of its time, even if SeAT later loses what it was made from. So in 2028 everybody can still look up their 2026. When somebody links a new alt, that alt's own past is added to the finished months and nothing else about them changes. The corp's own year is kept the same way. It takes at most twelve small rows a year for each member.</p>
                    <p><strong>Nothing is deleted when somebody leaves.</strong> What they did up to their last day is still counted, and if they come back they find every year they had and go on from there. That goes for a new SeAT account too, once the old one is deleted: signing in with the same character brings the old months along. People who left before HR began counting are counted once, from what SeAT still has of them.</p>
                    <p>Through January, My Corp and Corp Year open on the year that just ended. The new one is a click away.</p>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-chart-bar"></i> Corp Year</h3>
                    <p>Under <strong>HR Manager &rarr; Corp Year</strong>, for directors: what one corporation did in a year. Ships killed and lost, ISK in and out of the wallet with what most of it was for, PvE ISK, mining, and how many people were active. Nobody is named on it.</p>
                    <ul>
                        <li><strong>People who aren't signed in to SeAT count too.</strong> What they mined at refineries comes from SeAT's own records, and what they ratted from Ratting Manager 1.0.2 and Manager Core. Without those two, PvE ISK is only that of members signed in to SeAT. Active people are always members signed in to SeAT.</li>
                        <li><strong>Any year from 2026 on.</strong> It opens on the current one, and through January on the one that just ended. The others are a click away once there is more than one.</li>
                        <li><strong>Month by month</strong>, a chart for each figure, with the same figures as a table under it.</li>
                        <li><strong>One year against another.</strong> It picks the year before by itself, and any other can be chosen. Only months both years have in full are compared: in June, this year's January to May is held against last year's January to May. The first month SeAT has anything in never counts as full.</li>
                        <li><strong>Old years stay.</strong> See My Corp above for how.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-poll"></i> Surveys</h3>
                    <p>Made under <strong>HR Manager &rarr; Member Content &rarr; Surveys</strong>, for one corporation at a time, by directors and by anybody with the <strong>Surveys</strong> permission. Members see an open one first on My Corp until they have answered it.</p>
                    <ul>
                        <li><strong>Year in Review</strong> is one click: what they did this year, what to keep and change, their goals and whether they met them, a project they would lead, the focus for next year and their most memorable moment. Every question can be changed before it opens. Or start from a blank survey.</li>
                        <li><strong>Questions</strong>: headings, tick any, pick one, 1 to 5, short and long answers.</li>
                        <li><strong>Anonymous or named</strong>, chosen per survey. An anonymous answer is stored with no user, no character and no time, and who answered is kept apart from what they said. While the survey is open HR keeps a scrambled link to each anonymous answer, so that it can delete the answers of anybody who leaves before it closes. Closing erases every link, and after that nobody can match the two, directors and admins included. Until then only somebody with full access to the server could, and the page tells members so. A database backup made while the survey was open still holds the links. An anonymous answer cannot be changed once sent. Named answers can be changed until the survey closes.</li>
                        <li><strong>Vote value</strong>, chosen per survey and locked once it opens:
                            <ul>
                                <li><em>Everybody counts the same</em>: one person, one vote. Every survey starts like this.</li>
                                <li><em>By characters in the corporation</em>: somebody with four characters in the corp counts for four. You can set the most one person counts for.</li>
                                <li><em>By contribution to the corporation</em>: what reached the corp from each person in the last six months, divided by their characters in the corp and compared with the corp's average. Average counts for 1, the lowest is 0.5 and the most is 3 unless you set another. An idle alt lowers it. It goes by the corp's cut of their ratting, mining tax paid, mining ops joined, and fleets called or planned. Each of those weighs the same, and one that nobody has anything in is left out. It can only be picked with a plugin that measures one of them, see <a href="#plugins" data-goto="plugins">Plugins &amp; Ecosystem</a>.</li>
                            </ul>
                            <strong>Alts need time in the corp.</strong> For the last two, an alt adds to somebody's vote only if it had been in the corporation for 30 days when the survey opened. Mains always count, also on their first day. An HR admin can add a corporation under <strong>Settings &rarr; My Corp</strong> and set other days for it, and a survey keeps the number it opened with. An alt that leaves before the survey closes stops counting. Nobody goes below one vote by characters. By contribution, somebody in the corp for less than 3 months counts as average at least.<br>
                            The bars and percentages on the results then go by votes, with the number of people beside them. A member reads how votes count, and what theirs counts for, before they answer. What each vote is worth is settled when the survey closes. On an anonymous survey the result by votes only shows once it has closed, and no vote value is stored with an answer. Somebody whose vote counts for much more than the others can still be recognised by it in a small corp, and the page tells members so.</li>
                        <li><strong>New members</strong>: the results of a named survey mark everybody who had been in the corp for less than 3 months when it opened, and so does the CSV. Their answers count like anybody's. Somebody who left and came back isn't new. An anonymous survey never says it, open or closed.</li>
                        <li><strong>People who leave</strong>: only the answers of people still in the corp when the survey closes count. Anonymous ones from somebody who left are deleted as it closes, and the results say how many. Named ones are listed under the results, not counted, with a link to the person's Former Members record. One alt still in the corp is still in, and coming back before it closes counts again.</li>
                        <li><strong>Locked once it opens</strong>: the questions, the anonymous setting, the title and the intro. Only the close date can still move, and whether members see how it came out. To fix a mistake, press <strong>Copy as a new draft</strong>, close the open one and delete it.</li>
                        <li><strong>Deleting</strong>: a draft at any time, an open survey only after closing it. A closed one goes with every answer to it, so once it has any, only a director or an admin can delete it. The window that asks if you are sure has the CSV download in it, and so does the survey's row in the list.</li>
                        <li><strong>What happened</strong>, under the editor and the results: who made it, what they changed, when it was set to open, opened, had its close date moved, closed or was downloaded, and by whom. It never says who answered.</li>
                        <li><strong>Dates</strong>, in EVE time: set an open date and save, and the survey opens by itself at that minute. Without one it stays a draft until you press <strong>Open now</strong>. The top of the editor always says which of the two it is, and why if a date is not going to open it. <code>hr-manager:surveys</code> sends the announcement within ten minutes of the open date, and closes the survey after its close date.</li>
                        <li><strong>The year above it</strong>: each member's own, with where they stand, and the corp's beside it. Members see <em>Kills and losses only</em>, until an HR admin adds the corporation under <strong>Settings &rarr; My Corp</strong> and picks <em>Nothing</em> or <em>Everything</em>, with ISK in and out of the corp wallet (moves between your own divisions left out), PvE ISK and mining. The choice counts for old surveys too. Directors always see all of it on the results, with a line that says how much of it members get. Somebody with only the Surveys permission sees what the members do. The corp's figures are frozen when the survey closes.</li>
                        <li><strong>Results</strong>: turnout against everybody in the corp with a SeAT account, a bar per choice, rating averages, every written answer and a CSV download. They are live while the survey is open, and the page refreshes every minute. An anonymous survey shows its counts live, and the written answers and the CSV once it has closed. Somebody watching closely could still work out what one person ticked, by looking before and after they answer, or before and after the survey closes. You can let members see the tick-box counts once it closes.</li>
                        <li><strong>Webhooks</strong>: <em>Survey opened</em> for a channel members read, <em>Survey closed</em> for directors. Both off until you bind them under Settings &rarr; Notifications.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-newspaper"></i> Info board <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>News for the members of one corporation, on a tab of My Corp. Write it under <strong>HR Manager &rarr; Member Content &rarr; Info Board</strong>. Directors and admins can, and so can anybody with the <strong>Write on the info board</strong> permission, for the corporations they have a character in.</p>
                    <ul>
                        <li><strong>A post</strong> has a title and a text. The buttons above it do bold, italic, headings, lists, quotes and links, and <strong>Preview</strong> shows what members will read. They write Markdown, so you can also type it. A new line stays a new line, and HTML is removed. Members read who wrote it and when, and when it was changed.</li>
                        <li><strong>New to them.</strong> The tab carries a count and Overview has a line until a member has had the board open. A post they never opened stops counting after 30 days, a pinned one does not. Changing a post does not make it new again.</li>
                        <li><strong>On the board only</strong>, unless you tick <strong>Show it on Overview too</strong>. Then the whole post is on Overview as well, under the message from HR, until its last day has passed or you take the mark off.</li>
                        <li><strong>Only for some squads.</strong> Tick them on the post, and only people who are in one of them <em>and</em> have a character in the corporation it is for see it. For everybody else it isn't there, and the tab doesn't count it. The post carries a badge with the squads. You can pick the squads SeAT shows you, and a hidden one is only named to the people in it. Delete a squad in SeAT and nobody sees its posts any more, so your list tells you when that happens.</li>
                        <li><strong>Pinned</strong> posts come first on the board.</li>
                        <li><strong>Last day</strong>, in EVE time: members see the post up to the end of it. Afterwards it stays at the bottom of your list, where you can give it another day, change it or delete it. Without one it stays until you delete it.</li>
                        <li><strong>Board or message?</strong> The message from HR, on the Message &amp; Squads tab next to it, is one text without a date, always at the top of Overview, for what always counts. It has the same buttons and preview. The board is for what is new.</li>
                        <li><strong>Webhook</strong>: <em>Info board</em> sends the title, the first lines and a link, and mentions the role set on that webhook. Off until you bind it under Settings &rarr; Notifications, best to a channel members read. After that each new post has a box, <strong>Also tell Discord</strong>. Changing a post later sends nothing, and a post for squads is never sent, because everybody in the channel could read it.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-user-friends"></i> Squads</h3>
                    <p>Open <strong>HR Manager &rarr; Member Content &rarr; Message &amp; Squads</strong> as a director and tick the squads your members should see. The explanation next to each is optional; without one, members see the start of the description the squad has in SeAT.</p>
                    <ul>
                        <li><strong>Applying</strong> goes through SeAT's own squad pages, so its rules, its moderators and the roles a squad gives work as always. HR Manager only keeps which squads to show and why.</li>
                        <li><strong>With moderators</strong>, the member sends a short line they can change first, and a moderator answers on the squad's page in SeAT. <strong>Without moderators</strong>, they are in straight away.</li>
                        <li><strong>Where they stand</strong> is on each squad: in, applied, can join, or none of their characters meets its rules. An application can be withdrawn there.</li>
                        <li><strong>Manual squads only.</strong> SeAT fills the automatic ones by itself, and hidden ones stay hidden. A picked squad that is removed or changed into one of those disappears from My Corp.@can('global.superuser') Diagnostics tells you when that happens. @endcan</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-user-plus"></i> Alt invites</h3>
                    <p>A member asks from the Characters tab on My Corp for one of their own alts to be invited. Requests go to <strong>HR Manager &rarr; Member Requests &rarr; Alt Invites</strong>, apart from applications, and recruiters, personnel, directors and admins can handle them for the corporations they can see in SeAT.</p>
                    <ul>
                        <li><strong>What can be asked for</strong>: a character on their own account, with a working key, that is not in the corp. One open request per character, ten a day per member.</li>
                        <li><strong>What you see</strong>: whose alt it is, the note they left, the corporation it is in now and whether its key works. There is a warning when anybody on the account is on the blacklist, and when nobody on it is in the corp any more.</li>
                        <li><strong>Answering.</strong> HR Manager cannot send the invite itself, because EVE gives tools like SeAT no way to. Send it in the game, then press <strong>Invite sent</strong>, and My Corp tells the member to accept it. Or press <strong>Decline</strong>. A message is optional with either, and a declined one can still be turned into an invite. Once the invite is sent there is nothing left to answer, and the list says who sent it and when.</li>
                        <li><strong>Closing</strong> happens by itself once SeAT shows the character in the corp, an hour or so after it joined. The member can withdraw a request until then. Pick <strong>Closed</strong> at the top of the list to see when each alt joined. That is EVE's own time. While SeAT does not have it yet, the list says by when the alt was in.</li>
                        <li><strong>Joined without a request</strong>: an alt with no invite marked as sent here, and no accepted application of its own. It is fine for it to be in, but nobody knows who let it in. The <em>Member Joined</em> message says so, and the alt waits at the top of this page until somebody presses <strong>I invited it</strong> or writes down who did. Marking its request as sent afterwards does the same. An HR admin can switch this off for a corporation by adding it under <strong>Settings &rarr; My Corp</strong>. It never counts as joined without an application, which is the security flag.</li>
                        <li><strong>Webhook</strong>: <em>Alt invites</em> says which member wants which alt, and then who sent the invite. Off until you bind it under Settings &rarr; Notifications. When the alt joins, <em>Member Joined</em> names whoever sent the invite.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-umbrella-beach"></i> Leave of absence <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
                    <p>A member asks for leave from the Leave tab on My Corp, with a first and a last day and a reason if they want to give one. It goes to <strong>HR Manager &rarr; Member Requests &rarr; Leave Requests</strong>, for people with the <strong>Handle leave requests</strong> permission. No other permission brings it, not even Director, so you can hand it to somebody without opening player pages to them. HR and SeAT admins have it. It is limited to the corporations they can see in SeAT.</p>
                    <ul>
                        <li><strong>Answering.</strong> Approve or decline, with a message if you like. The member reads it on My Corp. A declined one can still be approved later. Nobody answers their own request.</li>
                        <li><strong>It begins and ends by itself</strong>, in EVE time. Leave from today begins as you approve it, the rest on its first day. The last day still counts, and the day after they are back to normal.</li>
                        <li><strong>What it does.</strong> While somebody is on leave Corp Health does not count being away against them. Afterwards it counts from the day they are back, and so does a wallet that stopped paying in.</li>
                        <li><strong>Longer or shorter.</strong> Three days before the end My Corp asks whether they need longer. A second request from the day after makes it one absence. Somebody who is back early presses <strong>I am back</strong>. HR can end or take back leave as well.</li>
                        <li><strong>Limits</strong>: up to a year ahead, up to a year long, and never two on the same day. Five requests a day per member.</li>
                        <li><strong>Nobody answered in time</strong>: once the last day has passed the request closes, and both sides are told.</li>
                        <li><strong>Setting it yourself</strong> on a player page works as before, without a request, and it ends by itself too. Leave the last day empty for leave without an end. The member sees it on My Corp, without the reason you wrote.</li>
                        <li><strong>Marked for purge</strong> comes first. A request can't be approved until a director cancels the purge, and leave that was approved already waits for that too.</li>
                        <li><strong>Who sees what.</strong> The reason is only for the people who answer requests and the member. Directors see on the player pages that somebody is on leave and until when. Other members see nothing.</li>
                        <li><strong>Webhook</strong>: <em>Leave requests</em> says who asks and for which days, who answered, and when leave begins and ends. Never why. Off until you bind it under Settings &rarr; Notifications. A webhook that hears of <em>Player Marked on LOA</em> or <em>Player Status Cleared</em> is told when leave begins or ends as well, and one that has both gets one message.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-inbox"></i> Reports</h3>
                    <p>A member sends a report from the Reports tab on My Corp, and HR answers it under <strong>HR Manager &rarr; Member Requests &rarr; Reports</strong>. The kind they pick decides who can read it:</p>
                    <ul>
                        <li><strong>Issue</strong>: something in the corp that is broken, missing or needs doing. For people with the <strong>Handle issues</strong> permission.</li>
                        <li><strong>Technical issue</strong>: they need help setting something up, or it doesn't work for them: SeAT, Discord, voice or the game. For people with the <strong>Handle technical issues</strong> permission.</li>
                        <li><strong>HR incident</strong>: how somebody behaved. For people with the <strong>Handle incidents</strong> permission. To everybody else it does not exist: not in the list, not in the count on the dashboard, and its number gives a page not found.</li>
                    </ul>
                    <p>None of them comes with any other permission, not even Director, because an incident can be about anybody. HR and SeAT admins have all three. They are limited to the corporations you can see in SeAT. The member's name is on every report, and the form tells them so and who reads each kind. It sends anybody reporting one of the people who handle incidents to the CEO instead. Nobody handles a report they sent themselves: its link in Discord takes them to the list of reports, which says so.</p>
                    <ul>
                        <li><strong>Writing on it.</strong> Each time you choose who reads it: the member, everybody who handles this kind of report, or only you. An answer shows on the member's My Corp with your name on it, and a mark until they have opened it. They never see a note, nor that there is one. Answering a new report sets it to being looked at.</li>
                        <li><strong>Changing the status</strong>, forward or back, always takes a reason. The people who handle reports see it; the member only sees the new status.</li>
                        <li><strong>What happened</strong> is listed under the report: when it was sent, added to and answered, and every change of status with who made it and why. Notes to yourself are not on it.</li>
                        <li><strong>Waiting for an answer</strong> means the member had the last word. Those come first in the list, and the HR dashboard counts them. Changing the status alone does not count as an answer; closing does.</li>
                        <li><strong>Adding to it.</strong> The member can until it is closed. Closed ones can be opened again by HR.</li>
                        <li><strong>Limits</strong>: ten reports and thirty additions a day per member.</li>
                        <li><strong>Webhooks</strong>: <em>Issue reported</em> and <em>Technical issue reported</em> give the member's name and the subject. <em>HR incident reported</em> says only that there is one, with a link. Both off until you bind them under Settings &rarr; Notifications, and until then you only find out by opening the page.</li>
                        <li><strong>The activity log</strong> keeps who opened or answered which report by its number, never the text.</li>
                        <li><strong>Deleting</strong> takes the report and everything said on it, for good. Admins only.</li>
                    </ul>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-building"></i> Choices for each corporation</h3>
                    <p>Three things on these pages can differ from corporation to corporation. An HR admin picks them under <strong>Settings &rarr; My Corp</strong>. That tab lists only the corporations somebody set up, and every other one goes by the defaults:</p>
                    <ul>
                        <li><strong>Members see of the corporation's year</strong>: kills and losses only. It can also be nothing at all, or everything, with the corp wallet, PvE ISK and mining.</li>
                        <li><strong>Days until an alt counts</strong> on surveys where votes count by characters or by contribution: 30. Any number from 0 to 365 will do.</li>
                        <li><strong>Alts joining without a request</strong>: they are flagged. You can switch that off.</li>
                    </ul>
                    <p>To pick something else for a corporation, choose it from the list and press <strong>Add</strong>. The ones you use HR for, with a recruitment page or a webhook for example, come first. <strong>Back to the defaults</strong> takes one off again. Both count once you save.</p>
                </div>
            </div>

            {{-- ============================================================
                 NOTES
                 ============================================================ --}}
            <div id="notes" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-sticky-note"></i> {{ trans('hr-manager::help.notes_title') }}</h3>
                    <p>{!! trans('hr-manager::help.notes_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.notes_scopes_title') }}</h4>
                    <ul>
                        <li><strong>Player</strong>: {{ trans('hr-manager::help.notes_scope_player') }}</li>
                        <li><strong>Member</strong>: {{ trans('hr-manager::help.notes_scope_member') }}</li>
                        <li><strong>Application</strong>: {{ trans('hr-manager::help.notes_scope_application') }}</li>
                    </ul>

                    <h4>{{ trans('hr-manager::help.privacy_title') }}</h4>
                    <p>{!! trans('hr-manager::help.privacy_body') !!}</p>
                </div>
            </div>

            {{-- ============================================================
                 NOTIFICATIONS
                 ============================================================ --}}
            <div id="notifications" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-bell"></i> {{ trans('hr-manager::help.notifications_title') }}</h3>
                    <p>{!! trans('hr-manager::help.notifications_intro') !!}</p>

                    <h4>{{ trans('hr-manager::help.toggle_categories_title') }}</h4>
                    <ul>
                        <li>{{ trans('hr-manager::help.toggle_app_submitted') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_app_accepted') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_app_rejected') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_status_change') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_flagged_applicant') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_watchlist_detection') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_intel_match') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_inactive_director') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_handler_note') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_handler_status') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_silent_wallet_director') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_dead_weight') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_purge_reminder') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_loa_marked') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_marked_for_purge') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_status_cleared') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_purge_personal') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_token_revoked') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_token_coverage') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_member_joined') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_member_left') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_join_no_application') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_member_unregistered') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_onboarding_welcome') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_wallet_stalled') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_wallet_compliance') }}</li>
                        <li>{{ trans('hr-manager::help.toggle_wallet_milestone') }}</li>
                    </ul>

                    <h4>Wallet-alert cadence</h4>
                    <p>The recurring wallet categories (<em>tax compliance dropped</em> and <em>contributions stalled</em>) describe a <strong>standing condition</strong> that Corp Wallet Manager re-reports every sync cycle. A <strong>Wallet alert cadence</strong> dropdown in <strong>Settings &rarr; Notifications</strong> (beside the Wallet &amp; tax types) controls how often HR re-pings for the same ongoing condition:</p>
                    <ul>
                        <li><strong>Once per event</strong> (default) &mdash; alert once, then stay quiet for the whole episode; a fresh alert fires only after it recovers and reappears.</li>
                        <li><strong>Every 12h / 24h / 3 days / 7 days</strong> &mdash; re-remind on that cadence while the condition persists.</li>
                    </ul>

                    <h4>Inactive-director alert cadence</h4>
                    <p>The <strong>inactive director</strong> alert fires only once a director has actually been inactive <strong>longer than their tier threshold</strong> &mdash; never before it. (A director who is still active but trips a wallet signal is reported through the wallet categories instead, not as "inactive".) An <strong>Inactive director alert cadence</strong> dropdown in <strong>Settings &rarr; Webhooks</strong> controls whether HR keeps reminding you:</p>
                    <ul>
                        <li><strong>Once</strong> (default) &mdash; alert when the director first crosses their threshold, then stay quiet.</li>
                        <li><strong>Daily / every 3 days / weekly / every 2 weeks / monthly</strong> &mdash; re-remind on that cadence for as long as they stay dark.</li>
                    </ul>
                    <p class="text-muted"><small>The reminder clock resets when the director becomes active again, so a later relapse always alerts fresh rather than being muted by the previous episode.</small></p>

                    <h4>
                        <i class="fas fa-comments"></i> {{ trans('hr-manager::help.handler_note_title') }}
                    </h4>
                    <p>{!! trans('hr-manager::help.handler_note_body') !!}</p>

                    <h4>
                        <i class="fas fa-exchange-alt"></i> {{ trans('hr-manager::help.handler_status_title') }}
                    </h4>
                    <p>{!! trans('hr-manager::help.handler_status_body') !!}</p>

                    <h4><i class="fas fa-hand-holding-heart"></i> {{ trans('hr-manager::help.onboarding_title') }}</h4>
                    <p>{!! trans('hr-manager::help.onboarding_notif_pointer') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-bolt"></i>
                        <strong>Fast-poll badge.</strong> The four corp-membership categories (joined / left / joined-without-application / joined-unregistered) carry a <strong>&#9889; Fast-poll</strong> badge plus a status line showing whether Manager Core's ESI fast-poll is live. With it those changes are detected within ~2 minutes; without it &mdash; or without Manager Core at all &mdash; they still fire from the 30-minute roster scan. Fast-poll is optional; these categories work either way.
                    </div>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.discord_role_picker_body') !!}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 INTEGRATIONS
                 ============================================================ --}}
            <div id="integrations" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-plug"></i> {{ trans('hr-manager::help.integrations_title') }}</h3>
                    <p>{!! trans('hr-manager::help.integrations_intro') !!}</p>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.integrations_principle') !!}
                    </div>
                </div>

                <div class="help-card">
                    <h3><i class="fas fa-project-diagram"></i> What flows where</h3>
                    <p>Manager Core is the hub: its <strong>EventBus</strong> (publish / subscribe) and <strong>PluginBridge</strong> (request / reply capabilities) carry every cross-plugin exchange below. Without Manager Core, HR runs standalone and the panels it would fill stay away. <a href="#plugins" data-goto="plugins">Plugins &amp; Ecosystem</a> says which of them this server has; this page is for anyone who wants to know how the data gets here. @can('global.superuser') The same map, with installed status, is on the <strong>Diagnostics &rarr; Ecosystem Map</strong> tab. @endcan</p>

                    <h4><i class="fas fa-microchip"></i> Manager Core <span style="font-size:0.7rem; opacity:0.7;">— the hub</span></h4>
                    <p>HR <strong>publishes</strong> <code>hr.application.*</code> (submitted / accepted / rejected / withdrawn / status_changed / joined_corp), <code>hr.player.*</code> (the flagged / recovered / milestone ladder) and <code>hr.purge.*</code> (reminder + executed) so any other plugin can react. It also exposes two capabilities back — <code>hr.getAssessment</code> and <code>hr.getApplicationStatus</code>, both corp-scoped. Everything below rides Manager Core, unless it says otherwise.</p>

                    <h4><i class="fas fa-coins"></i> Corp Wallet Manager</h4>
                    <p><strong>HR receives:</strong> contribution + tax-compliance events (<code>member.contribution.*</code>, <code>member.tax.compliance_dropped</code>, <code>wallet.unusual_recipient_detected</code>) plus per-character lifetime / net-position / tax-compliance and a corp wallet summary over the bridge. <strong>Feeds:</strong> the classifier's wallet-signal layer, the member Wallet Activity + Audit panels, the five Corp Health Wallet Insights cards, and the Economy Financial Pulse.</p>

                    <h4><i class="fas fa-gem"></i> Mining Manager</h4>
                    <p><strong>HR receives:</strong> its <code>mining.*</code> events, and reads the mining ledger and the tax bills directly, with or without Manager Core. Through Manager Core it also asks for a player's moon mining (<code>mining.getCharacterMoonMining</code>, Mining Manager 3.0.1 or newer). <strong>Feeds:</strong> what a member mined, their favourite ores and systems, corp ore-op attendance, the moon mining box on the player page, tax compliance and last activity. The events put bills, payments and theft incidents on the player's History.</p>

                    <h4><i class="fas fa-scroll"></i> Blueprint Manager</h4>
                    <p><strong>HR receives:</strong> blueprint request events (<code>blueprint.request.*</code>) and per-character / corp blueprint stats over the bridge. <strong>Feeds:</strong> the player Blueprint Activity panel, the Corp Health Blueprint Engagement card, the Industrialist role badge, and a positive classifier modifier.</p>

                    <h4><i class="fas fa-clipboard-check"></i> Structure Manager</h4>
                    <p><strong>HR receives:</strong> the per-corp doctrine-compliance report (<code>compliance.getForCorporation</code>) over the bridge. <strong>Feeds:</strong> the Corp Health &rarr; Structure Compliance tab. Structure Manager owns the doctrines and the compute; HR renders the verdict and adds Copy / Appraise.</p>

                    <h4>
                        <i class="fas fa-crosshairs"></i> Ratting Manager
                    </h4>
                    <p><strong>HR receives:</strong> each character's ratting (<code>ratting.getCharacterSummaries</code>), everyone who ratted for a corp (<code>ratting.getCorpRatters</code>) and each character's calendar months (<code>ratting.getCharacterMonths</code>, from Ratting Manager 1.0.2) over the bridge, plus <code>ratting.gone_quiet</code> and <code>ratting.departed</code> events. <strong>Feeds:</strong> the Activity breakdown on member and player pages, where <em>Ratting received</em> is what the member got, ESS and members with no wallet token included, and <em>Ratting tax paid to corp</em> is what they paid the corp; the Ratter badge; the Corp Health Ratters count; the ratting on My Corp and Corp Year; and the player timeline. It answers only for the corps Ratting Manager tracks, counting the ratting done for that corp. For anyone else <em>Ratting received</em> is the bounties and ESS in the character's own wallet, and the tax is read from the corp wallet, with or without Corp Wallet Manager. Needs Ratting Manager 1.0.1, and Manager Core 1.2.1 for the events.</p>
                    <p><em>Corp cut of ratting &amp; missions</em> on the member profile, the player impact panel and the Wallet Audit is that same tax plus the corp's share of mission rewards, which Ratting Manager does not count. It was labelled <em>Ratting income</em> before.</p>
                    <p><em>Combined income</em> on the Wallet Audit is what the member made in the last six months: ratting received, mission rewards and the value of what they mined. It shows a dash for a ratter whose wallet SeAT cannot read in a corp Ratting Manager does not track, because the corp's cut alone does not say what they were left with.</p>
                    <p>Corp Wallet Manager before 3.0.3 missed most ratting and mission tax, and the months it counted then stay as they were on its own pages. HR adds what it finds in the corp wallet for those months, so lifetime contributed, net position, the trend, the contribution rank and the STL and NEG flags count it.</p>

                    <h4><i class="fas fa-balance-scale"></i> Buyback Manager</h4>
                    <p><strong>HR receives:</strong> <code>buyback.contract.matched</code>, <code>.flagged</code> and <code>.completed</code> events, accumulated into HR's own table. <strong>HR sends:</strong> a doctrine-fit hand-off to the buyback appraiser from the Structure Compliance tab. <strong>Feeds:</strong> the player Buyback panel, the Corp Health Economy buyback card, the per-corp contribution policy, and the <code>buyback_hold</code> classifier modifier. Run <code>hr-manager:backfill-buyback</code> once to seed history.</p>

                    <h4><i class="fab fa-discord"></i> SeAT Broadcast</h4>
                    <p><strong>HR receives:</strong> <code>pings.broadcast.sent</code> + <code>pings.formup.scheduled</code> events, accumulated for the FC profile. <strong>HR sends:</strong> its <code>hr.*</code> events, which SeAT Broadcast can consume. <strong>Feeds:</strong> the player FC Activity panel, the Corp Health fleet-commander roster + Organizers, and the FC role badge.</p>

                    <h4><i class="fas fa-plug"></i> SeAT Connector + zKillboard <span style="font-size:0.7rem; opacity:0.7;">— direct, no Manager Core</span></h4>
                    <p>These two are read directly rather than through Manager Core. <strong>SeAT Connector</strong> resolves Discord identity + roles for tier auto-resolution and the member sidebar; <strong>zKillboard</strong> supplies the cached PvP card on member profiles and the applicant assessment (no API key required); when it cannot be reached, the card says so.</p>
                </div>
            </div>

            {{-- ============================================================
                 PERMISSIONS
                 ============================================================ --}}
            <div id="permissions" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-shield-alt"></i> {{ trans('hr-manager::help.permissions_title') }}</h3>
                    <p>{!! trans('hr-manager::help.permissions_intro') !!}</p>

                    <table class="table table-dark">
                        <thead>
                            <tr>
                                <th>{{ trans('hr-manager::help.permission_level') }}</th>
                                <th>{{ trans('hr-manager::help.permission_access') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><span class="badge badge-secondary">View</span></td><td>{{ trans('hr-manager::help.perm_view_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Member</span></td><td>{{ trans('hr-manager::help.perm_member_desc') }}</td></tr>
                            <tr><td><span class="badge badge-info">Recruiter</span></td><td>{{ trans('hr-manager::help.perm_recruiter_desc') }}</td></tr>
                            <tr><td><span class="badge badge-primary">Personnel Manager</span></td><td>{{ trans('hr-manager::help.perm_personnel_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Surveys</span></td><td>{{ trans('hr-manager::help.perm_surveys_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Write on the info board</span></td><td>{{ trans('hr-manager::help.perm_board_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Write on the recruiter board</span></td><td>{{ trans('hr-manager::help.perm_recruiter_board_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Handle issues</span></td><td>{{ trans('hr-manager::help.perm_issues_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Handle technical issues</span></td><td>{{ trans('hr-manager::help.perm_technical_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Handle incidents</span></td><td>{{ trans('hr-manager::help.perm_incidents_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Handle leave requests</span></td><td>{{ trans('hr-manager::help.perm_leave_desc') }}</td></tr>
                            <tr><td><span class="badge badge-success">Approve blacklist proposals</span></td><td>{{ trans('hr-manager::help.perm_blacklist_desc') }}</td></tr>
                            <tr><td><span class="badge badge-warning">Director</span></td><td>{{ trans('hr-manager::help.perm_director_desc') }}</td></tr>
                            <tr><td><span class="badge badge-danger">Admin</span></td><td>{{ trans('hr-manager::help.perm_admin_desc') }}</td></tr>
                            @can('global.superuser')
                                <tr><td><span class="badge badge-dark">SeAT admin</span></td><td>{{ trans('hr-manager::help.perm_seat_admin_desc') }}</td></tr>
                            @endcan
                        </tbody>
                    </table>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.coherence_recommendation') !!}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 COMMANDS
                 ============================================================ --}}
            <div id="commands" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-terminal"></i> {{ trans('hr-manager::help.commands_title') }}</h3>
                    <p>{!! trans('hr-manager::help.commands_intro') !!}</p>

                    <p class="text-muted"><small>Each command's <strong>Options</strong> (the <code>--flags</code> you can pass) and its scheduled cadence (<strong>Runs</strong>) are listed below. Pass options after the signature, e.g. <code>php artisan hr-manager:cleanup --days=30 --dry-run</code>. The crons are registered automatically; you only run these by hand for a one-off or to force a refresh.</small></p>

                    <h4><code>hr-manager:init</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_init') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--check</code> run only the readiness report, load nothing &middot; <code>--force</code> skip the confirmation prompt &middot; <code>--corporation="name|ticker|ID"</code> re-init just one corp (re-applies tier mappings + assessment for that corp; skips the install-wide baseline steps) &nbsp;|&nbsp; <strong>Runs:</strong> on demand (first-run setup)</small></p>

                    <h4><code>hr-manager:cache-assessments</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_cache_assessments') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--corporation_id=ID</code> only this corp &middot; <code>--force</code> refresh even if the cache is still fresh &nbsp;|&nbsp; <strong>Runs:</strong> every 2 hours</small></p>

                    <h4><code>hr-manager:cleanup</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_cleanup') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--days=90</code> delete soft-deleted applications older than N days &middot; <code>--dry-run</code> show what would be deleted (also counts the game and comms sessions past their retention) &nbsp;|&nbsp; <strong>Runs:</strong> daily 03:00</small></p>

                    <h4><code>hr-manager:classify-players</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_classify') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--corporation_id=ID</code> only classify this corp &nbsp;|&nbsp; <strong>Runs:</strong> nightly 02:00</small></p>

                    <h4><code>hr-manager:dispatch-purge-reminders</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_purge') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 12 hours (also fires the opt-in T-24h / T-12h squad cleanup)</small></p>

                    <h4><code>hr-manager:detect-corp-joins</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_detect_corp_joins') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--days=90</code> only consider applications accepted within this window &middot; <code>--dry-run</code> show what would be updated &nbsp;|&nbsp; <strong>Runs:</strong> every 30 minutes</small></p>

                    <h4><code>hr-manager:detect-membership-changes</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_detect_membership') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--dry-run</code> report what would change without writing or notifying &nbsp;|&nbsp; <strong>Runs:</strong> every 30 minutes (first scan per corp seeds silently)</small></p>

                    <h4><code>hr-manager:scan-contracts</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_scan_contracts') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 15 minutes (does nothing while the check is off)</small></p>

                    <h4><code>hr-manager:scan-watchlist</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_scan_watchlist') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 15 minutes</small></p>

                    <h4><code>hr-manager:detect-token-loss</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_detect_token_loss') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 10 minutes (security-grade, so a higher cadence)</small></p>

                    <h4><code>hr-manager:reconcile-suspected-alts</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_reconcile_suspected_alts') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> daily 05:00 (no-op when there are no open claims)</small></p>

                    <h4><code>hr-manager:sync-external-rosters</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_sync_external_rosters') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> daily 04:30 when enabled (no-op when off)</small></p>

                    <h4><code>hr-manager:warm-player-profiles</code></h4>
                    <p>{!! trans('hr-manager::help.cmd_warm_player_profiles') !!}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--corporation=&lt;name|ticker|id&gt;</code> warm one corp (preview + confirm) &nbsp;|&nbsp; <code>--all</code> every tracked corp &nbsp;|&nbsp; <code>--no-interaction</code> skip the prompt &nbsp;|&nbsp; <strong>Runs:</strong> every 30 minutes when enabled (no-op when off)</small></p>

                    <h4><code>hr-manager:send-onboarding-welcomes</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_send_onboarding_welcomes') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 5 minutes (no-op when nothing is due)</small></p>

                    <h4><code>hr-manager:sweep-access-grants</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_sweep_access_grants') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> daily 04:00 (backstop — the lifecycle hooks revoke first)</small></p>

                    <h4><code>hr-manager:token-coverage-digest</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_token_coverage') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--corporation_id=ID</code> only digest this corp &nbsp;|&nbsp; <strong>Runs:</strong> weekly, Monday 09:00 (no-op unless a webhook opted in)</small></p>

                    <h4><code>hr-manager:prune-audit-log</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_prune_audit_log') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--days=N</code> override the retention window &nbsp;|&nbsp; <strong>Runs:</strong> daily 04:45 (runs even when the Activity Log is off, so it still drains)</small></p>

                    <h4><code>hr-manager:diagnose</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_diagnose') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> on demand</small></p>

                    <h4><code>hr-manager:backfill-buyback</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_backfill_buyback') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--dry-run</code> count what would be seeded without writing &nbsp;|&nbsp; <strong>Runs:</strong> on demand (one-time seed; live data flows via the EventBus after)</small></p>

                    <h4><code>hr-manager:backfill-member-archives</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_backfill_member_archives') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--corporation=ID</code> only this corp &nbsp;|&nbsp; <code>--since=YYYY-MM-DD</code> only stints that ended on or after this date &nbsp;|&nbsp; <code>--dry-run</code> report without writing &nbsp;|&nbsp; <code>--yes</code> skip the prompt &nbsp;|&nbsp; <strong>Runs:</strong> on demand (one-time; departures from here on are recorded as they happen)</small></p>

                    <h4><code>hr-manager:record-eve-sessions</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_record_eve_sessions') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 15 minutes (no-op when EVE session tracking is off)</small></p>

                    <h4><code>hr-manager:poll-voice</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_poll_voice') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--sync</code> poll this minute's slice in the console instead of the queue, and print what Discord answered &nbsp;|&nbsp; <strong>Runs:</strong> every minute (no-op until voice tracking is on and SeAT Connector's Discord driver is configured)</small></p>

                    <h4><code>hr-manager:member-stats</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_member_stats') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> <code>--full</code> look at finished months again too, after importing old killmails for example. It adds what SeAT has found since and never lowers a figure &middot; <code>--user=ID</code> only this SeAT user, now &middot; <code>--minutes=5</code> how long a run may keep starting accounts &middot; <code>--force</code> do accounts done in the last day too &nbsp;|&nbsp; <strong>Runs:</strong> hourly</small></p>

                    <h4><code>hr-manager:surveys</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_surveys') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> every 10 minutes</small></p>

                    <h4><code>hr-manager:leaves</code></h4>
                    <p>{{ trans('hr-manager::help.cmd_leaves') }}</p>
                    <p class="text-muted cmd-meta"><small><strong>Options:</strong> none &nbsp;|&nbsp; <strong>Runs:</strong> hourly</small></p>

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::help.commands_schedule_note') !!}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 Custom Styling
                 ============================================================ --}}
            <div id="custom-styling" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-paint-brush"></i> {{ trans('hr-manager::help.custom_styling_guide') }}</h3>
                    <p>{{ trans('hr-manager::help.custom_styling_intro') }}</p>

                    <h4>{{ trans('hr-manager::help.css_class_hierarchy') }}</h4>
                    <p>{{ trans('hr-manager::help.css_class_hierarchy_desc') }}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.css_base_class') !!}</li>
                        @can('global.superuser')
                            <li>{!! trans('hr-manager::help.css_diagnostic_class') !!}</li>
                        @endcan
                    </ul>

                    <h4>{{ trans('hr-manager::help.css_vars_title') }}</h4>
                    <p>{{ trans('hr-manager::help.css_vars_desc') }}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.css_var_primary') !!}</li>
                        <li>{!! trans('hr-manager::help.css_var_surface') !!}</li>
                        <li>{!! trans('hr-manager::help.css_var_text') !!}</li>
                        <li>{!! trans('hr-manager::help.css_var_status') !!}</li>
                    </ul>

                    <h4>{{ trans('hr-manager::help.css_components_title') }}</h4>
                    <p>{{ trans('hr-manager::help.css_components_desc') }}</p>
                    <ul>
                        <li>{!! trans('hr-manager::help.css_component_card') !!}</li>
                        <li>{!! trans('hr-manager::help.css_component_cardtitle') !!}</li>
                        <li>{!! trans('hr-manager::help.css_component_box') !!}</li>
                        <li>{!! trans('hr-manager::help.css_component_btn') !!}</li>
                    </ul>

                    <h4>{{ trans('hr-manager::help.css_example_title') }}</h4>

                    <h5>{{ trans('hr-manager::help.css_example_vars') }}</h5>
                    <pre><code>{{ trans('hr-manager::help.css_example_vars_code') }}</code></pre>

                    <h5>{{ trans('hr-manager::help.css_example_global') }}</h5>
                    <pre><code>{{ trans('hr-manager::help.css_example_global_code') }}</code></pre>

                    @can('global.superuser')
                        <h5>{{ trans('hr-manager::help.css_example_specific') }}</h5>
                        <pre><code>{{ trans('hr-manager::help.css_example_specific_code') }}</code></pre>
                    @endcan

                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>{{ trans('hr-manager::help.css_where_to_add') }}:</strong> {!! trans('hr-manager::help.css_where_to_add_desc') !!}
                    </div>
                    <div class="info-box">
                        <i class="fas fa-lightbulb"></i>
                        {{ trans('hr-manager::help.custom_styling_note') }}
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 FAQ
                 ============================================================ --}}
            <div id="faq" class="help-section">
                <div class="help-card">
                    <h3><i class="fas fa-question-circle"></i> {{ trans('hr-manager::help.faq_title') }}</h3>

                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_no_mc') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_no_mc') !!}</div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_director_token') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_director_token') !!}</div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_unmapped_tier') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_unmapped_tier') !!}</div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_zkill_slow') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_zkill_slow') !!}</div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_unregistered_alts') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_unregistered_alts') !!}</div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question"><strong>{{ trans('hr-manager::help.q_member_count_mismatch') }}</strong> <i class="fas fa-chevron-down float-right"></i></div>
                        <div class="faq-answer">{!! trans('hr-manager::help.a_member_count_mismatch') !!} @can('global.superuser') {!! trans('hr-manager::help.a_member_count_mismatch_admin') !!} @endcan</div>
                    </div>
                </div>
            </div>

            {{-- ============================================================
                 DIAGNOSTICS AND PERFORMANCE: left out of the page for everybody
                 else, so the search cannot find them either.
                 ============================================================ --}}
            @can('global.superuser')
                <div id="diagnostics" class="help-section">
                    <div class="help-card">
                        <h3><i class="fas fa-stethoscope"></i> {{ trans('hr-manager::help.diagnostics') }}</h3>
                        <p>{{ trans('hr-manager::help.diagnostics_intro') }}</p>
                        <p>{!! trans('hr-manager::help.diagnostics_where') !!}</p>
                        <ul>
                            @foreach(trans('hr-manager::help.diagnostics_tabs') as $diagName => $diagWhat)
                                <li><strong>{{ $diagName }}</strong>: {{ $diagWhat }}</li>
                            @endforeach
                        </ul>
                        <a href="{{ route('hr-manager.diagnostic') }}" class="btn btn-hr-primary"><i class="fas fa-stethoscope"></i> {{ trans('hr-manager::help.diagnostics_open') }}</a>
                    </div>
                </div>

                {{-- ============================================================
                     PERFORMANCE: for whoever runs the server, with the figures
                     of this one filled in.
                     ============================================================ --}}
                @php
                    $dbMemory = $databaseMemory ?? null;
                    $dbSetting = $dbMemory['setting'] ?? \HrManager\Services\DatabaseMemoryService::setting(\HrManager\Services\DatabaseMemoryService::share(8 * \HrManager\Services\DatabaseMemoryService::GB));
                    $dbSize = fn (int $bytes) => \HrManager\Services\DatabaseMemoryService::size($bytes);
                @endphp
                <div id="performance" class="help-section">
                    <div class="help-card">
                        <h3><i class="fas fa-tachometer-alt"></i> {{ trans('hr-manager::help.performance_title') }}</h3>
                        <p>{!! trans('hr-manager::help.performance_intro') !!}</p>
                        <div class="info-box">
                            <i class="fas fa-stopwatch"></i>
                            {!! trans('hr-manager::help.performance_tests') !!}
                        </div>

                        <h4>{{ trans('hr-manager::help.performance_here') }}</h4>
                        @if($dbMemory)
                            <ul>
                                <li>{!! trans('hr-manager::help.performance_set', ['size' => $dbSize($dbMemory['set'])]) !!}</li>
                                <li>{!! trans('hr-manager::help.performance_data', ['size' => $dbSize($dbMemory['data'])]) !!}</li>
                                <li>
                                    @if($dbMemory['ram'])
                                        {!! trans('hr-manager::help.performance_ram', ['size' => $dbSize($dbMemory['ram'])]) !!}
                                    @else
                                        {!! trans('hr-manager::help.performance_ram_elsewhere') !!}
                                    @endif
                                </li>
                            </ul>
                            @if($dbMemory['enough'])
                                <div class="success-box">
                                    <i class="fas fa-check-circle"></i>
                                    {!! trans('hr-manager::help.performance_enough') !!}
                                </div>
                            @else
                                <div class="info-box">
                                    <i class="fas fa-lightbulb"></i>
                                    {!! trans('hr-manager::help.performance_suggested', ['size' => $dbSize($dbMemory['suggested'])]) !!}
                                </div>
                            @endif
                        @else
                            <p>{{ trans('hr-manager::help.performance_unknown') }}</p>
                        @endif

                        <h4>{{ trans('hr-manager::help.performance_how_much') }}</h4>
                        <p>{!! trans('hr-manager::help.performance_rule') !!}</p>
                        <table class="table table-dark">
                            <thead>
                                <tr>
                                    <th>{{ trans('hr-manager::help.performance_col_ram') }}</th>
                                    <th>{{ trans('hr-manager::help.performance_col_set') }}</th>
                                    <th>{{ trans('hr-manager::help.performance_col_left') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach([2, 4, 8, 16, 32, 64] as $gb)
                                    @php
                                        $dbRam = $gb * \HrManager\Services\DatabaseMemoryService::GB;
                                        $dbShare = \HrManager\Services\DatabaseMemoryService::share($dbRam);
                                    @endphp
                                    <tr>
                                        <td>{{ $gb }} GB</td>
                                        <td><code>{{ \HrManager\Services\DatabaseMemoryService::setting($dbShare) }}</code></td>
                                        <td>{{ $dbSize($dbRam - $dbShare) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <ul>
                            <li>{!! trans('hr-manager::help.performance_no_more') !!}</li>
                            <li>{!! trans('hr-manager::help.performance_shared') !!}</li>
                            <li>{!! trans('hr-manager::help.performance_alone') !!}</li>
                        </ul>
                        <div class="warning-box">
                            <i class="fas fa-exclamation-triangle"></i>
                            {!! trans('hr-manager::help.performance_too_much') !!}
                        </div>

                        <h4>{{ trans('hr-manager::help.performance_docker') }}</h4>
                        <ol class="step-by-step">
                            <li>
                                {!! trans('hr-manager::help.performance_docker_file') !!}
<pre><code>services:

  mariadb:
    command: mariadbd --innodb-buffer-pool-size={{ $dbSetting }}</code></pre>
                                {!! trans('hr-manager::help.performance_docker_merge') !!}
                            </li>
                            <li>
                                {!! trans('hr-manager::help.performance_docker_restart') !!}
<pre><code>docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml -f docker-compose.override.yml down
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml -f docker-compose.override.yml up -d</code></pre>
                                {!! trans('hr-manager::help.performance_docker_name_it') !!}
                            </li>
                            <li>{!! trans('hr-manager::help.performance_check') !!}</li>
                        </ol>
                        <p>{!! trans('hr-manager::help.performance_docker_update') !!}</p>

                        <h4>{{ trans('hr-manager::help.performance_bare') }}</h4>
                        <p>{!! trans('hr-manager::help.performance_bare_file') !!}</p>
<pre><code>[mysqld]
innodb_buffer_pool_size = {{ $dbSetting }}</code></pre>
                        <p>{!! trans('hr-manager::help.performance_bare_check') !!}</p>

                        <h4>{{ trans('hr-manager::help.performance_watch') }}</h4>
                        <p>{!! trans('hr-manager::help.performance_watch_why') !!}</p>
                        <ul>
                            <li>{!! trans('hr-manager::help.performance_watch_memory') !!}</li>
                            <li>{!! trans('hr-manager::help.performance_watch_restarts') !!}</li>
                            <li>{!! trans('hr-manager::help.performance_watch_pages') !!}</li>
                        </ul>
                        <p>{!! trans('hr-manager::help.performance_watch_back') !!}</p>
                    </div>
                </div>
            @endcan

        </div>
    </div>
</div>
@endsection

@push('javascript')
<script>
$(document).ready(function() {
    const SEARCHED = '.help-card, .whats-new-box, .recent-changes-box';

    function showEverything() {
        $('.help-content').removeClass('help-searching');
        $(SEARCHED).show();
        $('#helpNothing').prop('hidden', true);
    }

    // Sidebar navigation
    $('.help-nav .nav-link').on('click', function(e) {
        e.preventDefault();
        const section = $(this).data('section');
        $('.help-nav .nav-link').removeClass('active');
        $(this).addClass('active');
        $('.help-section').removeClass('active');
        $(`#${section}`).addClass('active');
        window.location.hash = section;

        // Picking a section ends a search.
        $('#helpSearch').val('');
        showEverything();
    });

    // A link inside a section that opens another one.
    $('.help-content').on('click', 'a[data-goto]', function(e) {
        e.preventDefault();
        $(`.help-nav .nav-link[data-section="${$(this).data('goto')}"]`).click();
        window.scrollTo(0, 0);
    });

    // Open section from URL hash
    if (window.location.hash) {
        const hash = window.location.hash.substring(1);
        $(`.help-nav .nav-link[data-section="${hash}"]`).click();
    }

    // A missing plugin pulses a few times as it comes into view, then stays
    // marked. A section is hidden until it is picked, so each box waits until
    // it can be seen.
    if ('IntersectionObserver' in window) {
        const pulse = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('eco-pulsing');
                    pulse.unobserve(entry.target);
                }
            });
        }, { threshold: 0.5 });
        document.querySelectorAll('.eco-pulse').forEach((el) => pulse.observe(el));
    }

    // FAQ accordion
    $('.faq-question').on('click', function() {
        $(this).closest('.faq-item').toggleClass('open');
    });

    // Every section is searched, not only the open one.
    let searchTimeout;
    $('#helpSearch').on('input', function() {
        clearTimeout(searchTimeout);
        const query = $(this).val().toLowerCase();
        searchTimeout = setTimeout(() => {
            if (query.length < 2) {
                showEverything();
                return;
            }
            $('.help-content').addClass('help-searching');
            let found = false;
            $(SEARCHED).each(function() {
                const has = $(this).text().toLowerCase().indexOf(query) > -1;
                found = found || has;
                $(this).toggle(has);
            });
            $('#helpNothing').prop('hidden', found);
        }, 200);
    });
});
</script>
@endpush
