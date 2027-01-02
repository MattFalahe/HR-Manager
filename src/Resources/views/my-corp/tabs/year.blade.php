@php
    $typeNames = $card['type_names'];
    $systemNames = $card['system_names'];
    $figure = fn (string $field, $v) => $field === 'kills' ? number_format($v) : ($field === 'pve_isk' ? \HrManager\Support\Figures::isk($v) : \HrManager\Support\Figures::m3($v));
    $best = array_filter($card['best']);
    $fights = array_filter(['biggest_kill' => $card['biggest_kill'], 'worst_loss' => $card['worst_loss']]);
@endphp
<div class="mc-head">
    <h4><i class="fas fa-star"></i> {{ trans('hr-manager::my-corp.year_title', ['year' => $year, 'corp' => $corpName]) }}</h4>
    @if(count($years) > 1)
        <div class="mc-years">
            @foreach($years as $y)
                <a href="{{ $tabLink('year', ['year' => $y]) }}" class="btn btn-sm {{ $y === $year ? 'btn-hr-primary' : 'btn-hr-secondary' }}" @if($y === $year) aria-current="true" @endif>{{ $y }}</a>
            @endforeach
        </div>
    @endif
</div>

@if(!$card['has_any'] && $card['days_in_corp'] === 0)
    <p class="text-muted">{{ trans('hr-manager::my-corp.year_nothing', ['year' => $year]) }}</p>
@else
    @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $card])
    @include('hr-manager::my-corp.partials._months_by_character', ['tiles' => $card])

    <div class="mc-panels">
        @if(!empty($best))
            <div class="mc-panel">
                <h5>{{ trans('hr-manager::my-corp.panel_best') }}</h5>
                <ul class="mc-highlights">
                    @foreach($best as $field => $b)
                        <li>
                            <span class="mc-hl-label">{{ trans('hr-manager::my-corp.best_' . $field) }}</span>
                            <span class="mc-hl-value">{{ $b['month']->format('F') }} <small class="text-muted">{{ $figure($field, $b['value']) }}</small></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(!empty($fights))
            <div class="mc-panel">
                <h5>{{ trans('hr-manager::my-corp.panel_fights') }}</h5>
                @foreach($fights as $key => $k)
                    <div class="mc-ship">
                        <img src="https://images.evetech.net/types/{{ $k['type_id'] }}/render?size=128" alt="">
                        <div>
                            <span class="mc-hl-label">{{ trans('hr-manager::my-corp.' . $key) }}</span>
                            <strong>{{ $typeNames[$k['type_id']] ?? ('#' . $k['type_id']) }}</strong>
                            <small class="text-muted">{{ implode(', ', array_filter([$systemNames[$k['system_id']] ?? null, \Carbon\Carbon::parse($k['at'])->format('j M'), trans('hr-manager::my-corp.hull_value', ['isk' => \HrManager\Support\Figures::isk($k['value'])])])) }}</small>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if(!empty($card['pve_systems']) || !empty($card['mining_systems']))
            <div class="mc-panel">
                <h5>{{ trans('hr-manager::my-corp.panel_where') }}</h5>
                <ul class="mc-highlights">
                    @foreach(['pve_systems' => ['ratted_most', 'pve_isk'], 'mining_systems' => ['mined_most', 'mined_m3']] as $list => [$label, $field])
                        @foreach($card[$list] as $system => $amount)
                            <li>
                                <span class="mc-hl-label">{{ $loop->first ? trans('hr-manager::my-corp.' . $label) : '' }}</span>
                                <span class="mc-hl-value">{{ $systemNames[$system] ?? ('#' . $system) }} <small class="text-muted">{{ $figure($field, $amount) }}</small></span>
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif

        @if($card['anniversary'] || !empty($card['joined_this_year']))
            <div class="mc-panel">
                <h5>{{ trans('hr-manager::my-corp.panel_milestones') }}</h5>
                <ul class="mc-highlights">
                    @if($card['anniversary'])
                        <li>
                            <span class="mc-hl-value"><i class="fas fa-birthday-cake mc-accent"></i> {{ trans_choice('hr-manager::my-corp.anniversary', $card['anniversary'], ['n' => $card['anniversary'], 'date' => $card['anniversary_on']->format('j F')]) }}</span>
                        </li>
                    @endif
                    @foreach($card['joined_this_year'] as $j)
                        <li>
                            <span class="mc-hl-label">{{ $loop->first ? trans('hr-manager::my-corp.joined_in_year', ['year' => $year]) : '' }}</span>
                            <span class="mc-hl-value">{{ $j['name'] }} <small class="text-muted">{{ $j['at']->format('j M') }}</small></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

@if(isset($byMonth))
    @include('hr-manager::partials._year_against_year', [
        'againstRoute' => 'hr-manager.my-corp.index',
        'againstMore'  => ['corp' => $corporationId, 'tab' => 'year', 'year' => $year],
        'againstRows'  => [
            'kills'    => [trans('hr-manager::my-corp.chart_kills'), 'number'],
            'losses'   => [trans('hr-manager::my-corp.losses'), 'number'],
            'pve_isk'  => [trans('hr-manager::my-corp.chart_pve'), 'isk'],
            'mined_m3' => [trans('hr-manager::my-corp.chart_mined'), 'm3'],
        ],
    ])
@endif

@can('hr-manager.director')
    <p class="mt-3 mb-0"><a href="{{ route('hr-manager.corp-year.index', ['corporation_id' => $corporationId, 'year' => $year]) }}"><i class="fas fa-chart-bar"></i> {{ trans('hr-manager::my-corp.see_corp_year', ['corp' => $corpName, 'year' => $year]) }}</a></p>
@endcan

@include('hr-manager::my-corp.partials._coverage', ['computedAt' => $card['computed_at'], 'plugins' => $card['plugins']])
