{{-- Who joined and who left a corp. Takes $flow from MembershipFlowService, null
     when HR keeps no member list the viewer may see, $flowCorp and
     $flowCorporations, names by id. --}}
@php
    $word = fn (string $key, array $with = []) => trans('hr-manager::dashboard.' . $key, $with);
    $name = $flowCorporations[$flowCorp] ?? '';
@endphp
<div class="card card-dark w-100" id="joined-and-left">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
        <h3 class="card-title mb-0"><i class="fas fa-people-arrows"></i> {{ $word('flow_title') }}</h3>
        @if(count($flowCorporations) > 1)
            <form method="GET" action="{{ route('hr-manager.dashboard') }}#joined-and-left" class="ml-auto">
                <select name="corporation_id" class="form-control form-control-sm flow-corp" aria-label="{{ $word('flow_corporation') }}" onchange="this.form.submit()">
                    @foreach($flowCorporations as $id => $corp)
                        <option value="{{ $id }}" {{ $id === $flowCorp ? 'selected' : '' }}>{{ $corp }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-hr-secondary">{{ $word('flow_show') }}</button></noscript>
            </form>
        @elseif($name !== '')
            <span class="text-muted ml-auto">{{ $name }}</span>
        @endif
    </div>
    <div class="card-body">
        @if($flow === null)
            <p class="text-muted mb-0">{{ $word('flow_no_corp') }}</p>
        @else
            @if($flow['characters']['joined'] + $flow['characters']['left'] === 0)
                <p class="text-muted mb-0">{{ $word('flow_none') }}</p>
            @else
                <div class="flow-top">
                    <div class="btn-group btn-group-sm" role="group" data-flow-switch="flow">
                        @foreach(['characters', 'players'] as $by)
                            <button type="button" class="btn {{ $loop->first ? 'btn-hr-primary' : 'btn-hr-secondary' }}" data-flow-show="{{ $by }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $word('flow_by_' . $by) }}</button>
                        @endforeach
                    </div>
                </div>
                @foreach(['characters', 'players'] as $by)
                    @php
                        $bars = array_map(fn ($m) => [
                            'month' => $m['month'],
                            'up'    => ['joined' => $m[$by]['joined']],
                            'down'  => ['left' => $m[$by]['left']],
                            'tip'   => $m['month']->format('F Y') . "\n" . $word('flow_joined') . ': ' . $m[$by]['joined'] . "\n" . $word('flow_left') . ': ' . $m[$by]['left'],
                        ], $flow['months']);
                    @endphp
                    <div data-flow-panel="flow:{{ $by }}" {{ $loop->first ? '' : 'hidden' }}>
                        <div class="flow-sums mb-2">
                            @foreach(['joined', 'left'] as $what)
                                <div class="flow-sum flow-{{ $what }}"><strong>{{ number_format($flow[$by][$what]) }}</strong><span><i></i> {{ $word('flow_' . $what) }}</span></div>
                            @endforeach
                        </div>
                        @include('hr-manager::dashboard._chart', ['bars' => $bars])
                        <p class="flow-note">{{ $word('flow_note_' . $by) }}@if($by === 'players' && $flow['no_account'] > 0) {{ trans_choice('hr-manager::dashboard.flow_no_account', $flow['no_account'], ['n' => $flow['no_account']]) }}@endif</p>
                    </div>
                @endforeach
                <details class="flow-figures mt-2">
                    <summary>{{ $word('flow_figures') }}</summary>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th rowspan="2">{{ $word('flow_month') }}</th>
                                    @foreach(['characters', 'players'] as $by)
                                        <th colspan="2" class="text-center">{{ $word('flow_by_' . $by) }}</th>
                                    @endforeach
                                </tr>
                                <tr>
                                    @foreach(['characters', 'players'] as $by)
                                        <th class="text-right">{{ $word('flow_joined') }}</th>
                                        <th class="text-right">{{ $word('flow_left') }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach(array_reverse($flow['months']) as $m)
                                    <tr>
                                        <td>{{ $m['month']->format('F Y') }}</td>
                                        @foreach(['characters', 'players'] as $by)
                                            <td class="text-right">{{ $m[$by]['joined'] }}</td>
                                            <td class="text-right">{{ $m[$by]['left'] }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
            @if($flow['since'])
                <p class="flow-note">{{ $word('flow_since', ['date' => $flow['since']->format('j M Y')]) }}</p>
            @endif
        @endif
    </div>
</div>
