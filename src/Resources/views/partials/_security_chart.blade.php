{{-- Issues a month, stacked by kind. Takes $months, from SecurityIssueService.
     The same figures are under it as a table, for anybody who cannot point at a
     bar or tell the colours apart. --}}
@php
    $most  = max(1, max(array_column($months, 'total')));
    $seen  = array_values(array_filter(
        \HrManager\Services\SecurityIssueService::KINDS,
        fn ($kind) => array_sum(array_map(fn ($m) => $m['kinds'][$kind], $months)) > 0
    ));
    $edge  = fn (int $i) => $i < 4 ? 'near-start' : ($i > count($months) - 5 ? 'near-end' : '');
    $named = fn ($kind) => trans('hr-manager::security.kind_' . $kind);
@endphp
<div class="sec-bars" aria-hidden="true">
    @foreach($months as $i => $m)
        @php
            $tip = $m['month']->format('F Y') . ': ' . $m['total'];
            foreach ($m['kinds'] as $kind => $n) {
                $tip .= $n > 0 ? "\n" . $named($kind) . ': ' . $n : '';
            }
        @endphp
        <div class="sec-bar {{ $edge($i) }}" data-tip="{{ $tip }}">
            @if($m['total'] > 0)
                <b>{{ $m['total'] }}</b>
                <div class="sec-stack" style="height: calc((100% - 16px) * {{ round($m['total'] / $most, 4) }});">
                    @foreach(array_filter($m['kinds']) as $kind => $n)
                        <span class="sec-{{ $kind }}" style="flex: {{ $n }} 1 0;"></span>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>
<div class="sec-months" aria-hidden="true">
    @foreach($months as $i => $m)
        <span>{{ $m['month']->format('M') }}@if($i === 0 || $m['month']->month === 1)<br>{{ $m['month']->format('Y') }}@endif</span>
    @endforeach
</div>
<details class="sec-figures mt-2">
    <summary>{{ trans('hr-manager::security.figures') }}</summary>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ trans('hr-manager::security.month') }}</th>
                    @foreach($seen as $kind)
                        <th class="text-right">{{ $named($kind) }}</th>
                    @endforeach
                    <th class="text-right">{{ trans('hr-manager::security.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_reverse($months) as $m)
                    <tr>
                        <td>{{ $m['month']->format('F Y') }}</td>
                        @foreach($seen as $kind)
                            <td class="text-right">{{ $m['kinds'][$kind] }}</td>
                        @endforeach
                        <td class="text-right"><strong>{{ $m['total'] }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
