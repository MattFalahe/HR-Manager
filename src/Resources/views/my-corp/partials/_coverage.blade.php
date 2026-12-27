{{-- How far back the figures go and whose they are. Takes $coverage, $computedAt
     and $plugins, the ones with a hand in them. --}}
@php
    $plugins = $plugins ?? [];
    $cov = [];
    foreach (['killmails', 'wallet', 'mining'] as $kind) {
        if (!empty($coverage[$kind])) {
            $cov[] = trans('hr-manager::my-corp.coverage_' . $kind, ['date' => \Carbon\Carbon::parse($coverage[$kind])->format('j M Y')]);
        }
    }
@endphp
<div class="mc-foot">
    <h5><i class="fas fa-info-circle"></i> {{ trans('hr-manager::my-corp.coverage_title') }}</h5>
    @if(empty($computedAt) && empty($coverage))
        <p>{{ trans('hr-manager::my-corp.not_built_yet') }}</p>
    @elseif(empty($cov))
        <p>{{ trans('hr-manager::my-corp.coverage_none') }}</p>
    @else
        <p>{{ implode(' · ', $cov) }}.</p>
    @endif
    @if(array_intersect(['ratting-manager', 'mining-manager'], $plugins))
        <p>{{ trans('hr-manager::my-corp.' . (count(array_intersect(['ratting-manager', 'mining-manager'], $plugins)) === 2 ? 'source_both' : (in_array('ratting-manager', $plugins, true) ? 'source_ratting' : 'source_mining'))) }}</p>
    @endif
    <p>
        {{ trans('hr-manager::my-corp.coverage_note') }}
        @if(!empty($computedAt))
            {{ trans('hr-manager::my-corp.updated', ['when' => \Carbon\Carbon::parse($computedAt)->diffForHumans()]) }}
        @endif
    </p>
</div>
