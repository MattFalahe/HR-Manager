{{-- The five figures of a year. Takes $tiles, a year card. --}}
@php $tt = $tiles['totals']; @endphp
<div class="stats-grid">
    <div class="stat-item">
        <div class="stat-value">{{ number_format($tiles['days_in_corp']) }}</div>
        <div class="stat-label">{{ trans('hr-manager::my-corp.days_in_corp') }}</div>
    </div>
    <div class="stat-item">
        <div class="stat-value">{{ number_format($tt['kills']) }}</div>
        <div class="stat-label">{{ trans('hr-manager::my-corp.kills') }}</div>
        <div class="mc-tile-note">{{ trans('hr-manager::my-corp.final_blows', ['n' => number_format($tt['final_blows'])]) }}</div>
    </div>
    <div class="stat-item">
        <div class="stat-value">{{ number_format($tt['losses']) }}</div>
        <div class="stat-label">{{ trans('hr-manager::my-corp.losses') }}</div>
    </div>
    <div class="stat-item">
        <div class="stat-value">{{ \HrManager\Support\Figures::isk($tt['pve_isk']) }}</div>
        <div class="stat-label">{{ trans('hr-manager::my-corp.pve_isk') }}</div>
        <div class="mc-tile-note">{{ trans('hr-manager::my-corp.pve_isk_note') }}</div>
    </div>
    <div class="stat-item">
        <div class="stat-value">{{ \HrManager\Support\Figures::m3($tt['mined_m3']) }}</div>
        <div class="stat-label">{{ trans('hr-manager::my-corp.mined') }}</div>
        @if($tt['mined_isk'] > 0)
            <div class="mc-tile-note">{{ trans('hr-manager::my-corp.mined_value', ['isk' => \HrManager\Support\Figures::isk($tt['mined_isk'])]) }}</div>
        @endif
    </div>
</div>
