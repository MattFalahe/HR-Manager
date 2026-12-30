{{-- Which corporation a page is about. Takes $corporations (names by id, or
     what corporationOptions() gives), $corporationId, $pickerRoute and
     $pickerMore, what else to keep in the address. Says the name on its own
     when there is nothing to pick. --}}
@php
    $pickerRows = $corporations instanceof \Illuminate\Support\Collection;
    $pickerName = $pickerRows
        ? data_get($corporations->firstWhere('corporation_id', $corporationId), 'name')
        : ($corporations[$corporationId] ?? null);
@endphp
<form method="GET" action="{{ route($pickerRoute) }}" class="d-flex align-items-center flex-wrap mb-3" style="gap: 8px;">
    <label for="hr-corp" class="mb-0">{{ trans('hr-manager::member-page.corporation') }}</label>
    @if(count($corporations) > 1)
        <select id="hr-corp" name="corporation_id" class="form-control form-control-sm w-auto" style="max-width: 100%;" onchange="this.form.submit()">
            {{-- One SeAT has no name for yet. Without it the list would show
                 another corporation as the one on screen. --}}
            @if($pickerName === null)
                <option value="{{ $corporationId }}" selected>#{{ $corporationId }}</option>
            @endif
            @if($pickerRows)
                @include('hr-manager::partials._corporation_options', ['picked' => $corporationId, 'tickers' => true])
            @else
                @foreach($corporations as $id => $name)
                    <option value="{{ $id }}" {{ $id === $corporationId ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            @endif
        </select>
        <noscript><button type="submit" class="btn btn-sm btn-hr-secondary">OK</button></noscript>
    @else
        <strong id="hr-corp">{{ $pickerName ?? '#' . $corporationId }}</strong>
    @endif
    @foreach($pickerMore as $field => $value)
        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
    @endforeach
</form>
