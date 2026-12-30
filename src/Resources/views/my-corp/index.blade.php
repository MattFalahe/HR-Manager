@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::my-corp.title'))
@section('page_header', trans('hr-manager::my-corp.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::partials._card_tabs_styles')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">

@if(empty($corporations))
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-id-badge"></i> {{ trans('hr-manager::my-corp.not_in_corp_title') }}</h3>
        </div>
        <div class="card-body">
            <p class="mb-0">{{ trans('hr-manager::my-corp.not_in_corp_body') }}</p>
        </div>
    </div>
@else
    @php
        $corpName = $corporations[$corporationId];
        $tabLink = fn (string $to, array $more = []) => route('hr-manager.my-corp.index', ['corp' => $corporationId, 'tab' => $to] + $more);
        $tabs = [
            'overview'   => ['icon' => 'fa-home',      'count' => 0],
            'board'      => ['icon' => 'fa-newspaper', 'count' => $postsNew->count()],
            'activity'   => ['icon' => 'fa-bolt',      'count' => 0],
            'year'       => ['icon' => 'fa-star',      'count' => 0],
            'history'    => ['icon' => 'fa-chart-bar', 'count' => 0],
            'characters' => ['icon' => 'fa-users',     'count' => count($keysLost) + count($keysShort) + count($altsAnswered)],
        ];
        if (!$showBoard) {
            unset($tabs['board']);
        }
        if ($showSquads) {
            $tabs['squads'] = ['icon' => 'fa-user-friends', 'count' => 0];
        }
        if (!empty($surveyList)) {
            $tabs['surveys'] = ['icon' => 'fa-poll', 'count' => count($surveysWaiting)];
        }
        if ($takesLeave) {
            $tabs['leave'] = ['icon' => 'fa-umbrella-beach', 'count' => $leavesAnswered->count()];
        }
        if ($takesReports) {
            $tabs['reports'] = ['icon' => 'fa-inbox', 'count' => $reportsUnread->count()];
        }
    @endphp

    {{-- Who and where, above every tab --}}
    <div class="card card-dark card-gradient-header mc-hero">
        <div class="card-header">
            <img src="https://images.evetech.net/corporations/{{ $corporationId }}/logo?size=128" alt="" class="mc-hero-logo">
            <div class="mc-hero-text">
                <h3>{{ trans('hr-manager::my-corp.your_time_in', ['corp' => $corpName]) }}</h3>
                @if($timeIn['since'])
                    <span>
                        <i class="fas fa-calendar-check"></i>
                        {{ trans('hr-manager::my-corp.with_us_since', ['date' => $timeIn['since']->format('j F Y')]) }}
                        {{-- Somebody who left and came back has more days than their latest date allows. --}}
                        &middot; {{ trans('hr-manager::my-corp.' . ($timeIn['days'] > $timeIn['since']->diffInDays(now()) + 1 ? 'days_altogether' : 'days_total'), ['n' => number_format($timeIn['days'])]) }}
                    </span>
                @endif
            </div>
            @if(count($corporations) > 1)
                <form method="GET" action="{{ route('hr-manager.my-corp.index') }}" class="mc-hero-switch">
                    <label class="sr-only" for="mc-corp">{{ trans('hr-manager::my-corp.switch_corp') }}</label>
                    <select id="mc-corp" name="corp" class="form-control form-control-sm" onchange="this.form.submit()">
                        @foreach($corporations as $id => $name)
                            <option value="{{ $id }}" {{ $id === $corporationId ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="tab" value="{{ $tab }}">
                </form>
            @endif
        </div>
    </div>

    <div class="card card-dark card-tabs hr-corp-tabs">
        <div class="card-header p-0 pt-1">
            <ul class="nav nav-tabs">
                @foreach($tabs as $key => $entry)
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ $tabLink($key) }}" @if($tab === $key) aria-current="page" @endif>
                            <i class="fas {{ $entry['icon'] }}"></i> {{ trans('hr-manager::my-corp.tab_' . $key) }}
                            @if($entry['count'] > 0)
                                <span class="badge badge-danger ml-1" title="{{ trans('hr-manager::my-corp.needs_you') }}">{{ $entry['count'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="card-body">
            @include('hr-manager::my-corp.tabs.' . $tab)
        </div>
    </div>
@endif

    @include('hr-manager::my-corp.partials._footer')
</div>
@endsection
