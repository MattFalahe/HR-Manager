{{-- The member's own characters: where each is and whether its key works. --}}
<div class="mc-head">
    <h4><i class="fas fa-users"></i> {{ trans('hr-manager::my-corp.characters_title') }}</h4>
    <a href="{{ route('seatcore::auth.eve') }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-link"></i> {{ trans('hr-manager::my-corp.fix_key') }}</a>
</div>
<div class="mc-chars">
    @foreach($characters as $c)
        <div class="mc-char {{ $c['token_ok'] ? '' : 'lost' }}">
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
                    <i class="fas {{ $c['token_ok'] ? 'fa-check text-success' : 'fa-times text-danger' }}"></i>
                    {{ trans('hr-manager::my-corp.esi_key') }}: {{ trans('hr-manager::my-corp.' . ($c['token_ok'] ? 'key_ok' : 'key_lost')) }}
                </span>
                @if($takesAlts && !$c['in_corp'])
                    @include('hr-manager::my-corp.partials._alt_request', ['ask' => $altRequests[$c['character_id']] ?? null])
                @endif
            </div>
        </div>
    @endforeach
</div>
<p class="text-muted small mt-3 mb-0">{{ trans('hr-manager::my-corp.characters_help') }}</p>
