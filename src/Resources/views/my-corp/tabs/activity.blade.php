{{-- The last months of the member's characters in the corporation, together and
     one by one. Only what they did and paid: nothing HR makes of it. --}}
@php
    $total = $activity['totals'];
    $isk = fn ($v) => \HrManager\Support\Figures::isk($v);
    $hours = fn ($seconds) => trans('hr-manager::my-corp.hours', ['n' => number_format($seconds / 3600, $seconds < 36000 ? 1 : 0)]);

    // [icon, label, value, note], only what there is something of.
    $did = [];
    if ($total['ratting'] > 0 || $activity['unknown_ratting']) {
        $did[] = ['fa-crosshairs', 'act_ratting', $total['ratting'] > 0 ? $isk($total['ratting']) : trans('hr-manager::my-corp.not_known'), trans('hr-manager::my-corp.' . ($activity['unknown_ratting'] ? 'act_ratting_partly' : 'act_ratting_note'))];
    }
    foreach ([['missions', 'fa-scroll', $isk], ['ore', 'fa-gem', $isk], ['trade', 'fa-balance-scale', $isk]] as [$field, $icon, $format]) {
        if ($total[$field] > 0) {
            $did[] = [$icon, 'act_' . $field, $format($total[$field]), $field === 'trade' ? trans('hr-manager::my-corp.act_trade_note') : null];
        }
    }
    foreach (['industry' => 'fa-industry', 'planets' => 'fa-globe'] as $field => $icon) {
        if ($total[$field] > 0) {
            $did[] = [$icon, 'act_' . $field, number_format($total[$field]), trans('hr-manager::my-corp.act_' . $field . '_note')];
        }
    }
    if ($total['kills'] + $total['losses'] > 0) {
        $did[] = ['fa-skull-crossbones', 'kills', number_format($total['kills']), trans_choice('hr-manager::my-corp.act_losses', (int) $total['losses'], ['n' => number_format($total['losses'])])];
    }

    // [label, value, note]
    $gave = [];
    if ($total['corp_cut'] > 0) {
        $gave[] = ['gave_cut', $isk($total['corp_cut']), null];
    }
    if ($activity['knows']['tax'] && $total['tax_paid'] + $total['tax_open'] > 0) {
        $gave[] = ['gave_tax', $isk($total['tax_paid']), null];
        if ($total['tax_open'] > 0) {
            $gave[] = ['gave_tax_open', $isk($total['tax_open']), $activity['tax_late'] > 0 ? trans_choice('hr-manager::my-corp.gave_tax_late', $activity['tax_late'], ['n' => $activity['tax_late']]) : null];
        }
    }
    if ($activity['buyback'] && $activity['buyback']['completed_count'] > 0) {
        $gave[] = ['gave_buyback', $isk($activity['buyback']['raw_value']), trans_choice('hr-manager::my-corp.gave_buyback_note', $activity['buyback']['completed_count'], ['n' => $activity['buyback']['completed_count']])];
    }
    if ($activity['knows']['paid_in'] && $total['paid_in'] > 0) {
        $gave[] = ['gave_all', $isk($total['paid_in']), null];
    }

    $joined = [];
    if ($activity['presence'] && $activity['presence']['eve'] !== null) {
        $joined[] = ['part_eve', $hours($activity['presence']['eve']), null];
    }
    if ($activity['presence'] && $activity['presence']['voice'] !== null) {
        $joined[] = ['part_voice', $hours($activity['presence']['voice']), null];
    }
    if ($activity['fleets']) {
        $joined[] = ['part_fleets', number_format($activity['fleets']['called']), $activity['fleets']['planned'] > 0 ? trans('hr-manager::my-corp.part_fleets_planned', ['n' => $activity['fleets']['planned']]) : null];
    }
    if ($activity['ops']) {
        $joined[] = ['part_ops', trans('hr-manager::my-corp.part_ops_of', ['n' => $activity['ops']['attended'], 'total' => $activity['ops']['total']]), null];
    }
    if ($activity['moon']) {
        $joined[] = ['part_moon', $isk($activity['moon']['value']), trans('hr-manager::my-corp.part_moon_note', ['moons' => trans_choice('hr-manager::my-corp.part_moons', $activity['moon']['moons'], ['n' => $activity['moon']['moons']]), 'days' => $activity['moon']['window']])];
    }
    if ($activity['blueprints']) {
        $joined[] = ['part_blueprints', number_format($activity['blueprints']['total_requests']), trans('hr-manager::my-corp.part_blueprints_note', ['n' => $activity['blueprints']['fulfilled'], 'open' => $activity['blueprints']['pending'] + $activity['blueprints']['approved']])];
    }
@endphp
<div class="mc-head">
    <h4><i class="fas fa-bolt"></i> {{ trans_choice('hr-manager::my-corp.activity_title', $activity['months'], ['n' => $activity['months']]) }}</h4>
    <span class="text-muted small">{{ trans_choice('hr-manager::my-corp.activity_who', count($activity['characters']), ['n' => count($activity['characters']), 'corp' => $corpName]) }}</span>
</div>

@if(empty($did) && empty($gave) && empty($joined))
    <p class="text-muted">{{ trans('hr-manager::my-corp.activity_nothing') }}</p>
@else
    @if($did)
        <div class="mc-tiles">
            @foreach($did as [$icon, $label, $value, $note])
                <div class="mc-tile">
                    <span class="mc-tile-icon"><i class="fas {{ $icon }}"></i></span>
                    <div>
                        <div class="mc-tile-label">{{ trans('hr-manager::my-corp.' . $label) }}</div>
                        @php $star = $label === 'act_ratting' && $total['ratting'] > 0 && ($activity['ratting_cut'] ?? 0) > 0; @endphp
                        <div class="mc-tile-value{{ $star ? ' mc-one-line' : '' }}">{{ $value }} @if($star) @include('hr-manager::my-corp.partials._slow_count', ['isk' => $activity['ratting_cut'], 'seconds' => \HrManager\Services\MemberActivityService::starSeconds($activity['ratting_place'] ?? null)]) @endif</div>
                        @if($note)
                            <div class="mc-tile-note">{{ $note }}</div>
                        @endif
                        @if($star)
                            <div class="mc-tile-note" id="mc-star-says" hidden></div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="mc-panels">
        @foreach([['gave_title', $gave], ['part_title', $joined]] as [$heading, $lines])
            @if($lines)
                <div class="mc-panel">
                    <h5>{{ trans('hr-manager::my-corp.' . $heading) }}</h5>
                    <ul class="mc-highlights">
                        @foreach($lines as [$label, $value, $note])
                            <li>
                                <span class="mc-hl-label">{{ trans('hr-manager::my-corp.' . $label) }}</span>
                                <span class="mc-hl-value">{{ $value }}
                                    @if($note)
                                        <small class="text-muted">{{ $note }}</small>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </div>

    @include('hr-manager::my-corp.partials._by_character', [
        'people'  => $activity['characters'],
        'names'   => array_column($characters, 'name', 'character_id'),
        'totals'  => $total,
        'open'    => true,
        'columns' => [
            'ratting'  => [trans('hr-manager::my-corp.act_ratting'), $isk],
            'missions' => [trans('hr-manager::my-corp.act_missions'), $isk],
            'ore'      => [trans('hr-manager::my-corp.act_ore'), $isk],
            'trade'    => [trans('hr-manager::my-corp.act_trade'), $isk],
            'industry' => [trans('hr-manager::my-corp.act_industry'), fn ($v) => number_format($v)],
            'planets'  => [trans('hr-manager::my-corp.act_planets'), fn ($v) => number_format($v)],
            'kills'    => [trans('hr-manager::my-corp.kills'), fn ($v) => number_format($v)],
            'losses'   => [trans('hr-manager::my-corp.losses'), fn ($v) => number_format($v)],
            'corp_cut' => [trans('hr-manager::my-corp.col_corp_cut'), $isk],
            'tax_paid' => [trans('hr-manager::my-corp.col_tax_paid'), $isk],
            'tax_open' => [trans('hr-manager::my-corp.col_tax_open'), $isk],
        ],
    ])
@endif

<div class="mc-foot">
    <h5><i class="fas fa-info-circle"></i> {{ trans('hr-manager::my-corp.activity_foot_title') }}</h5>
    <p>{{ trans('hr-manager::my-corp.' . match (count($activity['sources'])) {
        2 => 'source_both',
        1 => $activity['sources'][0] === 'ratting-manager' ? 'source_ratting' : 'source_mining',
        default => 'source_seat',
    }) }}</p>
    <p>{{ trans('hr-manager::my-corp.activity_foot') }} {{ trans('hr-manager::my-corp.activity_updated', ['when' => \Carbon\Carbon::parse($activity['updated'])->diffForHumans()]) }}</p>
</div>

@include('hr-manager::partials._more_plugins', ['page' => 'my-corp'])
