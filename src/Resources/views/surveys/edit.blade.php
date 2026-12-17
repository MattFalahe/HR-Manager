@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::surveys.edit_title'))
@section('page_header', trans('hr-manager::surveys.edit_title'))

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/hr-manager/css/hr-manager.css') }}?v=1.0.8">
<style>
    .hr-manager-wrapper .q-row { border-left: 3px solid #667eea; }
    .hr-manager-wrapper .q-row[data-type="section"] { border-left-color: #ffc107; }
    .hr-manager-wrapper .q-row .q-tools { white-space: nowrap; }
    .hr-manager-wrapper .q-locked { padding: 8px 0; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .q-locked:last-child { border-bottom: none; }
</style>
@endpush

@section('full')
@php
    $phase = $survey->phase();
    $typeLabels = [];
    foreach (\HrManager\Models\SurveyQuestion::TYPES as $type) {
        $typeLabels[$type] = trans('hr-manager::surveys.type_' . $type);
    }
    if (old('questions_sent')) {
        $rows = array_values((array) old('questions', []));
    } else {
        $rows = $questions->map(fn ($q) => [
            'type'     => $q->type,
            'prompt'   => $q->prompt,
            'help'     => $q->help,
            'options'  => implode("\n", (array) $q->options),
            'required' => $q->required,
        ])->all();
    }
    $dateValue = fn ($field) => old($field, $survey->{$field} ? $survey->{$field}->format('Y-m-d\TH:i') : '');
@endphp
<div class="hr-manager-wrapper">

    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
        <a href="{{ route('hr-manager.surveys.index') }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-arrow-left"></i> {{ trans('hr-manager::surveys.back') }}</a>
        <div class="d-flex flex-wrap" style="gap: 6px;">
            @if($survey->isDraft())
                <form method="POST" action="{{ route('hr-manager.surveys.open', $survey->id) }}" onsubmit="return confirm(@js(trans('hr-manager::surveys.open_confirm')));">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-play"></i> {{ trans('hr-manager::surveys.open') }}</button>
                </form>
            @else
                <a href="{{ route('hr-manager.surveys.results', $survey->id) }}" class="btn btn-sm btn-hr-primary"><i class="fas fa-chart-bar"></i> {{ trans('hr-manager::surveys.results') }}</a>
                @if(!$survey->isClosed())
                    <form method="POST" action="{{ route('hr-manager.surveys.close', $survey->id) }}" onsubmit="return confirm(@js(trans('hr-manager::surveys.close_confirm')));">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-stop"></i> {{ trans('hr-manager::surveys.close') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <form id="survey-form" method="POST" action="{{ route('hr-manager.surveys.update', $survey->id) }}">
        @csrf

        <div class="card card-dark">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h3 class="card-title mb-0"><i class="fas fa-poll"></i> {{ $survey->title }}</h3>
                <span class="badge badge-info">{{ trans('hr-manager::surveys.phase_' . $phase) }}</span>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label for="s-title">{{ trans('hr-manager::surveys.survey_title') }}</label>
                        <input id="s-title" type="text" name="title" maxlength="150" required class="form-control" value="{{ old('title', $survey->title) }}">
                    </div>
                    <div class="form-group col-md-4">
                        <label for="s-corp">{{ trans('hr-manager::surveys.corporation') }}</label>
                        @if($survey->isDraft())
                            <select id="s-corp" name="corporation_id" class="form-control">
                                @foreach($corporations as $id => $name)
                                    <option value="{{ $id }}" {{ (int) old('corporation_id', $survey->corporation_id) === $id ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="s-corp" type="text" class="form-control" disabled value="{{ $corporations[$survey->corporation_id] ?? ('#' . $survey->corporation_id) }}">
                        @endif
                    </div>
                </div>
                <div class="form-group">
                    <label for="s-intro">{{ trans('hr-manager::surveys.survey_intro') }}</label>
                    <textarea id="s-intro" name="intro" rows="3" class="form-control">{{ old('intro', $survey->intro) }}</textarea>
                    <small class="form-text text-muted">{{ trans('hr-manager::surveys.survey_intro_help') }}</small>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="s-opens">{{ trans('hr-manager::surveys.opens_at') }}</label>
                        <input id="s-opens" type="datetime-local" name="opens_at" class="form-control" value="{{ $dateValue('opens_at') }}">
                        <small class="form-text text-muted">{{ trans('hr-manager::surveys.opens_at_help') }}</small>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="s-closes">{{ trans('hr-manager::surveys.closes_at') }}</label>
                        <input id="s-closes" type="datetime-local" name="closes_at" class="form-control" value="{{ $dateValue('closes_at') }}">
                        <small class="form-text text-muted">{{ trans('hr-manager::surveys.closes_at_help') }}</small>
                    </div>
                </div>

                <div class="custom-control custom-switch mb-1">
                    <input type="checkbox" class="custom-control-input" id="s-anon" name="anonymous" value="1"
                           {{ old('title') !== null ? (old('anonymous') ? 'checked' : '') : ($survey->anonymous ? 'checked' : '') }} {{ $locked ? 'disabled' : '' }}>
                    <label class="custom-control-label" for="s-anon">{{ trans('hr-manager::surveys.anonymous_label') }}</label>
                </div>
                <small class="form-text text-muted mb-3">
                    {{ trans('hr-manager::surveys.anonymous_help') }}
                    @if($locked)
                        <strong>{{ trans('hr-manager::surveys.anonymous_locked') }}</strong>
                    @endif
                </small>

                <div class="form-row align-items-center">
                    <div class="col-md-9">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="s-numbers" name="show_numbers" value="1"
                                   {{ old('title') !== null ? (old('show_numbers') ? 'checked' : '') : ($survey->show_numbers ? 'checked' : '') }}>
                            <label class="custom-control-label" for="s-numbers">{{ trans('hr-manager::surveys.show_numbers') }}</label>
                        </div>
                        <small class="form-text text-muted">{{ trans('hr-manager::surveys.show_numbers_help') }}</small>
                    </div>
                    <div class="form-group col-md-3 mb-0">
                        <label for="s-year" class="small mb-0">{{ trans('hr-manager::surveys.numbers_year') }}</label>
                        <input id="s-year" type="number" name="numbers_year" min="2003" max="2100" class="form-control form-control-sm"
                               value="{{ old('numbers_year', $survey->numbers_year ?? \HrManager\Services\SurveyService::reviewYear()) }}">
                    </div>
                </div>

                <div class="custom-control custom-switch mt-3">
                    <input type="checkbox" class="custom-control-input" id="s-share" name="share_results" value="1"
                           {{ old('title') !== null ? (old('share_results') ? 'checked' : '') : ($survey->share_results ? 'checked' : '') }}>
                    <label class="custom-control-label" for="s-share">{{ trans('hr-manager::surveys.share_results') }}</label>
                </div>
                <small class="form-text text-muted">{{ trans('hr-manager::surveys.share_results_help') }}</small>
            </div>
        </div>

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-list-ol"></i> {{ trans('hr-manager::surveys.questions') }}</h3>
            </div>
            <div class="card-body">
                @if($locked)
                    <p class="text-warning">{{ trans('hr-manager::surveys.questions_locked') }}</p>
                    @foreach($questions as $q)
                        <div class="q-locked">
                            <span class="badge badge-secondary">{{ $typeLabels[$q->type] ?? $q->type }}</span>
                            <strong>{{ $q->prompt }}</strong>
                            @if($q->isChoice())
                                <br><small class="text-muted">{{ implode(' · ', (array) $q->options) }}</small>
                            @endif
                        </div>
                    @endforeach
                @else
                    <input type="hidden" name="questions_sent" value="1">
                    <div id="q-list">
                        @foreach($rows as $row)
                            @include('hr-manager::surveys.partials._question_row', ['row' => $row, 'typeLabels' => $typeLabels])
                        @endforeach
                    </div>
                    <div class="d-flex flex-wrap align-items-center mt-2" style="gap: 6px;">
                        <span class="text-muted small mr-1">{{ trans('hr-manager::surveys.add_question') }}:</span>
                        @foreach($typeLabels as $type => $label)
                            <button type="button" class="btn btn-sm btn-hr-secondary q-add" data-type="{{ $type }}"><i class="fas fa-plus"></i> {{ $label }}</button>
                        @endforeach
                    </div>
                    <template id="q-template">
                        @include('hr-manager::surveys.partials._question_row', ['row' => ['type' => 'long', 'prompt' => '', 'help' => '', 'options' => '', 'required' => false], 'typeLabels' => $typeLabels])
                    </template>
                @endif
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-hr-primary"><i class="fas fa-save"></i> {{ trans('hr-manager::surveys.save') }}</button>
                @if(!$survey->isDraft())
                    <span class="text-muted small ml-2">{{ trans('hr-manager::surveys.member_link') }}: <code>{{ route('hr-manager.my-corp.survey', $survey->id) }}</code></span>
                @endif
            </div>
        </div>
    </form>
</div>
@endsection

@push('javascript')
<script>
(function () {
    var list = document.getElementById('q-list');
    if (!list) {
        return;
    }
    var template = document.getElementById('q-template');

    function sync(row) {
        var type = row.querySelector('.q-type').value;
        row.setAttribute('data-type', type);
        var choice = type === 'multi' || type === 'single';
        row.querySelector('.q-options-wrap').style.display = choice ? '' : 'none';
        row.querySelector('.q-required-wrap').style.visibility = type === 'section' ? 'hidden' : 'visible';
    }

    function wire(row) {
        row.querySelector('.q-type').addEventListener('change', function () { sync(row); });
        row.querySelector('.q-up').addEventListener('click', function () {
            if (row.previousElementSibling) { list.insertBefore(row, row.previousElementSibling); }
        });
        row.querySelector('.q-down').addEventListener('click', function () {
            if (row.nextElementSibling) { list.insertBefore(row.nextElementSibling, row); }
        });
        row.querySelector('.q-remove').addEventListener('click', function () { row.remove(); });
        sync(row);
    }

    Array.prototype.forEach.call(list.querySelectorAll('.q-row'), wire);

    Array.prototype.forEach.call(document.querySelectorAll('.q-add'), function (button) {
        button.addEventListener('click', function () {
            var row = template.content.firstElementChild.cloneNode(true);
            // Every copy of the template carries the same checkbox id, and a
            // label finds its box by id.
            var id = 'qr' + Math.random().toString(16).slice(2);
            row.querySelector('.q-required').id = id;
            row.querySelector('.q-required-wrap label').setAttribute('for', id);
            row.querySelector('.q-type').value = button.getAttribute('data-type');
            list.appendChild(row);
            wire(row);
            row.querySelector('.q-prompt').focus();
        });
    });

    // The rows can be reordered and removed, so their field names are given
    // only when the form goes, in the order they then stand.
    document.getElementById('survey-form').addEventListener('submit', function () {
        Array.prototype.forEach.call(list.querySelectorAll('.q-row'), function (row, i) {
            ['type', 'prompt', 'help', 'options', 'required'].forEach(function (field) {
                var input = row.querySelector('.q-' + field);
                if (input) {
                    input.name = 'questions[' + i + '][' + field + ']';
                }
            });
        });
    });
})();
</script>
@endpush
