{{-- What needs the member first, then what HR wants to say, then the year so far. --}}
@foreach($surveysWaiting as $entry)
    <div class="mc-call">
        <i class="fas fa-poll"></i>
        <span class="mc-call-text">
            {{ trans('hr-manager::my-corp.survey_waiting', ['title' => $entry['survey']->title]) }}
            @if($entry['survey']->closes_at)
                <small>{{ trans('hr-manager::my-corp.closes_at', ['date' => $entry['survey']->closes_at->format('j F Y H:i')]) }}</small>
            @endif
        </span>
        <a href="{{ route('hr-manager.my-corp.survey', $entry['survey']->id) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.survey_answer') }}</a>
    </div>
@endforeach
@foreach($reportsUnread as $r)
    <div class="mc-call">
        <i class="fas fa-inbox"></i>
        <span class="mc-call-text">{{ trans('hr-manager::reports.answer_waiting', ['title' => $r->subject]) }}</span>
        <a href="{{ route('hr-manager.my-corp.report', $r->id) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::reports.read_it') }}</a>
    </div>
@endforeach
@foreach($altsAnswered as $c)
    <div class="mc-call">
        <i class="fas fa-user-plus"></i>
        <span class="mc-call-text">{{ trans('hr-manager::alts.' . ($altRequests[$c['character_id']]->status === 'invited' ? 'told_invited' : 'told_declined'), ['name' => $c['name']]) }}</span>
        <a href="{{ $tabLink('characters') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.see_characters') }}</a>
    </div>
@endforeach
@foreach($otherCorps as $otherId => $counts)
    @php
        $things = [];
        foreach (array_filter($counts) as $kind => $n) {
            $things[] = trans_choice('hr-manager::my-corp.other_corp_' . $kind, $n, ['n' => $n]);
        }
    @endphp
    <div class="mc-call">
        <i class="fas fa-building"></i>
        <span class="mc-call-text">{{ trans('hr-manager::my-corp.other_corp', ['corp' => $corporations[$otherId], 'things' => implode(', ', $things)]) }}</span>
        <a href="{{ route('hr-manager.my-corp.index', ['corp' => $otherId, 'tab' => 'overview']) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.other_corp_open') }}</a>
    </div>
@endforeach
@if(!empty($keysLost))
    <div class="mc-call warn">
        <i class="fas fa-unlink"></i>
        <span class="mc-call-text">{{ trans_choice('hr-manager::my-corp.keys_lost', count($keysLost), ['names' => implode(', ', array_column($keysLost, 'name'))]) }}</span>
        <a href="{{ $tabLink('characters') }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.see_characters') }}</a>
    </div>
@endif

@if($message !== '')
    @include('hr-manager::my-corp.partials._message')
@endif

<div class="mc-head">
    <h4><i class="fas fa-star"></i> {{ trans('hr-manager::my-corp.year_title', ['year' => $year, 'corp' => $corpName]) }}</h4>
    <a href="{{ $tabLink('year') }}">{{ trans('hr-manager::my-corp.see_year') }} <i class="fas fa-arrow-right"></i></a>
</div>
@if(!$card['has_any'] && $card['days_in_corp'] === 0)
    <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.year_nothing', ['year' => $year]) }}</p>
@else
    @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $card])
@endif
@if(empty($card['computed_at']) && empty($coverage))
    <p class="text-muted small mt-3 mb-0">{{ trans('hr-manager::my-corp.not_built_yet') }}</p>
@endif
