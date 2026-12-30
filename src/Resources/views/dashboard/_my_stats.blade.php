{{-- What became of the people the viewer got into a corp. Takes $myStats from
     RecruitOutcomeService: main for the applications they own, all for every one
     they are on. --}}
@php
    $states = \HrManager\Services\RecruitOutcomeService::STATES;
    $word   = fn (string $key, array $with = []) => trans('hr-manager::dashboard.' . $key, $with);
    $count  = fn (string $scope) => array_sum(array_intersect_key($myStats[$scope], array_flip($states)));
    $open   = $count('main') > 0 ? 'main' : 'all';
@endphp
<div class="card card-dark w-100" id="my-stats">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-chart-bar"></i> {{ $word('mine_title') }}</h3>
    </div>
    <div class="card-body">
        @if($count('all') === 0)
            <p class="text-muted mb-0">{{ $word('mine_none') }}</p>
        @else
            <div class="flow-top">
                <div class="btn-group btn-group-sm" role="group" data-flow-switch="mine">
                    @foreach(['main', 'all'] as $scope)
                        <button type="button" class="btn {{ $scope === $open ? 'btn-hr-primary' : 'btn-hr-secondary' }}" data-flow-show="{{ $scope }}" aria-pressed="{{ $scope === $open ? 'true' : 'false' }}">{{ $word('mine_by_' . $scope) }}</button>
                    @endforeach
                </div>
            </div>
            @foreach(['main', 'all'] as $scope)
                @php
                    $mine   = $myStats[$scope];
                    $joined = $mine['here'] + $mine['left'];
                    $bars   = array_map(fn ($m) => [
                        'month' => $m['month'],
                        'up'    => array_intersect_key($m, array_flip($states)),
                        'tip'   => $m['month']->format('F Y') . implode('', array_map(fn ($state) => $m[$state] > 0 ? "\n" . $word('mine_' . $state) . ': ' . $m[$state] : '', $states)),
                    ], $mine['months']);
                    $shown  = array_sum(array_map(fn ($bar) => array_sum($bar['up']), $bars));
                @endphp
                <div data-flow-panel="mine:{{ $scope }}" {{ $scope === $open ? '' : 'hidden' }}>
                    @if($count($scope) === 0)
                        <p class="text-muted mb-0">{{ $word('mine_none_main') }}</p>
                    @else
                        <div class="flow-sums mb-2">
                            @foreach($states as $state)
                                @if($state !== 'waiting' || $mine[$state] > 0)
                                    <div class="flow-sum flow-{{ $state }}"><strong>{{ number_format($mine[$state]) }}</strong><span><i></i> {{ $word('mine_' . $state) }}</span></div>
                                @endif
                            @endforeach
                            @if($joined > 0)
                                <div class="flow-sum"><strong>{{ (int) round($mine['here'] / $joined * 100) }}%</strong><span>{{ $word('mine_stayed') }}</span></div>
                            @endif
                        </div>
                        @if($shown > 0)
                            @include('hr-manager::dashboard._chart', ['bars' => $bars])
                            <p class="flow-note">{{ $word('mine_note') }}</p>
                            <details class="flow-figures mt-2">
                                <summary>{{ $word('flow_figures') }}</summary>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>{{ $word('flow_month') }}</th>
                                                @foreach($states as $state)
                                                    <th class="text-right">{{ $word('mine_' . $state) }}</th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach(array_reverse($mine['months']) as $m)
                                                <tr>
                                                    <td>{{ $m['month']->format('F Y') }}</td>
                                                    @foreach($states as $state)
                                                        <td class="text-right">{{ $m[$state] }}</td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @else
                            <p class="flow-note">{{ $word('mine_older') }}</p>
                        @endif
                    @endif
                </div>
            @endforeach
        @endif
    </div>
</div>
