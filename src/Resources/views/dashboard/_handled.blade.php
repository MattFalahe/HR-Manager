{{-- Applications the viewer is a handler on: the open ones, then the last of the
     past ones. Takes $handledOpen, $handledPast, $handledCounts and $staleDays. --}}
@php $viewerId = (int) auth()->id(); @endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-user-check"></i> {{ trans('hr-manager::dashboard.handled_by_me') }}</h3>
        @if($handledOpen->isNotEmpty() || $handledCounts['all'] > 0)
            <div class="card-tools">
                <a href="{{ route('hr-manager.applications.index', ['mine' => 1]) }}" class="btn btn-sm btn-hr-primary btn-icon"><i class="fas fa-list"></i> {{ trans('hr-manager::dashboard.handled_all') }}</a>
            </div>
        @endif
    </div>
    <div class="card-body p-0">
        @foreach(['open' => $handledOpen, 'past' => $handledPast] as $which => $list)
            <div class="d-flex justify-content-between align-items-center flex-wrap px-3 pt-3 pb-2" style="gap: 8px;">
                <strong style="color: var(--hr-text-white);">{{ trans('hr-manager::dashboard.handled_' . $which) }}</strong>
                @if($which === 'past' && $handledCounts['all'] > 0)
                    <span class="text-muted">{{ trans_choice('hr-manager::dashboard.handled_counts', $handledCounts['all'], ['n' => $handledCounts['all'], 'main' => $handledCounts['main']]) }}</span>
                @endif
            </div>
            @if($list->isEmpty())
                <p class="text-muted px-3">{{ trans('hr-manager::dashboard.handled_none_' . $which) }}</p>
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
                            @foreach($list as $app)
                                @php $main = $app->mainHandler(); @endphp
                                <tr>
                                    <td>
                                        <img src="https://images.evetech.net/characters/{{ $app->character_id }}/portrait?size=32" alt="" class="rounded-circle mr-2" width="32" height="32">
                                        {{ $app->character->name ?? ('Character #' . $app->character_id) }}
                                    </td>
                                    <td>
                                        <span class="badge badge-hr {{ $app->status_badge_class }}">{{ $app->status_label }}</span>
                                        @if($app->isStale($staleDays))
                                            <span class="badge ml-1" style="background: var(--hr-warning, #ffc107); color: #1a1a1a; font-weight: 600;" title="{{ trans('hr-manager::applications.stale_badge_title', ['days' => $staleDays]) }}"><i class="fas fa-hourglass-half"></i> {{ trans('hr-manager::applications.stale_badge') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($main && (int) $main->user_id === $viewerId)
                                            <span class="badge badge-success">{{ trans('hr-manager::applications.main_is_you') }}</span>
                                        @else
                                            @include('hr-manager::applications.partials._handler', ['handler' => $main])
                                        @endif
                                    </td>
                                    <td>@hrDate($app->submitted_at)</td>
                                    <td><a href="{{ route('hr-manager.applications.show', $app->id) }}" class="btn btn-sm btn-hr-secondary btn-icon"><i class="fas fa-eye"></i> {{ trans('hr-manager::applications.view') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
    </div>
</div>
