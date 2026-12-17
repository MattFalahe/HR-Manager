@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::my-corp.title'))
@section('page_header', trans('hr-manager::my-corp.title'))

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/hr-manager/css/hr-manager.css') }}?v=1.0.8">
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
        $t = $card['totals'];
        $typeNames = $card['type_names'];
        $systemNames = $card['system_names'];
        $coverage = $allTime['coverage'] ?? [];
    @endphp

    {{-- Who and where --}}
    <div class="card card-dark card-gradient-header">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h3 class="card-title mb-0">
                <img src="https://images.evetech.net/corporations/{{ $corporationId }}/logo?size=64" alt="" class="mc-corp-logo">
                {{ trans('hr-manager::my-corp.your_time_in', ['corp' => $corpName]) }}
            </h3>
            @if(count($corporations) > 1)
                <form method="GET" action="{{ route('hr-manager.my-corp.index') }}" class="form-inline mb-0">
                    <label class="mr-2 mb-0" for="mc-corp">{{ trans('hr-manager::my-corp.switch_corp') }}</label>
                    <select id="mc-corp" name="corp" class="form-control form-control-sm" onchange="this.form.submit()">
                        @foreach($corporations as $id => $name)
                            <option value="{{ $id }}" {{ $id === $corporationId ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
        @if($card['with_us_since'])
            <div class="card-body py-2">
                <span class="mc-since">
                    <i class="fas fa-calendar-check"></i>
                    {{ trans('hr-manager::my-corp.with_us_since', ['date' => $card['with_us_since']->format('j F Y')]) }}
                    &middot; {{ trans('hr-manager::my-corp.days_total', ['n' => number_format($allTime['days_in_corp'])]) }}
                </span>
            </div>
        @endif
    </div>

    {{-- Message from HR --}}
    @if($message !== '' || $canEditMessage)
        @include('hr-manager::my-corp.partials._message')
    @endif

    {{-- Surveys --}}
    @if(!empty($surveyList))
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-poll"></i> {{ trans('hr-manager::my-corp.surveys_title') }}</h3>
            </div>
            <div class="card-body p-0">
                @foreach($surveyList as $entry)
                    @php
                        $s = $entry['survey'];
                        $link = route('hr-manager.my-corp.survey', $s->id);
                    @endphp
                    <div class="mc-survey-row">
                        <div>
                            <strong>{{ $s->title }}</strong>
                            @if($entry['phase'] === 'open')
                                <span class="badge badge-success ml-1">{{ trans('hr-manager::my-corp.survey_open') }}</span>
                                @if($s->closes_at)
                                    <small class="text-muted ml-1">{{ trans('hr-manager::my-corp.survey_closes', ['date' => $s->closes_at->format('j M H:i')]) }}</small>
                                @endif
                            @elseif($entry['phase'] === 'closing')
                                <span class="badge badge-warning ml-1">{{ trans('hr-manager::my-corp.survey_closing') }}</span>
                            @else
                                <span class="badge badge-secondary ml-1">{{ trans('hr-manager::my-corp.survey_closed') }}</span>
                            @endif
                        </div>
                        <div>
                            @if($entry['phase'] === 'closed')
                                <a href="{{ $link }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.survey_see_results') }}</a>
                            @elseif($entry['answered'] && $s->anonymous)
                                <span class="text-success"><i class="fas fa-check"></i> {{ trans('hr-manager::my-corp.survey_answered') }}</span>
                            @elseif($entry['answered'])
                                <a href="{{ $link }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.survey_change') }}</a>
                            @elseif($entry['phase'] === 'open')
                                <a href="{{ $link }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.survey_answer') }}</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- The year card --}}
    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h3 class="card-title mb-0"><i class="fas fa-star"></i> {{ trans('hr-manager::my-corp.year_title', ['year' => $year, 'corp' => $corpName]) }}</h3>
            @if(count($years) > 1)
                <div class="btn-group btn-group-sm">
                    @foreach($years as $y)
                        <a href="{{ route('hr-manager.my-corp.index', ['corp' => $corporationId, 'year' => $y]) }}"
                           class="btn {{ $y === $year ? 'btn-hr-primary' : 'btn-hr-secondary' }}">{{ $y }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="card-body">
            @if(!$card['has_any'] && $card['days_in_corp'] === 0)
                <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.year_nothing', ['year' => $year]) }}</p>
            @else
                @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $card])

                <div class="row mt-3">
                    <div class="col-md-6">
                        <ul class="mc-highlights">
                            @foreach(['kills', 'pve_isk', 'mined_m3'] as $field)
                                @if(!empty($card['best'][$field]))
                                    @php
                                        $b = $card['best'][$field];
                                        $shown = $field === 'kills' ? number_format($b['value']) : ($field === 'pve_isk' ? \HrManager\Support\Figures::isk($b['value']) : \HrManager\Support\Figures::m3($b['value']));
                                    @endphp
                                    <li>
                                        <span class="mc-hl-label">{{ trans('hr-manager::my-corp.best_' . $field) }}</span>
                                        <span class="mc-hl-value">{{ $b['month']->format('F') }}, {{ $shown }}</span>
                                    </li>
                                @endif
                            @endforeach
                            @foreach(['biggest_kill', 'worst_loss'] as $key)
                                @if(!empty($card[$key]))
                                    @php $k = $card[$key]; @endphp
                                    <li>
                                        <span class="mc-hl-label">{{ trans('hr-manager::my-corp.' . $key) }}</span>
                                        <span class="mc-hl-value">
                                            <img src="https://images.evetech.net/types/{{ $k['type_id'] }}/icon?size=32" alt="" class="mc-type-icon">
                                            {{ $typeNames[$k['type_id']] ?? ('#' . $k['type_id']) }}
                                            <small class="text-muted">
                                                {{ $systemNames[$k['system_id']] ?? '' }},
                                                {{ \Carbon\Carbon::parse($k['at'])->format('j M') }},
                                                {{ trans('hr-manager::my-corp.hull_value', ['isk' => \HrManager\Support\Figures::isk($k['value'])]) }}
                                            </small>
                                        </span>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul class="mc-highlights">
                            @if(!empty($card['pve_systems']))
                                <li>
                                    <span class="mc-hl-label">{{ trans('hr-manager::my-corp.ratted_most') }}</span>
                                    <span class="mc-hl-value">
                                        @foreach($card['pve_systems'] as $system => $isk)
                                            {{ $systemNames[$system] ?? ('#' . $system) }} <small class="text-muted">({{ \HrManager\Support\Figures::isk($isk) }})</small>{{ $loop->last ? '' : ',' }}
                                        @endforeach
                                    </span>
                                </li>
                            @endif
                            @if(!empty($card['mining_systems']))
                                <li>
                                    <span class="mc-hl-label">{{ trans('hr-manager::my-corp.mined_most') }}</span>
                                    <span class="mc-hl-value">
                                        @foreach($card['mining_systems'] as $system => $m3)
                                            {{ $systemNames[$system] ?? ('#' . $system) }} <small class="text-muted">({{ \HrManager\Support\Figures::m3($m3) }})</small>{{ $loop->last ? '' : ',' }}
                                        @endforeach
                                    </span>
                                </li>
                            @endif
                            @if($card['anniversary'])
                                <li>
                                    <span class="mc-hl-label"><i class="fas fa-birthday-cake"></i></span>
                                    <span class="mc-hl-value">{{ trans_choice('hr-manager::my-corp.anniversary', $card['anniversary'], ['n' => $card['anniversary']]) }}</span>
                                </li>
                            @endif
                            @if(!empty($card['joined_this_year']))
                                <li>
                                    <span class="mc-hl-label">{{ trans('hr-manager::my-corp.joined_this_year') }}</span>
                                    <span class="mc-hl-value">
                                        @foreach($card['joined_this_year'] as $j)
                                            {{ trans('hr-manager::my-corp.joined_on', ['name' => $j['name'], 'date' => $j['at']->format('j M')]) }}{{ $loop->last ? '' : ',' }}
                                        @endforeach
                                    </span>
                                </li>
                            @endif
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Month by month --}}
    @include('hr-manager::my-corp.partials._chart')

    <div class="row">
        <div class="col-lg-7">
            @include('hr-manager::my-corp.partials._timeline')
        </div>
        <div class="col-lg-5">
            @include('hr-manager::my-corp.partials._characters')
        </div>
    </div>

    {{-- Where the figures come from --}}
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::my-corp.coverage_title') }}</h3>
        </div>
        <div class="card-body">
            @php
                $cov = array_filter([
                    !empty($coverage['killmails']) ? trans('hr-manager::my-corp.coverage_killmails', ['date' => \Carbon\Carbon::parse($coverage['killmails'])->format('j M Y')]) : null,
                    !empty($coverage['wallet']) ? trans('hr-manager::my-corp.coverage_wallet', ['date' => \Carbon\Carbon::parse($coverage['wallet'])->format('j M Y')]) : null,
                    !empty($coverage['mining']) ? trans('hr-manager::my-corp.coverage_mining', ['date' => \Carbon\Carbon::parse($coverage['mining'])->format('j M Y')]) : null,
                ]);
            @endphp
            @if(empty($allTime['computed_at']) && empty($coverage))
                <p class="mb-2">{{ trans('hr-manager::my-corp.not_built_yet') }}</p>
            @elseif(empty($cov))
                <p class="mb-2">{{ trans('hr-manager::my-corp.coverage_none') }}</p>
            @else
                <p class="mb-2">{{ implode(' · ', $cov) }}.</p>
            @endif
            <p class="text-muted small mb-1">{{ trans('hr-manager::my-corp.coverage_note') }}</p>
            @if(!empty($allTime['computed_at']))
                <p class="text-muted small mb-0">{{ trans('hr-manager::my-corp.updated', ['when' => \Carbon\Carbon::parse($allTime['computed_at'])->diffForHumans()]) }}</p>
            @endif
        </div>
    </div>
@endif

</div>
@endsection
