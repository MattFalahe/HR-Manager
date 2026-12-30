@extends('web::layouts.grids.12')

@section('title', trans("hr-manager::$page.edit_title"))
@section('page_header', trans("hr-manager::$page.edit_title"))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-pen"></i> {{ trans("hr-manager::$page.edit_title") }} &middot; {{ $corporationName }}</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route("hr-manager.$page.update", $post->id) }}">
                @csrf
                @include('hr-manager::board._form')
                <button type="submit" class="btn btn-hr-primary"><i class="fas fa-save"></i> {{ trans("hr-manager::$page.save") }}</button>
                <a href="{{ route("hr-manager.$page.index", ['corporation_id' => $corporationId]) }}" class="btn btn-hr-secondary">{{ trans("hr-manager::$page.cancel") }}</a>
            </form>
        </div>
    </div>
</div>
@endsection
