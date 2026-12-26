{{-- One character somebody can put on the blacklist. Expects $p, $id, $c from
     BlacklistProposalService::review() and $ticked, whether it starts ticked. --}}
@php $was = old('characters'); @endphp
<label class="mc-char">
    <input type="checkbox" name="characters[]" value="{{ $id }}" {{ (is_array($was) ? in_array((string) $id, $was, true) : $ticked) ? 'checked' : '' }}>
    <img src="https://images.evetech.net/characters/{{ $id }}/portrait?size=64" alt="">
    <div>
        <strong>{{ $c['name'] }}</strong>
        @if(!isset($c['of']) && $p->one_player)
            <span class="badge badge-secondary">{{ trans('hr-manager::proposals.' . ($id === $p->mainId() ? 'main_tag' : 'alt_tag')) }}</span>
        @endif
        @if(isset($c['of']))
            <span class="mc-char-line"><i class="fas fa-link"></i> {{ trans('hr-manager::proposals.known_of', ['name' => $c['of']]) }}</span>
        @endif
        <span class="mc-char-line"><i class="fas fa-flag"></i> {{ $c['corporation_id'] ? trans('hr-manager::proposals.now_in', ['corp' => $corporations[$c['corporation_id']] ?? ('#' . $c['corporation_id'])]) : trans('hr-manager::proposals.corp_unknown') }}</span>
        @if($c['blacklisted'])
            <div class="mc-alt-warn" title="{{ trans('hr-manager::proposals.on_blacklist_help') }}"><i class="fas fa-ban"></i> {{ trans('hr-manager::proposals.on_blacklist', ['severity' => $c['blacklisted']->severity]) }}</div>
        @endif
        @if($c['whitelisted'])
            <div class="mc-alt-warn"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::proposals.on_whitelist') }}</div>
        @endif
        @if($dossiers[$id]['cleared'] ?? null)
            <span class="mc-char-line"><i class="fas fa-history"></i> {{ trans('hr-manager::proposals.was_cleared', ['date' => $dossiers[$id]['cleared']->format('j M Y')]) }}</span>
        @endif
        @if($dossiers[$id]['notes'] ?? 0)
            <span class="mc-char-line"><i class="fas fa-user-secret"></i> {{ trans_choice('hr-manager::proposals.intel_notes', $dossiers[$id]['notes'], ['n' => $dossiers[$id]['notes']]) }}</span>
        @endif
        @if(isset($dossiers[$id]))
            <a href="{{ route('hr-manager.watchlist.dossier', $id) }}" target="_blank" rel="noopener">{{ trans('hr-manager::proposals.see_dossier') }}</a> &middot;
        @endif
        <a href="https://zkillboard.com/character/{{ $id }}/" target="_blank" rel="noopener">zKillboard</a>
    </div>
</label>
