<div class="mc-head">
    <h4><i class="fas fa-trophy"></i> {{ trans('hr-manager::my-corp.all_time_totals') }}</h4>
</div>
@include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $allTime])
@include('hr-manager::my-corp.partials._months_by_character', ['tiles' => $allTime])

@include('hr-manager::my-corp.partials._chart')
@include('hr-manager::my-corp.partials._timeline')
@include('hr-manager::my-corp.partials._coverage', ['coverage' => $allTime['coverage'], 'computedAt' => $allTime['computed_at'], 'plugins' => $allTime['plugins']])
