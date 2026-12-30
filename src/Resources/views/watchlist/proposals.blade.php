@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::proposals.title'))
@section('page_header', trans('hr-manager::watchlist.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@include('hr-manager::watchlist.partials._proposal_styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-hand-paper"></i> {{ trans('hr-manager::proposals.intro_label') }}</h4>
                @if($makes)<p>{{ trans('hr-manager::proposals.intro_make') }}</p>@endif
                @if($decides)<p>{{ trans('hr-manager::proposals.intro_decide') }}</p>@endif
            </div>
        </div>
    </div>

    @include('hr-manager::watchlist.partials._tabs')

    @if($makes)
        @php $several = old('about') === 'several'; @endphp
        <div class="card card-dark mb-3">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-hand-paper"></i> {{ trans('hr-manager::proposals.form') }}</h3></div>
            <div class="card-body">
                @include('hr-manager::partials._find_name')
                <form method="POST" action="{{ route('hr-manager.proposals.store') }}" id="hrProposal">
                    @csrf
                    <div class="form-group">
                        <label class="d-block">{{ trans('hr-manager::proposals.about') }}</label>
                        @foreach(['player' => !$several, 'several' => $several] as $value => $on)
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" class="custom-control-input" name="about" value="{{ $value }}" id="hrAbout-{{ $value }}" {{ $on ? 'checked' : '' }}>
                                <label class="custom-control-label" for="hrAbout-{{ $value }}">{{ trans('hr-manager::proposals.about_' . $value) }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group" data-about="player" @if($several) hidden @endif>
                                <label for="hrMain">{{ trans('hr-manager::proposals.main') }} <span class="text-danger">*</span></label>
                                <input type="text" name="main" id="hrMain" class="form-control" data-hr-find="character" maxlength="64" value="{{ old('main', $prefill) }}" placeholder="{{ trans('hr-manager::proposals.main_placeholder') }}" @if(!$several) required @endif>
                            </div>
                            <div class="form-group">
                                <label for="hrOthers" data-about="player" @if($several) hidden @endif>{{ trans('hr-manager::proposals.alts') }}</label>
                                <label for="hrOthers" data-about="several" @if(!$several) hidden @endif>{{ trans('hr-manager::proposals.several') }} <span class="text-danger">*</span></label>
                                <textarea name="others" id="hrOthers" class="form-control" rows="4" data-hr-find="character" maxlength="3500" @if($several) required @endif>{{ old('others') }}</textarea>
                                <small class="hr-hint" data-about="player" @if($several) hidden @endif>{{ trans('hr-manager::proposals.alts_help') }}</small>
                                <small class="hr-hint" data-about="several" @if(!$several) hidden @endif>{{ trans('hr-manager::proposals.several_help') }}</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="hrReason">{{ trans('hr-manager::proposals.reason') }} <span class="text-danger">*</span></label>
                                <textarea name="reason" id="hrReason" class="form-control" rows="4" maxlength="{{ \HrManager\Services\BlacklistProposalService::MAX_TEXT }}" required>{{ old('reason') }}</textarea>
                                <small class="hr-hint">{{ trans('hr-manager::proposals.reason_help') }}</small>
                            </div>
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="hrSeverity">{{ trans('hr-manager::proposals.severity') }}</label>
                                        <select name="severity" id="hrSeverity" class="form-control">
                                            @foreach(\HrManager\Services\BlacklistProposalService::SEVERITIES as $sev)
                                                <option value="{{ $sev }}" {{ old('severity', 'medium') === $sev ? 'selected' : '' }}>{{ trans('hr-manager::watchlist.severity_' . $sev) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="hrScope">{{ trans('hr-manager::proposals.scope') }}</label>
                                        <select name="corporation_id" id="hrScope" class="form-control">
                                            <option value="">{{ trans('hr-manager::proposals.scope_all') }}</option>
                                            @foreach($picker as $id => $corp)
                                                <option value="{{ $id }}" {{ (int) old('corporation_id') === (int) $id ? 'selected' : '' }}>{{ $corp }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <small class="hr-hint">{{ trans('hr-manager::proposals.can_change') }}</small>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-hr-primary btn-icon mt-3"><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::proposals.send') }}</button>
                </form>
            </div>
        </div>
        <script>
        (function () {
            var form = document.getElementById('hrProposal');
            form.addEventListener('change', function (e) {
                if (e.target.name !== 'about') { return; }
                var about = e.target.value;
                form.querySelectorAll('[data-about]').forEach(function (el) { el.hidden = el.getAttribute('data-about') !== about; });
                form.main.required = about === 'player';
                form.others.required = about === 'several';
            });
        })();
        </script>
    @endif

    <div class="card card-dark">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h3 class="card-title mb-0"><i class="fas fa-list"></i> {{ trans('hr-manager::proposals.title') }}</h3>
            <form method="GET" action="{{ route('hr-manager.watchlist.index') }}">
                <input type="hidden" name="list_type" value="proposals">
                <select name="show" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="{{ trans('hr-manager::proposals.show') }}">
                    @foreach(['waiting', 'decided', 'all'] as $f)
                        <option value="{{ $f }}" {{ $filter === $f ? 'selected' : '' }}>{{ trans('hr-manager::proposals.show_' . $f) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="card-body">
            @if($proposals->isEmpty())
                <p class="mb-0">{{ trans('hr-manager::proposals.none') }}</p>
            @endif
            @foreach($proposals as $p)
                @php
                    $people = $p->proposed();
                    $first = array_key_first($people);
                @endphp
                <div class="mc-char mc-alt hr-proposal">
                    <img src="https://images.evetech.net/characters/{{ $first }}/portrait?size=128" alt="">
                    <div class="mc-alt-who">
                        <strong>{{ $people[$first] }}</strong>
                        @if(count($people) > 1)
                            {{ trans_choice('hr-manager::proposals.' . ($p->one_player ? 'and_alts' : 'and_more'), count($people) - 1, ['n' => count($people) - 1]) }}
                        @endif
                        @include('hr-manager::watchlist.partials._proposal_badges')
                        <span class="mc-char-line"><i class="fas fa-user"></i>
                            {{ $p->user_id === $userId
                                ? trans('hr-manager::proposals.by_you', ['date' => $p->created_at->format('j M Y H:i')])
                                : trans('hr-manager::proposals.by', ['name' => $names[$p->main_character_id] ?? ('User #' . $p->user_id), 'date' => $p->created_at->format('j M Y H:i')]) }}
                        </span>
                        @include('hr-manager::watchlist.partials._proposal_decided')
                        <div class="mc-said-text mt-1">{{ \Illuminate\Support\Str::limit($p->reason, 280) }}</div>
                    </div>
                    <div class="hr-proposal-open">
                        <a href="{{ route('hr-manager.proposals.show', $p->id) }}" class="btn btn-sm btn-hr-primary"><i class="fas fa-folder-open"></i> {{ trans('hr-manager::proposals.open') }}</a>
                    </div>
                </div>
            @endforeach
        </div>
        @if($proposals->hasPages())
            <div class="card-footer">{{ $proposals->appends(request()->query())->links() }}</div>
        @endif
    </div>
</div>
@endsection
