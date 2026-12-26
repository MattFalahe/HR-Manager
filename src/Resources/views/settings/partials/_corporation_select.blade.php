{{-- A corporation dropdown on a page that has many of them. SeAT keeps every
     corporation it ever came across, thousands on an older install, so writing
     the list into each dropdown made this page megabytes. It is on the page
     once, in _corporation_list, and the browser fills the dropdowns from it.
     The one picked is written here, so a form still saves it without scripts.

     $selectName   form field
     $blankLabel   what no corporation at all is called
     $picked       id of the one selected, 0 for none
     $selectClass  optional --}}
@php $csPicked = (int) ($picked ?? 0); @endphp
<select name="{{ $selectName }}" class="form-control {{ $selectClass ?? '' }}" data-hr-corporations>
    <option value="" {{ $csPicked === 0 ? 'selected' : '' }}>{{ $blankLabel }}</option>
    @if($csPicked > 0)
        <option value="{{ $csPicked }}" selected data-hr-picked>{{ $corpNameLookup[$csPicked] ?? '#' . $csPicked }}</option>
    @endif
</select>
