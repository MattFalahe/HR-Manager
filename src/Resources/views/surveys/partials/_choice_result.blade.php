{{-- One tick-box question's counts as bars. Takes $q, $entry (its tally) and
     $respondents; the share is of everybody who answered the survey, since a
     tick-any question can be ticked more than once per person. --}}
<div class="mb-3">
    <div class="mc-prompt font-weight-bold mb-1">{{ $q->prompt }}</div>
    @php $topCount = max(array_values($entry['counts']) ?: [0]); @endphp
    @foreach($entry['counts'] as $option => $count)
        @php $share = $respondents > 0 ? round($count / $respondents * 100) : 0; @endphp
        <div class="mc-result-line">
            <span>{{ $option }}</span>
            <div class="mc-result-bar"><span style="width: {{ $topCount > 0 ? round($count / $topCount * 100) : 0 }}%"></span></div>
            <span class="text-right">{{ $count }} <small class="text-muted">({{ $share }}%)</small></span>
        </div>
    @endforeach
</div>
