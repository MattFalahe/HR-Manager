{{-- What the member sent and everything said since. The member's page passes
     only what was written to them; notes reach the page HR handles it on. --}}
@php
    $nameOf = fn ($row) => $names[$row->character_id] ?? ('User #' . $row->user_id);
@endphp
<div class="mc-said">
    <div class="mc-said-who">
        <strong>{{ $nameOf($report) }}</strong>
        <small>{{ $report->created_at->format('j M Y H:i') }}</small>
    </div>
    @if($report->about)
        <p class="mc-said-about"><strong>{{ trans('hr-manager::reports.about') }}:</strong> {{ $report->about }}</p>
    @endif
    <div class="mc-said-text">{{ $report->body }}</div>
</div>
@foreach($messages as $message)
    @php $isNote = $message->visibility !== 'public'; @endphp
    <div class="mc-said {{ $isNote ? 'note' : ($message->from_hr ? 'hr' : '') }}">
        <div class="mc-said-who">
            <strong>{{ $nameOf($message) }}</strong>
            @if($isNote)
                <span class="badge badge-warning"><i class="fas fa-lock"></i> {{ trans('hr-manager::reports.note_' . $message->visibility) }}</span>
            @elseif($message->from_hr)
                <span class="badge badge-primary">{{ trans('hr-manager::reports.by_hr') }}</span>
            @endif
            <small>{{ $message->created_at->format('j M Y H:i') }}</small>
        </div>
        <div class="mc-said-text">{{ $message->body }}</div>
    </div>
@endforeach
