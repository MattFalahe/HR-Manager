{{-- Portrait and name of whoever handles an application, a dash for nobody. Takes $handler. --}}
@if($handler)
    <span class="d-inline-flex align-items-center" style="gap: 6px;" title="{{ $handler->role_label }}">
        @if($handler->character_id)
            <img src="https://images.evetech.net/characters/{{ $handler->character_id }}/portrait?size=32" alt="" class="rounded-circle" width="24" height="24" onerror="this.style.display='none'">
        @endif
        {{ $handler->mainCharacter->name ?? ('User #' . $handler->user_id) }}
    </span>
@else
    <span class="text-muted">&mdash;</span>
@endif
