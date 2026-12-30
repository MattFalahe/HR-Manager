{{-- Security issues of the last twelve months: how many, of what kind, and with
     whom. Takes $security, from SecurityIssueService::forCorporation(). --}}
@php
    $whyNot  = [
        \HrManager\Services\SecurityIssueService::HOSTILE_ISK => 'needs_standings_tip',
        \HrManager\Services\SecurityIssueService::ODD_PAYMENT => 'needs_cwm_tip',
    ];
    $counted = $security['kinds'];
    $usual   = \HrManager\Services\SecurityIssueService::pick(null);
    $months  = $security['months'];
    // The address with this kind switched over. The usual ones need no saying.
    $flip = function (string $kind) use ($counted, $usual, $corporationId) {
        $kinds = in_array($kind, $counted, true) ? array_diff($counted, [$kind]) : array_merge($counted, [$kind]);
        $kinds = array_values(array_intersect(\HrManager\Services\SecurityIssueService::KINDS, $kinds));

        return route('hr-manager.corp-health.index', array_filter([
            'ch_tab'         => 'security',
            'corporation_id' => $corporationId,
            'kinds'          => $kinds === $usual ? null : ($kinds === [] ? 'none' : implode(',', $kinds)),
        ]));
    };
    $tiles = [
        'this_month'    => $months[count($months) - 1]['total'],
        'last_month'    => $months[count($months) - 2]['total'],
        'twelve_months' => $security['total'],
        'people'        => $security['people'],
    ];
@endphp
@include('hr-manager::partials._security_styles')
<div class="card card-dark mb-3">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-user-shield"></i> {{ trans('hr-manager::security.heading') }}</h3>
    </div>
    <div class="card-body">
        <p style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::security.intro') }}</p>

        <div class="sec-kinds" role="group" aria-label="{{ trans('hr-manager::security.pick') }}">
            @foreach(\HrManager\Services\SecurityIssueService::KINDS as $kind)
                @php
                    $on   = in_array($kind, $counted, true);
                    $tip  = trans('hr-manager::security.tip_' . $kind);
                    $tip .= $security['watched'][$kind] ? '' : ' ' . trans('hr-manager::security.' . ($whyNot[$kind] ?? 'not_watched_tip'));
                @endphp
                <a href="{{ $flip($kind) }}" class="sec-kind {{ $on ? '' : 'off' }}" aria-pressed="{{ $on ? 'true' : 'false' }}" role="button" title="{{ $tip }}">
                    <span class="sec-dot sec-{{ $kind }}"></span>
                    {{ trans('hr-manager::security.kind_' . $kind) }}
                    <strong>{{ $security['counts'][$kind] }}</strong>
                    @if(!$security['watched'][$kind])
                        <em>{{ trans('hr-manager::security.not_watched') }}</em>
                    @endif
                </a>
            @endforeach
        </div>

        <small class="d-block mt-2 mb-3" style="color: var(--hr-text-muted);">{{ trans('hr-manager::security.pick_note') }}</small>

        <div class="stats-grid sec-tiles mb-4">
            @foreach($tiles as $label => $n)
                <div class="stat-item">
                    <div class="stat-value">{{ $n }}</div>
                    <div class="stat-label">{{ trans('hr-manager::security.' . $label) }}</div>
                </div>
            @endforeach
        </div>

        <h5>{{ trans('hr-manager::security.by_month') }}</h5>
        @if($security['total'] === 0)
            <p class="text-muted mb-0">{{ trans('hr-manager::security.none') }}</p>
        @else
            @include('hr-manager::partials._security_chart', ['months' => $months])
        @endif
        @if($security['since'])
            <small class="d-block mt-2" style="color: var(--hr-text-muted);"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::security.since', ['date' => $security['since']->format('M d, Y')]) }}</small>
        @endif
    </div>
</div>

<div class="row">
    <div class="col-lg-7">
        <div class="card card-dark mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-list-ol"></i> {{ trans('hr-manager::security.top') }}
                    <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::security.top_note') }}</small>
                </h3>
            </div>
            <div class="card-body">
                @if($security['top'] === [])
                    <p class="text-muted mb-0">{{ trans('hr-manager::security.top_none') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>{{ trans('hr-manager::security.player') }}</th>
                                    <th class="text-right">{{ trans('hr-manager::security.issues') }}</th>
                                    <th>{{ trans('hr-manager::security.kinds') }}</th>
                                    <th>{{ trans('hr-manager::security.last') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($security['top'] as $row)
                                    <tr>
                                        <td>
                                            @if($row['character_id'])
                                                <img src="https://images.evetech.net/characters/{{ $row['character_id'] }}/portrait?size=32" style="width: 22px; height: 22px; border-radius: 50%;" alt="" onerror="this.style.display='none'">
                                            @endif
                                            @if($row['user_id'])
                                                <a href="{{ route('hr-manager.players.show', ['id' => $row['user_id'], 'corporation_id' => $corporationId]) }}">{{ $row['name'] }}</a>
                                            @else
                                                {{ $row['name'] }}
                                            @endif
                                            @if($row['left'])
                                                <span class="badge ml-1" style="background: rgba(255, 255, 255, 0.08); color: var(--hr-text-muted); font-size: 0.68rem;">{{ trans('hr-manager::security.left') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-right"><strong>{{ $row['total'] }}</strong></td>
                                        <td>
                                            @foreach($row['kinds'] as $kind => $n)
                                                <span class="text-nowrap mr-2"><span class="sec-dot sec-{{ $kind }}"></span> {{ trans('hr-manager::security.kind_' . $kind) }} {{ $n }}</span>
                                            @endforeach
                                        </td>
                                        <td class="text-nowrap">@hrDateShort($row['last'])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-dark mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-clock"></i> {{ trans('hr-manager::security.latest') }}</h3>
            </div>
            <div class="card-body">
                @forelse($security['latest'] as $issue)
                    @include('hr-manager::partials._security_issue', ['issue' => $issue, 'corporationId' => $corporationId])
                @empty
                    <p class="text-muted mb-0">{{ trans('hr-manager::security.none') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
<small class="d-block" style="color: var(--hr-text-muted);"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::security.footnote') }}</small>
