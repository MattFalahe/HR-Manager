@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::landings.landings'))
@section('page_header', trans('hr-manager::menu.recruitment'))

@push('head')
@include('hr-manager::partials._stylesheet')
@endpush

@section('full')
<div class="hr-manager-wrapper">

    <div class="card card-dark card-tabs hr-corp-tabs">
        <div class="card-header p-0 pt-1">
            @include('hr-manager::partials._page_tabs_list')
        </div>
        <div class="card-body p-0">
            @include('hr-manager::landings.tabs.' . $tab)
        </div>
    </div>

</div>
@endsection
