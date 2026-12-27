@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::corp-year.title'))
@section('page_header', trans('hr-manager::corp-year.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-chart-bar"></i> {{ trans('hr-manager::corp-year.intro_label') }}</h4>
                <p>{{ trans('hr-manager::corp-year.intro_body') }}</p>
            </div>
        </div>
    </div>

    @if($corporationId === null)
        <div class="card card-dark">
            <div class="card-body"><p class="mb-0">{{ trans('hr-manager::member-page.no_corp') }}</p></div>
        </div>
    @else
        @include('hr-manager::partials._corp_picker', ['pickerRoute' => 'hr-manager.corp-year.index', 'pickerMore' => ['year' => $year]])

        @if(count($years) > 1)
            <div class="mc-years mb-3">
                @foreach($years as $y)
                    <a href="{{ route('hr-manager.corp-year.index', ['corporation_id' => $corporationId, 'year' => $y]) }}" class="btn btn-sm {{ $y === $year ? 'btn-hr-primary' : 'btn-hr-secondary' }}" @if($y === $year) aria-current="true" @endif>{{ $y }}</a>
                @endforeach
            </div>
        @endif

        @include('hr-manager::my-corp.partials._corp_numbers', ['corporationName' => $corporations[$corporationId], 'frozen' => false])

        @if(!empty($numbers['has_any']))
            <div class="card card-dark">
                <div class="card-body">
                    @include('hr-manager::partials._year_against_year', [
                        'againstRoute' => 'hr-manager.corp-year.index',
                        'againstMore'  => ['corporation_id' => $corporationId, 'year' => $year],
                        'againstRows'  => [
                            'kills'          => [trans('hr-manager::my-corp.corp_kills'), 'number'],
                            'losses'         => [trans('hr-manager::my-corp.corp_losses'), 'number'],
                            'isk_in'         => [trans('hr-manager::my-corp.corp_isk_in'), 'isk'],
                            'isk_out'        => [trans('hr-manager::my-corp.corp_isk_out'), 'isk'],
                            'pve_isk'        => [trans('hr-manager::my-corp.corp_pve'), 'isk'],
                            'mined_m3'       => [trans('hr-manager::my-corp.corp_mined'), 'm3'],
                            'active_members' => [trans('hr-manager::corp-year.active_people'), 'number'],
                        ],
                    ])
                    <p class="text-muted small mt-3 mb-0">{{ trans('hr-manager::corp-year.active_note') }}</p>
                </div>
            </div>
        @endif

        @include('hr-manager::partials._more_plugins', ['page' => 'corp-year'])
    @endif
</div>
@endsection
