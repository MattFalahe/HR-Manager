{{-- The welcome of one corporation.

     $obId     corporation id, or __CORP__ in the blank the browser copies
     $obName, $obBody, $obRoles, $obOn, $obHook, $obSaved --}}
<div class="hr-onboarding-corp" data-corp="{{ $obId }}"
     style="border: 1px solid var(--hr-border, #2a3f5f); border-radius: 8px; padding: 14px; margin-bottom: 16px; background: var(--hr-dark-card, rgba(255,255,255,0.02));">
    <div style="font-weight: 600; color: var(--hr-text-light); margin-bottom: 10px;">
        <i class="fas fa-building" style="opacity: 0.7;"></i>
        {{ trans('hr-manager::onboarding.corp_context') }}: <span data-ob="name">{{ $obName }}</span>
    </div>

    {{-- Per-corp switch. The webhook's corp scope already decides where a
         welcome can be DELIVERED, but a corp with no subscribing webhook would
         otherwise queue welcomes that wait a week and expire. This stops them
         being queued at all. --}}
    <div class="form-check mb-2">
        <input type="checkbox" name="onboarding_corp_enabled[{{ $obId }}]" value="1" data-ob="on"
               class="form-check-input" id="onbon_{{ $obId }}" {{ $obOn ? 'checked' : '' }}>
        <label class="form-check-label" for="onbon_{{ $obId }}">
            <strong>{{ trans('hr-manager::onboarding.corp_enabled') }}</strong>
        </label>
        <small class="d-block" style="color: var(--hr-text-muted);">{{ trans('hr-manager::onboarding.corp_enabled_help') }}</small>
    </div>

    {{-- Whether a webhook actually covers this corp. The two settings are easy
         to confuse, so say it here rather than leave the operator to work out
         why nothing arrives. --}}
    <div class="mb-3">
        <small data-ob="hook" style="color: var(--hr-success, #28a745); {{ $obHook ? '' : 'display: none;' }}">
            <i class="fas fa-check-circle"></i> {{ trans('hr-manager::onboarding.corp_hook_ok') }}
        </small>
        <small data-ob="no-hook" style="color: var(--hr-warning, #ffc107); {{ $obHook ? 'display: none;' : '' }}">
            <i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::onboarding.corp_hook_missing') }}
        </small>
    </div>
    <div class="form-group">
        <textarea name="onboarding_body[{{ $obId }}]" class="form-control" rows="9" data-ob="body"
                  style="font-family: monospace; font-size: 0.85rem;">{{ $obBody }}</textarea>
    </div>

    <label style="color: var(--hr-text-light); margin-top: 6px;">{{ trans('hr-manager::onboarding.care_roles_label') }}</label>
    <small class="d-block mb-2" style="color: var(--hr-text-muted);">{!! trans('hr-manager::onboarding.care_roles_help') !!}</small>
    @php $obShown = \HrManager\Services\DiscordRoleResolver::withSaved($discordRoles, $obSaved); @endphp
    @if(empty($discordRoles))
        <small class="d-block" style="color: var(--hr-text-muted);">
            <i class="fas fa-info-circle"></i> {{ trans('hr-manager::settings.sensitive_discord_none') }}
        </small>
    @endif
    @if(!empty($obShown))
        <div class="row" style="max-height: 200px; overflow-y: auto; margin: 0; padding: 8px; background: rgba(0,0,0,0.15); border-radius: 6px;">
            @foreach($obShown as $role)
                @php $rid = (string) ($role['id'] ?? ''); @endphp
                @continue($rid === '')
                <div class="col-md-4 col-sm-6">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="onboarding_roles[{{ $obId }}][]" value="{{ $rid }}" data-ob="role"
                               class="form-check-input" id="onbrole_{{ $obId }}_{{ $rid }}"
                               {{ in_array($rid, $obRoles, true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="onbrole_{{ $obId }}_{{ $rid }}" style="color: var(--hr-text-light);">
                            @if(!empty($role['color']) && is_string($role['color']) && str_starts_with($role['color'], '#'))
                                <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:{{ $role['color'] }};margin-right:4px;"></span>
                            @endif
                            {{ !empty($role['unlisted']) ? trans('hr-manager::settings.discord_role_unlisted', ['id' => $rid]) : ($role['name'] ?? $rid) }}
                        </label>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
