@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::leave.title'))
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
                <h4><i class="fas fa-umbrella-beach"></i> {{ trans('hr-manager::leave.intro_label') }}</h4>
                <p>{{ trans('hr-manager::leave.intro_body') }}</p>
            </div>
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0"><i class="fas fa-umbrella-beach"></i> {{ trans('hr-manager::leave.title') }}</h3>
            <form method="GET" action="{{ route('hr-manager.leave.index') }}">
                <select name="show" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="{{ trans('hr-manager::leave.show') }}">
                    @foreach(['open', 'closed', 'all'] as $f)
                        <option value="{{ $f }}" {{ $filter === $f ? 'selected' : '' }}>{{ trans('hr-manager::leave.show_' . $f) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="card-body">
            @if($leaves->isEmpty())
                <p class="mb-0">{{ trans('hr-manager::leave.none') }}</p>
            @endif
            @foreach($leaves as $leave)
                @php
                    $fact = $facts[$leave->id];
                    $isOwn = $leave->user_id === $ownId;
                    $stoppable = in_array($leave->status, ['approved', 'running'], true);
                    $handler = ['name' => $names[$leave->handled_by_character_id] ?? ('User #' . $leave->handled_by_user_id), 'date' => $leave->handled_at?->format('j M Y H:i')];
                    // A leave that is over was approved or set by them, not ended.
                    $handledLine = $leave->by_hr && $leave->status !== 'stopped' ? 'set_by'
                        : (['approved' => 'approved_by', 'running' => 'approved_by', 'over' => 'approved_by', 'declined' => 'declined_by', 'stopped' => 'stopped_by'][$leave->status] ?? 'handled_by');
                @endphp
                <div class="mc-char mc-alt">
                    <img src="https://images.evetech.net/characters/{{ $leave->main_character_id ?: 1 }}/portrait?size=128" alt="">
                    <div class="mc-alt-who">
                        <strong>{{ $names[$leave->main_character_id] ?? ('User #' . $leave->user_id) }}</strong>
                        @include('hr-manager::leave._status')
                        <span class="mc-char-line"><i class="fas fa-calendar-alt"></i> @include('hr-manager::leave._dates')</span>
                        <span class="mc-char-line">
                            <i class="fas fa-building"></i> {{ trans('hr-manager::leave.corp', ['corp' => $corporations[$leave->corporation_id] ?? ('#' . $leave->corporation_id)]) }}
                            @can('hr-manager.director')
                                &middot; <a href="{{ route('hr-manager.players.show', ['id' => $leave->user_id, 'corporation_id' => $leave->corporation_id]) }}">{{ trans('hr-manager::reports.open_player') }}</a>
                            @endcan
                        </span>
                        @if(!$leave->by_hr)
                            <span class="mc-char-line"><i class="fas fa-clock"></i> {{ trans('hr-manager::leave.asked_on', ['date' => $leave->created_at->format('j M Y H:i')]) }}</span>
                        @endif
                        @if($leave->status === 'over' && $leave->back_on)
                            <span class="mc-char-line"><i class="fas fa-suitcase-rolling"></i> {{ trans('hr-manager::leave.back_early', ['date' => $leave->back_on->format('j M Y')]) }}</span>
                        @endif
                        @if($leave->reason)
                            <div class="mc-said-text mt-1">{{ $leave->reason }}</div>
                        @endif
                        @if($leave->isOpen() && !$fact['in_corp'])
                            <div class="mc-alt-warn"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::leave.warn_left') }}</div>
                        @endif
                        @if($leave->isOpen() && $fact['purge'])
                            <div class="mc-alt-warn"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::leave.warn_purge') }}</div>
                        @endif
                        @if($leave->status === 'new' && $leave->starts_on->lt(now()->startOfDay()))
                            <div class="mc-alt-warn"><i class="fas fa-hourglass-half"></i> {{ trans('hr-manager::leave.began_already') }}</div>
                        @endif
                    </div>
                    <div class="mc-alt-do">
                        @if($leave->handled_at)
                            <small class="text-muted d-block">{{ trans('hr-manager::leave.' . $handledLine, $handler) }}</small>
                        @endif
                        @if($leave->answer)
                            <small class="d-block mt-1">{{ trans('hr-manager::leave.told_member') }}</small>
                            <div class="mc-said-text">{{ $leave->answer }}</div>
                        @endif
                        @if($isOwn && ($leave->canBeApproved() || $stoppable))
                            <small class="d-block mt-1">{{ trans('hr-manager::leave.yours') }}</small>
                        @elseif($leave->canBeApproved())
                            <form method="POST" action="{{ route('hr-manager.leave.approve', $leave->id) }}">
                                @csrf
                                <label for="leave-answer-{{ $leave->id }}" class="small mb-1">{{ trans('hr-manager::leave.answer') }}</label>
                                <input type="text" id="leave-answer-{{ $leave->id }}" name="answer" class="form-control form-control-sm mb-2" maxlength="{{ \HrManager\Services\LeaveService::MAX_TEXT }}">
                                <button type="submit" class="btn btn-sm btn-hr-primary"><i class="fas fa-check"></i> {{ trans('hr-manager::leave.approve') }}</button>
                                @if($leave->status === 'new')
                                    <button type="submit" formaction="{{ route('hr-manager.leave.decline', $leave->id) }}" class="btn btn-sm mc-quiet"><i class="fas fa-times"></i> {{ trans('hr-manager::leave.decline') }}</button>
                                @endif
                            </form>
                        @elseif($stoppable)
                            <form method="POST" action="{{ route('hr-manager.leave.stop', $leave->id) }}" class="mt-2" onsubmit="return confirm(@js(trans('hr-manager::leave.' . ($leave->isRunning() ? 'stop_confirm' : 'take_back_confirm'))));">
                                @csrf
                                <label for="leave-answer-{{ $leave->id }}" class="small mb-1">{{ trans('hr-manager::leave.answer') }}</label>
                                <input type="text" id="leave-answer-{{ $leave->id }}" name="answer" class="form-control form-control-sm mb-2" maxlength="{{ \HrManager\Services\LeaveService::MAX_TEXT }}">
                                <button type="submit" class="btn btn-sm mc-quiet"><i class="fas fa-stop-circle"></i> {{ trans('hr-manager::leave.' . ($leave->isRunning() ? 'stop' : 'take_back')) }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($leaves->hasPages())
            <div class="card-footer">{{ $leaves->appends(request()->query())->links() }}</div>
        @endif
    </div>
</div>
@endsection
