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
@foreach($leavesAnswered as $l)
    <div class="mc-call">
        <i class="fas fa-umbrella-beach"></i>
        <span class="mc-call-text">{{ trans('hr-manager::leave.told_' . $l->status, ['from' => $l->starts_on->format('j F Y'), 'to' => $l->ends_on?->format('j F Y')]) }}</span>
        <a href="{{ $tabLink('leave') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::leave.see') }}</a>
    </div>
@endforeach
@if($leaveNow)
    @php
        $leaveEnds = $leaveNow->ends_on;
        $endsSoon = $leaveEnds !== null && now()->startOfDay()->diffInDays($leaveEnds, false) <= \HrManager\Services\LeaveService::ENDS_SOON;
    @endphp
    <div class="mc-call {{ $endsSoon ? 'warn' : '' }}">
        <i class="fas fa-umbrella-beach"></i>
        <span class="mc-call-text">
            {{ $leaveEnds ? trans('hr-manager::leave.on_leave_until', ['date' => $leaveEnds->format('j F Y')]) : trans('hr-manager::leave.on_leave_open') }}
            @if($endsSoon)
                <small>{{ trans('hr-manager::leave.ends_soon') }}</small>
            @endif
        </span>
        <a href="{{ $tabLink('leave') }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::leave.see') }}</a>
    </div>
@endif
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

@if(!empty($keysShort))
    <div class="mc-call warn">
        <i class="fas fa-key"></i>
        <span class="mc-call-text">{{ trans_choice('hr-manager::my-corp.keys_short', count($keysShort), ['names' => implode(', ', array_column($keysShort, 'name'))]) }}</span>
        <a href="{{ $tabLink('characters') }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::my-corp.see_characters') }}</a>
    </div>
@endif

@if($message !== '')
    @include('hr-manager::my-corp.partials._message')
@endif
{{-- Only the posts marked for this tab. The count on the Info board tab says
     when there are others. --}}
@foreach($postsFeatured as $post)
    <article class="mc-panel mc-from-hr mc-post">
        <h5>
            <i class="fas fa-newspaper"></i> {{ $post->title }}
            @if($postsNew->contains('id', $post->id))
                <span class="badge badge-danger">{{ trans('hr-manager::board.new') }}</span>
            @endif
        </h5>
        @include('hr-manager::board._squads', ['squadNames' => $postSquads[$post->id] ?? []])
        <small>@include('hr-manager::board._byline')</small>
        <div class="mc-message">{!! $post->html() !!}</div>
    </article>
@endforeach

<div class="mc-head">
    <h4><i class="fas fa-star"></i> {{ trans('hr-manager::my-corp.year_title', ['year' => $year, 'corp' => $corpName]) }}</h4>
    <a href="{{ $tabLink('year') }}">{{ trans('hr-manager::my-corp.see_year') }} <i class="fas fa-arrow-right"></i></a>
</div>
@if($year !== $years[0])
    <p class="text-muted">{{ trans('hr-manager::my-corp.year_over', ['year' => $year]) }} <a href="{{ $tabLink('year', ['year' => $years[0]]) }}">{{ trans('hr-manager::my-corp.year_new', ['year' => $years[0]]) }}</a></p>
@endif
@if(!$card['has_any'] && $card['days_in_corp'] === 0)
    <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.year_nothing', ['year' => $year]) }}</p>
@else
    @include('hr-manager::my-corp.partials._year_tiles', ['tiles' => $card])
@endif
@if(empty($card['computed_at']) && empty($coverage))
    <p class="text-muted small mt-3 mb-0">{{ trans('hr-manager::my-corp.not_built_yet') }}</p>
@endif
