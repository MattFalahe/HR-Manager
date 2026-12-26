{{-- How much each answer counts for, in the editor of a survey that has not
     opened. Contribution can only be picked where a plugin measures it. --}}
@php
    $measured = app(\HrManager\Services\VoteValueService::class)->areas();
    $voteKind = old('vote_kind', $survey->voteKind());
    $plugins = \HrManager\Services\Ecosystem\PluginStatus::PLUGINS;
@endphp
<div class="form-row mt-3">
    <div class="form-group col-md-8 mb-0">
        <label for="s-votes">{{ trans('hr-manager::surveys.vote_value') }}</label>
        <select id="s-votes" name="vote_kind" class="form-control">
            @foreach(\HrManager\Services\VoteValueService::KINDS as $kind)
                @php $needsPlugin = $kind === 'contribution' && $measured === []; @endphp
                <option value="{{ $kind }}" {{ $voteKind === $kind ? 'selected' : '' }} {{ $needsPlugin && $voteKind !== $kind ? 'disabled' : '' }}>{{ trans('hr-manager::surveys.vote_' . $kind) }}{{ $needsPlugin ? ' ' . trans('hr-manager::surveys.vote_not_installed') : '' }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-group col-md-4 mb-0" data-votes="characters contribution">
        <label for="s-vote-max">{{ trans('hr-manager::surveys.vote_max') }}</label>
        <input id="s-vote-max" type="number" name="vote_max" class="form-control"
               min="{{ \HrManager\Services\VoteValueService::HIGHEST_FROM }}" max="{{ \HrManager\Services\VoteValueService::HIGHEST_TO }}"
               value="{{ old('vote_max', $survey->vote_max) }}">
    </div>
</div>
<small class="form-text text-muted" data-votes="equal">{{ trans('hr-manager::surveys.vote_equal_help') }}</small>
<small class="form-text text-muted" data-votes="characters">{{ trans('hr-manager::surveys.vote_characters_help') }}</small>
<small class="form-text text-muted" data-votes="contribution">
    {{ trans('hr-manager::surveys.vote_contribution_help', ['months' => \HrManager\Services\PlayerActivityService::window(), 'lowest' => \HrManager\Services\VoteValueService::LOWEST, 'highest' => \HrManager\Services\VoteValueService::HIGHEST]) }}
    @if($measured)
        {{ trans('hr-manager::surveys.vote_measures', ['areas' => implode(', ', array_map(fn ($area) => trans('hr-manager::surveys.vote_area_' . $area), $measured))]) }}
    @endif
</small>
<small class="form-text text-muted" data-votes="characters contribution">{{ trans_choice('hr-manager::surveys.vote_alts_help', \HrManager\Services\VoteValueService::altDays((int) $survey->corporation_id)) }}</small>
@if($measured === [])
    <small class="form-text text-muted">
        <i class="fas fa-puzzle-piece"></i> {{ trans('hr-manager::surveys.vote_needs') }}
        @foreach(['mining-manager', 'ratting-manager', 'seat-broadcast', 'manager-core'] as $key)
            <a href="{{ $plugins[$key]['url'] }}" target="_blank" rel="noopener noreferrer">{{ $plugins[$key]['name'] }}</a>{{ $loop->last ? '' : ',' }}
        @endforeach
    </small>
@endif
<small class="form-text text-warning" data-votes="characters contribution" id="s-votes-anon"><i class="fas fa-user-secret"></i> {{ trans('hr-manager::surveys.vote_anonymous_help') }}</small>
