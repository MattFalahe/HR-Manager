{{-- The form first: most people come here to send one. --}}
@php
    $reportErrors = session('report_errors', []);
    $pickedKind = old('kind');
    $problem = fn (string $field) => isset($reportErrors[$field])
        ? trans('hr-manager::reports.' . $reportErrors[$field], ['n' => $field === 'body' ? \HrManager\Services\ReportService::MAX_BODY : \HrManager\Services\ReportService::MAX_SUBJECT])
        : null;
@endphp
<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="mc-head">
            <h4><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::reports.send_title') }}</h4>
        </div>
        <form method="POST" action="{{ route('hr-manager.my-corp.reports.send') }}" class="mc-panel" id="mc-report-form">
            @csrf
            <input type="hidden" name="corporation_id" value="{{ $corporationId }}">

            <fieldset class="form-group">
                <legend class="mc-legend">{{ trans('hr-manager::reports.what_kind') }}</legend>
                @foreach(\HrManager\Models\Report::KINDS as $k)
                    <label class="mc-kind">
                        <input type="radio" name="kind" value="{{ $k }}" required {{ $pickedKind === $k ? 'checked' : '' }}>
                        <span>
                            <strong>{{ trans('hr-manager::reports.kind_' . $k) }}</strong>
                            <small>{{ trans('hr-manager::reports.' . $k . '_help') }}</small>
                        </span>
                    </label>
                @endforeach
                @if($problem('kind'))
                    <div class="mc-error">{{ $problem('kind') }}</div>
                @endif
            </fieldset>

            <div class="form-group">
                <label for="mc-report-subject">{{ trans('hr-manager::reports.subject') }}</label>
                <input type="text" id="mc-report-subject" name="subject" class="form-control" required maxlength="{{ \HrManager\Services\ReportService::MAX_SUBJECT }}" value="{{ old('subject') }}">
                @if($problem('subject'))
                    <div class="mc-error">{{ $problem('subject') }}</div>
                @endif
            </div>

            <div class="form-group" id="mc-report-about">
                <label for="mc-report-who">{{ trans('hr-manager::reports.about_field') }}</label>
                <input type="text" id="mc-report-who" name="about" class="form-control" maxlength="{{ \HrManager\Services\ReportService::MAX_SUBJECT }}" value="{{ old('about') }}">
                <small class="text-muted">{{ trans('hr-manager::reports.about_help') }}</small>
                @if($problem('about'))
                    <div class="mc-error">{{ $problem('about') }}</div>
                @endif
            </div>

            <div class="form-group">
                <label for="mc-report-body">{{ trans('hr-manager::reports.body') }}</label>
                <textarea id="mc-report-body" name="body" class="form-control" rows="6" required maxlength="{{ \HrManager\Services\ReportService::MAX_BODY }}">{{ old('body') }}</textarea>
                <small class="text-muted">{{ trans('hr-manager::reports.body_help') }}</small>
                @if($problem('body'))
                    <div class="mc-error">{{ $problem('body') }}</div>
                @endif
            </div>

            <p class="text-muted small"><i class="fas fa-user"></i> {{ trans('hr-manager::reports.named_note') }}</p>
            <button type="submit" class="btn btn-hr-primary"><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::reports.send') }}</button>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="mc-head">
            <h4><i class="fas fa-inbox"></i> {{ trans('hr-manager::reports.yours') }}</h4>
        </div>
        @if($ownReports->isEmpty())
            <p class="text-muted">{{ trans('hr-manager::reports.yours_none') }}</p>
        @endif
        @foreach($ownReports as $r)
            <div class="mc-panel mc-survey-row">
                <div>
                    <a href="{{ route('hr-manager.my-corp.report', $r->id) }}"><strong>{{ $r->subject }}</strong></a>
                    @if($r->member_unread)
                        <span class="badge badge-danger ml-1">{{ trans('hr-manager::reports.new_answer') }}</span>
                    @endif
                    <small class="text-muted d-block">{{ trans('hr-manager::reports.kind_' . $r->kind) }} &middot; {{ $r->created_at->format('j M Y') }}</small>
                </div>
                @include('hr-manager::reports.partials._status', ['status' => $r->status])
            </div>
        @endforeach
    </div>
</div>

@push('javascript')
<script>
    // Who it is about only matters for an incident. Without scripts it stays visible.
    (function () {
        var form = document.getElementById('mc-report-form');
        var about = document.getElementById('mc-report-about');
        if (!form || !about) { return; }
        function show() {
            var picked = form.querySelector('input[name="kind"]:checked');
            about.style.display = picked && picked.value === 'incident' ? '' : 'none';
        }
        form.addEventListener('change', show);
        show();
    })();
</script>
@endpush
