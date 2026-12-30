@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::reports.title'))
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
                <h4><i class="fas fa-inbox"></i> {{ trans('hr-manager::reports.intro_label') }}</h4>
                <p>
                    {{ trans('hr-manager::reports.title_help') }}
                    @if(count($kinds) === 1)
                        {{ trans('hr-manager::reports.only_note_' . $kinds[0]) }}
                    @endif
                </p>
            </div>
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0"><i class="fas fa-inbox"></i> {{ trans('hr-manager::reports.title') }}</h3>
            <form method="GET" action="{{ route('hr-manager.reports.index') }}" class="d-flex flex-wrap" style="gap: 8px;">
                @if(count($kinds) > 1)
                    <select name="kind" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="{{ trans('hr-manager::reports.what_kind') }}">
                        <option value="">{{ trans('hr-manager::reports.all_kinds') }}</option>
                        @foreach($kinds as $k)
                            <option value="{{ $k }}" {{ $kind === $k ? 'selected' : '' }}>{{ trans('hr-manager::reports.only_' . $k) }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="show" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="{{ trans('hr-manager::reports.status') }}">
                    @foreach(['open', 'closed', 'all'] as $f)
                        <option value="{{ $f }}" {{ $filter === $f ? 'selected' : '' }}>{{ trans('hr-manager::reports.show_' . $f) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="card-body">
            @if(is_array(session('own_report')))
                <div class="alert" style="background: rgba(102,126,234,0.08); border: 1px solid rgba(102,126,234,0.3); color: var(--hr-text-light);">
                    <i class="fas fa-info-circle"></i> {{ trans('hr-manager::reports.own_notice', ['subject' => session('own_report')['subject']]) }}
                    @can('hr-manager.member')
                        <a href="{{ route('hr-manager.my-corp.report', session('own_report')['id']) }}">{{ trans('hr-manager::reports.own_open') }}</a>
                    @endcan
                </div>
            @endif
            @if($reports->isEmpty())
                <p class="mb-0">{{ trans('hr-manager::reports.none') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>{{ trans('hr-manager::reports.col_report') }}</th>
                                <th>{{ trans('hr-manager::reports.col_from') }}</th>
                                <th>{{ trans('hr-manager::reports.col_corp') }}</th>
                                <th>{{ trans('hr-manager::reports.col_status') }}</th>
                                <th>{{ trans('hr-manager::reports.col_updated') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($reports as $report)
                                @php $own = $report->user_id === $ownId && auth()->user()->can('hr-manager.member'); @endphp
                                <tr>
                                    <td>
                                        <i class="fas {{ ['incident' => 'fa-user-shield text-danger', 'technical' => 'fa-headset text-primary'][$report->kind] ?? 'fa-wrench text-info' }}" title="{{ trans('hr-manager::reports.kind_' . $report->kind) }}"></i>
                                        <a href="{{ route($own ? 'hr-manager.my-corp.report' : 'hr-manager.reports.show', $report->id) }}">{{ $report->subject }}</a>
                                        <small class="text-muted d-block">{{ trans('hr-manager::reports.kind_' . $report->kind) }}</small>
                                    </td>
                                    <td>{{ $names[$report->character_id] ?? ('User #' . $report->user_id) }}</td>
                                    <td>{{ $corporations[$report->corporation_id] ?? ('#' . $report->corporation_id) }}</td>
                                    <td>
                                        @include('hr-manager::reports.partials._status', ['status' => $report->status])
                                        @if($report->user_id === $ownId)
                                            <small class="d-block mt-1 text-muted">{{ trans('hr-manager::reports.your_own') }}</small>
                                        @elseif($report->awaiting_hr)
                                            <small class="d-block mt-1"><i class="fas fa-reply text-warning"></i> {{ trans('hr-manager::reports.needs_answer') }}</small>
                                        @endif
                                    </td>
                                    <td class="text-nowrap">{{ $report->updated_at->format('j M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if($reports->hasPages())
            <div class="card-footer">{{ $reports->appends(request()->query())->links() }}</div>
        @endif
    </div>
</div>
@endsection
