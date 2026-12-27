<div class="mc-head">
    <h4><i class="fas fa-poll"></i> {{ trans('hr-manager::my-corp.surveys_title') }}</h4>
</div>
@foreach($surveyList as $entry)
    @php
        $s = $entry['survey'];
        $link = route('hr-manager.my-corp.survey', $s->id);
    @endphp
    <div class="mc-panel mc-survey-row">
        <div>
            <strong>{{ $s->title }}</strong>
            @if($entry['phase'] === 'open')
                <span class="badge badge-success ml-1">{{ trans('hr-manager::my-corp.survey_open') }}</span>
                @if($s->closes_at)
                    <small class="text-muted ml-1">{{ trans('hr-manager::my-corp.survey_closes', ['date' => $s->closes_at->format('j M H:i')]) }}</small>
                @endif
            @elseif($entry['phase'] === 'closing')
                <span class="badge badge-warning ml-1">{{ trans('hr-manager::my-corp.survey_closing') }}</span>
            @else
                <span class="badge badge-secondary ml-1">{{ trans('hr-manager::my-corp.survey_closed') }}</span>
            @endif
        </div>
        <div>
            @if($entry['phase'] === 'closed')
                <a href="{{ $link }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.survey_see_results') }}</a>
            @elseif($entry['answered'] && $s->anonymous)
                <span class="text-success"><i class="fas fa-check"></i> {{ trans('hr-manager::my-corp.survey_answered') }}</span>
            @elseif($entry['answered'])
                <a href="{{ $link }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.survey_change') }}</a>
            @elseif($entry['phase'] === 'open')
                <a href="{{ $link }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.survey_answer') }}</a>
            @endif
        </div>
    </div>
@endforeach
