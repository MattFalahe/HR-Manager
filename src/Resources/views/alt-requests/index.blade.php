@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::alts.title'))
@section('page_header', trans('hr-manager::menu.member_requests'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    @include('hr-manager::partials._page_tabs')
    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-user-plus"></i> {{ trans('hr-manager::alts.intro_label') }}</h4>
                <p>{{ trans('hr-manager::alts.intro_body') }}</p>
            </div>
        </div>
    </div>

    @if($unexplained->isNotEmpty())
        <div class="card card-dark" style="border-left: 4px solid #ffc107;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-tag"></i> {{ trans('hr-manager::alts.unexplained_title') }} <span class="badge badge-warning ml-1">{{ $unexplained->count() }}</span></h3>
            </div>
            <div class="card-body">
                <p>{{ trans('hr-manager::alts.unexplained_body') }}</p>
                @include('hr-manager::alt-requests._joined', ['events' => $unexplained])
            </div>
        </div>
    @endif

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0"><i class="fas fa-user-plus"></i> {{ trans('hr-manager::alts.title') }}</h3>
            <form method="GET" action="{{ route('hr-manager.alt-requests.index') }}">
                <select name="show" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="{{ trans('hr-manager::alts.show') }}">
                    @foreach(['open', 'closed', 'all'] as $f)
                        <option value="{{ $f }}" {{ $filter === $f ? 'selected' : '' }}>{{ trans('hr-manager::alts.show_' . $f) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="card-body">
            @if($requests->isEmpty())
                <p class="mb-0">{{ trans('hr-manager::alts.none') }}</p>
            @endif
            @foreach($requests as $r)
                @php
                    $fact = $facts[$r->id];
                    $corpOf = fn ($id) => $corporations[$id] ?? ('#' . $id);
                    $badge = ['new' => 'badge-info', 'invited' => 'badge-warning', 'joined' => 'badge-success', 'declined' => 'badge-danger'][$r->status] ?? 'badge-secondary';
                @endphp
                <div class="mc-char mc-alt">
                    <img src="https://images.evetech.net/characters/{{ $r->character_id }}/portrait?size=128" alt="">
                    <div class="mc-alt-who">
                        <strong>{{ $names[$r->character_id] ?? ('#' . $r->character_id) }}</strong>
                        <span class="badge {{ $badge }}">{{ trans('hr-manager::alts.status_' . $r->status) }}</span>
                        <span class="mc-char-line">
                            <i class="fas fa-user"></i>
                            {{ trans('hr-manager::alts.alt_of', ['name' => $names[$r->main_character_id] ?? ('User #' . $r->user_id)]) }}
                            @can('hr-manager.director')
                                &middot; <a href="{{ route('hr-manager.players.show', ['id' => $r->user_id, 'corporation_id' => $r->corporation_id]) }}">{{ trans('hr-manager::reports.open_player') }}</a>
                            @endcan
                        </span>
                        <span class="mc-char-line"><i class="fas fa-sign-in-alt"></i> {{ trans('hr-manager::alts.wants_in', ['corp' => $corpOf($r->corporation_id)]) }}</span>
                        @if($r->isOpen())
                            <span class="mc-char-line">
                                <i class="fas fa-flag"></i>
                                {{ $fact['corporation_id'] ? trans('hr-manager::alts.now_in', ['corp' => $corpOf($fact['corporation_id'])]) : trans('hr-manager::alts.corp_unknown') }}
                            </span>
                            <span class="mc-char-line">
                                <i class="fas {{ $fact['key_ok'] ? 'fa-check text-success' : 'fa-times text-danger' }}"></i>
                                {{ trans('hr-manager::alts.' . ($fact['key_ok'] ? 'key_ok' : 'key_lost')) }}
                            </span>
                        @endif
                        <span class="mc-char-line"><i class="fas fa-clock"></i> {{ trans('hr-manager::alts.asked_on', ['date' => $r->created_at->format('j M Y H:i')]) }}</span>
                        @if(isset($joined[$r->id]))
                            <span class="mc-char-line"><i class="fas fa-door-open text-success"></i> {{ trans('hr-manager::alts.' . ($joined[$r->id]['exact'] ? 'joined_on' : 'joined_by'), ['date' => $joined[$r->id]['at']->format('j M Y H:i')]) }}</span>
                        @endif
                        @if($r->note)
                            <div class="mc-said-text mt-1">{{ $r->note }}</div>
                        @endif
                        @if($r->isOpen() && isset($blacklisted[$r->id]))
                            <div class="mc-alt-warn">
                                <i class="fas fa-exclamation-triangle"></i>
                                {{ trans('hr-manager::alts.blacklisted', ['name' => $blacklisted[$r->id]->character_name ?? ('#' . $blacklisted[$r->id]->character_id), 'severity' => $blacklisted[$r->id]->severity]) }}
                                @can('hr-manager.recruiter')
                                    <a href="{{ route('hr-manager.watchlist.dossier', $blacklisted[$r->id]->character_id) }}">{{ trans('hr-manager::alts.see_why') }}</a>
                                @endcan
                            </div>
                        @endif
                        @if($r->isOpen() && !$fact['asker_in_corp'])
                            <div class="mc-alt-warn"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::alts.asker_left') }}</div>
                        @endif
                    </div>
                    <div class="mc-alt-do">
                        @if($r->handled_at)
                            <small class="text-muted d-block">{{ trans('hr-manager::alts.' . ($r->status === 'declined' ? 'declined_by' : 'invited_by'), ['name' => $names[$r->handled_by_character_id] ?? ('User #' . $r->handled_by_user_id), 'date' => $r->handled_at->format('j M Y H:i')]) }}</small>
                        @endif
                        @if($r->canBeAnswered())
                            <form method="POST" action="{{ route('hr-manager.alt-requests.update', $r->id) }}">
                                @csrf
                                <label for="alt-answer-{{ $r->id }}" class="small mb-1">{{ trans('hr-manager::alts.answer') }}</label>
                                <input type="text" id="alt-answer-{{ $r->id }}" name="answer" class="form-control form-control-sm mb-2" maxlength="{{ \HrManager\Services\AltRequestService::MAX_TEXT }}" value="{{ $r->answer }}">
                                <button type="submit" name="status" value="invited" class="btn btn-sm btn-hr-primary"><i class="fas fa-check"></i> {{ trans('hr-manager::alts.mark_invited') }}</button>
                                @if($r->status !== 'declined')
                                    <button type="submit" name="status" value="declined" class="btn btn-sm mc-quiet"><i class="fas fa-times"></i> {{ trans('hr-manager::alts.decline') }}</button>
                                @endif
                            </form>
                        @elseif($r->answer)
                            <small class="d-block mt-1">{{ trans('hr-manager::alts.told_member') }}</small>
                            <div class="mc-said-text">{{ $r->answer }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($requests->hasPages())
            <div class="card-footer">{{ $requests->appends(request()->query())->links() }}</div>
        @endif
    </div>

    @if($explained->isNotEmpty())
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-tag"></i> {{ trans('hr-manager::alts.explained_title') }}</h3>
            </div>
            <div class="card-body">
                @include('hr-manager::alt-requests._joined', ['events' => $explained])
            </div>
        </div>
    @endif
</div>
@endsection
