{{-- A year month by month, with another one beside it when there is one.
     Takes $byMonth (from YearAgainstYear), $years, $year, $other,
     $againstRows (field => [label, number|isk|m3]), and $againstRoute with
     $againstMore for the picker. One small chart per figure, each on its own
     scale, and the figures as a table under it. --}}
@php
    $monthName = fn (int $m, string $as = 'F') => \Carbon\Carbon::create(2000, $m, 1)->format($as);
    $say = [
        'number' => fn ($v) => number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 1),
        'isk'    => fn ($v) => \HrManager\Support\Figures::isk($v),
        'm3'     => fn ($v) => \HrManager\Support\Figures::m3($v),
    ];
    // Read left to right, the older year comes first.
    $order = $other === null ? ['now' => $year] : ($other < $year ? ['was' => $other, 'now' => $year] : ['now' => $year, 'was' => $other]);
@endphp
<div class="mc-head">
    <h4><i class="fas fa-chart-bar"></i> {{ $other === null ? trans('hr-manager::corp-year.by_month', ['year' => $year]) : trans('hr-manager::corp-year.against', ['year' => $year, 'other' => $other]) }}</h4>
    @if(count($years) > 1)
        <form method="GET" action="{{ route($againstRoute) }}" class="d-flex align-items-center" style="gap: 8px;">
            @foreach($againstMore as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <label for="hr-against" class="mb-0 small">{{ trans('hr-manager::corp-year.compare_with') }}</label>
            <select id="hr-against" name="against" class="form-control form-control-sm w-auto" onchange="this.form.submit()">
                @foreach($years as $y)
                    @if($y !== $year)
                        <option value="{{ $y }}" {{ $y === $other ? 'selected' : '' }}>{{ $y }}</option>
                    @endif
                @endforeach
                <option value="none" {{ $other === null ? 'selected' : '' }}>{{ trans('hr-manager::corp-year.no_other') }}</option>
            </select>
        </form>
    @endif
</div>
@if($other !== null)
    <p class="mc-legend-line">
        @foreach($order as $series => $y)
            <span><i class="mc-key {{ $series }}"></i> {{ $y }}</span>
        @endforeach
        <small>{{ trans('hr-manager::corp-year.fair_note') }}</small>
    </p>
@endif
<div class="mc-charts">
    @foreach($againstRows as $field => [$label, $form])
        @php
            $chart = $byMonth['fields'][$field];
            $show = fn (?float $v) => $v === null ? trans('hr-manager::corp-year.no_data') : $say[$form]($v);
            $c = $chart['compared'];
        @endphp
        <div class="mc-panel">
            <h5>{{ $label }}</h5>
            @if($other !== null)
                <p class="mc-against">
                    @if($c === null)
                        {{ trans('hr-manager::corp-year.nothing_shared') }}
                    @else
                        <strong>{{ $say[$form]($c['now']) }}</strong>
                        {{ trans('hr-manager::corp-year.after', ['was' => $say[$form]($c['was']), 'other' => $other]) }}
                        @if($c['change'] != 0)
                            <span class="mc-change"><i class="fas {{ $c['change'] > 0 ? 'fa-arrow-up' : 'fa-arrow-down' }}"></i> {{ $say[$form](abs($c['change'])) }}{{ $c['percent'] === null ? '' : ' (' . ($c['percent'] > 0 ? '+' : '') . number_format($c['percent']) . '%)' }}</span>
                        @else
                            <span class="mc-change">{{ trans('hr-manager::corp-year.the_same') }}</span>
                        @endif
                        <small>{{ $c['from'] === $c['to'] ? trans('hr-manager::corp-year.one_month', ['month' => $monthName($c['from'])]) : trans('hr-manager::corp-year.months', ['from' => $monthName($c['from']), 'to' => $monthName($c['to'])]) }}</small>
                    @endif
                </p>
            @endif
            <div class="mc-bars {{ $other === null ? '' : 'pairs' }}" aria-hidden="true">
                @foreach($chart['months'] as $m => $values)
                    @php
                        $tip = $monthName($m) . ': ' . implode(', ', array_map(
                            fn ($series, $y) => $other === null ? $show($values[$series]) : $y . ' ' . $show($values[$series]),
                            array_keys($order),
                            $order
                        ));
                    @endphp
                    <div class="mc-bar {{ $m <= 3 ? 'near-start' : ($m >= 10 ? 'near-end' : '') }}" data-tip="{{ $tip }}">
                        @foreach($order as $series => $y)
                            <span class="{{ $series }}" style="height: {{ $chart['max'] > 0 && $values[$series] ? max(3, (int) round($values[$series] / $chart['max'] * 100)) : 0 }}%"></span>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="mc-months {{ $other === null ? '' : 'pairs' }}" aria-hidden="true">
                @foreach($chart['months'] as $m => $values)
                    <span>{{ $monthName($m, 'M') }}</span>
                @endforeach
            </div>
            <details class="mc-chart-table">
                <summary>{{ trans('hr-manager::my-corp.chart_table') }}</summary>
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>{{ trans('hr-manager::my-corp.chart_month') }}</th>
                            @foreach($order as $y)
                                <th class="text-right">{{ $y }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($chart['months'] as $m => $values)
                            <tr>
                                <td>{{ $monthName($m) }}</td>
                                @foreach($order as $series => $y)
                                    <td class="text-right">{{ $show($values[$series]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        </div>
    @endforeach
</div>
