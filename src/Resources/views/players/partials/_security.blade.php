{{-- Everything of theirs that counts as a security issue, by month and one by
     one. Takes $security, from SecurityIssueService::forPlayer(). --}}
@php
    $seen    = array_filter(array_intersect_key($security['counts'], array_flip($security['kinds'])));
    $leftOut = array_filter(array_diff_key($security['counts'], $seen));
    $leftOut = array_map(fn ($kind, $n) => trans('hr-manager::security.kind_' . $kind) . ' ' . $n, array_keys($leftOut), $leftOut);
    $listed  = count($security['list']);
@endphp
@include('hr-manager::partials._security_styles')
<div class="card card-dark mb-3">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-user-shield"></i> {{ trans('hr-manager::security.heading') }}
            <small style="color: var(--hr-text-muted);">({{ $security['total'] }})</small>
        </h3>
    </div>
    <div class="card-body">
        @if($security['total'] === 0)
            <p class="text-muted text-center mb-0">{{ trans('hr-manager::security.player_none') }}</p>
        @else
            <p style="color: var(--hr-text-light);">
                <strong>{{ trans_choice('hr-manager::security.player_total', $security['total'], ['count' => $security['total']]) }}</strong>,
                {{ trans('hr-manager::security.player_recent', ['count' => $security['recent']]) }},
                {{ trans('hr-manager::security.player_last', ['date' => $security['last']->format('M d, Y')]) }}
            </p>
            <div class="sec-kinds mb-3">
                @foreach($seen as $kind => $n)
                    <span class="sec-kind" title="{{ trans('hr-manager::security.tip_' . $kind) }}">
                        <span class="sec-dot sec-{{ $kind }}"></span> {{ trans('hr-manager::security.kind_' . $kind) }} <strong>{{ $n }}</strong>
                    </span>
                @endforeach
            </div>
            @if($security['recent'] > 0)
                @include('hr-manager::partials._security_chart', ['months' => $security['months']])
            @endif
            <div class="hr-collapse-list mt-3 {{ $listed > 8 ? 'is-collapsed' : '' }}" id="collapse-security">
                @foreach($security['list'] as $issue)
                    @include('hr-manager::partials._security_issue', ['issue' => $issue, 'corporationId' => null])
                @endforeach
            </div>
            @if($listed > 8)
                <button type="button" class="hr-collapse-toggle" data-target="collapse-security"
                        data-more="{{ trans('hr-manager::players.show_all', ['count' => $listed]) }}"
                        data-less="{{ trans('hr-manager::players.show_less') }}">
                    <i class="fas fa-chevron-down"></i> {{ trans('hr-manager::players.show_all', ['count' => $listed]) }}
                </button>
            @endif
            @if($security['total'] > $listed)
                <small class="d-block" style="color: var(--hr-text-muted);">{{ trans('hr-manager::security.player_older', ['count' => $security['total'] - $listed]) }}</small>
            @endif
        @endif
        <small class="d-block mt-2" style="color: var(--hr-text-muted);">
            <i class="fas fa-info-circle"></i> {{ trans('hr-manager::security.intro') }}
            @if($leftOut !== [])
                {{ trans('hr-manager::security.player_left_out', ['kinds' => implode(', ', $leftOut)]) }}
            @endif
        </small>
    </div>
</div>
