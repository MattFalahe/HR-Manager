{{-- Under one of the member's characters that is not in the corp: ask for an
     invite, or what became of the last time they asked. --}}
@if($ask && $ask->isOpen())
    <div class="mc-alt-state">
        @if($ask->status === 'invited')
            <i class="fas fa-envelope-open-text text-success"></i> {{ trans('hr-manager::alts.mine_invited') }}
        @else
            <i class="fas fa-hourglass-half"></i> {{ trans('hr-manager::alts.mine_new', ['date' => $ask->created_at->format('j M')]) }}
        @endif
        @if($ask->answer)
            <div class="mc-said-text">{{ $ask->answer }}</div>
        @endif
        <form method="POST" action="{{ route('hr-manager.my-corp.alts.withdraw', $ask->id) }}">
            @csrf
            <button type="submit" class="btn btn-sm mc-quiet mt-1">{{ trans('hr-manager::alts.withdraw') }}</button>
        </form>
    </div>
@else
    @if($ask && $ask->status === 'declined')
        <div class="mc-alt-state">
            <i class="fas fa-times-circle text-danger"></i> {{ trans('hr-manager::alts.mine_declined') }}
            @if($ask->answer)
                <div class="mc-said-text">{{ $ask->answer }}</div>
            @endif
        </div>
    @endif
    @if($c['token_ok'])
        <details class="mc-alt-ask">
            <summary>{{ trans('hr-manager::alts.' . ($ask && $ask->status === 'declined' ? 'ask_again' : 'ask')) }}</summary>
            <form method="POST" action="{{ route('hr-manager.my-corp.alts.ask') }}">
                @csrf
                <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                <input type="hidden" name="character_id" value="{{ $c['character_id'] }}">
                <label for="alt-note-{{ $c['character_id'] }}" class="small mb-1">{{ trans('hr-manager::alts.ask_note') }}</label>
                <textarea id="alt-note-{{ $c['character_id'] }}" name="note" rows="2" class="form-control form-control-sm mb-2" maxlength="{{ \HrManager\Services\AltRequestService::MAX_TEXT }}"></textarea>
                <button type="submit" class="btn btn-sm btn-hr-primary"><i class="fas fa-user-plus"></i> {{ trans('hr-manager::alts.ask_send') }}</button>
            </form>
        </details>
    @endif
@endif
