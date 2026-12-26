@extends('web::layouts.grids.12')

@section('title', $survey->title)
@section('page_header', trans('hr-manager::my-corp.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
@php
    $surveyErrors = session('survey_errors', []);
    $canEdit = $phase === 'open' && (!$answered || !$survey->anonymous);
    $given = function (string $id) use ($ownAnswers) {
        $old = old('answers.' . $id);
        if ($old !== null) {
            return $old;
        }

        return $ownAnswers[$id] ?? null;
    };
@endphp
<div class="hr-manager-wrapper my-corp">

    <div class="mb-2">
        <a href="{{ route('hr-manager.my-corp.index', ['corp' => $survey->corporation_id, 'tab' => 'surveys']) }}" class="btn btn-sm btn-hr-secondary">
            <i class="fas fa-arrow-left"></i> {{ trans('hr-manager::my-corp.survey_back') }}
        </a>
    </div>

    <div class="card card-dark card-gradient-header">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-poll"></i> {{ $survey->title }}</h3>
        </div>
        <div class="card-body">
            @if($survey->intro)
                <p>{!! nl2br(e($survey->intro)) !!}</p>
            @endif
            <p class="mb-1">
                <i class="fas {{ $survey->anonymous ? 'fa-user-secret' : 'fa-user' }}"></i>
                {{ trans($survey->anonymous ? 'hr-manager::my-corp.anonymous_notice' : 'hr-manager::my-corp.named_notice') }}
            </p>
            @if($survey->isWeighted() && $phase !== 'closed')
                <p class="mb-1">
                    <i class="fas fa-balance-scale"></i>
                    {{ trans('hr-manager::my-corp.votes_' . $survey->voteKind()) }}
                    @if($altDays !== null)
                        {{ trans_choice('hr-manager::my-corp.votes_alts', $altDays) }}
                    @endif
                    @if($altsTooNew > 0)
                        {{ trans_choice('hr-manager::my-corp.votes_alts_new', $altsTooNew) }}
                    @endif
                    @if($voteValue !== null)
                        <strong>{{ trans('hr-manager::my-corp.votes_yours', ['n' => \HrManager\Services\VoteValueService::say($voteValue)]) }}</strong>
                    @endif
                    @if($survey->anonymous)
                        {{ trans('hr-manager::my-corp.votes_anonymous') }}
                    @endif
                </p>
            @endif
            <p class="text-muted small mb-0">
                @if($phase === 'scheduled')
                    {{ trans('hr-manager::my-corp.opens_at', ['date' => $survey->opens_at->format('j F Y H:i')]) }}
                @elseif($phase === 'open' && $survey->closes_at)
                    {{ trans('hr-manager::my-corp.closes_at', ['date' => $survey->closes_at->format('j F Y H:i')]) }}
                @elseif($phase === 'closing')
                    {{ trans('hr-manager::my-corp.closing_notice') }}
                @elseif($phase === 'closed')
                    {{ trans('hr-manager::my-corp.closed_notice') }}
                @endif
            </p>
        </div>
    </div>

    @if($personal)
        {{-- Two figures need less room than the corporation's whole year. --}}
        @php [$corpWide, $ownWide] = !$numbers ? ['', 'col-12'] : (isset($numbers['totals']['isk_in']) ? ['col-xl-7', 'col-xl-5'] : ['col-xl-4', 'col-xl-8']); @endphp
        <div class="row">
            @if($numbers)
                <div class="{{ $corpWide }}">
                    @include('hr-manager::my-corp.partials._corp_numbers', ['frozen' => $survey->isClosed() && !empty($survey->numbers_snapshot)])
                </div>
            @endif
            <div class="{{ $ownWide }}">
                <div class="card card-dark">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 class="card-title mb-0"><i class="fas fa-star"></i> {{ trans('hr-manager::my-corp.your_year', ['year' => $survey->numbers_year]) }}</h3>
                        <a href="{{ route('hr-manager.my-corp.index', ['corp' => $survey->corporation_id, 'tab' => 'year', 'year' => $survey->numbers_year]) }}" class="small">{{ trans('hr-manager::my-corp.your_year_link') }}</a>
                    </div>
                    <div class="card-body">
                        @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $personal])
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($shared)
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-chart-pie"></i> {{ trans('hr-manager::my-corp.shared_results') }}</h3>
            </div>
            <div class="card-body">
                <p>{{ trans_choice('hr-manager::my-corp.shared_count', (int) $shared['respondents'], ['n' => $shared['respondents']]) }}</p>
                @if($shared['votes'])
                    @include('hr-manager::surveys.partials._vote_note', ['votes' => $shared['votes']])
                @endif
                @foreach($questions as $q)
                    @if($q->isChoice() && isset($shared['tally'][(string) $q->id]))
                        @include('hr-manager::surveys.partials._choice_result', ['q' => $q, 'entry' => $shared['tally'][(string) $q->id], 'respondents' => $shared['respondents']])
                    @endif
                @endforeach
                <p class="text-muted small mb-0">{{ trans('hr-manager::my-corp.shared_note') }}</p>
            </div>
        </div>
    @endif

    @if($answered && $survey->anonymous && $phase !== 'closed')
        <div class="card card-dark">
            <div class="card-body">
                <p class="mb-0 text-success"><i class="fas fa-check-circle"></i> {{ trans('hr-manager::my-corp.answered_anonymous') }}</p>
            </div>
        </div>
    @elseif($canEdit)
        <form method="POST" action="{{ route('hr-manager.my-corp.survey.submit', $survey->id) }}">
            @csrf
            <div class="card card-dark">
                <div class="card-body">
                    @foreach($questions as $q)
                        @php
                            $qid = (string) $q->id;
                            $value = $given($qid);
                            $inputName = 'answers[' . $qid . ']';
                        @endphp
                        @if($q->type === 'section')
                            <div class="mc-section">
                                <h5>{{ $q->prompt }}</h5>
                                @if($q->help)
                                    <div class="mc-help">{{ $q->help }}</div>
                                @endif
                            </div>
                        @else
                            <div class="mc-question">
                                <label class="mc-prompt" for="q{{ $qid }}">
                                    {{ $q->prompt }}
                                    <small class="text-muted font-weight-normal">({{ trans($q->required ? 'hr-manager::my-corp.required' : 'hr-manager::my-corp.optional') }})</small>
                                </label>
                                @if($q->help)
                                    <div class="mc-help">{{ $q->help }}</div>
                                @endif

                                @if($q->type === 'multi')
                                    <div class="mc-choices">
                                        @foreach((array) $q->options as $i => $option)
                                            <div class="custom-control custom-checkbox">
                                                <input type="checkbox" class="custom-control-input" id="q{{ $qid }}_{{ $i }}" name="{{ $inputName }}[]" value="{{ $option }}"
                                                       {{ in_array($option, (array) $value, true) ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="q{{ $qid }}_{{ $i }}">{{ $option }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                @elseif($q->type === 'single')
                                    <div class="mc-choices">
                                        @foreach((array) $q->options as $i => $option)
                                            <div class="custom-control custom-radio">
                                                <input type="radio" class="custom-control-input" id="q{{ $qid }}_{{ $i }}" name="{{ $inputName }}" value="{{ $option }}"
                                                       {{ $value === $option ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="q{{ $qid }}_{{ $i }}">{{ $option }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                @elseif($q->type === 'rating')
                                    <div class="mc-rating">
                                        <small class="text-muted">{{ trans('hr-manager::my-corp.rating_low') }}</small>
                                        @for($n = 1; $n <= 5; $n++)
                                            <div class="custom-control custom-radio custom-control-inline mr-0">
                                                <input type="radio" class="custom-control-input" id="q{{ $qid }}_{{ $n }}" name="{{ $inputName }}" value="{{ $n }}"
                                                       {{ (string) $value === (string) $n ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="q{{ $qid }}_{{ $n }}">{{ $n }}</label>
                                            </div>
                                        @endfor
                                        <small class="text-muted">{{ trans('hr-manager::my-corp.rating_high') }}</small>
                                    </div>
                                @elseif($q->type === 'short')
                                    <input type="text" id="q{{ $qid }}" name="{{ $inputName }}" class="form-control" maxlength="300" value="{{ is_string($value) ? $value : '' }}">
                                @else
                                    <textarea id="q{{ $qid }}" name="{{ $inputName }}" class="form-control" rows="3" maxlength="4000">{{ is_string($value) ? $value : '' }}</textarea>
                                @endif

                                @if(isset($surveyErrors[$qid]))
                                    <div class="mc-error"><i class="fas fa-exclamation-circle"></i> {{ $surveyErrors[$qid] }}</div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-hr-primary">
                        <i class="fas fa-paper-plane"></i> {{ trans($answered ? 'hr-manager::my-corp.save_changes' : 'hr-manager::my-corp.send') }}
                    </button>
                </div>
            </div>
        </form>
    @endif

    @include('hr-manager::my-corp.partials._footer')
</div>
@endsection
