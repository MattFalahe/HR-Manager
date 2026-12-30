{{-- How many of a player's characters in the corp have lost their key.
     Takes $keys, character id => has a working key, as accountsInCorp() gives it. --}}
@php $keysLost = count(array_filter($keys, fn ($works) => !$works)); @endphp
@if($keysLost > 0 && $keysLost === count($keys))
    <span class="badge ml-1" style="background: rgba(220,53,69,0.20); color: #ff8a95; font-size: 0.68rem;"
          title="{{ trans('hr-manager::players.keys_none_tip') }}">
        <i class="fas fa-key"></i> {{ trans('hr-manager::players.keys_none') }}
    </span>
@elseif($keysLost > 0)
    <span class="badge ml-1" style="background: rgba(224,168,0,0.18); color: #e0a800; font-size: 0.68rem;"
          title="{{ trans('hr-manager::players.keys_some_tip') }}">
        <i class="fas fa-key"></i> {{ trans_choice('hr-manager::players.keys_some', $keysLost, ['count' => $keysLost]) }}
    </span>
@endif
