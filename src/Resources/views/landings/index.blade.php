@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::landings.landings'))
@section('page_header', trans('hr-manager::landings.landings'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::partials._card_tabs_styles')
@endpush

@section('full')
<div class="hr-manager-wrapper">

    {{-- The tab is in the query string, not the path: SeAT marks a menu entry
         as the current one only when the path is exactly its own. --}}
    <div class="card card-dark card-tabs hr-corp-tabs">
        <div class="card-header p-0 pt-1">
            <ul class="nav nav-tabs">
                @foreach(['pages' => 'fa-bullhorn', 'templates' => 'fa-clipboard-list'] as $key => $icon)
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('hr-manager.landings.index', $key === 'pages' ? [] : ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>
                            <i class="fas {{ $icon }}"></i> {{ trans('hr-manager::landings.tab_' . $key) }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="card-body p-0">
            @include('hr-manager::landings.tabs.' . $tab)
        </div>
    </div>

</div>
@endsection
