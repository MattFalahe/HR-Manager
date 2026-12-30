<?php

/*
|--------------------------------------------------------------------------
| HR Manager Routes (v1.0.0)
|--------------------------------------------------------------------------
|
| Three top-level groups:
|   1. /recruit/{ticker}/{slug}    - PUBLIC unauthenticated landing pages
|   2. /recruit/{ticker}/{slug}/apply - auth-gated apply flow (SeAT login
|                                      triggers if visitor isn't authed)
|   3. /hr-manager/*               - internal admin/recruiter/director UI
|
*/

// === PUBLIC unauthenticated landing pages ===
Route::group([
    'namespace'  => 'HrManager\Http\Controllers',
    'prefix'     => 'recruit',
    'middleware' => ['web', 'locale'], // NO auth
], function () {
    // Public, no-auth applicant progress page. Keyed off the unguessable
    // tracking_token generated at submit time. Renders a curated subset
    // (status + timeline + own answers + joined-corp outcome). No notes,
    // no recruiter comments, no handler list.
    //
    // MUST be declared BEFORE the catch-all /{ticker}/{slug} below —
    // otherwise '/recruit/track/<token>' matches /{ticker}/{slug} first
    // (ticker='track') and 404s on a non-existent corp landing.
    Route::get('/track/{token}', [
        'as'   => 'hr-manager.recruit.track',
        'uses' => 'PublicApplicationTrackingController@track',
    ]);
    // Applicant self-withdrawal from the tracking page (gated by the
    // allow_withdrawal setting). Token-authenticated, no SeAT login.
    Route::post('/track/{token}/withdraw', [
        'as'   => 'hr-manager.recruit.track.withdraw',
        'uses' => 'PublicApplicationTrackingController@withdraw',
    ]);

    Route::get('/{ticker}/{slug}', [
        'as'   => 'hr-manager.recruit.show',
        'uses' => 'PublicRecruitmentController@show',
    ]);
    Route::post('/{ticker}/{slug}/click-apply', [
        'as'   => 'hr-manager.recruit.click-apply',
        'uses' => 'PublicRecruitmentController@clickApply',
    ]);

    // Public hero image stream. Streams the stored hero file directly via
    // the framework so the URL works regardless of `php artisan storage:link`
    // being run (some Docker stacks never run it; some mount over the
    // `public/storage` directory). Same /recruit URL family as the landing
    // itself so CORS / CDN configs stay simple.
    Route::get('/{ticker}/{slug}/hero', [
        'as'   => 'hr-manager.recruit.hero',
        'uses' => 'PublicRecruitmentController@hero',
    ]);
});

// === Auth-gated apply flow (same /recruit prefix, requires SeAT login) ===
Route::group([
    'namespace'  => 'HrManager\Http\Controllers',
    'prefix'     => 'recruit',
    'middleware' => ['web', 'auth', 'locale'],
], function () {
    Route::get('/{ticker}/{slug}/apply', [
        'as'   => 'hr-manager.recruit.apply',
        'uses' => 'PublicRecruitmentController@apply',
    ]);

    // Kick off SeAT's add-character SSO from the apply form, remembering
    // the apply URL so the post-SSO redirect()->intended() lands the
    // applicant right back on the form (with their new alt now linked).
    Route::get('/{ticker}/{slug}/link-character', [
        'as'   => 'hr-manager.recruit.link-character',
        'uses' => 'PublicRecruitmentController@linkCharacter',
    ]);

    // JSON poll endpoint for the hydrating screen. Returns whether
    // SeAT has finished loading the character data the landing's
    // eligibility rules actually need. Auth-required since it leaks
    // which character's data is missing.
    Route::get('/{ticker}/{slug}/hydrate', [
        'as'   => 'hr-manager.recruit.hydrate',
        'uses' => 'PublicRecruitmentController@checkHydration',
    ]);
    Route::post('/{ticker}/{slug}/apply', [
        'as'   => 'hr-manager.recruit.apply.submit',
        'uses' => 'PublicRecruitmentController@submitApply',
    ]);
    Route::get('/{ticker}/{slug}/applied/{applicationId}', [
        'as'   => 'hr-manager.recruit.applied',
        'uses' => 'PublicRecruitmentController@applied',
    ]);
});

// === My Corp: a member's own page ===
// Outside the /hr-manager group on purpose. That group writes every page view
// to HR's activity log, which records what HR staff do; a member opening their
// own page or answering a survey is not that, and on an anonymous survey a log
// of who sent answers when is exactly what must not exist.
Route::group([
    'namespace'  => 'HrManager\Http\Controllers',
    'prefix'     => 'my-corp',
    'middleware' => ['web', 'auth', 'locale', 'can:hr-manager.member'],
], function () {
    Route::get('/', [
        'as'   => 'hr-manager.my-corp.index',
        'uses' => 'MyCorpController@index',
    ]);
    Route::get('/surveys/{id}', [
        'as'   => 'hr-manager.my-corp.survey',
        'uses' => 'MyCorpController@survey',
    ])->where('id', '[0-9]+');
    Route::post('/surveys/{id}', [
        'as'   => 'hr-manager.my-corp.survey.submit',
        'uses' => 'MyCorpController@submitSurvey',
    ])->where('id', '[0-9]+');
    Route::post('/sign-in-again', [
        'as'   => 'hr-manager.my-corp.sign-in-again',
        'uses' => 'MyCorpController@signInAgain',
    ]);
    Route::post('/alts', [
        'as'   => 'hr-manager.my-corp.alts.ask',
        'uses' => 'MyCorpController@askForAlt',
    ]);
    Route::post('/alts/{id}/withdraw', [
        'as'   => 'hr-manager.my-corp.alts.withdraw',
        'uses' => 'MyCorpController@withdrawAlt',
    ])->where('id', '[0-9]+');
    Route::post('/leave', [
        'as'   => 'hr-manager.my-corp.leave.ask',
        'uses' => 'MyCorpController@askForLeave',
    ]);
    Route::post('/leave/{id}/end', [
        'as'   => 'hr-manager.my-corp.leave.end',
        'uses' => 'MyCorpController@endLeave',
    ])->where('id', '[0-9]+');
    Route::post('/reports', [
        'as'   => 'hr-manager.my-corp.reports.send',
        'uses' => 'MyCorpController@sendReport',
    ]);
    Route::get('/reports/{id}', [
        'as'   => 'hr-manager.my-corp.report',
        'uses' => 'MyCorpController@report',
    ])->where('id', '[0-9]+');
    Route::post('/reports/{id}', [
        'as'   => 'hr-manager.my-corp.report.add',
        'uses' => 'MyCorpController@addToReport',
    ])->where('id', '[0-9]+');
});

// === Internal HR Manager surface (recruiter / director / admin) ===
Route::group([
    'namespace'  => 'HrManager\Http\Controllers',
    'prefix'     => 'hr-manager',
    'middleware' => ['web', 'auth', 'locale', 'hr-audit'],
], function () {

    // Behind every field that takes names, on pages of different permissions,
    // so the controller asks for any one of them.
    Route::get('/find-name', ['as' => 'hr-manager.names.find', 'uses' => 'NameSearchController@index']);

    // --- VIEW TIER: help only ---
    Route::get('/help', [
        'as'         => 'hr-manager.help',
        'uses'       => 'HelpController@index',
        'middleware' => 'can:hr-manager.view',
    ]);

    // --- AUTHENTICATED direct-form flow (rejoin / internal testing) ---
    Route::group(['prefix' => 'apply'], function () {
        Route::get('/confirmation/{id}', [
            'as'   => 'hr-manager.apply.confirmation',
            'uses' => 'PublicFormController@confirmation',
        ]);
        Route::get('/{slug?}', [
            'as'   => 'hr-manager.apply',
            'uses' => 'PublicFormController@showForm',
        ]);
        Route::post('/', [
            'as'   => 'hr-manager.apply.submit',
            'uses' => 'PublicFormController@submitForm',
        ]);
    });

    // --- RECRUITER TIER ---
    Route::get('/dashboard', [
        'as'         => 'hr-manager.dashboard',
        'uses'       => 'DashboardController@index',
        'middleware' => 'can:hr-manager.recruiter',
    ]);

    Route::group(['prefix' => 'applications', 'middleware' => 'can:hr-manager.recruiter'], function () {
        Route::get('/',           ['as' => 'hr-manager.applications.index', 'uses' => 'ApplicationController@index']);
        Route::get('/{id}',       ['as' => 'hr-manager.applications.show',  'uses' => 'ApplicationController@show']);
        Route::get('/{id}/pvp',   ['as' => 'hr-manager.applications.pvp',   'uses' => 'ApplicationController@pvpBreakdown']);
        Route::post('/{id}/status', ['as' => 'hr-manager.applications.status', 'uses' => 'ApplicationController@updateStatus']);
        // Undo an accidental status change (director-only, checked in-controller).
        Route::post('/{id}/revert-status', ['as' => 'hr-manager.applications.revert-status', 'uses' => 'ApplicationController@revertStatus']);
        // Handler tracking — recruiters can join/leave themselves; directors
        // can leave/edit anyone via the same routes (controller checks).
        Route::post('/{id}/handlers/join',   ['as' => 'hr-manager.applications.handlers.join',   'uses' => 'ApplicationController@joinAsHandler']);
        Route::post('/{id}/handlers/leave',  ['as' => 'hr-manager.applications.handlers.leave',  'uses' => 'ApplicationController@leaveAsHandler']);
        Route::post('/{id}/handlers/role',   ['as' => 'hr-manager.applications.handlers.role',   'uses' => 'ApplicationController@updateHandlerRole']);
        // Manual re-trigger of the temporary applicant-data access grant for
        // the current viewer (a handler) — no leave/re-join needed.
        Route::post('/{id}/grant-access',    ['as' => 'hr-manager.applications.grant-access',    'uses' => 'ApplicationController@grantAccess']);
        Route::post('/{id}/refresh-assessment', ['as' => 'hr-manager.applications.refresh-assessment', 'uses' => 'ApplicationController@refreshAssessment']);
        Route::post('/{id}/welcome',         ['as' => 'hr-manager.applications.send-welcome',    'uses' => 'ApplicationController@sendWelcome']);
    });

    // --- DIRECTOR-ONLY: member + player profiles ---
    // These pages expose sensitive per-character ESI + assessment data
    // (wallet, mail, assets, skills, login history, intel cross-refs), so
    // the dedicated profile pages are director-gated (raised from recruiter
    // 2026-06-18). Recruiters work from the Applications surface, which only
    // shows the application's own scoped data.
    Route::group(['prefix' => 'members', 'middleware' => 'can:hr-manager.director'], function () {
        Route::get('/',              ['as' => 'hr-manager.members.index', 'uses' => 'MemberController@index']);
        Route::get('/{characterId}', ['as' => 'hr-manager.members.show',  'uses' => 'MemberController@show']);
    });

    // Player surface. URL param {id} is the canonical PlayerIdentity.id.
    // Legacy seat_user_id URLs auto-redirect to the identity-keyed URL
    // via 301 in PlayerController::show. Reassign + merge (director-only)
    // live here too — the Player Identity surface was folded in. Director-
    // gated (raised from recruiter 2026-06-18) for the same sensitivity
    // reason as the member profiles above.
    // Former members. Director-gated like Players, but access to an individual
    // record comes from the archived stint's own corporation_id rather than
    // from where the person currently works -- which is the whole point, since
    // that is the check that stops being answerable once they leave.
    Route::group(['prefix' => 'former-members', 'middleware' => 'can:hr-manager.director'], function () {
        Route::get('/',      ['as' => 'hr-manager.former-members.index', 'uses' => 'FormerMemberController@index']);
        Route::get('/{key}', ['as' => 'hr-manager.former-members.show',  'uses' => 'FormerMemberController@show'])
            ->where('key', '[a-z]+:[0-9]+');
    });

    // One menu entry each for what HR writes for members, for what members send
    // in and for recruiting. The pages behind them check their own permissions.
    Route::get('/member-content',  ['as' => 'hr-manager.member-content',  'uses' => 'MenuEntryController@content']);
    Route::get('/member-requests', ['as' => 'hr-manager.member-requests', 'uses' => 'MenuEntryController@requests']);
    Route::get('/recruitment',     ['as' => 'hr-manager.recruitment',     'uses' => 'MenuEntryController@recruitment']);

    // Surveys for members. Who may run them is checked in the controller,
    // because the Surveys permission, Director and Admin each do and `can:`
    // takes one; so is which corporations they may run them for.
    Route::group(['prefix' => 'surveys'], function () {
        Route::get('/',              ['as' => 'hr-manager.surveys.index',   'uses' => 'SurveyController@index']);
        Route::post('/',             ['as' => 'hr-manager.surveys.store',   'uses' => 'SurveyController@store']);
        Route::get('/{id}/edit',     ['as' => 'hr-manager.surveys.edit',    'uses' => 'SurveyController@edit'])->where('id', '[0-9]+');
        Route::post('/{id}',         ['as' => 'hr-manager.surveys.update',  'uses' => 'SurveyController@update'])->where('id', '[0-9]+');
        Route::post('/{id}/open',    ['as' => 'hr-manager.surveys.open',    'uses' => 'SurveyController@open'])->where('id', '[0-9]+');
        Route::post('/{id}/close',   ['as' => 'hr-manager.surveys.close',   'uses' => 'SurveyController@close'])->where('id', '[0-9]+');
        Route::post('/{id}/copy',    ['as' => 'hr-manager.surveys.copy',    'uses' => 'SurveyController@copy'])->where('id', '[0-9]+');
        Route::post('/{id}/delete',  ['as' => 'hr-manager.surveys.destroy', 'uses' => 'SurveyController@destroy'])->where('id', '[0-9]+');
        Route::get('/{id}/results',  ['as' => 'hr-manager.surveys.results', 'uses' => 'SurveyController@results'])->where('id', '[0-9]+');
        Route::get('/{id}/export',   ['as' => 'hr-manager.surveys.export',  'uses' => 'SurveyController@export'])->where('id', '[0-9]+');
    });

    // The info board. Who may write is checked in the controller, as with
    // surveys, and so is for which corporations.
    Route::group(['prefix' => 'board'], function () {
        Route::get('/',             ['as' => 'hr-manager.board.index',   'uses' => 'BoardController@index']);
        Route::post('/',            ['as' => 'hr-manager.board.store',   'uses' => 'BoardController@store']);
        Route::post('/preview',     ['as' => 'hr-manager.board.preview', 'uses' => 'BoardController@preview']);
        Route::get('/{id}',         ['as' => 'hr-manager.board.edit',    'uses' => 'BoardController@edit'])->where('id', '[0-9]+');
        Route::post('/{id}',        ['as' => 'hr-manager.board.update',  'uses' => 'BoardController@update'])->where('id', '[0-9]+');
        Route::post('/{id}/delete', ['as' => 'hr-manager.board.destroy', 'uses' => 'BoardController@destroy'])->where('id', '[0-9]+');
    });

    // The recruiters' board: the same page, for posts that show on the Dashboard.
    Route::group(['prefix' => 'recruiter-board'], function () {
        Route::get('/',             ['as' => 'hr-manager.recruiter-board.index',   'uses' => 'RecruiterBoardController@index']);
        Route::post('/',            ['as' => 'hr-manager.recruiter-board.store',   'uses' => 'RecruiterBoardController@store']);
        Route::post('/preview',     ['as' => 'hr-manager.recruiter-board.preview', 'uses' => 'RecruiterBoardController@preview']);
        Route::get('/{id}',         ['as' => 'hr-manager.recruiter-board.edit',    'uses' => 'RecruiterBoardController@edit'])->where('id', '[0-9]+');
        Route::post('/{id}',        ['as' => 'hr-manager.recruiter-board.update',  'uses' => 'RecruiterBoardController@update'])->where('id', '[0-9]+');
        Route::post('/{id}/delete', ['as' => 'hr-manager.recruiter-board.destroy', 'uses' => 'RecruiterBoardController@destroy'])->where('id', '[0-9]+');
    });

    // What directors put on My Corp: the message from HR and the squads.
    Route::group(['prefix' => 'member-page', 'middleware' => 'can:hr-manager.director'], function () {
        Route::get('/',         ['as' => 'hr-manager.member-page.index',   'uses' => 'MemberPageController@index']);
        Route::post('/message', ['as' => 'hr-manager.member-page.message', 'uses' => 'MemberPageController@saveMessage']);
        Route::post('/squads',  ['as' => 'hr-manager.member-page.squads',  'uses' => 'MemberPageController@saveSquads']);
    });

    // The corporation's own year, and one year against another.
    Route::get('/corp-year', ['as' => 'hr-manager.corp-year.index', 'uses' => 'CorpYearController@index', 'middleware' => 'can:hr-manager.director']);

    // Alt invites. Recruiter and everybody above it handles them, which is
    // four permissions and `can:` takes one, so the controller checks.
    Route::group(['prefix' => 'alt-requests'], function () {
        Route::get('/',      ['as' => 'hr-manager.alt-requests.index',  'uses' => 'AltRequestController@index']);
        Route::post('/{id}', ['as' => 'hr-manager.alt-requests.update', 'uses' => 'AltRequestController@update'])->where('id', '[0-9]+');
        Route::post('/joined/{id}', ['as' => 'hr-manager.alt-requests.explain', 'uses' => 'AltRequestController@explain'])->where('id', '[0-9]+');
    });

    // Leave members ask for. A permission of its own or Admin, which is two
    // and `can:` takes one, so the controller checks.
    Route::group(['prefix' => 'leave'], function () {
        Route::get('/',              ['as' => 'hr-manager.leave.index',   'uses' => 'LeaveController@index']);
        Route::post('/{id}/approve', ['as' => 'hr-manager.leave.approve', 'uses' => 'LeaveController@approve'])->where('id', '[0-9]+');
        Route::post('/{id}/decline', ['as' => 'hr-manager.leave.decline', 'uses' => 'LeaveController@decline'])->where('id', '[0-9]+');
        Route::post('/{id}/stop',    ['as' => 'hr-manager.leave.stop',    'uses' => 'LeaveController@stop'])->where('id', '[0-9]+');
    });

    // Reports from members. Issues and incidents each have a permission of
    // their own, so the controller decides per report who may read it.
    Route::group(['prefix' => 'reports'], function () {
        Route::get('/',             ['as' => 'hr-manager.reports.index',   'uses' => 'ReportController@index']);
        Route::get('/{id}',         ['as' => 'hr-manager.reports.show',    'uses' => 'ReportController@show'])->where('id', '[0-9]+');
        Route::post('/{id}',        ['as' => 'hr-manager.reports.write',   'uses' => 'ReportController@write'])->where('id', '[0-9]+');
        Route::post('/{id}/status', ['as' => 'hr-manager.reports.status',  'uses' => 'ReportController@setStatus'])->where('id', '[0-9]+');
        Route::post('/{id}/delete', ['as' => 'hr-manager.reports.destroy', 'uses' => 'ReportController@destroy', 'middleware' => 'can:hr-manager.admin'])->where('id', '[0-9]+');
    });

    Route::group(['prefix' => 'players', 'middleware' => 'can:hr-manager.director'], function () {
        Route::get('/',                          ['as' => 'hr-manager.players.index', 'uses' => 'PlayerController@index']);
        Route::get('/{id}',                      ['as' => 'hr-manager.players.show',  'uses' => 'PlayerController@show']);
        Route::post('/{id}/loa',                 ['as' => 'hr-manager.players.loa',           'uses' => 'PlayerController@markLoa']);
        Route::post('/{id}/clear-status',        ['as' => 'hr-manager.players.clear-status',  'uses' => 'PlayerController@clearStatus']);
        Route::post('/{id}/refresh',             ['as' => 'hr-manager.players.refresh',       'uses' => 'PlayerController@refreshAssessments']);
        Route::post('/{id}/notes',               ['as' => 'hr-manager.players.notes',         'uses' => 'PlayerController@addNote']);
        Route::post('/{id}/reassign/{characterId}', ['as' => 'hr-manager.players.reassign-character', 'uses' => 'PlayerController@reassignCharacter']);
        Route::post('/{id}/merge',               ['as' => 'hr-manager.players.merge-identity', 'uses' => 'PlayerController@mergeIdentity']);
        // Remove the player from their SeAT squads (purge cleanup). Mirrors
        // SeAT's native kick so Connector-managed Discord roles cascade off.
        Route::post('/{id}/remove-squads',       ['as' => 'hr-manager.players.remove-squads', 'uses' => 'PlayerController@removeSquads']);
    });

    // Recruiters read the lists and propose, and whoever decides the proposals
    // need not be one of them, so the controller checks.
    Route::get('/watchlist', ['as' => 'hr-manager.watchlist.index', 'uses' => 'WatchlistController@index']);
    Route::group(['prefix' => 'watchlist/proposals'], function () {
        Route::post('/',              ['as' => 'hr-manager.proposals.store',    'uses' => 'BlacklistProposalController@store']);
        Route::get('/{id}',           ['as' => 'hr-manager.proposals.show',     'uses' => 'BlacklistProposalController@show'])->where('id', '[0-9]+');
        Route::post('/{id}/approve',  ['as' => 'hr-manager.proposals.approve',  'uses' => 'BlacklistProposalController@approve'])->where('id', '[0-9]+');
        Route::post('/{id}/decline',  ['as' => 'hr-manager.proposals.decline',  'uses' => 'BlacklistProposalController@decline'])->where('id', '[0-9]+');
        Route::post('/{id}/withdraw', ['as' => 'hr-manager.proposals.withdraw', 'uses' => 'BlacklistProposalController@withdraw'])->where('id', '[0-9]+');
    });

    Route::group(['prefix' => 'watchlist', 'middleware' => 'can:hr-manager.recruiter'], function () {
        Route::get('/character/{id}',   ['as' => 'hr-manager.watchlist.dossier', 'uses' => 'WatchlistController@dossier']);
        Route::post('/',                ['as' => 'hr-manager.watchlist.store',   'uses' => 'WatchlistController@store']);
        Route::delete('/{id}',          ['as' => 'hr-manager.watchlist.destroy', 'uses' => 'WatchlistController@destroy']);
    });

    // Intel database — visibility controlled at the controller level
    // by IntelController::assertCanViewIntel (directors always; recruiters
    // only when intel.recruiter_view_enabled is true). Route middleware
    // is the floor (recruiter+); controller layer narrows further.
    Route::group(['prefix' => 'intel', 'middleware' => 'can:hr-manager.recruiter'], function () {
        Route::get('/',                ['as' => 'hr-manager.intel.index',   'uses' => 'IntelController@index']);
        Route::get('/character/{id}',  ['as' => 'hr-manager.intel.show',    'uses' => 'IntelController@show']);
        Route::post('/notes',          ['as' => 'hr-manager.intel.store',   'uses' => 'IntelController@store']);
        Route::delete('/notes/{id}',   ['as' => 'hr-manager.intel.destroy', 'uses' => 'IntelController@destroy']);
    });

    Route::group(['prefix' => 'notes', 'middleware' => 'can:hr-manager.recruiter'], function () {
        Route::post('/',     ['as' => 'hr-manager.notes.store',  'uses' => 'NoteController@store']);
        Route::post('/{id}/ping', ['as' => 'hr-manager.notes.ping', 'uses' => 'NoteController@ping']);
        Route::put('/{id}',  ['as' => 'hr-manager.notes.update', 'uses' => 'NoteController@update']);
        Route::delete('/{id}', ['as' => 'hr-manager.notes.destroy', 'uses' => 'NoteController@destroy']);
    });

    // --- DIRECTOR TIER ---
    Route::group(['middleware' => 'can:hr-manager.director'], function () {
        Route::post('/members/{characterId}/refresh', [
            'as' => 'hr-manager.members.refresh', 'uses' => 'MemberController@refreshAssessment',
        ]);

        Route::group(['prefix' => 'templates'], function () {
            Route::get('/',          ['as' => 'hr-manager.templates.index',  'uses' => 'TemplateController@index']);
            Route::get('/create',    ['as' => 'hr-manager.templates.create', 'uses' => 'TemplateController@create']);
            Route::post('/',         ['as' => 'hr-manager.templates.store',  'uses' => 'TemplateController@store']);
            Route::get('/{id}/edit', ['as' => 'hr-manager.templates.edit',   'uses' => 'TemplateController@edit']);
            Route::put('/{id}',      ['as' => 'hr-manager.templates.update', 'uses' => 'TemplateController@update']);
            Route::post('/{id}/default', ['as' => 'hr-manager.templates.set-default', 'uses' => 'TemplateController@setDefault']);
            Route::post('/{id}/duplicate', ['as' => 'hr-manager.templates.duplicate', 'uses' => 'TemplateController@duplicate']);
        });

        // Recruitment landings (CRUD)
        Route::group(['prefix' => 'landings'], function () {
            Route::get('/',           ['as' => 'hr-manager.landings.index',   'uses' => 'RecruitmentLandingController@index']);
            Route::get('/create',     ['as' => 'hr-manager.landings.create',  'uses' => 'RecruitmentLandingController@create']);
            Route::post('/',          ['as' => 'hr-manager.landings.store',   'uses' => 'RecruitmentLandingController@store']);
            Route::get('/{id}/edit',  ['as' => 'hr-manager.landings.edit',    'uses' => 'RecruitmentLandingController@edit']);
            Route::put('/{id}',       ['as' => 'hr-manager.landings.update',  'uses' => 'RecruitmentLandingController@update']);
            Route::post('/{id}/toggle-publish', ['as' => 'hr-manager.landings.toggle-publish', 'uses' => 'RecruitmentLandingController@togglePublish']);
            Route::get('/{id}/analytics', ['as' => 'hr-manager.landings.analytics', 'uses' => 'RecruitmentLandingController@analytics']);
        });

        // Corp Health (classifier output)
        Route::get('/corp-health', [
            'as' => 'hr-manager.corp-health.index', 'uses' => 'CorpHealthController@index',
        ]);
        Route::post('/corp-health/run-now', [
            'as' => 'hr-manager.corp-health.run-now', 'uses' => 'CorpHealthController@runNow',
        ]);
        // Acknowledge a "joined without application" flag from the Membership tab.
        Route::post('/corp-health/membership/{id}/review', [
            'as' => 'hr-manager.corp-health.membership-review', 'uses' => 'CorpHealthController@reviewMembershipEvent',
        ]);

        // Director-tier player actions. Same {id} = PlayerIdentity.id
        // semantics as the recruiter-tier routes above.
        Route::post('/players/{id}/mark-for-purge', [
            'as' => 'hr-manager.players.mark-for-purge', 'uses' => 'PlayerController@markForPurge',
        ]);
        Route::post('/players/{id}/purge-executed', [
            'as' => 'hr-manager.players.purge-executed', 'uses' => 'PlayerController@markPurgeExecuted',
        ]);
        Route::post('/corp-health/purge/{id}/step', [
            'as' => 'hr-manager.corp-health.purge-step', 'uses' => 'CorpHealthController@purgeStep',
        ]);
        Route::post('/corp-health/purge/{id}/note', [
            'as' => 'hr-manager.corp-health.purge-note', 'uses' => 'CorpHealthController@purgeNote',
        ]);
        Route::post('/corp-health/purge/{id}/remove-squads', [
            'as' => 'hr-manager.corp-health.purge-remove-squads', 'uses' => 'CorpHealthController@purgeRemoveSquads',
        ]);

        // Activity / audit log — director-only. index renders the filtered
        // trail; export streams the current filter as CSV. Both are excluded
        // from view-logging (AuditService::VIEW_SKIP) so reading the log
        // doesn't spam the log.
        Route::get('/audit',        ['as' => 'hr-manager.audit.index',  'uses' => 'AuditController@index']);
        Route::get('/audit/export', ['as' => 'hr-manager.audit.export', 'uses' => 'AuditController@export']);
    });

    // --- ADMIN TIER ---
    Route::group(['prefix' => 'settings', 'middleware' => 'can:hr-manager.admin'], function () {
        Route::get('/',  ['as' => 'hr-manager.settings.index',  'uses' => 'SettingsController@index']);
        Route::post('/', ['as' => 'hr-manager.settings.update', 'uses' => 'SettingsController@update']);
        // JSON role list for the AJAX-lazy-load role picker (mirrors
        // mining-manager.settings.notifications.roles + the equivalent
        // SM endpoint). One source of truth for every Discord role
        // dropdown in the plugin.
        Route::get('/roles', ['as' => 'hr-manager.settings.roles', 'uses' => 'SettingsController@roles']);
        Route::post('/webhooks',        ['as' => 'hr-manager.settings.webhooks.store',   'uses' => 'SettingsController@storeWebhook']);
        Route::put('/webhooks/{id}',    ['as' => 'hr-manager.settings.webhooks.update',  'uses' => 'SettingsController@updateWebhook']);
        Route::delete('/webhooks/{id}', ['as' => 'hr-manager.settings.webhooks.destroy', 'uses' => 'SettingsController@deleteWebhook']);
        Route::post('/webhooks/{id}/test', ['as' => 'hr-manager.settings.webhooks.test', 'uses' => 'SettingsController@testWebhook']);

        Route::post('/tiers',          ['as' => 'hr-manager.settings.tiers.store',     'uses' => 'SettingsController@storeTierMapping']);
        Route::put('/tiers/{id}',      ['as' => 'hr-manager.settings.tiers.update',    'uses' => 'SettingsController@updateTierMapping']);
        Route::delete('/tiers/{id}',   ['as' => 'hr-manager.settings.tiers.destroy',   'uses' => 'SettingsController@deleteTierMapping']);
        Route::post('/tiers/defaults', ['as' => 'hr-manager.settings.tiers.defaults',  'uses' => 'SettingsController@updateTierDefaults']);

        // Standings list (HR's own entries; the source mode itself saves
        // through the main settings form like every other tab)
        Route::post('/standings',        ['as' => 'hr-manager.settings.standings.store',    'uses' => 'SettingsController@storeStandings']);
        Route::post('/standings/bulk',   ['as' => 'hr-manager.settings.standings.bulk',     'uses' => 'SettingsController@bulkStandings']);
        Route::post('/standings/resolve', ['as' => 'hr-manager.settings.standings.resolve', 'uses' => 'SettingsController@resolveStandingNames']);
        Route::post('/standings/rescan-donations', ['as' => 'hr-manager.settings.donations.rescan', 'uses' => 'SettingsController@rescanDonations']);

        // Buyback contribution per-corp policy
        Route::post('/buyback-policy', ['as' => 'hr-manager.settings.buyback.policy', 'uses' => 'SettingsController@updateBuybackPolicy']);
    });

    Route::group(['middleware' => 'can:hr-manager.admin'], function () {
        Route::delete('/applications/{id}', ['as' => 'hr-manager.applications.destroy', 'uses' => 'ApplicationController@destroy']);
        Route::delete('/templates/{id}',    ['as' => 'hr-manager.templates.destroy',    'uses' => 'TemplateController@destroy']);
        Route::delete('/landings/{id}',     ['as' => 'hr-manager.landings.destroy',     'uses' => 'RecruitmentLandingController@destroy']);
    });

    // SeAT admins only: HR's own admin permission does not open Diagnostics.
    // A webhook can be tested from Settings without it.
    Route::group(['middleware' => 'can:global.superuser'], function () {
        Route::get('/diagnostic', ['as' => 'hr-manager.diagnostic', 'uses' => 'DiagnosticController@index']);
        Route::post('/diagnostic/test-notification', ['as' => 'hr-manager.diagnostic.test-notification', 'uses' => 'DiagnosticController@sendTestNotification']);
    });
});
