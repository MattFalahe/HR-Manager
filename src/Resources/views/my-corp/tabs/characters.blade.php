{{-- The member's own characters: where each is, whether its key works and what it lacks. --}}
<div class="mc-head">
    <h4><i class="fas fa-users"></i> {{ trans('hr-manager::my-corp.characters_title') }}</h4>
    <a href="{{ $linkUrl }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-link"></i> {{ trans('hr-manager::my-corp.fix_key') }}</a>
</div>
@if(!empty($keysShort))
    <div class="mc-call warn">
        <i class="fas fa-key"></i>
        @if($relinkBringsScopes)
            <span class="mc-call-text">
                {{ trans('hr-manager::my-corp.scopes_missing') }}
                <small>{{ trans('hr-manager::my-corp.scopes_relink') }}</small>
            </span>
        @else
            @php
                $mainName = collect($characters)->firstWhere('main', true)['name'];
                $othersShort = count(array_filter($keysShort, fn ($c) => !$c['main']));
            @endphp
            <span class="mc-call-text">
                {{ trans('hr-manager::my-corp.scopes_missing') }}
                <small>
                    {{ trans('hr-manager::my-corp.scopes_main_first', ['main' => $mainName]) }}
                    @if($othersShort > 0)
                        {{ trans('hr-manager::my-corp.scopes_then_others') }}
                    @endif
                </small>
            </span>
            <form method="POST" action="{{ route('hr-manager.my-corp.sign-in-again') }}">
                @csrf
                <input type="hidden" name="corp" value="{{ $corporationId }}">
                <button type="submit" class="btn btn-sm btn-hr-primary">{{ trans('hr-manager::my-corp.sign_in_again') }}</button>
            </form>
        @endif
    </div>
@endif
<div class="mc-chars">
    @foreach($characters as $c)
        @php
            $lacks = $c['in_corp'] ? $c['missing'] : [];
        @endphp
        <div class="mc-char {{ $c['token_ok'] ? ($lacks ? 'short' : '') : 'lost' }}">
            <img src="https://images.evetech.net/characters/{{ $c['character_id'] }}/portrait?size=128" alt="">
            <div>
                <strong>{{ $c['name'] }}</strong>
                @if($c['main'])
                    <span class="badge badge-hr badge-applied">{{ trans('hr-manager::my-corp.main') }}</span>
                @endif
                <span class="mc-char-line">
                    <i class="fas fa-flag"></i> {{ trans('hr-manager::my-corp.' . ($c['in_corp'] ? 'in_corp' : 'elsewhere')) }}
                </span>
                <span class="mc-char-line">
                    <i class="fas {{ $c['token_ok'] ? ($lacks ? 'fa-exclamation-triangle text-warning' : 'fa-check text-success') : 'fa-times text-danger' }}"></i>
                    {{ trans('hr-manager::my-corp.esi_key') }}: {{ $lacks ? trans_choice('hr-manager::my-corp.key_short', count($lacks), ['n' => count($lacks)]) : trans('hr-manager::my-corp.' . ($c['token_ok'] ? 'key_ok' : 'key_lost')) }}
                </span>
                @if($lacks)
                    <details class="mc-scopes">
                        <summary>{{ trans('hr-manager::my-corp.scopes_which') }}</summary>
                        @foreach($lacks as $scope)
                            <code>{{ $scope }}</code>
                        @endforeach
                    </details>
                @endif
                @if($takesAlts && !$c['in_corp'])
                    @include('hr-manager::my-corp.partials._alt_request', ['ask' => $altRequests[$c['character_id']] ?? null])
                @endif
            </div>
        </div>
    @endforeach
</div>
<p class="text-muted small mt-3 mb-0">{{ trans('hr-manager::my-corp.characters_help') }}</p>
