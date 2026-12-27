{{-- The corporation's year, above a survey, on its results and on Corp Year.
     Takes $numbers (a corpYear array, live or frozen), $corporationName and
     $frozen. Only what $numbers holds is shown: what members do not get to see
     has been taken out before it comes here. $membersSee tells a director how
     much of this the members get. --}}
@php
    $nt = $numbers['totals'] ?? [];
    $isk = fn ($v) => \HrManager\Support\Figures::isk($v);
    $figures = array_intersect_key([
        'kills'    => ['corp_kills', fn ($v) => number_format($v)],
        'losses'   => ['corp_losses', fn ($v) => number_format($v)],
        'isk_in'   => ['corp_isk_in', $isk],
        'isk_out'  => ['corp_isk_out', $isk],
        'pve_isk'  => ['corp_pve', $isk],
        'mined_m3' => ['corp_mined', fn ($v) => \HrManager\Support\Figures::m3($v)],
    ], $nt);
    $membersSee = $membersSee ?? null;
@endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-flag"></i> {{ trans('hr-manager::my-corp.corp_year', ['corp' => $corporationName, 'year' => $numbers['year'] ?? '']) }}</h3>
    </div>
    <div class="card-body">
        @if(empty($numbers['has_any']))
            <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.corp_none', ['year' => $numbers['year'] ?? '']) }}</p>
        @else
            <div class="stats-grid">
                @foreach($figures as $field => [$label, $say])
                    <div class="stat-item">
                        <div class="stat-value">{{ $say($nt[$field]) }}</div>
                        <div class="stat-label">{{ trans('hr-manager::my-corp.' . $label) }}</div>
                    </div>
                @endforeach
            </div>
            @if(!empty($numbers['income']) || !empty($numbers['spending']))
                <div class="row mt-3">
                    @foreach(['income' => 'corp_top_income', 'spending' => 'corp_top_spending'] as $side => $label)
                        @if(!empty($numbers[$side]))
                            <div class="col-md-6">
                                <span class="text-muted small">{{ trans('hr-manager::my-corp.' . $label) }}</span>
                                <ul class="mc-highlights">
                                    @foreach($numbers[$side] as $refType => $amount)
                                        <li>
                                            <span class="mc-hl-label">{{ ucfirst(str_replace('_', ' ', $refType)) }}</span>
                                            <span class="mc-hl-value">{{ $isk($amount) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
            <p class="text-muted small mt-2 mb-0">
                @if(!empty($frozen))
                    {{ trans('hr-manager::my-corp.corp_frozen') }}
                @endif
                {{ trans('hr-manager::my-corp.' . (array_key_exists('isk_in', $nt) ? 'corp_note' : 'corp_note_fights')) }}
            </p>
            @if($membersSee !== null)
                <p class="small mt-2 mb-0">
                    <i class="fas fa-eye{{ $membersSee === 'all' ? '' : '-slash' }}"></i>
                    {{ trans('hr-manager::surveys.members_see_' . $membersSee) }}
                    @can('hr-manager.admin')
                        <a href="{{ route('hr-manager.settings.index') }}#my-corp">{{ trans('hr-manager::surveys.members_see_change') }}</a>
                    @endcan
                </p>
            @endif
        @endif
    </div>
</div>
