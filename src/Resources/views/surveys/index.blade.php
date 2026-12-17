@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::surveys.title'))
@section('page_header', trans('hr-manager::surveys.title'))

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/hr-manager/css/hr-manager.css') }}?v=1.0.8">
@endpush

@section('full')
<div class="hr-manager-wrapper">

    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-poll"></i> {{ trans('hr-manager::surveys.intro_label') }}</h4>
                <p>{{ trans('hr-manager::surveys.intro_body') }}</p>
            </div>
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-plus"></i> {{ trans('hr-manager::surveys.new_title') }}</h3>
        </div>
        <div class="card-body">
            @if(empty($corporations))
                <p class="text-muted mb-0">{{ trans('hr-manager::surveys.no_corporations') }}</p>
            @else
                <form method="POST" action="{{ route('hr-manager.surveys.store') }}" class="form-row align-items-end">
                    @csrf
                    <div class="form-group col-md-4">
                        <label for="new-corp">{{ trans('hr-manager::surveys.corporation') }}</label>
                        <select id="new-corp" name="corporation_id" class="form-control">
                            @foreach($corporations as $id => $name)
                                <option value="{{ $id }}" {{ $id === $defaultCorporation ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="new-kind">{{ trans('hr-manager::surveys.start_from') }}</label>
                        <select id="new-kind" name="kind" class="form-control">
                            <option value="review">{{ trans('hr-manager::surveys.kind_review') }}</option>
                            <option value="blank">{{ trans('hr-manager::surveys.kind_blank') }}</option>
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="new-year">{{ trans('hr-manager::surveys.review_year') }}</label>
                        <input id="new-year" type="number" name="year" min="2003" max="2100" class="form-control" value="{{ $reviewYear }}">
                    </div>
                    <div class="form-group col-md-3">
                        <button type="submit" class="btn btn-hr-primary btn-block"><i class="fas fa-plus"></i> {{ trans('hr-manager::surveys.create') }}</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-list"></i> {{ trans('hr-manager::surveys.list_title') }}</h3>
        </div>
        <div class="card-body p-0">
            @if($surveys->isEmpty())
                <p class="text-muted p-3 mb-0">{{ trans('hr-manager::surveys.none') }}</p>
            @else
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ trans('hr-manager::surveys.col_title') }}</th>
                            <th>{{ trans('hr-manager::surveys.col_corp') }}</th>
                            <th>{{ trans('hr-manager::surveys.col_status') }}</th>
                            <th>{{ trans('hr-manager::surveys.col_answers') }}</th>
                            <th>{{ trans('hr-manager::surveys.col_dates') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($surveys as $s)
                            @php
                                $phase = $s->phase();
                                $badge = ['draft' => 'badge-secondary', 'scheduled' => 'badge-info', 'open' => 'badge-success', 'closing' => 'badge-warning', 'closed' => 'badge-dark'][$phase];
                                $from = $s->opens_at ? $s->opens_at->format('j M Y H:i') : null;
                                $until = $s->closes_at ? $s->closes_at->format('j M Y H:i') : null;
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $s->title }}</strong>
                                    <br><small class="text-muted">{{ trans($s->anonymous ? 'hr-manager::surveys.anonymous' : 'hr-manager::surveys.named') }}</small>
                                </td>
                                <td>{{ $corporations[$s->corporation_id] ?? ('#' . $s->corporation_id) }}</td>
                                <td><span class="badge {{ $badge }}">{{ trans('hr-manager::surveys.phase_' . $phase) }}</span></td>
                                <td>{{ trans('hr-manager::surveys.answers_of', ['n' => $counts[$s->id] ?? 0, 'roster' => $rosters[$s->corporation_id] ?? 0]) }}</td>
                                <td>
                                    <small>
                                        @if($from && $until)
                                            {{ trans('hr-manager::surveys.from_until', ['from' => $from, 'until' => $until]) }}
                                        @elseif($until)
                                            {{ trans('hr-manager::surveys.until', ['until' => $until]) }}
                                        @else
                                            {{ trans('hr-manager::surveys.no_end') }}
                                        @endif
                                    </small>
                                </td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ route('hr-manager.surveys.edit', $s->id) }}" class="btn btn-sm btn-hr-secondary">{{ trans('hr-manager::surveys.edit') }}</a>
                                    @if(!$s->isDraft())
                                        <a href="{{ route('hr-manager.surveys.results', $s->id) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::surveys.results') }}</a>
                                    @else
                                        <form method="POST" action="{{ route('hr-manager.surveys.destroy', $s->id) }}" class="d-inline"
                                              onsubmit="return confirm(@js(trans('hr-manager::surveys.delete_confirm')));">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('hr-manager::surveys.delete') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

</div>
@endsection
