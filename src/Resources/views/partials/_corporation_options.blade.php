{{-- The corporations of a dropdown, the ones HR looks after first. SeAT keeps
     every corporation it ever came across, hundreds on a normal install.

     $corporations  from corporationOptions()
     $picked        id of the one selected, 0 for none
     $tickers       write [TICKER] in front of the name --}}
@php
    [$coOurs, $coRest] = collect($corporations ?? [])->partition(fn ($corp) => (bool) ($corp->looked_after ?? false));
    $coGroups = array_filter([
        trans('hr-manager::menu.corps_looked_after') => $coOurs,
        trans('hr-manager::menu.corps_other') => $coRest,
    ], fn ($group) => $group->isNotEmpty());
@endphp
@foreach($coGroups as $coLabel => $coGroup)
    @if(count($coGroups) > 1)<optgroup label="{{ $coLabel }}">@endif
    @foreach($coGroup as $corp)
        <option value="{{ $corp->corporation_id }}" {{ (int) ($picked ?? 0) === (int) $corp->corporation_id ? 'selected' : '' }}>{{ ($tickers ?? false) && !empty($corp->ticker) ? '[' . $corp->ticker . '] ' : '' }}{{ $corp->name }}</option>
    @endforeach
    @if(count($coGroups) > 1)</optgroup>@endif
@endforeach
