{{-- Month by month: one small chart per figure, each on its own scale, drawn
     with plain bars so the page needs no chart library. The table under them
     holds the same figures for anybody who cannot point at a bar. --}}
@php
    $chart = $allTime['chart'];
    $last = count($chart['months']) - 1;
    $rowsShown = [
        ['field' => 'kills',    'label' => trans('hr-manager::my-corp.chart_kills'), 'top' => 'chart_best', 'fmt' => fn ($v) => number_format($v)],
        ['field' => 'losses',   'label' => trans('hr-manager::my-corp.losses'),      'top' => 'chart_most', 'fmt' => fn ($v) => number_format($v)],
        ['field' => 'pve_isk',  'label' => trans('hr-manager::my-corp.chart_pve'),   'top' => 'chart_best', 'fmt' => fn ($v) => \HrManager\Support\Figures::isk($v)],
        ['field' => 'mined_m3', 'label' => trans('hr-manager::my-corp.chart_mined'), 'top' => 'chart_best', 'fmt' => fn ($v) => \HrManager\Support\Figures::m3($v)],
    ];
@endphp
<div class="mc-head">
    <h4><i class="fas fa-chart-bar"></i> {{ trans('hr-manager::my-corp.all_time_title') }}</h4>
    <span class="text-muted small">{{ trans('hr-manager::my-corp.all_time_intro', ['n' => count($chart['months'])]) }}</span>
</div>
<div class="mc-charts">
    @foreach($rowsShown as $r)
        @php
            $max = $chart['max'][$r['field']];
            $topMonth = null;
            foreach ($chart['months'] as $m) {
                if ($max > 0 && $m[$r['field']] === $max) {
                    $topMonth = $m['month'];
                    break;
                }
            }
        @endphp
        <div class="mc-panel">
            <div class="mc-chart-label">
                <h5>{{ $r['label'] }}</h5>
                <span>{{ $topMonth ? trans('hr-manager::my-corp.' . $r['top'], ['month' => $topMonth->format('M Y'), 'value' => ($r['fmt'])($max)]) : trans('hr-manager::my-corp.chart_none') }}</span>
            </div>
            <div class="mc-bars" aria-hidden="true">
                @foreach($chart['months'] as $m)
                    @php
                        $value = $m[$r['field']];
                        $height = $max > 0 ? max($value > 0 ? 3 : 0, (int) round($value / $max * 100)) : 0;
                        $edge = $loop->index < 5 ? 'near-start' : ($loop->index > $last - 5 ? 'near-end' : '');
                    @endphp
                    <div class="mc-bar {{ $r['field'] === 'losses' ? 'loss' : '' }} {{ $max > 0 && $value === $max ? 'best' : '' }} {{ $edge }}" data-tip="{{ $m['month']->format('F Y') }}: {{ ($r['fmt'])($value) }}">
                        <span style="height: {{ $height }}%"></span>
                    </div>
                @endforeach
            </div>
            <div class="mc-months" aria-hidden="true">
                @foreach($chart['months'] as $m)
                    <span>{{ $m['month']->month === 1 ? $m['month']->format('Y') : ($m['month']->month % 3 === 1 ? $m['month']->format('M') : '') }}</span>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
<details class="mc-chart-table">
    <summary>{{ trans('hr-manager::my-corp.chart_table') }}</summary>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ trans('hr-manager::my-corp.chart_month') }}</th>
                    @foreach($rowsShown as $r)
                        <th class="text-right">{{ $r['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach(array_reverse($chart['months']) as $m)
                    <tr>
                        <td>{{ $m['month']->format('F Y') }}</td>
                        @foreach($rowsShown as $r)
                            <td class="text-right">{{ ($r['fmt'])($m[$r['field']]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
