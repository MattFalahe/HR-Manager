@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::dashboard.dashboard'))
@section('page_header', trans('hr-manager::dashboard.dashboard'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::dashboard._chart_styles')
@endpush

@section('full')
<div class="hr-manager-wrapper">

    @if($reportsWaiting > 0 || $altsWaiting > 0 || $altsUnexplained > 0 || $leaveWaiting > 0 || $proposalsWaiting > 0 || $proposalsAnswered > 0)
        <div class="card card-dark">
            <div class="card-body py-2">
                @if($reportsWaiting > 0)
                    <div class="d-flex justify-content-between align-items-center flex-wrap py-1" style="gap: 8px;">
                        <span><i class="fas fa-inbox"></i> {{ trans_choice('hr-manager::reports.waiting', $reportsWaiting, ['n' => $reportsWaiting]) }}</span>
                        <a href="{{ route('hr-manager.reports.index') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::reports.open_list') }}</a>
                    </div>
                @endif
                @if($altsWaiting > 0)
                    <div class="d-flex justify-content-between align-items-center flex-wrap py-1" style="gap: 8px;">
                        <span><i class="fas fa-user-plus"></i> {{ trans_choice('hr-manager::alts.waiting', $altsWaiting, ['n' => $altsWaiting]) }}</span>
                        <a href="{{ route('hr-manager.alt-requests.index') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::alts.open_list') }}</a>
                    </div>
                @endif
                @if($altsUnexplained > 0)
                    <div class="d-flex justify-content-between align-items-center flex-wrap py-1" style="gap: 8px;">
                        <span><i class="fas fa-user-tag"></i> {{ trans_choice('hr-manager::alts.unexplained', $altsUnexplained, ['n' => $altsUnexplained]) }}</span>
                        <a href="{{ route('hr-manager.alt-requests.index') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::alts.open_list') }}</a>
                    </div>
                @endif
                @if($leaveWaiting > 0)
                    <div class="d-flex justify-content-between align-items-center flex-wrap py-1" style="gap: 8px;">
                        <span><i class="fas fa-umbrella-beach"></i> {{ trans_choice('hr-manager::leave.waiting', $leaveWaiting, ['n' => $leaveWaiting]) }}</span>
                        <a href="{{ route('hr-manager.leave.index') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::leave.open_list') }}</a>
                    </div>
                @endif
                @foreach(['waiting' => $proposalsWaiting, 'answered' => $proposalsAnswered] as $what => $n)
                    @if($n > 0)
                        <div class="d-flex justify-content-between align-items-center flex-wrap py-1" style="gap: 8px;">
                            <span><i class="fas fa-hand-paper"></i> {{ trans_choice('hr-manager::proposals.' . $what, $n, ['n' => $n]) }}</span>
                            <a href="{{ route('hr-manager.watchlist.index', ['list_type' => 'proposals']) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::proposals.open_list') }}</a>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @if($boardPosts->isNotEmpty())
        @include('hr-manager::dashboard._board')
    @endif

    {{-- Stats Row --}}
    <div class="row">
        <div class="col-md-3">
            <div class="info-box bg-gradient-info">
                <span class="info-box-icon"><i class="fas fa-file-alt"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">{{ trans('hr-manager::dashboard.pending_applications') }}</span>
                    <span class="info-box-number">{{ $stats['pending'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            {{-- bg-gradient-warning is a bright amber; AdminLTE forces white
                 text/icon on info-boxes, which is unreadable here. Inline dark
                 text (beats the class colour without needing a CSS republish). --}}
            <div class="info-box bg-gradient-warning" style="color: #1f2d3d !important;">
                <span class="info-box-icon" style="color: #1f2d3d !important;"><i class="fas fa-search"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text" style="color: #1f2d3d !important;">{{ trans('hr-manager::dashboard.under_review') }}</span>
                    <span class="info-box-number" style="color: #1f2d3d !important;">{{ $stats['under_review'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="info-box bg-gradient-primary">
                <span class="info-box-icon"><i class="fas fa-comments"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">{{ trans('hr-manager::dashboard.interviews') }}</span>
                    <span class="info-box-number">{{ $stats['interview'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="info-box bg-gradient-success">
                <span class="info-box-icon"><i class="fas fa-clipboard-list"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">{{ trans('hr-manager::menu.templates') }}</span>
                    <span class="info-box-number">{{ $templateCount }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 d-flex">
            @include('hr-manager::dashboard._flow')
        </div>
        <div class="col-lg-6 d-flex">
            @include('hr-manager::dashboard._my_stats')
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            @include('hr-manager::dashboard._handled')

            {{-- Recent Applications --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-clock"></i> {{ trans('hr-manager::dashboard.recent_activity') }}
                    </h3>
                    <div class="card-tools">
                        <a href="{{ route('hr-manager.applications.index') }}" class="btn btn-sm btn-hr-primary btn-icon">
                            <i class="fas fa-list"></i> {{ trans('hr-manager::dashboard.view_all_applications') }}
                        </a>
                    </div>
                </div>
                <div class="card-body p-0">
                    @if($recentApplications->isEmpty())
                        <div class="p-4 text-center text-muted">
                            {{ trans('hr-manager::dashboard.no_recent_activity') }}
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ trans('hr-manager::applications.applicant') }}</th>
                                        <th>{{ trans('hr-manager::applications.status') }}</th>
                                        <th>{{ trans('hr-manager::applications.main_handler') }}</th>
                                        <th>{{ trans('hr-manager::applications.submitted') }}</th>
                                        <th>{{ trans('hr-manager::applications.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($recentApplications as $app)
                                        <tr>
                                            <td>
                                                <img src="https://images.evetech.net/characters/{{ $app->character_id }}/portrait?size=32"
                                                     class="rounded-circle mr-2" width="32" height="32">
                                                {{ $app->character->name ?? ('Character #' . $app->character_id) }}
                                            </td>
                                            <td>
                                                <span class="badge badge-hr {{ $app->status_badge_class }}">
                                                    {{ $app->status_label }}
                                                </span>
                                            </td>
                                            <td>@include('hr-manager::applications.partials._handler', ['handler' => $app->mainHandler()])</td>
                                            <td>@hrDate($app->submitted_at)</td>
                                            <td>
                                                <a href="{{ route('hr-manager.applications.show', $app->id) }}"
                                                   class="btn btn-sm btn-hr-secondary btn-icon">
                                                    <i class="fas fa-eye"></i> {{ trans('hr-manager::applications.view') }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Quick Actions --}}
        <div class="col-md-4">
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-bolt"></i> {{ trans('hr-manager::dashboard.quick_actions') }}
                    </h3>
                </div>
                <div class="card-body">
                    <a href="{{ route('hr-manager.applications.index') }}" class="btn btn-hr-secondary btn-block btn-icon mb-2">
                        <i class="fas fa-file-alt"></i> {{ trans('hr-manager::dashboard.view_all_applications') }}
                    </a>
                    @can('hr-manager.director')
                        <a href="{{ route('hr-manager.members.index') }}" class="btn btn-hr-secondary btn-block btn-icon mb-2">
                            <i class="fas fa-users"></i> {{ trans('hr-manager::dashboard.view_members') }}
                        </a>
                        <a href="{{ route('hr-manager.templates.create') }}" class="btn btn-hr-primary btn-block btn-icon mb-2">
                            <i class="fas fa-plus"></i> {{ trans('hr-manager::dashboard.create_template') }}
                        </a>
                    @endcan
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('javascript')
<script>
    // Both ways of counting are on the page already, so switching asks for nothing.
    document.querySelectorAll('[data-flow-switch]').forEach(function (group) {
        group.addEventListener('click', function (event) {
            var button = event.target.closest('[data-flow-show]');
            if (!button) {
                return;
            }
            group.querySelectorAll('[data-flow-show]').forEach(function (other) {
                var on = other === button;
                other.classList.toggle('btn-hr-primary', on);
                other.classList.toggle('btn-hr-secondary', !on);
                other.setAttribute('aria-pressed', on ? 'true' : 'false');
                document.querySelector('[data-flow-panel="' + group.dataset.flowSwitch + ':' + other.dataset.flowShow + '"]').hidden = !on;
            });
        });
    });
</script>
@endpush
