@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::my-corp.title'))
@section('page_header', trans('hr-manager::my-corp.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    <div class="mb-2">
        <a href="{{ route('hr-manager.my-corp.index', ['corp' => $report->corporation_id, 'tab' => 'reports']) }}" class="btn btn-sm btn-hr-secondary">
            <i class="fas fa-arrow-left"></i> {{ trans('hr-manager::reports.member_back') }}
        </a>
    </div>

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0">
                <i class="fas {{ $report->isIncident() ? 'fa-user-shield' : 'fa-wrench' }}"></i> {{ $report->subject }}
            </h3>
            @include('hr-manager::reports.partials._status', ['status' => $report->status])
        </div>
        <div class="card-body">
            <p class="text-muted">
                {{ $corporationName }} &middot; {{ trans('hr-manager::reports.kind_' . $report->kind) }}
                &middot; {{ trans('hr-manager::reports.sent_on', ['date' => $report->created_at->format('j F Y H:i')]) }}
            </p>

            @include('hr-manager::reports.partials._thread')

            @if($report->isClosed())
                <p class="text-muted mt-3 mb-0"><i class="fas fa-lock"></i> {{ trans('hr-manager::reports.closed_note') }}</p>
            @else
                <form method="POST" action="{{ route('hr-manager.my-corp.report.add', $report->id) }}" class="mt-4">
                    @csrf
                    <div class="form-group">
                        <label for="report-more">{{ trans('hr-manager::reports.add') }}</label>
                        <textarea id="report-more" name="body" class="form-control" rows="4" required maxlength="{{ \HrManager\Services\ReportService::MAX_BODY }}">{{ old('body') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-hr-primary"><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::reports.add_send') }}</button>
                </form>
            @endif
        </div>
    </div>

    @include('hr-manager::my-corp.partials._footer')
</div>
@endsection
