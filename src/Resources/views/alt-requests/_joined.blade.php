{{-- Alts of members that joined with nobody on record as inviting them. Takes
     $events, $names, $corporations and $invites, or $saidBy for the ones
     somebody has explained. --}}
@foreach($events as $event)
    @php
        $corp = $corporations[$event->corporation_id] ?? ('#' . $event->corporation_id);
        $invite = $invites[$event->id] ?? null;
    @endphp
    <div class="mc-char mc-alt">
        <img src="https://images.evetech.net/characters/{{ $event->character_id }}/portrait?size=128" alt="">
        <div class="mc-alt-who">
            <strong>{{ $names[$event->character_id] ?? ('#' . $event->character_id) }}</strong>
            @if($event->main_character_id && $event->main_character_id !== $event->character_id)
                <span class="mc-char-line"><i class="fas fa-user"></i> {{ trans('hr-manager::alts.alt_of', ['name' => $names[$event->main_character_id] ?? ('#' . $event->main_character_id)]) }}</span>
            @endif
            <span class="mc-char-line"><i class="fas fa-door-open"></i> {{ trans('hr-manager::alts.joined_seen', ['corp' => $corp, 'date' => $event->occurred_at?->format('j M Y H:i') ?? '?']) }}</span>
            @if($invite)
                <div class="mc-alt-warn">
                    <i class="fas fa-question-circle"></i>
                    {{ trans('hr-manager::alts.on_record_' . $invite['how'], [
                        'name' => $names[$invite['by_character_id']] ?? ($invite['by_user_id'] ? 'User #' . $invite['by_user_id'] : '?'),
                        'date' => $invite['at']?->format('j M Y H:i') ?? '?',
                    ]) }}
                </div>
            @endif
        </div>
        <div class="mc-alt-do">
            @if($event->reviewed_at)
                <small class="text-muted d-block">{{ trans('hr-manager::alts.said_by', ['name' => $names[$saidBy[$event->reviewed_by] ?? 0] ?? ('User #' . $event->reviewed_by), 'date' => $event->reviewed_at->format('j M Y H:i')]) }}</small>
                <div class="mc-said-text">{{ $event->review_note }}</div>
            @else
                <form method="POST" action="{{ route('hr-manager.alt-requests.explain', $event->id) }}">
                    @csrf
                    <label for="alt-who-{{ $event->id }}" class="small mb-1">{{ trans('hr-manager::alts.who_let_in') }}</label>
                    <input type="text" id="alt-who-{{ $event->id }}" name="note" class="form-control form-control-sm mb-2" maxlength="{{ \HrManager\Services\AltJoinService::MAX_NOTE }}">
                    <button type="submit" name="mine" value="1" class="btn btn-sm btn-hr-primary"><i class="fas fa-check"></i> {{ trans('hr-manager::alts.i_did') }}</button>
                    <button type="submit" class="btn btn-sm mc-quiet"><i class="fas fa-pen"></i> {{ trans('hr-manager::alts.put_on_record') }}</button>
                </form>
            @endif
        </div>
    </div>
@endforeach
