@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::surveys.title'))
@section('page_header', trans('hr-manager::menu.member_content'))

@push('head')
@include('hr-manager::partials._stylesheet')
<style>
    /* Some SeAT themes paint every submit button in one colour. Delete sits next
       to Download here, so it has to stay red. */
    #deleteSurveyModal .btn-danger { background: #dc3545 !important; border-color: #dc3545 !important; box-shadow: none !important; color: #fff !important; }
    #deleteSurveyModal .btn-danger:hover { background: #bd2130 !important; }
</style>
@endpush

@section('full')
<div class="hr-manager-wrapper">
    @include('hr-manager::partials._page_tabs')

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
                <div class="table-responsive">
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
                                    $until = $s->endsAt()?->format('j M Y H:i');
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $s->title }}</strong>
                                        <br><small class="text-muted">{{ trans($s->anonymous ? 'hr-manager::surveys.anonymous' : 'hr-manager::surveys.named') }}</small>
                                    </td>
                                    <td>{{ $corporations[$s->corporation_id] ?? ('#' . $s->corporation_id) }}</td>
                                    <td><span class="badge {{ $badge }}">{{ trans('hr-manager::surveys.phase_' . $phase) }}</span></td>
                                    <td>{{ trans('hr-manager::surveys.answers_of', ['n' => $counts[$s->id] ?? 0, 'roster' => $rosters[$s->id] ?? 0]) }}</td>
                                    <td style="min-width: 11rem;">
                                        <small>
                                            @if($from && $until)
                                                {{ trans('hr-manager::surveys.from_until', ['from' => $from, 'until' => $until]) }}
                                            @elseif($from)
                                                {{ trans('hr-manager::surveys.from', ['from' => $from]) }}
                                            @elseif($until)
                                                {{ trans('hr-manager::surveys.until', ['until' => $until]) }}
                                            @else
                                                {{ trans('hr-manager::surveys.no_end') }}
                                            @endif
                                        </small>
                                    </td>
                                    <td class="text-right text-nowrap">
                                        <a href="{{ route('hr-manager.surveys.edit', $s->id) }}" class="btn btn-sm btn-hr-secondary">{{ trans($s->isWaiting() ? 'hr-manager::surveys.edit' : 'hr-manager::surveys.look') }}</a>
                                        @if(!$s->isWaiting() || !empty($counts[$s->id]))
                                            <a href="{{ route('hr-manager.surveys.results', $s->id) }}" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::surveys.results') }}</a>
                                        @endif
                                        @if($downloadable[$s->id])
                                            <a href="{{ route('hr-manager.surveys.export', $s->id) }}" class="btn btn-sm btn-hr-secondary" title="{{ trans('hr-manager::surveys.export') }}"><i class="fas fa-file-csv"></i> {{ trans('hr-manager::surveys.csv') }}</a>
                                        @endif
                                        @if($deletable[$s->id])
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-toggle="modal" data-target="#deleteSurveyModal"
                                                    data-action="{{ route('hr-manager.surveys.destroy', $s->id) }}"
                                                    data-csv="{{ $downloadable[$s->id] ? route('hr-manager.surveys.export', $s->id) : '' }}"
                                                    data-text="{{ $s->isClosed() ? trans_choice('hr-manager::surveys.delete_closed_confirm', $stored[$s->id], ['n' => $stored[$s->id], 'title' => $s->title]) : trans('hr-manager::surveys.delete_confirm', ['title' => $s->title]) }}">{{ trans('hr-manager::surveys.delete') }}</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

</div>

{{-- One dialog for every row; the button that opens it says which survey. The
     wrapper class goes along when it moves to <body>, so it stays dark there. --}}
<div class="modal fade hr-manager-wrapper" id="deleteSurveyModal" tabindex="-1" role="dialog" aria-labelledby="deleteSurveyTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteSurveyTitle">{{ trans('hr-manager::surveys.delete_title') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ trans('hr-manager::settings.cancel') }}"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" data-part="text"></p>
                <p class="mb-0 mt-2" data-part="csv">{{ trans('hr-manager::surveys.delete_csv_hint') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-hr-secondary" data-dismiss="modal">{{ trans('hr-manager::settings.cancel') }}</button>
                <a href="#" class="btn btn-hr-primary btn-icon" data-part="csv"><i class="fas fa-file-csv"></i> {{ trans('hr-manager::surveys.export') }}</a>
                <form method="POST" action="">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-icon"><i class="fas fa-trash"></i> {{ trans('hr-manager::surveys.delete') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('javascript')
<script>
$(document).on('show.bs.modal', '#deleteSurveyModal', function (event) {
    const survey = event.relatedTarget.dataset;
    this.querySelector('form').action = survey.action;
    this.querySelector('[data-part="text"]').textContent = survey.text;
    this.querySelector('a[data-part="csv"]').href = survey.csv || '#';
    this.querySelectorAll('[data-part="csv"]').forEach((part) => part.classList.toggle('d-none', !survey.csv));

    // Bootstrap puts the backdrop on <body>; a dialog left inside SeAT's
    // content wrapper can end up under it and take no clicks.
    if (!$(this).parent().is('body')) {
        $(this).appendTo('body');
    }
});
</script>
@endpush
