{{-- A year or all time, by character. Takes $tiles, a year card. Closed, since
     the tiles above it add everybody up. --}}
@php
    $isk = fn ($v) => \HrManager\Support\Figures::isk($v);
@endphp
@include('hr-manager::my-corp.partials._by_character', [
    'people'  => $tiles['characters'],
    'names'   => $tiles['character_names'],
    'totals'  => $tiles['totals'] + ['corp_cut' => $tiles['corp_cut']],
    'open'    => false,
    'columns' => [
        'kills'     => [trans('hr-manager::my-corp.kills'), fn ($v) => number_format($v)],
        'losses'    => [trans('hr-manager::my-corp.losses'), fn ($v) => number_format($v)],
        'pve_isk'   => [trans('hr-manager::my-corp.pve_isk'), $isk],
        'corp_cut'  => [trans('hr-manager::my-corp.col_corp_cut'), $isk],
        'mined_m3'  => [trans('hr-manager::my-corp.mined'), fn ($v) => \HrManager\Support\Figures::m3($v)],
        'mined_isk' => [trans('hr-manager::my-corp.col_ore_value'), $isk],
    ],
])
