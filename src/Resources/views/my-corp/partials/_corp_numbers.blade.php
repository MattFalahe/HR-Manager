{{-- The corporation's year, above a survey and on its results. Takes $numbers
     (a corpYear array, live or frozen), $corporationName and $frozen. --}}
@php $nt = $numbers['totals'] ?? []; @endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-flag"></i> {{ trans('hr-manager::my-corp.corp_year', ['corp' => $corporationName, 'year' => $numbers['year'] ?? '']) }}</h3>
    </div>
    <div class="card-body">
        @if(empty($numbers['has_any']))
            <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.corp_none', ['year' => $numbers['year'] ?? '']) }}</p>
        @else
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-value">{{ number_format($nt['kills'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_kills') }}</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">{{ number_format($nt['losses'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_losses') }}</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">{{ \HrManager\Support\Figures::isk($nt['isk_in'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_isk_in') }}</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">{{ \HrManager\Support\Figures::isk($nt['isk_out'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_isk_out') }}</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">{{ \HrManager\Support\Figures::isk($nt['pve_isk'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_pve') }}</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value">{{ \HrManager\Support\Figures::m3($nt['mined_m3'] ?? 0) }}</div>
                    <div class="stat-label">{{ trans('hr-manager::my-corp.corp_mined') }}</div>
                </div>
            </div>
            <div class="row mt-3">
                @foreach(['income' => 'corp_top_income', 'spending' => 'corp_top_spending'] as $side => $label)
                    @if(!empty($numbers[$side]))
                        <div class="col-md-6">
                            <span class="text-muted small">{{ trans('hr-manager::my-corp.' . $label) }}</span>
                            <ul class="mc-highlights">
                                @foreach($numbers[$side] as $refType => $isk)
                                    <li>
                                        <span class="mc-hl-label">{{ ucfirst(str_replace('_', ' ', $refType)) }}</span>
                                        <span class="mc-hl-value">{{ \HrManager\Support\Figures::isk($isk) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
            </div>
            <p class="text-muted small mt-2 mb-0">
                @if(!empty($frozen))
                    {{ trans('hr-manager::my-corp.corp_frozen') }}
                @endif
                {{ trans('hr-manager::my-corp.corp_note') }}
            </p>
        @endif
    </div>
</div>
