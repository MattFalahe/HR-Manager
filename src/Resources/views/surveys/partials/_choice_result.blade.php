{{-- One tick-box question's counts as bars. Takes $q, $entry (its tally) and
     $respondents; the share is of everybody who answered the survey, since a
     tick-any question can be ticked more than once per person. On a weighted
     survey the bars go by votes and the people come after them. --}}
<div class="mb-3">
    <div class="mc-prompt font-weight-bold mb-1">{{ $q->prompt }}</div>
    @php
        $byVotes = $entry['weighted']['shares'] ?? null;
        $lengths = $byVotes ?? $entry['counts'];
        $longest = max(array_values($lengths) ?: [0]);
    @endphp
    @foreach($entry['counts'] as $option => $count)
        @php $share = $respondents > 0 ? round($count / $respondents * 100) : 0; @endphp
        <div class="mc-result-line {{ $byVotes === null ? '' : 'mc-by-votes' }}">
            <span>{{ $option }}</span>
            <div class="mc-result-bar"><span style="width: {{ $longest > 0 ? round(($lengths[$option] ?? 0) / $longest * 100) : 0 }}%"></span></div>
            @if($byVotes === null)
                <span class="text-right">{{ $count }} <small class="text-muted">({{ $share }}%)</small></span>
            @else
                <span class="text-right"><strong>{{ $byVotes[$option] ?? 0 }}%</strong> <small class="text-muted">{{ trans_choice('hr-manager::surveys.people_behind', $count, ['n' => $count, 'share' => $share]) }}</small></span>
            @endif
        </div>
    @endforeach
</div>
