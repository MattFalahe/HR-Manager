@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::reports.title'))
@section('page_header', trans('hr-manager::reports.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
@php
    $reporter = $names[$report->character_id] ?? ('User #' . $report->user_id);
@endphp
<div class="hr-manager-wrapper my-corp">
    <div class="mb-2">
        <a href="{{ route('hr-manager.reports.index') }}" class="btn btn-sm btn-hr-secondary">
            <i class="fas fa-arrow-left"></i> {{ trans('hr-manager::reports.back') }}
        </a>
    </div>

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0">
                <i class="fas {{ $report->isIncident() ? 'fa-user-shield' : 'fa-wrench' }}"></i> {{ $report->subject }}
            </h3>
            <div>
                <span class="badge {{ $report->isIncident() ? 'badge-danger' : 'badge-dark' }}">{{ trans('hr-manager::reports.kind_' . $report->kind) }}</span>
                @include('hr-manager::reports.partials._status', ['status' => $report->status])
            </div>
        </div>
        <div class="card-body">
            <p class="text-muted">
                {{ $corporationName }} &middot; {{ trans('hr-manager::reports.sent_on', ['date' => $report->created_at->format('j F Y H:i')]) }}
                @can('hr-manager.director')
                    &middot; <a href="{{ route('hr-manager.players.show', ['id' => $report->user_id, 'corporation_id' => $report->corporation_id]) }}">{{ trans('hr-manager::reports.open_player') }}</a>
                @endcan
            </p>
            @if($report->isIncident())
                <div class="mc-call warn">
                    <i class="fas fa-user-shield"></i>
                    <span class="mc-call-text">{{ trans('hr-manager::reports.incident_note') }}</span>
                </div>
            @endif

            @include('hr-manager::reports.partials._thread')

            <div class="row mt-4">
                <div class="col-lg-7 mb-4">
                    <form method="POST" action="{{ route('hr-manager.reports.write', $report->id) }}" id="report-write">
                        @csrf
                        <div class="form-group">
                            <label for="report-body">{{ trans('hr-manager::reports.write') }}</label>
                            <textarea id="report-body" name="body" class="form-control" rows="5" required maxlength="{{ \HrManager\Services\ReportService::MAX_BODY }}">{{ old('body') }}</textarea>
                        </div>
                        <fieldset class="form-group">
                            <legend class="mc-legend">{{ trans('hr-manager::reports.who_reads') }}</legend>
                            @foreach(\HrManager\Models\ReportMessage::VISIBILITIES as $who)
                                <label class="mc-kind">
                                    <input type="radio" name="visibility" value="{{ $who }}" required {{ old('visibility') === $who ? 'checked' : '' }}>
                                    <span>
                                        <strong>{{ trans('hr-manager::reports.to_' . $who, ['name' => $reporter]) }}</strong>
                                        <small>{{ trans('hr-manager::reports.to_' . $who . '_help') }}</small>
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>
                        <button type="submit" class="btn btn-hr-primary"><i class="fas fa-save"></i> {{ trans('hr-manager::reports.save') }}</button>
                    </form>
                </div>
                <div class="col-lg-5">
                    <form method="POST" action="{{ route('hr-manager.reports.status', $report->id) }}" class="mc-panel">
                        @csrf
                        <div class="form-group">
                            <label for="report-status">{{ trans('hr-manager::reports.change_status') }}</label>
                            <select id="report-status" name="status" class="form-control" required>
                                @foreach(\HrManager\Models\Report::STATUSES as $status)
                                    @if($status !== $report->status)
                                        <option value="{{ $status }}" {{ old('status', $report->status === 'closed' ? 'in_progress' : 'closed') === $status ? 'selected' : '' }}>{{ trans('hr-manager::reports.status_' . $status) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="report-why">{{ trans('hr-manager::reports.why') }}</label>
                            <textarea id="report-why" name="why" class="form-control" rows="3" required maxlength="{{ \HrManager\Services\ReportService::MAX_REASON }}">{{ old('why') }}</textarea>
                            <small class="text-muted">{{ trans('hr-manager::reports.why_help', ['name' => $reporter]) }}</small>
                        </div>
                        <button type="submit" class="btn btn-hr-secondary"><i class="fas fa-exchange-alt"></i> {{ trans('hr-manager::reports.change_status') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @can('hr-manager.admin')
            <div class="card-footer text-right">
                <form method="POST" action="{{ route('hr-manager.reports.destroy', $report->id) }}" onsubmit="return confirm(@js(trans('hr-manager::reports.delete_confirm')))">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i> {{ trans('hr-manager::reports.delete') }}</button>
                </form>
            </div>
        @endcan
    </div>

    @include('hr-manager::partials._timeline', ['timelineOf' => 'report'])
</div>
@endsection
