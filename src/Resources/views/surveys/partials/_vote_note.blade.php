{{-- How the votes on a weighted survey were counted. Takes $votes, as
     SurveyService::results() gives it, and $survey. --}}
<p class="small mb-1">
    <i class="fas fa-balance-scale"></i>
    {{ trans('hr-manager::surveys.votes_' . $votes['kind']) }}
    @if($votes['alt_days'] !== null)
        {{ trans_choice('hr-manager::surveys.votes_alts', $votes['alt_days']) }}
    @endif
    @if($votes['highest'] !== null)
        {{ trans('hr-manager::surveys.votes_highest', ['n' => $votes['highest']]) }}
    @endif
    @if($votes['areas'])
        {{ trans('hr-manager::surveys.vote_measures', ['areas' => implode(', ', array_map(fn ($area) => trans('hr-manager::surveys.vote_area_' . $area), $votes['areas']))]) }}
    @endif
    @if($survey->anonymous && !$votes['settled'])
        {{ trans('hr-manager::surveys.votes_wait') }}
    @elseif(!$votes['measured'] || ($votes['kind'] === 'contribution' && !$votes['areas']))
        <strong>{{ trans('hr-manager::surveys.votes_unmeasured') }}</strong>
    @else
        {{ trans('hr-manager::surveys.votes_read') }}
        {{ $votes['settled'] ? '' : trans('hr-manager::surveys.votes_so_far') }}
    @endif
</p>
