@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::member-page.title'))
@section('page_header', trans('hr-manager::menu.member_content'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    @include('hr-manager::partials._page_tabs')
    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-id-badge"></i> {{ trans('hr-manager::member-page.intro_label') }}</h4>
                <p>{{ trans('hr-manager::member-page.intro_body') }}</p>
            </div>
        </div>
    </div>

    @if($corporationId === null)
        <div class="card card-dark">
            <div class="card-body"><p class="mb-0">{{ trans('hr-manager::member-page.no_corp') }}</p></div>
        </div>
    @else
        @include('hr-manager::partials._corp_picker', ['pickerRoute' => 'hr-manager.member-page.index', 'pickerMore' => []])

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::member-page.message_title') }}</h3>
            </div>
            <div class="card-body">
                <p class="text-muted">{{ trans('hr-manager::member-page.message_intro', ['corp' => $corporations[$corporationId]]) }}
                    {!! trans('hr-manager::member-page.message_board', ['board' => '<a href="' . e(route('hr-manager.board.index', ['corporation_id' => $corporationId])) . '">' . e(trans('hr-manager::board.title')) . '</a>']) !!}</p>
                <form method="POST" action="{{ route('hr-manager.member-page.message') }}">
                    @csrf
                    <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                    <label class="sr-only" for="mp-message">{{ trans('hr-manager::member-page.message_title') }}</label>
                    @include('hr-manager::partials._markdown_editor', ['target' => 'mp-message', 'preview' => route('hr-manager.board.preview')])
                    <textarea id="mp-message" name="message" rows="10" maxlength="{{ \HrManager\Http\Controllers\MemberPageController::MAX_MESSAGE }}" class="form-control hr-md-editor">{{ old('message', $message) }}</textarea>
                    <small class="form-text text-muted">{{ trans('hr-manager::member-page.message_help') }}</small>
                    <button type="submit" class="btn btn-hr-primary mt-2"><i class="fas fa-save"></i> {{ trans('hr-manager::member-page.message_save') }}</button>
                </form>
                @if($message !== '')
                    <h5 class="mt-4">{{ trans('hr-manager::member-page.message_now') }}</h5>
                    @include('hr-manager::my-corp.partials._message')
                @endif
            </div>
        </div>

        @if($takesSquads)
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-user-friends"></i> {{ trans('hr-manager::member-page.squads_title') }}</h3>
                </div>
                <div class="card-body">
                    <p class="text-muted">{{ trans('hr-manager::member-page.squads_help') }}</p>
                    @if(empty($squadChoices))
                        <p class="mb-0">{{ trans('hr-manager::member-page.squads_no_manual') }}</p>
                    @else
                        <form method="POST" action="{{ route('hr-manager.member-page.squads') }}">
                            @csrf
                            <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                            <div class="mc-squad-picks">
                                @foreach($squadChoices as $choice)
                                    @php
                                        // After a refused save, what was typed rather than what is stored.
                                        $typed = old('squads') === null ? null : (array) old('squads.' . $choice['id'], []);
                                        $ticked = $typed === null ? $choice['picked'] : !empty($typed['show']);
                                        $note = $typed === null ? $choice['note'] : (string) ($typed['note'] ?? '');
                                    @endphp
                                    <div class="mc-squad-pick">
                                        <label class="mb-0">
                                            <input type="checkbox" name="squads[{{ $choice['id'] }}][show]" value="1" {{ $ticked ? 'checked' : '' }}>
                                            {{ $choice['name'] }}
                                        </label>
                                        <input type="text" name="squads[{{ $choice['id'] }}][note]" value="{{ $note }}" maxlength="{{ \HrManager\Services\MemberSquadService::MAX_NOTE }}" class="form-control form-control-sm" placeholder="{{ trans('hr-manager::member-page.squads_note') }}" aria-label="{{ trans('hr-manager::member-page.squads_note_for', ['squad' => $choice['name']]) }}">
                                    </div>
                                @endforeach
                            </div>
                            <button type="submit" class="btn btn-hr-primary mt-3"><i class="fas fa-save"></i> {{ trans('hr-manager::member-page.squads_save') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>
@endsection
