{{-- One security issue. Takes $issue, from SecurityIssueService, and $corporationId
     for the link to the person, or null to leave them out: on their own page
     nobody has to be told whose it is. --}}
@php
    $about = array_slice($issue['characters'], 0, 4);
    $more  = count($issue['characters']) - count($about);
    // Their name is there already.
    $plain = $corporationId !== null && $issue['characters'] === [$issue['who']['name'] ?? null];
@endphp
<div class="sec-issue">
    <span class="sec-dot sec-{{ $issue['kind'] }}"></span>
    <div>
        @if($corporationId !== null)
            @if($issue['who'] === null)
                <strong>{{ trans('hr-manager::security.the_corp') }}</strong>
            @elseif($issue['who']['user_id'])
                <a href="{{ route('hr-manager.players.show', ['id' => $issue['who']['user_id'], 'corporation_id' => $corporationId]) }}"><strong>{{ $issue['who']['name'] }}</strong></a>
            @else
                <strong>{{ $issue['who']['name'] }}</strong>
            @endif
            &middot;
        @endif
        <span title="{{ trans('hr-manager::security.tip_' . $issue['kind']) }}">{{ trans('hr-manager::security.kind_' . $issue['kind']) }}:</span>
        {{ $issue['what'] }}
        @if($issue['back'])
            <span class="badge ml-1" style="background: rgba(40, 167, 69, 0.20); color: #7fd996; font-size: 0.68rem;" title="{{ trans('hr-manager::security.back_tip') }}">{{ trans('hr-manager::security.back') }}</span>
        @endif
        <small>
            @hrDate($issue['at'])
            @if($about !== [] && !$plain)
                &middot; {{ implode(', ', $about) }}{{ $more > 0 ? ' ' . trans('hr-manager::security.and_more', ['count' => $more]) : '' }}
            @endif
        </small>
    </div>
</div>
