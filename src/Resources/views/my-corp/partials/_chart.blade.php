{{-- Month by month, drawn with plain bars so the page needs no chart library. --}}
@php
    $chart = $allTime['chart'];
    $rowsShown = [
        ['field' => 'kills',    'label' => trans('hr-manager::my-corp.chart_kills'), 'fmt' => fn ($v) => number_format($v)],
        ['field' => 'losses',   'label' => trans('hr-manager::my-corp.losses'),      'fmt' => fn ($v) => number_format($v), 'class' => 'loss'],
        ['field' => 'pve_isk',  'label' => trans('hr-manager::my-corp.chart_pve'),   'fmt' => fn ($v) => \HrManager\Support\Figures::isk($v)],
        ['field' => 'mined_m3', 'label' => trans('hr-manager::my-corp.chart_mined'), 'fmt' => fn ($v) => \HrManager\Support\Figures::m3($v)],
    ];
    $at = $allTime['totals'];
@endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-chart-bar"></i> {{ trans('hr-manager::my-corp.all_time_title') }}</h3>
    </div>
    <div class="card-body">
        <p class="text-muted small">{{ trans('hr-manager::my-corp.all_time_intro', ['n' => count($chart['months'])]) }}</p>

        @foreach($rowsShown as $r)
            @php $max = $chart['max'][$r['field']]; @endphp
            <div class="mc-chart-row">
                <div class="mc-chart-label">
                    <span>{{ $r['label'] }}</span>
                    <span>{{ ($r['fmt'])($max) }}</span>
                </div>
                <div class="mc-bars">
                    @foreach($chart['months'] as $m)
                        @php
                            $value = $m[$r['field']];
                            $height = $max > 0 ? max($value > 0 ? 3 : 0, (int) round($value / $max * 100)) : 0;
                            $best = !empty($m['best_' . $r['field']]);
                        @endphp
                        <div class="mc-bar {{ $best ? 'best' : '' }} {{ $r['class'] ?? '' }}" title="{{ $m['month']->format('F Y') }}: {{ ($r['fmt'])($value) }}">
                            <span style="height: {{ $height }}%"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
        <div class="mc-months">
            @foreach($chart['months'] as $m)
                <span>{{ $m['month']->format('n') === '1' ? $m['month']->format('Y') : ($loop->index % 3 === 0 ? $m['month']->format('M') : '') }}</span>
            @endforeach
        </div>

        <h5 class="mt-4 mb-2">{{ trans('hr-manager::my-corp.all_time_totals') }}</h5>
        @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $allTime])
    </div>
</div>
