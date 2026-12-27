@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::proposals.title'))
@section('page_header', trans('hr-manager::proposals.title'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@include('hr-manager::watchlist.partials._proposal_styles')
@endpush

@section('full')
@php
    $people = $p->proposed();
    $first = array_key_first($people);
    $listed = $p->listed();
    $added = count(array_diff_key($listed, $people));
@endphp
<div class="hr-manager-wrapper my-corp">
    <p><a href="{{ route('hr-manager.watchlist.index', ['list_type' => 'proposals']) }}" class="btn btn-sm btn-hr-secondary btn-icon"><i class="fas fa-arrow-left"></i> {{ trans('hr-manager::proposals.back') }}</a></p>

    <div class="card card-dark mb-3">
        <div class="card-body">
            <div class="mc-char mc-alt mb-0">
                <img src="https://images.evetech.net/characters/{{ $first }}/portrait?size=128" alt="">
                <div class="mc-alt-who">
                    <strong>{{ $people[$first] }}</strong>
                    @if(count($people) > 1)
                        {{ trans_choice('hr-manager::proposals.' . ($p->one_player ? 'and_alts' : 'and_more'), count($people) - 1, ['n' => count($people) - 1]) }}
                    @endif
                    @include('hr-manager::watchlist.partials._proposal_badges')
                    <span class="mc-char-line"><i class="fas fa-user"></i>
                        {{ $own
                            ? trans('hr-manager::proposals.by_you', ['date' => $p->created_at->format('j M Y H:i')])
                            : trans('hr-manager::proposals.by', ['name' => $names[$p->main_character_id] ?? ('User #' . $p->user_id), 'date' => $p->created_at->format('j M Y H:i')]) }}
                    </span>
                    @include('hr-manager::watchlist.partials._proposal_decided')
                    <div class="mc-said-text mt-2">{{ $p->reason }}</div>
                </div>
                @if($own && $p->isWaiting())
                    <form method="POST" action="{{ route('hr-manager.proposals.withdraw', $p->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm mc-quiet"><i class="fas fa-undo"></i> {{ trans('hr-manager::proposals.withdraw') }}</button>
                    </form>
                @endif
            </div>
            @if($p->answer)
                <div class="mc-said hr mt-3 mb-0">
                    <div class="mc-said-who"><strong>{{ trans('hr-manager::proposals.' . ($own ? 'their_message' : 'message')) }}</strong></div>
                    <div class="mc-said-text">{{ $p->answer }}</div>
                </div>
            @endif
            @if($p->isWaiting() && !$deciding)
                <p class="mt-3 mb-0"><i class="fas fa-clock"></i> {{ trans('hr-manager::proposals.' . ($own && $decides ? 'your_own' : 'waits')) }}</p>
            @endif
        </div>
    </div>

    @if($deciding)
        <form method="POST" action="{{ route('hr-manager.proposals.approve', $p->id) }}">
            @csrf
            <div class="card card-dark mb-3">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-ban"></i> {{ trans('hr-manager::proposals.decide') }}</h3></div>
                <div class="card-body">
                    <p>{{ trans('hr-manager::proposals.decide_help') }}</p>
                    <h5>{{ trans('hr-manager::proposals.proposed') }}</h5>
                    <div class="hr-pick">
                        @foreach($review['proposed'] as $id => $c)
                            @include('hr-manager::watchlist.partials._proposal_character', ['ticked' => $c['blacklisted'] === null])
                        @endforeach
                    </div>
                    @if(!empty($review['known']))
                        <h5 class="mt-4">{{ trans('hr-manager::proposals.known') }}</h5>
                        <p class="hr-hint">{{ trans('hr-manager::proposals.known_help') }}</p>
                        <div class="hr-pick">
                            @foreach($review['known'] as $id => $c)
                                {{-- One player means all of them. Out of a list, whoever decides picks. --}}
                                @include('hr-manager::watchlist.partials._proposal_character', ['ticked' => $p->one_player && $c['blacklisted'] === null])
                            @endforeach
                        </div>
                    @endif

                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="hrEntryReason">{{ trans('hr-manager::proposals.entry_reason') }} <span class="text-danger">*</span></label>
                                <textarea name="reason" id="hrEntryReason" class="form-control" rows="5" maxlength="{{ \HrManager\Services\BlacklistProposalService::MAX_TEXT }}" required>{{ old('reason', $p->reason) }}</textarea>
                                <small class="hr-hint">{{ trans('hr-manager::proposals.entry_reason_help') }}</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="hrSeverity">{{ trans('hr-manager::proposals.severity') }}</label>
                                        <select name="severity" id="hrSeverity" class="form-control">
                                            @foreach(\HrManager\Services\BlacklistProposalService::SEVERITIES as $sev)
                                                <option value="{{ $sev }}" {{ old('severity', $p->severity) === $sev ? 'selected' : '' }}>{{ trans('hr-manager::watchlist.severity_' . $sev) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="hrExpires">{{ trans('hr-manager::proposals.expires') }}</label>
                                        <input type="date" name="expires_at" id="hrExpires" class="form-control" value="{{ old('expires_at') }}">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="hrScope">{{ trans('hr-manager::proposals.scope') }}</label>
                                <select name="corporation_id" id="hrScope" class="form-control">
                                    <option value="">{{ trans('hr-manager::proposals.scope_all') }}</option>
                                    @foreach($picker as $id => $corp)
                                        <option value="{{ $id }}" {{ (int) old('corporation_id', $p->corporation_id) === (int) $id ? 'selected' : '' }}>{{ $corp }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="hrNote">{{ trans('hr-manager::proposals.note') }}</label>
                                <input type="text" name="answer" id="hrNote" class="form-control" maxlength="500">
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-hr-primary btn-icon"><i class="fas fa-ban"></i> {{ trans('hr-manager::proposals.approve') }}</button>
                </div>
            </div>
        </form>

        <div class="card card-dark">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-times"></i> {{ trans('hr-manager::proposals.decline_heading') }}</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('hr-manager.proposals.decline', $p->id) }}">
                    @csrf
                    <div class="form-group">
                        <label for="hrDecline">{{ trans('hr-manager::proposals.decline_reason') }} <span class="text-danger">*</span></label>
                        <textarea name="answer" id="hrDecline" class="form-control" rows="2" maxlength="{{ \HrManager\Services\BlacklistProposalService::MAX_TEXT }}" required></textarea>
                    </div>
                    <button type="submit" class="btn mc-quiet"><i class="fas fa-times"></i> {{ trans('hr-manager::proposals.decline') }}</button>
                </form>
            </div>
        </div>
    @else
        <div class="card card-dark">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-users"></i> {{ trans('hr-manager::proposals.proposed') }}</h3></div>
            <div class="card-body">
                <div class="hr-pick">
                    {{-- What HR knew to be theirs is named to those who decide only. --}}
                    @foreach($decides ? $people + $listed : $people as $id => $name)
                        <div class="mc-char">
                            <img src="https://images.evetech.net/characters/{{ $id }}/portrait?size=64" alt="">
                            <div>
                                <strong>{{ $name }}</strong>
                                @if($p->status === 'approved')
                                    <span class="mc-char-line"><i class="fas {{ isset($listed[$id]) ? 'fa-ban' : 'fa-minus' }}"></i> {{ trans('hr-manager::proposals.' . (isset($listed[$id]) ? 'was_listed' : 'was_left_out')) }}</span>
                                @endif
                                @if(isset($dossiers[$id]))
                                    <a href="{{ route('hr-manager.watchlist.dossier', $id) }}">{{ trans('hr-manager::proposals.see_dossier') }}</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                @if($added > 0 && !$decides)
                    <p class="mt-3 mb-0">{{ trans_choice('hr-manager::proposals.known_added', $added, ['n' => $added]) }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
