@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::surveys.results_title') . ': ' . $survey->title)
@section('page_header', trans('hr-manager::surveys.results_title'))

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/hr-manager/css/hr-manager.css') }}?v=1.0.8">
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
@php
    $phase = $survey->phase();
    $tally = $results['tally'];
    $respondents = $results['respondents'];
    $numbers = $results['numbers'];
@endphp
<div class="hr-manager-wrapper my-corp">

    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap: 6px;">
        <a href="{{ route('hr-manager.surveys.index') }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-arrow-left"></i> {{ trans('hr-manager::surveys.back') }}</a>
        <div class="d-flex flex-wrap" style="gap: 6px;">
            <a href="{{ route('hr-manager.surveys.edit', $survey->id) }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-pen"></i> {{ trans('hr-manager::surveys.edit') }}</a>
            <a href="{{ route('hr-manager.surveys.export', $survey->id) }}" class="btn btn-sm btn-hr-primary"><i class="fas fa-file-csv"></i> {{ trans('hr-manager::surveys.export') }}</a>
            @if(!$survey->isClosed())
                <form method="POST" action="{{ route('hr-manager.surveys.close', $survey->id) }}" onsubmit="return confirm(@js(trans('hr-manager::surveys.close_confirm')));">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-stop"></i> {{ trans('hr-manager::surveys.close') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card card-dark card-gradient-header">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h3 class="card-title mb-0"><i class="fas fa-poll"></i> {{ $survey->title }}</h3>
            <span class="badge badge-info">{{ trans('hr-manager::surveys.phase_' . $phase) }}</span>
        </div>
        <div class="card-body">
            <p class="mb-1">
                <strong>{{ $results['roster'] > 0 ? trans('hr-manager::surveys.turnout', ['n' => $respondents, 'roster' => $results['roster']]) : trans('hr-manager::surveys.turnout_plain', ['n' => $respondents]) }}</strong>
                &middot; {{ $corporationName }}
            </p>
            @if($survey->anonymous)
                <p class="text-muted small mb-1"><i class="fas fa-user-secret"></i> {{ trans('hr-manager::surveys.anonymous_results') }}</p>
            @endif
            @if(!$survey->isClosed())
                <p class="text-muted small mb-0">{{ trans('hr-manager::surveys.still_open') }}</p>
            @endif
        </div>
    </div>

    @if($numbers)
        @include('hr-manager::my-corp.partials._corp_numbers', ['frozen' => $survey->isClosed() && !empty($survey->numbers_snapshot)])
    @endif

    <div class="card card-dark">
        <div class="card-body">
            @if($respondents === 0)
                <p class="text-muted mb-0">{{ trans('hr-manager::surveys.no_answers_yet') }}</p>
            @else
                @foreach($results['questions'] as $q)
                    @php $entry = $tally[(string) $q->id] ?? null; @endphp
                    @if($q->type === 'section')
                        <div class="mc-section">
                            <h5>{{ $q->prompt }}</h5>
                        </div>
                    @elseif($entry)
                        <div class="mc-question">
                            @if($q->isChoice())
                                @include('hr-manager::surveys.partials._choice_result', ['q' => $q, 'entry' => $entry, 'respondents' => $respondents])
                                <small class="text-muted">{{ trans('hr-manager::surveys.answered_by', ['n' => $entry['answered']]) }}</small>
                            @elseif($q->type === 'rating')
                                <span class="mc-prompt">{{ $q->prompt }}</span>
                                <p class="mb-1">
                                    {{ $entry['average'] !== null ? trans('hr-manager::surveys.average', ['avg' => number_format($entry['average'], 2)]) : '' }}
                                    <small class="text-muted">&middot; {{ trans('hr-manager::surveys.answered_by', ['n' => $entry['answered']]) }}</small>
                                </p>
                                @php $topVotes = max(array_values($entry['distribution']) ?: [0]); @endphp
                                @foreach($entry['distribution'] as $score => $votes)
                                    <div class="mc-result-line">
                                        <span>{{ $score }}</span>
                                        <div class="mc-result-bar"><span style="width: {{ $topVotes > 0 ? round($votes / $topVotes * 100) : 0 }}%"></span></div>
                                        <span class="text-right">{{ $votes }}</span>
                                    </div>
                                @endforeach
                            @else
                                <span class="mc-prompt">{{ $q->prompt }}</span>
                                <small class="text-muted d-block mb-2">{{ trans('hr-manager::surveys.answered_by', ['n' => $entry['answered']]) }}</small>
                                @forelse($entry['texts'] as $text)
                                    <div class="mc-text-answer">
                                        @if($text['author'])
                                            <strong>{{ $text['author'] }}:</strong>
                                        @endif
                                        {{ $text['text'] }}
                                    </div>
                                @empty
                                    <p class="text-muted small mb-0">{{ trans('hr-manager::surveys.no_text') }}</p>
                                @endforelse
                            @endif
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    </div>

</div>
@endsection
