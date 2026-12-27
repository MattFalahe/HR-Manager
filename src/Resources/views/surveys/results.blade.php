@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::surveys.results_title') . ': ' . $survey->title)
@section('page_header', trans('hr-manager::surveys.results_title'))

@push('head')
@include('hr-manager::partials._stylesheet')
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
            <a href="{{ route('hr-manager.surveys.edit', $survey->id) }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-list-ol"></i> {{ trans('hr-manager::surveys.look') }}</a>
            @if(!$results['counts_only'])
                <a href="{{ route('hr-manager.surveys.export', $survey->id) }}" class="btn btn-sm btn-hr-primary"><i class="fas fa-file-csv"></i> {{ trans('hr-manager::surveys.export') }}</a>
            @endif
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
            @if($results['dropped'] > 0)
                <p class="small mb-1"><i class="fas fa-user-minus"></i> {{ trans_choice('hr-manager::surveys.dropped', $results['dropped'], ['n' => $results['dropped']]) }}</p>
            @endif
            @if($survey->anonymous && !$results['counts_only'])
                <p class="text-muted small mb-1"><i class="fas fa-user-secret"></i> {{ trans('hr-manager::surveys.anonymous_results') }}</p>
            @endif
            @if($results['votes'])
                @include('hr-manager::surveys.partials._vote_note', ['votes' => $results['votes']])
            @endif
            @php $newNames = array_values(array_filter($results['authors'], fn ($name) => $results['newcomers'][$name] ?? false)); @endphp
            @if($newNames)
                <p class="small mb-1"><i class="fas fa-seedling"></i> {{ trans_choice('hr-manager::surveys.new_voices', count($newNames), ['total' => count($results['authors']), 'months' => \HrManager\Services\VoteValueService::NEW_FOR_MONTHS, 'names' => implode(', ', $newNames)]) }}</p>
            @endif
            @if(!$survey->isClosed())
                <p class="text-muted small mb-0">{{ trans($results['counts_only'] ? 'hr-manager::surveys.still_open_anonymous' : 'hr-manager::surveys.still_open') }}</p>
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
                                    @if(isset($entry['weighted']['average']))
                                        &middot; <strong>{{ trans('hr-manager::surveys.average_votes', ['avg' => number_format($entry['weighted']['average'], 1)]) }}</strong>
                                    @endif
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
                                            @if($results['newcomers'][$text['author']] ?? false)<span class="badge badge-info" title="{{ trans('hr-manager::surveys.new_member_title', ['n' => \HrManager\Services\VoteValueService::NEW_FOR_MONTHS]) }}">{{ trans('hr-manager::surveys.new_member') }}</span>
                                            @endif
                                        @endif
                                        <span>{{ $text['text'] }}</span>
                                    </div>
                                @empty
                                    <p class="text-muted small mb-0">{{ trans($results['counts_only'] && $entry['answered'] > 0 ? 'hr-manager::surveys.texts_wait' : 'hr-manager::surveys.no_text') }}</p>
                                @endforelse
                            @endif
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    </div>

    @if(!empty($results['votes']['values']))
        <div class="card card-dark">
            <div class="card-body">
                <details class="mc-panel">
                    <summary><strong><i class="fas fa-balance-scale"></i> {{ trans('hr-manager::surveys.votes_each') }}</strong></summary>
                    @php
                        $each = array_map(null, $results['authors'], $results['votes']['values']);
                        usort($each, fn ($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
                    @endphp
                    <ul class="mb-0 mt-2">
                        @foreach($each as [$name, $value])
                            <li>
                                {{ $name }}: <strong>{{ \HrManager\Services\VoteValueService::say($value) }}</strong>
                                @if($results['newcomers'][$name] ?? false)<span class="badge badge-info" title="{{ trans('hr-manager::surveys.new_member_title', ['n' => \HrManager\Services\VoteValueService::NEW_FOR_MONTHS]) }}">{{ trans('hr-manager::surveys.new_member') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            </div>
        </div>
    @endif

    @if(!empty($results['left']))
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-minus"></i> {{ trans('hr-manager::surveys.left_title') }} <span class="badge badge-secondary ml-1">{{ count($results['left']) }}</span></h3>
            </div>
            <div class="card-body">
                <p class="text-muted">{{ trans($survey->isClosed() ? 'hr-manager::surveys.left_intro_closed' : 'hr-manager::surveys.left_intro_open') }}</p>
                @foreach($results['left'] as $gone)
                    @php $given = $gone['response']; @endphp
                    <details class="mc-panel mc-left">
                        <summary>
                            <strong>{{ $gone['author'] }}</strong>
                            @if($results['newcomers'][$gone['author']] ?? false)<span class="badge badge-info" title="{{ trans('hr-manager::surveys.new_member_title', ['n' => \HrManager\Services\VoteValueService::NEW_FOR_MONTHS]) }}">{{ trans('hr-manager::surveys.new_member') }}</span>
                            @endif
                            @if($given->submitted_at)
                                <small class="text-muted">{{ trans('hr-manager::surveys.left_answered_on', ['date' => ($given->changed_at ?? $given->submitted_at)->format('j M Y')]) }}</small>
                            @endif
                        </summary>
                        @foreach($results['questions'] as $q)
                            @php $value = $given->answers[(string) $q->id] ?? null; @endphp
                            @if($q->takesAnswer() && $value !== null)
                                <div class="mc-question">
                                    <span class="mc-prompt">{{ $q->prompt }}</span>
                                    <div class="mc-text-answer"><span>{{ is_array($value) ? implode(', ', $value) : ($q->type === 'rating' ? $value . ' / 5' : $value) }}</span></div>
                                </div>
                            @endif
                        @endforeach
                        @if(in_array($given->user_id, $records, true))
                            <a href="{{ route('hr-manager.former-members.show', 'user:' . $given->user_id) }}" class="btn btn-sm btn-hr-secondary mt-2"><i class="fas fa-archive"></i> {{ trans('hr-manager::surveys.left_record') }}</a>
                        @endif
                    </details>
                @endforeach
            </div>
        </div>
    @endif

    @include('hr-manager::partials._timeline', ['timelineOf' => 'survey'])
</div>
@if($phase === 'open' || $phase === 'closing')
    @push('javascript')
    <script>
        // Keeps the counts live, but not under somebody who is reading an answer.
        setInterval(function () {
            if (!document.hidden && !document.querySelector('.mc-left[open]')) {
                window.location.reload();
            }
        }, 60000);
    </script>
    @endpush
@endif
@endsection
