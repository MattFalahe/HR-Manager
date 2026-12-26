{{-- What happened to a survey or a report. Takes $timeline (entries from
     TimelineService), $timelineNames by character and $timelineOf, 'survey' or
     'report'. --}}
@php
    $icons = [
        'created' => 'fa-plus', 'copied' => 'fa-copy', 'edited' => 'fa-pen', 'scheduled' => 'fa-clock', 'unscheduled' => 'fa-undo',
        'opened' => 'fa-play', 'opened_unknown' => 'fa-play', 'reminded' => 'fa-bell', 'closes_moved' => 'fa-calendar-alt', 'shared' => 'fa-eye', 'unshared' => 'fa-eye-slash',
        'closed' => 'fa-stop', 'exported' => 'fa-file-csv',
        'sent' => 'fa-paper-plane', 'added' => 'fa-reply', 'answered' => 'fa-comment', 'noted' => 'fa-sticky-note', 'status' => 'fa-exchange-alt',
    ];
    $say = function (array $e) use ($timelineOf): string {
        $old = (string) $e['old'];
        $new = (string) $e['new'];
        $key = 'hr-manager::timeline.' . $timelineOf . '_' . $e['event'];
        if ($e['event'] === 'edited') {
            $new = implode(', ', array_map(fn ($part) => trans('hr-manager::timeline.part_' . $part), explode(',', $new)));
        } elseif ($e['event'] === 'status') {
            $old = trans('hr-manager::reports.status_' . $old);
            $new = trans('hr-manager::reports.status_' . $new);
            $key .= $e['reason'] === null ? '_answered' : '';
        } elseif (in_array($e['event'], ['closes_moved', 'scheduled', 'reminded'], true)) {
            $date = fn (string $at) => $at === '' ? trans('hr-manager::timeline.none') : \Carbon\Carbon::parse($at)->format('j M Y H:i');
            [$old, $new] = [$date($old), $date($new)];
        }

        return trans($key, ['old' => $old, 'new' => $new]);
    };
@endphp
<style>
    .hr-manager-wrapper .hr-timeline { list-style: none; padding: 0; margin: 0; }
    .hr-manager-wrapper .hr-timeline li { display: flex; gap: 12px; padding: 8px 0; border-bottom: 1px dashed var(--hr-border); color: var(--hr-text-light); }
    .hr-manager-wrapper .hr-timeline li:last-child { border-bottom: none; }
    .hr-manager-wrapper .hr-timeline li > i { flex: 0 0 18px; margin-top: 4px; text-align: center; color: #8fa3ff; }
    .hr-manager-wrapper .hr-timeline li > div { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .hr-manager-wrapper .hr-timeline small { margin-left: 6px; color: #a9b0bb !important; white-space: nowrap; }
    .hr-manager-wrapper .hr-timeline p { margin: 4px 0 0; white-space: pre-line; }
    .hr-manager-wrapper .hr-timeline p span { color: #a9b0bb !important; }
</style>
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-history"></i> {{ trans('hr-manager::timeline.title') }}</h3>
    </div>
    <div class="card-body">
        <ul class="hr-timeline">
            @foreach($timeline as $e)
                <li>
                    <i class="fas {{ $icons[$e['event']] ?? 'fa-circle' }}"></i>
                    <div>
                        <strong>{{ $say($e) }}</strong>
                        @if($e['user_id'] !== null)
                            {{ trans('hr-manager::timeline.by', ['name' => $timelineNames[$e['character_id']] ?? ('User #' . $e['user_id'])]) }}
                        @elseif(in_array($e['event'], ['opened', 'closed'], true))
                            {{ trans('hr-manager::timeline.by_itself') }}
                        @endif
                        <small>{{ $e['at']->format('j M Y H:i') }}</small>
                        @if($e['reason'] !== null)
                            <p><span>{{ trans('hr-manager::timeline.reason') }}:</span> {{ $e['reason'] }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
