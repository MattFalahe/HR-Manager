{{-- The five figures of a year. Takes $tiles, a year card. With 'standing' in it,
     a figure also says where the member stands in the corporation. --}}
@php
    $standing = array_filter($tiles['standing'] ?? [], fn ($top) => $top !== null);
    $tt = $tiles['totals'];
    $pveNote = trans('hr-manager::my-corp.pve_isk_note');
    if (($tiles['corp_cut'] ?? 0) > 0) {
        $pveNote .= '. ' . trans('hr-manager::my-corp.corp_cut_note', ['isk' => \HrManager\Support\Figures::isk($tiles['corp_cut'])]);
    }
    $tileRows = [
        ['icon' => 'fa-calendar-day', 'label' => 'days_in_corp', 'value' => number_format($tiles['days_in_corp']), 'note' => null],
        ['icon' => 'fa-crosshairs',   'top' => 'kills', 'label' => 'kills',        'value' => number_format($tt['kills']),          'note' => trans_choice('hr-manager::my-corp.final_blows', (int) $tt['final_blows'], ['n' => number_format($tt['final_blows'])])],
        ['icon' => 'fa-bomb',         'label' => 'losses',       'value' => number_format($tt['losses']),         'note' => null],
        ['icon' => 'fa-coins',        'top' => 'pve_isk', 'label' => 'pve_isk',      'value' => \HrManager\Support\Figures::isk($tt['pve_isk']), 'note' => $pveNote],
        ['icon' => 'fa-gem',          'top' => 'mined_m3', 'label' => 'mined',        'value' => \HrManager\Support\Figures::m3($tt['mined_m3']),
            'note' => $tt['mined_isk'] > 0 ? trans('hr-manager::my-corp.mined_value', ['isk' => \HrManager\Support\Figures::isk($tt['mined_isk'])]) : null],
    ];
@endphp
<div class="mc-tiles">
    @foreach($tileRows as $tile)
        <div class="mc-tile">
            <span class="mc-tile-icon"><i class="fas {{ $tile['icon'] }}"></i></span>
            <div>
                <div class="mc-tile-label">{{ trans('hr-manager::my-corp.' . $tile['label']) }}</div>
                <div class="mc-tile-value">{{ $tile['value'] }}</div>
                @if(isset($tile['top'], $standing[$tile['top']]))
                    <div class="mc-tile-place"><i class="fas fa-trophy"></i> {{ $standing[$tile['top']] === 0 ? trans('hr-manager::my-corp.place_most') : trans('hr-manager::my-corp.place_top', ['n' => $standing[$tile['top']]]) }}</div>
                @endif
                @if($tile['note'])
                    <div class="mc-tile-note">{{ $tile['note'] }}</div>
                @endif
            </div>
        </div>
    @endforeach
</div>
@if($standing)
    <p class="text-muted small mt-2 mb-0">{{ trans('hr-manager::my-corp.place_note') }}</p>
@endif
