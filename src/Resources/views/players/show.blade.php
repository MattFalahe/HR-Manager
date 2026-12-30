@extends('web::layouts.grids.12')

@section('title', trans('hr-manager::players.player_profile'))
@section('page_header', trans('hr-manager::players.player_profile'))

@push('head')
@include('hr-manager::partials._stylesheet')
@endpush

@section('full')
@php
    $user        = $summary['user'];
    $characters  = $summary['characters'];
    $altSummaries = $summary['alt_summaries'];
    $tier        = $summary['tier'];
    $status      = $summary['status'];
    $totalDays   = $summary['total_days_in_corp'];
    $currentDays = $summary['current_stint_days'];
    $lastActivity = $summary['last_activity_at'];
    $main = $characters->firstWhere('character_id', $user->main_character_id) ?? $characters->first();
    $mainId   = $main->character_id ?? null;
    $mainName = $main->name ?? ('User #' . $user->id);
@endphp

<div class="hr-manager-wrapper">

    {{-- ACTIVE blacklist standing, anywhere on this account. Sits above every
         other panel because it is the one status that should stop a director
         before they act on the rest. Blacklist only and active only: a cleared
         entry belongs to the history timeline, not to a warning banner. --}}
    @if(($activeBlacklist ?? collect())->isNotEmpty())
        <div class="alert mb-3" style="background: rgba(220,53,69,0.12); border: 1px solid rgba(220,53,69,0.55); color: var(--hr-text-light);">
            <div style="font-weight: 700; color: #f5a3ac; font-size: 1.02rem;">
                <i class="fas fa-ban"></i>
                {{ trans_choice('hr-manager::players.blacklisted_heading', $activeBlacklist->count(), ['count' => $activeBlacklist->count()]) }}
            </div>
            @foreach($activeBlacklist as $bl)
                @php
                    $blSev = ['high' => '#f5a3ac', 'medium' => '#ffe08a', 'low' => '#c7d2fe'][$bl->severity] ?? '#ffe08a';
                @endphp
                <div class="mt-2" style="padding: 8px 10px; background: rgba(0,0,0,0.18); border-radius: 4px;">
                    <a href="{{ route('hr-manager.watchlist.dossier', $bl->character_id) }}" style="color: var(--hr-text-white);">
                        <strong>{{ $bl->character_name ?: ('#' . $bl->character_id) }}</strong>
                    </a>
                    <span class="badge ml-1" style="background: rgba(255,255,255,0.10); color: {{ $blSev }}; font-size: 0.62rem;">
                        {{ strtoupper($bl->severity) }}
                    </span>
                    <span class="badge ml-1" style="background: rgba(102,126,234,0.18); color: var(--hr-text-light); font-size: 0.62rem;">
                        {{ $bl->scope_corp_name ?: trans('hr-manager::watchlist.scope_global') }}
                    </span>
                    @if($bl->expires_at)
                        <small class="ml-1" style="color: var(--hr-text-muted);">{{ trans('hr-manager::watchlist.expires_col') }}: @hrDate($bl->expires_at)</small>
                    @endif
                    @if($bl->reason)
                        <div class="mt-1" style="color: var(--hr-text-light); white-space: pre-wrap;">{{ $bl->reason }}</div>
                    @endif
                    <small class="d-block mt-1" style="color: var(--hr-text-muted);">
                        {{ trans('hr-manager::watchlist.added_col') }}: @hrDate($bl->added_at)
                    </small>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Suspected-alt claims, either direction. Shown whether or not anyone
         here is blacklisted — a standing claim that this player is the alt of a
         blacklisted character is precisely what a recruiter needs told before
         they act. Deliberately amber and quiet: it is unproven information, not
         a verdict, so it informs rather than shouts. --}}
    @if(($altFlags ?? collect())->isNotEmpty())
        @php
            $afStyle = [
                \HrManager\Models\SuspectedAltLink::STATE_SUSPECTED => ['fg' => '#ffe08a', 'icon' => 'fa-question-circle'],
                \HrManager\Models\SuspectedAltLink::STATE_CONFIRMED => ['fg' => '#6ee7b7', 'icon' => 'fa-link'],
                \HrManager\Models\SuspectedAltLink::STATE_REFUTED   => ['fg' => '#f5a3ac', 'icon' => 'fa-unlink'],
            ];
        @endphp
        <div class="alert mb-3" style="background: rgba(255,193,7,0.08); border: 1px solid rgba(255,193,7,0.40); color: var(--hr-text-light);">
            <div style="font-weight: 600; color: #ffe08a;">
                <i class="fas fa-user-friends"></i> {{ trans('hr-manager::players.alt_flags_heading') }}
            </div>
            <small class="d-block mt-1 mb-2" style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.alt_flags_intro') }}</small>
            @foreach($altFlags as $af)
                @php $afs = $afStyle[$af['state']] ?? $afStyle['suspected']; @endphp
                <div style="padding: 6px 10px; background: rgba(0,0,0,0.15); border-radius: 4px; margin-bottom: 6px;">
                    <span style="color: {{ $afs['fg'] }};"><i class="fas {{ $afs['icon'] }}"></i></span>
                    {{ $af['this_is_suspected']
                        ? trans('hr-manager::players.alt_flags_is_alt_of')
                        : trans('hr-manager::players.alt_flags_has_alt') }}
                    <a href="{{ route('hr-manager.watchlist.dossier', $af['other_character_id']) }}" style="color: var(--hr-text-white);">
                        <strong>{{ $af['other_character_name'] }}</strong>
                    </a>
                    <span class="badge ml-1" style="background: rgba(255,255,255,0.08); color: {{ $afs['fg'] }}; font-size: 0.62rem;">
                        {{ trans('hr-manager::watchlist.alt_state_' . $af['state']) }}
                    </span>
                    @if($af['other_blacklisted'])
                        <span class="badge ml-1" style="background: rgba(220,53,69,0.25); color: #f5a3ac; font-size: 0.62rem;">
                            <i class="fas fa-ban"></i> {{ trans('hr-manager::players.alt_flags_other_blacklisted') }}
                        </span>
                    @endif
                    @if($af['resolution_note'])
                        <small class="d-block mt-1" style="color: var(--hr-text-muted);">{{ $af['resolution_note'] }}</small>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Direct ISK transfers with hostile entities. Deliberately
         not a red banner: a flag is an observation, and people trade with
         people their corp dislikes for ordinary reasons. Amber only when
         something is dated after this human was already in the corp. --}}
    @if(($donationFlags['available'] ?? false) && ($donationFlags['total'] ?? 0) > 0)
        @php
            $dfSuspect = (int) ($donationFlags['suspect'] ?? 0);
            $dfTint    = $dfSuspect > 0 ? 'rgba(255,193,7,0.08)' : 'rgba(255,255,255,0.04)';
            $dfBorder  = $dfSuspect > 0 ? 'rgba(255,193,7,0.40)' : 'var(--hr-border)';
            $dfHead    = $dfSuspect > 0 ? '#ffe08a' : 'var(--hr-text-white)';
        @endphp
        <div class="alert mb-3" style="background: {{ $dfTint }}; border: 1px solid {{ $dfBorder }}; color: var(--hr-text-light);">
            <div style="font-weight: 600; color: {{ $dfHead }};">
                <i class="fas fa-user-secret"></i> {{ trans('hr-manager::players.donation_heading') }}
                @if($dfSuspect > 0)
                    <span class="badge ml-1" style="background: rgba(255,193,7,0.25); color: #ffe08a; font-size: 0.62rem;">
                        {{ trans_choice('hr-manager::players.donation_suspect_badge', $dfSuspect, ['count' => $dfSuspect]) }}
                    </span>
                @endif
            </div>
            <small class="d-block mt-1 mb-2" style="color: var(--hr-text-muted);">
                {{ $dfSuspect > 0
                    ? trans('hr-manager::players.donation_intro_suspect')
                    : trans('hr-manager::players.donation_intro_neutral') }}
            </small>

            @foreach($donationFlags['rows'] as $df)
                @php
                    $dfPal    = $df->palette();
                    $isSusp   = $df->tier === \HrManager\Models\DonationFlag::TIER_SUSPECT;
                    $viaLabel = $df->viaLabel();
                @endphp
                <div style="padding: 6px 10px; background: rgba(0,0,0,0.15); border-radius: 4px; margin-bottom: 6px;">
                    <span style="color: {{ $isSusp ? '#ffe08a' : 'var(--hr-text-muted)' }};">
                        <i class="fas {{ $df->direction === \HrManager\Models\DonationFlag::DIRECTION_OUT ? 'fa-arrow-right' : 'fa-arrow-left' }}"></i>
                    </span>
                    {{ $df->direction === \HrManager\Models\DonationFlag::DIRECTION_OUT
                        ? trans('hr-manager::players.donation_sent')
                        : trans('hr-manager::players.donation_received') }}
                    <strong style="color: var(--hr-text-white);">{{ number_format((float) $df->amount) }} ISK</strong>
                    {{ $df->direction === \HrManager\Models\DonationFlag::DIRECTION_OUT
                        ? trans('hr-manager::players.donation_to')
                        : trans('hr-manager::players.donation_from') }}
                    <strong style="color: var(--hr-text-white);">{{ $df->counterparty_name ?: '#' . $df->counterparty_id }}</strong>

                    {{-- Somebody flagged for being outside may have no rating at
                         all, and a badge saying neutral would claim one. --}}
                    @if($df->standing_from !== null)
                        <span class="badge ml-1" style="background: {{ $dfPal['bg'] }}; color: {{ $dfPal['fg'] }}; font-size: 0.62rem;">
                            {{ $dfPal['label'] }}
                        </span>
                    @endif
                    @if($df->flagged_for === \HrManager\Models\DonationFlag::FOR_OUTSIDE)
                        <span class="badge ml-1" style="background: rgba(255,255,255,0.08); color: var(--hr-text-muted); font-size: 0.62rem;">
                            {{ trans('hr-manager::players.donation_outside') }}
                        </span>
                    @endif
                    @if($df->kind === \HrManager\Models\DonationFlag::KIND_TRADE)
                        <span class="badge ml-1" style="background: rgba(255,255,255,0.08); color: var(--hr-text-muted); font-size: 0.62rem;">
                            {{ trans('hr-manager::players.donation_trade') }}
                        </span>
                    @endif

                    {{-- A character is rarely rated by name; say when the
                         rating was inherited, or the badge reads as a claim
                         about the person rather than about their employer. --}}
                    @if($viaLabel)
                        <span class="badge ml-1" style="background: rgba(255,255,255,0.08); color: var(--hr-text-muted); font-size: 0.62rem;">
                            {{ trans('hr-manager::players.donation_via_' . $viaLabel) }}
                        </span>
                    @endif

                    @if($isSusp)
                        <span class="badge ml-1" style="background: rgba(255,193,7,0.25); color: #ffe08a; font-size: 0.62rem;">
                            {{ trans('hr-manager::players.donation_tier_suspect') }}
                        </span>
                    @else
                        <span class="badge ml-1" style="background: rgba(255,255,255,0.08); color: var(--hr-text-muted); font-size: 0.62rem;">
                            {{ trans('hr-manager::players.donation_tier_neutral') }}
                        </span>
                    @endif

                    <small class="d-block mt-1" style="color: var(--hr-text-muted);">
                        @hrDate($df->occurred_at)
                        @if($df->reason)
                            &middot; {{ $df->reason }}
                        @endif
                    </small>
                </div>
            @endforeach

            @if($donationFlags['total'] > count($donationFlags['rows']))
                <small style="color: var(--hr-text-muted);">
                    {{ trans('hr-manager::players.donation_more', [
                        'shown' => count($donationFlags['rows']),
                        'total' => $donationFlags['total'],
                    ]) }}
                </small>
            @endif

            <small class="d-block mt-2" style="color: var(--hr-text-muted);">
                <i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.donation_footnote') }}
            </small>
        </div>
    @endif

    {{-- Forbidden ships this human put on contract. Red while one can still be
         stopped, amber once it is history. --}}
    @if(($shipFlags['total'] ?? 0) > 0)
        @php
            $sfOpen = $shipFlags['open'] > 0;
            $sfHead = $sfOpen ? '#ff9aa2' : '#ffe08a';
            $sfPlain = 'background: rgba(255,255,255,0.08); color: var(--hr-text-muted); font-size: 0.62rem;';
        @endphp
        <div class="alert mb-3" style="background: {{ $sfOpen ? 'rgba(220,53,69,0.08)' : 'rgba(255,193,7,0.08)' }}; border: 1px solid {{ $sfOpen ? 'rgba(220,53,69,0.45)' : 'rgba(255,193,7,0.40)' }}; color: var(--hr-text-light);">
            <div style="font-weight: 600; color: {{ $sfHead }};">
                <i class="fas fa-file-signature"></i> {{ trans('hr-manager::players.ship_heading') }}
                @if($sfOpen)
                    <span class="badge ml-1" style="background: rgba(220,53,69,0.25); color: #ff9aa2; font-size: 0.62rem;">
                        {{ trans_choice('hr-manager::players.ship_open_badge', $shipFlags['open'], ['count' => $shipFlags['open']]) }}
                    </span>
                @endif
            </div>
            <small class="d-block mt-1 mb-2" style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.ship_intro') }}</small>

            @foreach($shipFlags['rows'] as $sf)
                @php
                    $sfGave = $sf->kind === \HrManager\Models\ShipFlag::KIND_ACCEPTED;
                    $sfVerb = $sfGave ? 'gave' : ($sf->contract_type === 'auction' ? 'auctioned' : 'offered');
                @endphp
                <div style="padding: 6px 10px; background: rgba(0,0,0,0.15); border-radius: 4px; margin-bottom: 6px;">
                    {{ trans('hr-manager::players.ship_' . $sfVerb) }}
                    <strong style="color: var(--hr-text-white);">{{ \HrManager\Models\ShipFlag::shipList($sf->ships) }}</strong>
                    {{ trans('hr-manager::players.ship_for') }}
                    <strong style="color: var(--hr-text-white);">{{ $sf->price > 0 ? number_format($sf->price) . ' ISK' : trans('hr-manager::players.ship_nothing') }}</strong>
                    @if($sf->buyout > 0)
                        ({{ trans('hr-manager::players.ship_buyout', ['isk' => number_format($sf->buyout)]) }})
                    @endif
                    @if($sf->counterparty_id)
                        {{ trans('hr-manager::players.ship_to') }}
                        <strong style="color: var(--hr-text-white);">{{ $sf->counterparty_name ?: '#' . $sf->counterparty_id }}</strong>
                        @if($sf->flagged_for === \HrManager\Models\ShipFlag::FOR_OUTSIDE)
                            <span class="badge ml-1" style="{{ $sfPlain }}">{{ trans('hr-manager::players.ship_outside') }}</span>
                        @endif
                    @else
                        <span class="badge ml-1" style="{{ $sfPlain }}">{{ trans('hr-manager::players.ship_public') }}</span>
                    @endif
                    @if($sf->for_corporation)
                        <span class="badge ml-1" style="{{ $sfPlain }}">{{ trans('hr-manager::players.ship_corporation') }}</span>
                    @endif
                    @if($sf->state === \HrManager\Models\ShipFlag::OPEN)
                        <span class="badge ml-1" style="background: rgba(220,53,69,0.25); color: #ff9aa2; font-size: 0.62rem;">{{ trans('hr-manager::players.ship_state_open') }}</span>
                    @elseif($sf->state === \HrManager\Models\ShipFlag::SOLD)
                        <span class="badge ml-1" style="background: rgba(255,193,7,0.25); color: #ffe08a; font-size: 0.62rem;">{{ trans('hr-manager::players.ship_state_sold') }}</span>
                    @else
                        <span class="badge ml-1" style="{{ $sfPlain }}">{{ trans('hr-manager::players.ship_state_' . $sf->state) }}</span>
                    @endif

                    <small class="d-block mt-1" style="color: var(--hr-text-muted);">
                        @hrDate($sf->issued_at)
                        @if($sf->state === \HrManager\Models\ShipFlag::OPEN && $sf->expires_at)
                            &middot; {{ trans('hr-manager::players.ship_up_until') }} @hrDate($sf->expires_at)
                        @endif
                        @if($sf->buyer_id)
                            &middot; {{ trans('hr-manager::players.ship_bought_by', ['name' => $sf->buyer_name ?: '#' . $sf->buyer_id]) }}
                        @endif
                    </small>
                </div>
            @endforeach

            @if($shipFlags['total'] > count($shipFlags['rows']))
                <small style="color: var(--hr-text-muted);">
                    {{ trans('hr-manager::players.donation_more', ['shown' => count($shipFlags['rows']), 'total' => $shipFlags['total']]) }}
                </small>
            @endif

            <small class="d-block mt-2" style="color: var(--hr-text-muted);">
                <i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.ship_footnote') }}
            </small>
        </div>
    @endif

    {{-- Intel on this human. Read straight from the intel tables, never
         copied here, so the profile and the dossier can never disagree.
         Notes are filed per character, so each is labelled with which one it
         was written against. --}}
    @if(($intelNotes ?? collect())->isNotEmpty())
        <div class="alert mb-3" style="background: rgba(102,126,234,0.08); border: 1px solid rgba(102,126,234,0.35); color: var(--hr-text-light);">
            <div style="font-weight: 600; color: var(--hr-text-white);">
                <i class="fas fa-user-secret"></i>
                {{ trans_choice('hr-manager::intel.player_panel_heading', $intelNotes->count(), ['count' => $intelNotes->count()]) }}
            </div>
            <small class="d-block mt-1 mb-2" style="color: var(--hr-text-muted);">{{ trans('hr-manager::intel.player_panel_intro') }}</small>

            @foreach($intelNotes->take(5) as $inote)
                <div style="padding: 7px 11px; background: rgba(0,0,0,0.18); border-radius: 4px; margin-bottom: 6px;">
                    <div class="mb-1">
                        <a href="{{ route('hr-manager.intel.show', $inote->character_id) }}" style="color: var(--hr-text-white);">
                            <strong>{{ $intelNoteNames[$inote->character_id] ?? ('Character #' . $inote->character_id) }}</strong>
                        </a>
                        @if($inote->scope_corporation_id)
                            <span class="badge ml-1" style="background: rgba(255,255,255,0.06); color: var(--hr-text-muted); font-size: 0.62rem;">{{ trans('hr-manager::intel.scope_corp') }}</span>
                        @else
                            <span class="badge ml-1" style="background: rgba(102,126,234,0.18); color: var(--hr-text-light); font-size: 0.62rem;"><i class="fas fa-globe"></i> {{ trans('hr-manager::intel.scope_global') }}</span>
                        @endif
                        @foreach(($inote->tags ?? []) as $itag)
                            <span class="badge ml-1" style="background: rgba(255,255,255,0.05); color: var(--hr-text-light); border: 1px solid var(--hr-border); font-size: 0.62rem;">{{ $itag }}</span>
                        @endforeach
                    </div>
                    <div style="color: var(--hr-text-light); white-space: pre-wrap; font-size: 0.9rem;">{{ Str::limit($inote->body, 300) }}</div>
                    <small style="color: var(--hr-text-muted);">
                        {{ trans('hr-manager::intel.added_by') }} <strong>{{ $inote->author->name ?? 'User #' . $inote->author_id }}</strong>
                        @hrDate($inote->created_at)
                    </small>
                </div>
            @endforeach

            @if($intelNotes->count() > 5)
                <small>
                    <a href="{{ route('hr-manager.intel.show', $intelNotes->first()->character_id) }}" style="color: #9ec5fe;">
                        <i class="fas fa-folder-open"></i>
                        {{ trans('hr-manager::intel.app_view_all', ['count' => $intelNotes->count()]) }}
                    </a>
                </small>
            @endif
        </div>
    @endif

    {{-- Purge role-strip warning. Renders only when this player is
         marked_for_purge. Severity tiers:
           - scheduled within 24h  -> CRITICAL blinking banner
           - scheduled in 24-72h   -> warning banner (still amber)
           - scheduled 72h+ away   -> info banner (gentle nag)
           - no schedule           -> info banner

         Mentions the EVE 24h cooldown explicitly so operators don't
         miss it, and (when title data is available) lists the exact
         titles + high-impact roles to strip across all alts. --}}
    {{-- Suppressed once they've actually left: "strip roles before the kick"
         means nothing after the kick, and the close-out sweep may not have run
         for this corp yet. --}}
    @if($status && $status->status === 'marked_for_purge' && empty($status->purge_left_corp_at))
        @php
            $hoursToKick = null;
            if ($status->purge_scheduled_for) {
                $hoursToKick = max(0, now()->diffInHours($status->purge_scheduled_for, false));
            }
            $isCritical = $hoursToKick !== null && $hoursToKick <= 24;
            $isWarning  = $hoursToKick !== null && $hoursToKick > 24 && $hoursToKick <= 72;
            $bannerClass = $isCritical ? 'purge-banner-critical' : ($isWarning ? 'purge-banner-warning' : 'purge-banner-info');

            // High-impact roles bubble up to the banner. Titles get
            // their own line when present.
            $titlesAcrossAlts = $titleSnapshot['titles'] ?? [];
            $rolesAcrossAlts  = $titleSnapshot['roles']  ?? [];
            $highImpactRoles  = array_values(array_intersect($rolesAcrossAlts, [
                'Director', 'Personnel_Manager', 'Accountant',
                'Junior_Accountant', 'Diplomat', 'Security_Officer',
            ]));
        @endphp
        <div class="purge-warning-banner {{ $bannerClass }} {{ $isCritical ? 'purge-blink' : '' }} mb-3">
            <div style="display: flex; gap: 16px; align-items: flex-start;">
                <div style="font-size: 2rem; flex-shrink: 0;">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div style="flex: 1;">
                    <strong style="font-size: 1.1rem;">
                        @if($isCritical)
                            {{ trans('hr-manager::players.purge_strip_now') }}
                        @elseif($isWarning)
                            {{ trans('hr-manager::players.purge_strip_soon') }}
                        @else
                            {{ trans('hr-manager::players.purge_strip_eventual') }}
                        @endif
                    </strong>
                    <p class="mb-2 mt-1">
                        {{ trans('hr-manager::players.purge_cooldown_explanation') }}
                        @if($status->purge_scheduled_for)
                            <strong>{{ trans('hr-manager::players.purge_scheduled_for') }} {{ $status->purge_scheduled_for->format('M d, Y') }}</strong>
                            @if($hoursToKick !== null)
                                ({{ $hoursToKick }}h)
                            @endif
                        @endif
                    </p>
                    @if(!empty($highImpactRoles))
                        <div class="mb-1">
                            <small style="text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.85;">{{ trans('hr-manager::players.purge_high_impact_roles') }}:</small>
                        </div>
                        @foreach($highImpactRoles as $role)
                            <span class="badge mr-1 mb-1" style="background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.3); font-weight: 500;">
                                <i class="fas fa-exclamation-triangle"></i> {{ str_replace('_', ' ', $role) }}
                            </span>
                        @endforeach
                    @endif
                    @if(!empty($titlesAcrossAlts))
                        <div class="mt-2 mb-1">
                            <small style="text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.85;">{{ trans('hr-manager::players.purge_titles_to_strip') }}:</small>
                        </div>
                        @foreach($titlesAcrossAlts as $title)
                            <span class="badge mr-1 mb-1" style="background: rgba(255,255,255,0.12); color: #fff; border: 1px solid rgba(255,255,255,0.25); font-weight: 500;">
                                <i class="fas fa-id-badge"></i> {{ $title['name'] }}
                            </span>
                        @endforeach
                    @endif
                    {{-- Per-character: each alt is kicked + stripped individually
                         in-game, so list what to strip on EACH (only when the
                         account has more than one character holding something). --}}
                    @php $bannerByChar = $accessDepth['ingame']['by_character'] ?? []; @endphp
                    @if(count($bannerByChar) > 1)
                        <div class="mt-2 mb-1">
                            <small style="text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.85;">{{ trans('hr-manager::players.purge_per_character') }}:</small>
                        </div>
                        @foreach($bannerByChar as $ch)
                            <div style="margin-bottom: 3px;">
                                <small style="font-weight: 600;"><i class="fas fa-user-astronaut"></i> {{ $ch['name'] }}:</small>
                                @forelse(array_merge($ch['roles'], array_map(fn($t) => $t['name'], $ch['titles'])) as $item)
                                    <span class="badge mr-1" style="background: rgba(255,255,255,0.12); color: #fff; font-size: 0.68rem;">{{ str_replace('_', ' ', $item) }}</span>
                                @empty
                                @endforelse
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Player Header --}}
    <div class="card card-dark mb-3">
        <div class="card-body">
            <div class="character-header" style="display: flex; align-items: center; gap: 16px;">
                @if($mainId)
                    <img src="https://images.evetech.net/characters/{{ $mainId }}/portrait?size=128"
                         class="character-avatar"
                         style="width: 96px; height: 96px; border-radius: 8px;"
                         alt="Portrait">
                @endif
                <div style="flex: 1;">
                    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <h3 class="mb-0" style="color: var(--hr-text-white);">{{ $mainName }}</h3>
                        @if(!empty($identity))
                            <span class="badge"
                                  style="background: rgba(102,126,234,0.18); color: var(--hr-text-light); border: 1px solid rgba(102,126,234,0.4);"
                                  title="{{ trans('hr-manager::players.identity_badge_help') }}">
                                <i class="fas fa-user-circle"></i>
                                {{ trans('hr-manager::players.identity_badge', ['n' => $identity->id]) }}
                                @if(!$identity->seat_user_id)
                                    · <i class="fas fa-ghost"></i> {{ trans('hr-manager::identity.unlinked_ghost') }}
                                @endif
                            </span>
                        @endif
                        @if($tier)
                            <span class="badge badge-hr {{ \HrManager\Support\TierLevel::badgeClass($tier['level']) }}"
                                  @if(!empty($tier['threshold_days'])) title="{{ trans('hr-manager::players.tier_threshold_tip', ['days' => $tier['threshold_days']]) }}" @endif>
                                {{ \HrManager\Support\TierLevel::shortLabel($tier['level']) }}
                                {{ \HrManager\Support\TierLevel::label($tier['level']) }}
                                @if(!empty($tier['threshold_days']))
                                    <small style="opacity: 0.85;">· {{ $tier['threshold_days'] }}d</small>
                                @endif
                            </span>
                        @else
                            <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--hr-text-muted);">
                                {{ trans('hr-manager::tiers.unmapped') }}
                            </span>
                        @endif
                        @if($status && $status->isLoaActive())
                            <span class="badge" style="background: #e0a800; color: #1a1a1a; font-weight: 600;">
                                <i class="fas fa-umbrella-beach"></i>
                                {{ $status->loa_until ? trans('hr-manager::players.loa_until') . ' ' . $status->loa_until->format('M d, Y') : trans('hr-manager::players.loa_open_ended') }}
                            </span>
                        @elseif($status && $status->status === 'marked_for_purge')
                            <span class="badge badge-danger">
                                <i class="fas fa-user-times"></i>
                                {{ $status->purge_scheduled_for ? trans('hr-manager::players.purge_scheduled_for') . ' ' . $status->purge_scheduled_for->format('M d, Y') : trans('hr-manager::players.purge_unscheduled') }}
                            </span>
                        @else
                            <span class="badge badge-hr badge-accepted">{{ trans('hr-manager::players.status_active') }}</span>
                        @endif
                        @if($nextLeave)
                            <span class="badge" style="background: rgba(224, 168, 0, 0.18); color: #ffd866; border: 1px solid rgba(224, 168, 0, 0.45);">
                                <i class="fas fa-umbrella-beach"></i> {{ trans('hr-manager::players.leave_approved', ['from' => $nextLeave->starts_on->format('M d, Y'), 'to' => $nextLeave->ends_on->format('M d, Y')]) }}
                            </span>
                        @endif
                        @if(!empty($discord['available']) && !empty($discord['discord_username']))
                            <span class="badge" style="background: rgba(88,101,242,0.18); color: #c7d2fe; border: 1px solid rgba(88,101,242,0.4);" title="{{ trans('hr-manager::members.discord_user') }}">
                                <i class="fab fa-discord"></i> {{ $discord['discord_username'] }}
                            </span>
                        @elseif(!empty($connectorInstalled))
                            <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--hr-text-muted);" title="{{ trans('hr-manager::players.discord_not_linked_help') }}">
                                <i class="fab fa-discord"></i> {{ trans('hr-manager::players.discord_not_linked') }}
                            </span>
                        @endif
                    </div>
                    <div style="margin-top: 6px; color: var(--hr-text-light);">
                        <small style="color: var(--hr-text-muted);">SeAT user</small> #{{ $user->id }}
                        @if($totalDays !== null)
                            &nbsp;|&nbsp; <strong>{{ $totalDays }}</strong>
                            {{ trans('hr-manager::players.days') }}
                            ({{ trans('hr-manager::players.total_in_corp') }})
                        @endif
                        @if($currentDays !== null)
                            &nbsp;|&nbsp; <strong>{{ $currentDays }}</strong>
                            {{ trans('hr-manager::players.days') }}
                            ({{ trans('hr-manager::players.current_stint') }})
                        @endif
                        @if($lastActivity)
                            &nbsp;|&nbsp; {{ trans('hr-manager::players.last_activity') }}:
                            <strong>{{ $lastActivity->diffForHumans() }}</strong>
                        @else
                            &nbsp;|&nbsp; <em>{{ trans('hr-manager::players.no_activity_signal') }}</em>
                        @endif
                    </div>
                    @if($status && $status->reason)
                        <div style="margin-top: 4px; color: var(--hr-text-light);">
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.status_reason') }}:</small>
                            {{ $status->reason }}
                        </div>
                    @endif

                    {{-- "Open in Corp Wallet Manager" deep-link was dropped:
                         CWM doesn't expose a per-character or per-player
                         director view, so the button just opened the generic
                         dashboard and confused users. If CWM later ships a
                         per-character impersonation route gated by director
                         permission, the entry point should come back here as
                         a button with a director-only badge. --}}
                </div>
            </div>
        </div>
    </div>

    {{-- Corp impact — the economic "what would we lose if we purge this
         player" summary, rolled up across every alt. Surfaces the wallet /
         ratting / mining / engagement signals CWM + HR assessments already
         compute, so a director can weigh real impact before marking for
         purge. Always rendered (shows a muted line when no data). --}}
    @php
        $impact = $summary['wallet_rollup'] ?? ['available' => false];
        $impactNeeds = ($impact['lifetime_contributed'] ?? null) === null || ($impact['net_position_6mo'] ?? null) === null
            ? \HrManager\Services\Ecosystem\PluginStatus::missing('wallet-signals')
            : null;
        // Giver, taker, or neither: nothing went in or out, or nobody could say.
        $impactNet = (float) ($impact['net_position_6mo'] ?? 0);
    @endphp
    @push('head')
    <style>
        .impact-stat { flex: 1 1 130px; min-width: 110px; background: rgba(255,255,255,0.03); border: 1px solid var(--hr-border, #2c3138); border-radius: 6px; padding: 10px 12px; text-align: center; }
        .impact-val { font-size: 1.25rem; font-weight: 700; line-height: 1.2; }
        .impact-lbl { font-size: 0.7rem; color: var(--hr-text-muted, #9ca3af); text-transform: uppercase; letter-spacing: 0.4px; margin-top: 3px; }
        /* Show-more collapse for long per-character / list sections (the 30-alt
           case). Items must be DIRECT children of .hr-collapse-list; collapsed =
           only the first 8 render, the toggle button reveals the rest. The "All
           Characters" grid is deliberately never collapsed. */
        .hr-collapse-list.is-collapsed > *:nth-child(n+9) { display: none; }
        .hr-collapse-toggle { background: none; border: none; color: #818cf8; font-size: 0.8rem; cursor: pointer; padding: 4px 2px; margin-top: 2px; }
        .hr-collapse-toggle:hover { color: #a5b4fc; text-decoration: underline; }
    </style>
    @endpush
    <div class="card card-dark mb-3" style="border-left: 4px solid {{ $impactNet > 0 ? 'var(--hr-success, #28a745)' : 'var(--hr-info, #17a2b8)' }};">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-hand-holding-usd"></i> {{ trans('hr-manager::players.impact_heading') }}</h3>
            @if($impactNet !== 0.0)
                <div class="card-tools">
                    @if($impactNet > 0)
                        <span class="badge badge-hr badge-accepted"><i class="fas fa-award"></i> {{ trans('hr-manager::players.impact_net_giver') }}</span>
                    @else
                        <span class="badge badge-hr badge-rejected"><i class="fas fa-arrow-down"></i> {{ trans('hr-manager::players.impact_net_taker') }}</span>
                    @endif
                </div>
            @endif
        </div>
        <div class="card-body">
            @if(empty($impact['available']))
                <p class="text-muted mb-0"><i class="fas fa-info-circle"></i> {{ $impactNeeds ? trans('hr-manager::players.impact_needs', ['plugins' => $impactNeeds]) : trans('hr-manager::players.impact_unavailable') }}
                    @includeWhen($impactNeeds, 'hr-manager::partials._more_plugins_link')
                </p>
            @else
                @php
                    $iskImpact = function ($v) {
                        if ($v === null) return '-';
                        $a = abs((float) $v);
                        if ($a >= 1e12) return number_format($v / 1e12, 2) . ' T';
                        if ($a >= 1e9)  return number_format($v / 1e9, 2)  . ' B';
                        if ($a >= 1e6)  return number_format($v / 1e6, 2)  . ' M';
                        if ($a >= 1e3)  return number_format($v / 1e3, 1)  . ' k';
                        return number_format($v, 0);
                    };
                @endphp
                <p style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.impact_intro') }}</p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    @if(($impact['lifetime_contributed'] ?? null) !== null)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: var(--hr-text-white);">{{ $iskImpact($impact['lifetime_contributed']) }}</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_lifetime') }}</div>
                        </div>
                    @endif
                    @if(($impact['net_position_6mo'] ?? null) !== null)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: {{ $impact['is_net_positive'] ? 'var(--hr-success, #28a745)' : 'var(--hr-danger, #dc3545)' }};">{{ $impact['net_position_6mo'] >= 0 ? '+' : '' }}{{ $iskImpact($impact['net_position_6mo']) }}</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_net_6mo') }}</div>
                        </div>
                    @endif
                    @if(($impact['contribution_percentile'] ?? null) !== null)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: var(--hr-text-white);">{{ number_format((float) $impact['contribution_percentile'], 0) }}%</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_rank') }}@if(($impact['total_contributors'] ?? null)) <span style="opacity:0.65;">· {{ $impact['total_contributors'] }}</span>@endif</div>
                        </div>
                    @endif
                    @if(($impact['ratting_income'] ?? 0) > 0)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: var(--hr-text-white);">{{ $iskImpact($impact['ratting_income']) }}</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_ratting') }}</div>
                        </div>
                    @endif
                    @if(($impact['mining_value'] ?? 0) > 0)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: var(--hr-text-white);">{{ $iskImpact($impact['mining_value']) }}</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_mining') }}</div>
                        </div>
                    @endif
                    @if(($impact['active_months'] ?? 0) > 0)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: var(--hr-text-white);">{{ $impact['active_months'] }}</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_active_months') }}</div>
                        </div>
                    @endif
                    @if(($impact['compliance_pct'] ?? null) !== null)
                        <div class="impact-stat">
                            <div class="impact-val" style="color: {{ $impact['compliance_pct'] >= 50 ? 'var(--hr-success, #28a745)' : 'var(--hr-warning, #ffc107)' }};">{{ number_format((float) $impact['compliance_pct'], 0) }}%</div>
                            <div class="impact-lbl">{{ trans('hr-manager::players.impact_compliance') }}</div>
                        </div>
                    @endif
                </div>
                @if($impactNeeds)
                    <small class="d-block mt-2" style="color: var(--hr-text-muted);"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.impact_needs', ['plugins' => $impactNeeds]) }}
                        @include('hr-manager::partials._more_plugins_link')
                    </small>
                @endif
                @if(!empty($impact['last_contribution_at']))
                    <small class="d-block mt-2" style="color: var(--hr-text-muted);"><i class="fas fa-clock"></i> {{ trans('hr-manager::players.impact_last_contribution') }} {{ \Illuminate\Support\Carbon::parse($impact['last_contribution_at'])->diffForHumans() }}</small>
                @endif
            @endif
        </div>
    </div>

    {{-- Activity breakdown — the raw numbers behind the role badges, summed
         across all alts. Sits directly under Corp impact. --}}
    @include('hr-manager::players.partials._activity_breakdown', ['activity' => $playerActivity])

    {{-- Mining engagement — ore output + moon mining + (conditional) op
         attendance, summed across alts. --}}
    @include('hr-manager::players.partials._mining_engagement', ['engagement' => $miningEngagement])

    @include('hr-manager::players.partials._moon_mining', ['moons' => $moonMining])

    {{-- Game and comms time — last in EVE, last in Discord voice, hours in each. --}}
    @include('hr-manager::players.partials._comms_activity', ['comms' => $commsActivity ?? null])

    {{-- PvP activity — the account's most active PvP characters (cache-peek,
         warms as each is opened). Quick stats + a jump into each. --}}
    @if(!empty($topPvp))
        <div class="card card-dark mb-3" style="border-left: 4px solid #dc3545;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-skull-crossbones" style="color: #f87171;"></i> {{ trans('hr-manager::players.pvp_heading') }}</h3>
                <div class="card-tools"><small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.pvp_subtitle') }}</small></div>
            </div>
            <div class="card-body">
                <div class="row">
                    @foreach($topPvp as $pc)
                        @php
                            $k12    = (int) ($pc['windows']['12m']['kills'] ?? 0);
                            $danger = $pc['danger_ratio'] ?? null;
                        @endphp
                        <div class="col-md-4 mb-2">
                            <div style="display:flex; align-items:center; gap:10px; background:rgba(255,255,255,0.03); border:1px solid var(--hr-border, #2c3138); border-radius:6px; padding:10px;">
                                <img src="https://images.evetech.net/characters/{{ $pc['character_id'] }}/portrait?size=64" style="width:44px; height:44px; border-radius:50%;" alt="" onerror="this.style.display='none'">
                                <div style="flex:1; min-width:0;">
                                    <div style="color:var(--hr-text-white); font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $pc['name'] }}</div>
                                    <div style="font-size:0.78rem; color:var(--hr-text-muted);">
                                        <span style="color:#f87171;">{{ number_format((int) $pc['all_time_kills']) }} {{ trans('hr-manager::players.pvp_kills') }}</span>
                                        · {{ number_format((int) $pc['all_time_losses']) }} {{ trans('hr-manager::players.pvp_losses') }}@if($danger !== null) · {{ $danger }}% {{ trans('hr-manager::players.pvp_danger') }}@endif
                                    </div>
                                    <div style="font-size:0.72rem; color:var(--hr-text-muted);">{{ number_format($k12) }} {{ trans('hr-manager::players.pvp_12mo') }}</div>
                                </div>
                                <a href="{{ route('hr-manager.members.show', $pc['character_id']) }}" class="btn btn-sm btn-hr-secondary" title="{{ trans('hr-manager::players.pvp_view') }}"><i class="fas fa-arrow-right"></i></a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- FC activity — human-level fleet-command profile from SeAT
         Broadcast's pings.broadcast.sent events (EventBus-accumulated).
         Only shows when the player has led at least a few broadcasts. --}}
    @if(!empty($fcActivity['available']) && !empty($fcActivity['is_fc']))
        @php
            $fcFirst = $fcActivity['first_at'] ? \Illuminate\Support\Carbon::parse($fcActivity['first_at']) : null;
            $fcLast  = $fcActivity['last_at'] ? \Illuminate\Support\Carbon::parse($fcActivity['last_at']) : null;
        @endphp
        <div class="card card-dark mb-3" style="border-left: 4px solid #f59e0b;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-broadcast-tower" style="color: #f59e0b;"></i> {{ trans('hr-manager::players.fc_heading') }}</h3>
                <div class="card-tools"><small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_window') }}</small></div>
            </div>
            <div class="card-body">
                @if(($fcActivity['total'] ?? 0) > 0)
                    <div class="row text-center">
                        <div class="col">
                            <div style="font-size: 1.9rem; font-weight: 700; color: #fbbf24;">{{ $fcActivity['total'] }}</div>
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_total') }}</small>
                        </div>
                        <div class="col">
                            <div style="font-size: 1.9rem; font-weight: 700; color: var(--hr-text-white);">{{ $fcActivity['per_week'] }}</div>
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_per_week') }}</small>
                        </div>
                        <div class="col">
                            <div style="font-size: 1.9rem; font-weight: 700; color: var(--hr-text-white);">{{ $fcActivity['window_days'] }}d</div>
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_active_window') }}</small>
                        </div>
                    </div>
                    @if($fcFirst && $fcLast)
                        <div class="text-center mt-2" style="color: var(--hr-text-muted); font-size: 0.82rem;">
                            {{ trans('hr-manager::players.fc_span', ['from' => $fcFirst->format('M d, Y'), 'to' => $fcLast->diffForHumans()]) }}
                        </div>
                    @endif
                    @if(!empty($fcActivity['by_type']))
                        <div class="mt-2" style="display: flex; flex-wrap: wrap; gap: 5px; justify-content: center;">
                            @foreach($fcActivity['by_type'] as $bt)
                                <span class="badge" style="background: rgba(245,158,11,0.15); color: #fcd34d; border: 1px solid rgba(245,158,11,0.3); font-size: 0.72rem;">
                                    {{ $bt['type'] }}: {{ $bt['count'] }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                @endif

                {{-- Planning / organizer (pings.formup.scheduled) — proactive
                     leadership: scheduling fleets for tactical events. --}}
                @if(!empty($fcActivity['formups_total']))
                    <div class="mt-3 pt-2" style="border-top: 1px solid rgba(255,255,255,0.06);">
                        <small class="d-block mb-1" style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-calendar-check" style="color: #6ee7b7;"></i> {{ trans('hr-manager::players.fc_planning_heading') }}
                        </small>
                        <div class="d-flex align-items-center" style="gap: 10px; flex-wrap: wrap;">
                            <span style="font-size: 1.3rem; font-weight: 700; color: #6ee7b7;">{{ $fcActivity['formups_total'] }}</span>
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_formups_scheduled') }}</small>
                            @foreach($fcActivity['formups_by_category'] ?? [] as $cat)
                                <span class="badge" style="background: rgba(40,167,69,0.12); color: #6ee7b7; border: 1px solid rgba(40,167,69,0.3); font-size: 0.72rem;">{{ ucfirst($cat['category']) }}: {{ $cat['count'] }}</span>
                            @endforeach
                        </div>
                        @if(!empty($fcActivity['upcoming_formups']))
                            <div class="mt-2">
                                <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.fc_upcoming') }}:</small>
                                @foreach($fcActivity['upcoming_formups'] as $up)
                                    @php $upAt = !empty($up['scheduled_for']) ? \Illuminate\Support\Carbon::parse($up['scheduled_for']) : null; @endphp
                                    <div style="font-size: 0.82rem; color: var(--hr-text-light); padding: 2px 0;">
                                        <i class="fas fa-clock" style="color: #6ee7b7;"></i>
                                        {{ $up['structure'] ?? ($up['system'] ?? trans('hr-manager::players.fc_op')) }}
                                        @if(!empty($up['category']))<span style="color: var(--hr-text-muted);">({{ ucfirst($up['category']) }})</span>@endif
                                        @if($upAt)<span style="color: var(--hr-text-muted);">— {{ $upAt->diffForHumans() }}</span>@endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
                <small class="d-block mt-2 text-center" style="color: var(--hr-text-muted); font-size: 0.75rem;">
                    <i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.fc_footnote') }}
                </small>
            </div>
        </div>
    @endif

    {{-- Blueprint activity — request engagement from Blueprint Manager
         (optional; renders only when Manager Core + Blueprint Manager are
         installed and this player has requests). Part of the "what does this
         person do in the corp" picture: an active, fulfilled requester is an
         engaged industrialist; a high rejection rate is a behaviour flag. --}}
    @if(!empty($blueprintActivity['available']) && !empty($blueprintActivity['has_data']))
        @php
            $bp = $blueprintActivity;
            $bpRej = (float) ($bp['rejection_rate'] ?? 0);
            $bpRejColor = $bpRej > 50 ? 'var(--hr-danger, #dc3545)' : ($bpRej > 25 ? 'var(--hr-warning, #ffc107)' : 'var(--hr-success, #28a745)');
            $bpLast = !empty($bp['last_request']) ? \Illuminate\Support\Carbon::parse($bp['last_request']) : null;
        @endphp
        <div class="card card-dark mb-3" style="border-left: 4px solid #8b5cf6;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-drafting-compass"></i> {{ trans('hr-manager::players.bp_heading') }}</h3>
                <div class="card-tools">
                    <span class="badge" style="background: {{ $bpRejColor }}22; color: {{ $bpRejColor }};">{{ $bpRej }}% {{ trans('hr-manager::players.bp_rejection_rate') }}</span>
                </div>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-text-white);">{{ $bp['total_requests'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bp_total') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-success, #28a745);">{{ $bp['fulfilled'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bp_fulfilled') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-danger, #dc3545);">{{ $bp['rejected'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bp_rejected') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-warning, #ffc107);">{{ $bp['pending'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bp_pending') }}</div></div>
                    @if(($bp['approved'] ?? 0) > 0)
                        <div class="impact-stat"><div class="impact-val" style="color: var(--hr-info, #17a2b8);">{{ $bp['approved'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bp_approved') }}</div></div>
                    @endif
                </div>
                @if(!empty($bp['favourite_types']))
                    <div class="mt-3">
                        <small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;">{{ trans('hr-manager::players.bp_favourites') }}</small>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px;">
                            @foreach($bp['favourite_types'] as $ft)
                                <span class="badge" style="background: rgba(139,92,246,0.18); color: #c4b5fd; border: 1px solid rgba(139,92,246,0.4);">{{ $ft['type_name'] }} <span style="opacity: 0.7;">&times;{{ $ft['count'] }}</span></span>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if($bpLast)
                    <small class="d-block mt-2" style="color: var(--hr-text-muted); font-size: 0.78rem;">{{ trans('hr-manager::players.bp_last_request') }}: {{ $bpLast->diffForHumans() }}</small>
                @endif
                <small class="d-block mt-2 text-center" style="color: var(--hr-text-muted); font-size: 0.75rem;"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.bp_footnote') }}</small>
            </div>
        </div>
    @endif

    {{-- Buyback contribution — offers + completed contracts valued through the
         per-corp policy, aggregated across alts. Self-hides when BB/MC absent. --}}
    @if(!empty($buyback['available']) && !empty($buyback['has_data']))
        @php
            $bb = $buyback;
            $bbLast = !empty($bb['last_activity']) ? \Illuminate\Support\Carbon::parse($bb['last_activity']) : null;
            $bbIsk = function ($v) {
                $v = (float) $v;
                if ($v >= 1e9) return number_format($v / 1e9, 2) . 'B';
                if ($v >= 1e6) return number_format($v / 1e6, 1) . 'M';
                if ($v >= 1e3) return number_format($v / 1e3, 0) . 'K';
                return number_format($v, 0);
            };
            $bbTiers = array_filter($bb['by_tier'] ?? [], fn ($v) => $v > 0);
        @endphp
        <div class="card card-dark mb-3" style="border-left: 4px solid #14b8a6;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-balance-scale" style="color: #14b8a6;"></i> {{ trans('hr-manager::players.bb_heading') }}</h3>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-text-white);">{{ $bb['completed_count'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bb_completed') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: #5eead4;">{{ $bbIsk($bb['raw_value']) }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bb_raw_value') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-success, #28a745);">{{ $bbIsk($bb['weighted_value']) }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bb_weighted_value') }}</div></div>
                    <div class="impact-stat"><div class="impact-val" style="color: var(--hr-text-muted);">{{ $bb['offers_count'] }}</div><div class="impact-lbl">{{ trans('hr-manager::players.bb_offers') }}</div></div>
                </div>
                @if(!empty($bbTiers))
                    <div class="mt-3">
                        <small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;">{{ trans('hr-manager::players.bb_by_tier') }}</small>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px;">
                            @foreach($bbTiers as $bbTier => $bbVal)
                                <span class="badge" style="background: rgba(20,184,166,0.18); color: #5eead4; border: 1px solid rgba(20,184,166,0.4);">{{ trans('hr-manager::settings.buyback_tier_' . $bbTier) }}: {{ $bbIsk($bbVal) }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if(!empty($bb['credited_corps']) && count($bb['credited_corps']) > 1)
                    <div class="mt-2">
                        <small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;">{{ trans('hr-manager::players.bb_credited') }}</small>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px;">
                            @foreach($bb['credited_corps'] as $cc)
                                <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--hr-text-muted); border: 1px solid rgba(255,255,255,0.1);">{{ $cc['corporation_name'] }}: {{ $bbIsk($cc['weighted_value']) }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if($bbLast)
                    <small class="d-block mt-2" style="color: var(--hr-text-muted); font-size: 0.78rem;">{{ trans('hr-manager::players.bb_last') }}: {{ $bbLast->diffForHumans() }}</small>
                @endif
                <small class="d-block mt-2 text-center" style="color: var(--hr-text-muted); font-size: 0.75rem;"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.bb_footnote') }}</small>
            </div>
        </div>
    @endif

    {{-- In-game title/role alignment across the account's characters in this
         corp (optional feature — Settings → Features). Only renders when enabled
         and the person has 2+ characters here to compare. --}}
    @if(!empty($roleAlignment['available']))
        <div class="card card-dark mb-3" style="border-left: 4px solid {{ empty($roleAlignment['aligned']) ? 'var(--hr-warning, #ffc107)' : 'var(--hr-success, #28a745)' }};">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-tag"></i> {{ trans('hr-manager::corp-health.align_panel_heading') }}</h3>
            </div>
            <div class="card-body">
                @include('hr-manager::players.partials._role_alignment', ['alignment' => $roleAlignment])
            </div>
        </div>
    @endif

    {{-- Access depth — how deep this person reaches, in-game and in SeAT.
         In-game corp roles/titles (critical roles flagged) + SeAT account
         access (superuser, roles, permission depth), with off-balance
         indicators where the two don't line up or deep access sits on a
         risky account. --}}
    @if(!empty($accessDepth['has_anything']))
        @php $ad = $accessDepth; $adI = $ad['ingame']; $adS = $ad['seat']; @endphp
        <div class="card card-dark mb-3" style="border-left: 4px solid #f59e0b;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-key"></i> {{ trans('hr-manager::players.ad_heading') }}</h3>
                <div class="card-tools">
                    @if($adS['is_superuser'])
                        <span class="badge" style="background: rgba(220,53,69,0.9); color: #fff;"><i class="fas fa-crown"></i> {{ trans('hr-manager::players.ad_superuser') }}</span>
                    @endif
                    @if($adI['is_director'])
                        <span class="badge" style="background: rgba(220,53,69,0.2); color: #fca5a5; border: 1px solid rgba(220,53,69,0.4);"><i class="fas fa-star"></i> {{ trans('hr-manager::players.ad_director') }}</span>
                    @endif
                </div>
            </div>
            <div class="card-body">
                @if(!empty($ad['flags']))
                    <div class="mb-3">
                        @foreach($ad['flags'] as $flag)
                            @php $fc = $flag['severity'] === 'high' ? '#dc3545' : ($flag['severity'] === 'medium' ? '#ffc107' : '#17a2b8'); @endphp
                            <div style="display: flex; align-items: center; gap: 8px; padding: 6px 10px; margin-bottom: 4px; background: {{ $fc }}1a; border-left: 3px solid {{ $fc }}; border-radius: 4px;">
                                <i class="fas fa-exclamation-triangle" style="color: {{ $fc }};"></i>
                                <span style="color: var(--hr-text-light); font-size: 0.85rem;">{{ trans('hr-manager::players.ad_flag_' . $flag['key']) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="row">
                    <div class="col-md-6">
                        <h6 style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.72rem;"><i class="fas fa-gamepad"></i> {{ trans('hr-manager::players.ad_ingame') }}</h6>
                        @if(!empty($adI['critical_roles']))
                            <div style="margin-bottom: 6px;">
                                @foreach($adI['critical_roles'] as $role)
                                    <span class="badge" style="background: rgba(220,53,69,0.2); color: #fca5a5; border: 1px solid rgba(220,53,69,0.5);"><i class="fas fa-exclamation-circle"></i> {{ str_replace('_', ' ', $role) }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if(!empty($adI['normal_roles']))
                            <div style="margin-bottom: 6px;">
                                @foreach($adI['normal_roles'] as $role)
                                    <span class="badge" style="background: rgba(255,255,255,0.06); color: var(--hr-text-light);">{{ str_replace('_', ' ', $role) }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if(!empty($adI['titles']))
                            <div>
                                <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.ad_titles') }}:</small>
                                @foreach($adI['titles'] as $title)
                                    <span class="badge" style="background: rgba(102,126,234,0.18); color: #c7d2fe;">{{ $title['name'] }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if(empty($adI['roles']) && empty($adI['titles']))
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.ad_no_ingame') }}</small>
                        @endif

                        {{-- Per-character breakdown. In-game roles/titles are held
                             PER CHARACTER (you kick + strip each one individually),
                             so the account aggregate above isn't the whole story.
                             Shown when the player has more than one character that
                             holds something in-game. --}}
                        @if(!empty($adI['by_character']) && count($adI['by_character']) > 1)
                            <div class="mt-2" style="border-top: 1px solid rgba(255,255,255,0.06); padding-top: 6px;">
                                <small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;"><i class="fas fa-sitemap"></i> {{ trans('hr-manager::players.ad_per_character') }}</small>
                                <div class="hr-collapse-list {{ count($adI['by_character']) > 8 ? 'is-collapsed' : '' }}" id="collapse-adchars">
                                @foreach($adI['by_character'] as $ch)
                                    <div style="margin-top: 4px;">
                                        <small style="color: var(--hr-text-light); font-weight: 600;">{{ $ch['name'] }}</small>
                                        @if($ch['is_director'])<span class="badge" style="background: rgba(220,53,69,0.2); color: #fca5a5; font-size: 0.62rem;">Director</span>@endif
                                        <div>
                                            @foreach($ch['critical_roles'] as $role)
                                                <span class="badge" style="background: rgba(220,53,69,0.18); color: #fca5a5; font-size: 0.66rem;">{{ str_replace('_', ' ', $role) }}</span>
                                            @endforeach
                                            @foreach(array_diff($ch['roles'], $ch['critical_roles']) as $role)
                                                <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--hr-text-muted); font-size: 0.66rem;">{{ str_replace('_', ' ', $role) }}</span>
                                            @endforeach
                                            @foreach($ch['titles'] as $title)
                                                <span class="badge" style="background: rgba(102,126,234,0.15); color: #c7d2fe; font-size: 0.66rem;">{{ $title['name'] }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                                </div>
                                @if(count($adI['by_character']) > 8)
                                    <button type="button" class="hr-collapse-toggle" data-target="collapse-adchars"
                                            data-more="{{ trans('hr-manager::players.show_all', ['count' => count($adI['by_character'])]) }}"
                                            data-less="{{ trans('hr-manager::players.show_less') }}">
                                        <i class="fas fa-chevron-down"></i> {{ trans('hr-manager::players.show_all', ['count' => count($adI['by_character'])]) }}
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="col-md-6">
                        <h6 style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.72rem;"><i class="fas fa-user-shield"></i> {{ trans('hr-manager::players.ad_seat') }}</h6>
                        @if(empty($adS['has_account']))
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.ad_no_seat') }}</small>
                        @else
                            @if($adS['is_superuser'])
                                <p style="color: #fca5a5; font-size: 0.85rem; margin-bottom: 6px;"><i class="fas fa-crown"></i> {{ trans('hr-manager::players.ad_superuser_full') }}</p>
                            @else
                                <div style="margin-bottom: 6px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 0.8rem; color: var(--hr-text-light);">
                                        <span>{{ trans('hr-manager::players.ad_permissions') }}</span>
                                        <span><strong>{{ $adS['permission_count'] }}</strong> / {{ $adS['install_total'] }} ({{ $adS['depth_pct'] }}%)</span>
                                    </div>
                                    @php $dp = (int) $adS['depth_pct']; $dpColor = $dp >= 66 ? '#dc3545' : ($dp >= 33 ? '#ffc107' : '#28a745'); @endphp
                                    <div style="height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; overflow: hidden; margin-top: 3px;">
                                        <div style="width: {{ max(2, $dp) }}%; height: 100%; background: {{ $dpColor }};"></div>
                                    </div>
                                </div>
                            @endif
                            @if(!empty($adS['roles']))
                                <div style="margin-bottom: 6px;">
                                    <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.ad_seat_roles') }}:</small>
                                    @foreach($adS['roles'] as $role)
                                        <span class="badge" style="background: rgba(245,158,11,0.18); color: #fcd34d;">{{ $role }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if(!empty($adS['by_scope']))
                                <div style="font-size: 0.78rem; color: var(--hr-text-muted);">
                                    @foreach($adS['by_scope'] as $scope => $cnt)
                                        <span style="margin-right: 8px;">{{ $scope }}: <strong style="color: var(--hr-text-light);">{{ $cnt }}</strong></span>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
                @if(($ad['wallet']['attributed_isk'] ?? 0) > 0)
                    <div class="mt-2" style="display: flex; align-items: center; gap: 8px; padding: 6px 10px; background: rgba(245,158,11,0.1); border-left: 3px solid #f59e0b; border-radius: 4px;">
                        <i class="fas fa-coins" style="color: #f59e0b;"></i>
                        <span style="color: var(--hr-text-light); font-size: 0.82rem;">
                            {{ trans('hr-manager::players.ad_wallet_exercise') }}:
                            <strong>{{ number_format($ad['wallet']['attributed_isk']) }} ISK</strong>
                            <span style="color: var(--hr-text-muted);">({{ $ad['wallet']['action_count'] }} {{ trans('hr-manager::players.ad_wallet_actions') }})</span>
                        </span>
                    </div>
                @endif
                <small class="d-block mt-2" style="color: var(--hr-text-muted); font-size: 0.75rem;"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.ad_footnote') }}</small>
            </div>
        </div>
    @endif

    {{-- Discord access depth (via seat-connector): account-level Discord roles,
         split by the operator-curated "sensitive" list. Companion to the SeAT
         access depth box above. Only the connector-MANAGED roles are visible to
         SeAT — manually-assigned Discord roles and channel permissions are not,
         so this is a floor on real Discord power, never the ceiling. --}}
    @if(!empty($discord['available']) && !empty($discordAccess['roles']))
        @php $daSens = $discordAccess['sensitive_count'] > 0; @endphp
        <div class="card card-dark mb-3" style="border-left: 4px solid {{ $daSens ? '#dc3545' : '#5865f2' }};">
            <div class="card-header">
                <h3 class="card-title"><i class="fab fa-discord"></i> {{ trans('hr-manager::players.da_heading') }}</h3>
                <div class="card-tools">
                    @if(!empty($discord['discord_username']))<small style="color: var(--hr-text-muted);">{{ $discord['discord_username'] }} &middot; </small>@endif
                    <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.da_role_count', ['count' => $discordAccess['total']]) }}</small>
                    @if($daSens)
                        <span class="badge ml-1" style="background: rgba(220,53,69,0.2); color: #fca5a5; border: 1px solid rgba(220,53,69,0.5);"><i class="fas fa-shield-alt"></i> {{ trans('hr-manager::players.da_sensitive_badge', ['count' => $discordAccess['sensitive_count']]) }}</span>
                    @endif
                </div>
            </div>
            <div class="card-body">
                @if($daSens)
                    {{-- Sensitive / leadership roles first, called out. --}}
                    <div class="mb-2">
                        <small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;"><i class="fas fa-shield-alt" style="color: #fca5a5;"></i> {{ trans('hr-manager::players.da_sensitive_heading') }}</small>
                        <div style="margin-top: 4px;">
                            @foreach($discordAccess['sensitive'] as $role)
                                <span class="badge mr-1 mb-1" style="background: rgba(220,53,69,0.2); color: #fca5a5; border: 1px solid rgba(220,53,69,0.5);">
                                    <i class="fas fa-shield-alt"></i> {{ $role['name'] }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                @php $daOther = array_filter($discordAccess['roles'], fn ($r) => empty($r['sensitive'])); @endphp
                @if(!empty($daOther))
                    <div>
                        @if($daSens)<small style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.4px; font-size: 0.7rem;">{{ trans('hr-manager::players.da_other_heading') }}</small><br>@endif
                        @foreach($daOther as $role)
                            <span class="badge mr-1 mb-1" style="background: rgba(88,101,242,0.18); color: var(--hr-text-light); border: 1px solid rgba(88,101,242,0.4);">
                                {{ $role['name'] }}
                            </span>
                        @endforeach
                    </div>
                @endif

                @unless($discordAccess['configured'])
                    <small class="d-block mt-2" style="color: var(--hr-text-muted); font-size: 0.75rem;"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.da_unconfigured') }}</small>
                @endunless
                <small class="d-block mt-2" style="color: var(--hr-text-muted); font-size: 0.72rem;"><i class="fas fa-info-circle"></i> {{ trans('hr-manager::players.da_footnote') }}</small>
            </div>
        </div>
    @endif

    <div class="row">
        {{-- LEFT: Alt status grid + Notes --}}
        <div class="col-md-8">

            {{-- All Characters status grid --}}
            <div class="card card-dark mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-users"></i> {{ trans('hr-manager::players.all_characters') }}
                        <small style="color: var(--hr-text-muted);">({{ count($altSummaries) }})</small>
                        @if(!empty($altCoverage['uncovered']))
                            <span class="badge ml-2" style="background: rgba(220,53,69,0.22); color: #f5a3ac; font-size: 0.62rem;"
                                  title="{{ trans('hr-manager::players.alt_gap_help') }}">
                                <i class="fas fa-user-secret"></i>
                                {{ trans('hr-manager::players.alt_gap_badge', ['count' => count($altCoverage['uncovered'])]) }}
                            </span>
                        @endif
                    </h3>
                    <div class="card-tools">
                        @include('hr-manager::partials._copy_names', [
                            'names' => array_values(array_filter(array_map(function ($a) {
                                return $a['name'] ?? null;
                            }, $altSummaries))),
                            'cid'   => 'playeralts',
                        ])
                    </div>
                </div>
                <div class="card-body">
                    {{-- Watchlist coverage gap. Only renders when part of this
                         human IS listed — a clean player never sees it. --}}
                    @if(!empty($altCoverage['uncovered']))
                        <div class="mb-3 p-2" style="border: 1px solid rgba(220,53,69,0.35); border-radius: 6px; background: rgba(220,53,69,0.06);">
                            <div style="color: #f5a3ac; font-weight: 600;">
                                <i class="fas fa-user-secret"></i> {{ trans('hr-manager::players.alt_gap_title') }}
                            </div>
                            <small class="d-block mt-1" style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.alt_gap_body') }}</small>
                            <div class="d-flex flex-wrap mt-2" style="gap: 6px;">
                                @foreach($altCoverage['uncovered'] as $uc)
                                    <a href="{{ route('hr-manager.watchlist.dossier', $uc['character_id']) }}"
                                       class="badge" style="background: rgba(220,53,69,0.18); color: #f5a3ac; padding: 4px 8px;">
                                        <img src="https://images.evetech.net/characters/{{ $uc['character_id'] }}/portrait?size=32"
                                             style="width:16px;height:16px;border-radius:50%;margin-right:4px;vertical-align:middle;" alt="">
                                        {{ $uc['name'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Account activity roll-up: how many of this human's
                         characters are actually used vs dormant. Mirrors the
                         classifier's "active but carrying dormant alts" flag
                         (dormant = idle > 90 days or no signal). Per-character
                         only — the account's single classification is unaffected. --}}
                    @php
                        $actCount = 0; $idleCount = 0; $dormCount = 0;
                        foreach ($altSummaries as $__a) {
                            $__la = $__a['last_activity_at'] ?? null;
                            if ($__la === null) { $dormCount++; continue; }
                            $__d = (int) abs($__la->diffInDays(now()));
                            if ($__d <= 30) { $actCount++; }
                            elseif ($__d <= 90) { $idleCount++; }
                            else { $dormCount++; }
                        }
                    @endphp
                    @if(count($altSummaries) > 1)
                        <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 12px; font-size: 0.82rem;">
                            <span style="color: var(--hr-text-muted); text-transform: uppercase; letter-spacing: 0.3px;">{{ trans('hr-manager::players.activity_legend') }}</span>
                            <span style="color: #3fb950;"><i class="fas fa-bolt"></i> {{ $actCount }} {{ trans('hr-manager::players.activity_active_short') }}</span>
                            @if($idleCount > 0)<span style="color: #e0a800;"><i class="fas fa-moon"></i> {{ $idleCount }} {{ trans('hr-manager::players.activity_idle_short') }}</span>@endif
                            @if($dormCount > 0)<span style="color: #f87171;"><i class="fas fa-bed"></i> {{ $dormCount }} {{ trans('hr-manager::players.activity_dormant_short') }}</span>@endif
                        </div>
                        @if($dormCount >= 2 && $actCount >= 1)
                            <div class="mb-3" style="padding: 7px 11px; border-left: 3px solid #e0a800; background: rgba(224,168,0,0.08); border-radius: 4px; font-size: 0.82rem; color: var(--hr-text-light);">
                                <i class="fas fa-info-circle" style="color: #e0a800;"></i>
                                {{ trans('hr-manager::players.dormant_alts_note', ['active' => $actCount, 'dormant' => $dormCount]) }}
                            </div>
                        @endif
                    @endif
                    <div class="row">
                        @foreach($altSummaries as $alt)
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div style="background: var(--hr-dark-card); border: 1px solid {{ $alt['in_corp_now'] ? 'rgba(40,167,69,0.4)' : 'var(--hr-border)' }}; border-radius: 6px; padding: 10px;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                        <img src="https://images.evetech.net/characters/{{ $alt['character_id'] }}/portrait?size=32"
                                             style="width: 32px; height: 32px; border-radius: 50%;" alt="">
                                        <div style="flex: 1; min-width: 0;">
                                            <div style="color: var(--hr-text-white); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                {{-- Name links to the per-character member detail
                                                     when the viewer holds the member page's
                                                     permission. Defensive gate: if the two pages'
                                                     permissions ever diverge, the link only shows
                                                     to someone who can actually open it. --}}
                                                @can('hr-manager.director')
                                                    <a href="{{ route('hr-manager.members.show', ['characterId' => $alt['character_id'], 'corporation_id' => $corporationId]) }}"
                                                       style="color: var(--hr-text-white); text-decoration: none;"
                                                       title="{{ trans('hr-manager::players.view_member_help') }}">
                                                        {{ $alt['name'] }}
                                                    </a>
                                                @else
                                                    {{ $alt['name'] }}
                                                @endcan
                                            </div>
                                            <small style="color: var(--hr-text-muted);">#{{ $alt['character_id'] }}</small>
                                        </div>
                                        @if($alt['in_corp_now'])
                                            <span class="badge badge-hr badge-accepted" title="{{ trans('hr-manager::players.character_in_corp') }}">
                                                <i class="fas fa-check"></i>
                                            </span>
                                        @else
                                            <span class="badge badge-hr badge-withdrawn" title="{{ trans('hr-manager::players.character_out_corp') }}">
                                                <i class="fas fa-times"></i>
                                            </span>
                                        @endif
                                        {{-- Token-status badge (tinted, so it reads as a distinct set from the
                                             solid corp badge above): active / expired / missing. --}}
                                        @php
                                            $ts = $alt['token_status'] ?? 'missing';
                                            $tsMeta = [
                                                'active'  => ['rgba(40,167,69,0.18)',   '#3fb950', trans('hr-manager::players.token_active')],
                                                'expired' => ['rgba(224,168,0,0.18)',   '#e0a800', trans('hr-manager::players.token_expired')],
                                                'missing' => ['rgba(108,117,125,0.20)', '#adb5bd', trans('hr-manager::players.token_missing')],
                                            ][$ts] ?? ['rgba(108,117,125,0.20)', '#adb5bd', trans('hr-manager::players.token_missing')];
                                        @endphp
                                        <span class="badge badge-hr" style="background: {{ $tsMeta[0] }}; color: {{ $tsMeta[1] }};" title="{{ $tsMeta[2] }}">
                                            <i class="fas fa-key"></i>
                                        </span>
                                        {{-- Per-character activity badge: is THIS character actually
                                             used? Login/wallet recency banded into active / idle /
                                             inactive so a director can spot the dormant alts an account
                                             is carrying (the classifier is per-account, so these never
                                             each count as "dead weight" — this is the per-alt view). --}}
                                        @php
                                            $altLa = $alt['last_activity_at'];
                                            $altLaDays = $altLa ? (int) abs($altLa->diffInDays(now())) : null;
                                            $actMeta = $altLaDays === null
                                                ? ['rgba(108,117,125,0.20)', '#adb5bd', 'fa-question', trans('hr-manager::players.activity_unknown')]
                                                : ($altLaDays <= 30
                                                    ? ['rgba(40,167,69,0.18)',  '#3fb950', 'fa-bolt', trans('hr-manager::players.activity_active')]
                                                    : ($altLaDays <= 90
                                                        ? ['rgba(224,168,0,0.18)', '#e0a800', 'fa-moon', trans('hr-manager::players.activity_idle')]
                                                        : ['rgba(220,53,69,0.18)', '#f87171', 'fa-bed', trans('hr-manager::players.activity_inactive')]));
                                        @endphp
                                        <span class="badge badge-hr" style="background: {{ $actMeta[0] }}; color: {{ $actMeta[1] }};" title="{{ $actMeta[3] }}{{ $altLaDays !== null ? ' · ' . $altLaDays . 'd' : '' }}">
                                            <i class="fas {{ $actMeta[2] }}"></i>
                                        </span>
                                    </div>
                                    <dl class="row mb-0" style="font-size: 0.82rem;">
                                        @if($alt['current_stint_days'] !== null)
                                            <dt class="col-7" style="color: var(--hr-text-muted); font-weight: normal;">{{ trans('hr-manager::players.current_stint') }}</dt>
                                            <dd class="col-5 mb-0 text-right" style="color: var(--hr-text-white);">{{ $alt['current_stint_days'] }} {{ trans('hr-manager::players.days') }}</dd>
                                        @endif

                                        @if($alt['total_days_in_corp'] > 0)
                                            <dt class="col-7" style="color: var(--hr-text-muted); font-weight: normal;">{{ trans('hr-manager::players.total_in_corp') }}</dt>
                                            <dd class="col-5 mb-0 text-right" style="color: var(--hr-text-white);">{{ $alt['total_days_in_corp'] }} {{ trans('hr-manager::players.days') }}</dd>
                                            @if($alt['stint_count'] > 1)
                                                <dt class="col-7" style="color: var(--hr-text-muted); font-weight: normal;">{{ trans('hr-manager::players.previous_stints') }}</dt>
                                                <dd class="col-5 mb-0 text-right" style="color: var(--hr-text-white);">{{ $alt['stint_count'] - ($alt['in_corp_now'] ? 1 : 0) }}</dd>
                                            @endif
                                        @else
                                            <dt class="col-12 mb-0" style="color: var(--hr-text-muted); font-weight: normal; font-style: italic;">{{ trans('hr-manager::players.never_in_corp') }}</dt>
                                        @endif

                                        @if($alt['last_activity_at'])
                                            <dt class="col-7" style="color: var(--hr-text-muted); font-weight: normal;">{{ trans('hr-manager::players.last_activity') }}</dt>
                                            <dd class="col-5 mb-0 text-right" style="color: var(--hr-text-white);">{{ $alt['last_activity_at']->diffForHumans(null, true) }}</dd>
                                        @endif
                                    </dl>

                                    {{-- Per-alt role badges — what this character is
                                         used for. Lets a director see the account's
                                         division of labour (ratting main + mining
                                         alt + PI farm) at a glance. --}}
                                    @php $altRoles = $roleProfiles[$alt['character_id']] ?? null; @endphp
                                    @if(!empty($altRoles['has_data']))
                                        <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; padding-top: 8px; border-top: 1px solid rgba(255,255,255,0.06);">
                                            @foreach($altRoles['roles'] as $role)
                                                @php $isPrimary = ($role['intensity'] ?? '') === 'primary'; @endphp
                                                <span class="badge" title="{{ $role['detail'] }} (6mo)"
                                                      style="font-size: 0.68rem; padding: 2px 6px;
                                                             {{ $isPrimary
                                                                ? 'background: linear-gradient(135deg, #667eea, #764ba2); color: #fff;'
                                                                : 'background: rgba(255,255,255,0.05); color: var(--hr-text-light); border: 1px solid rgba(255,255,255,0.12);' }}">
                                                    <i class="fas {{ $role['icon'] }}"></i> {{ $role['label'] }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif

                                    {{-- View member detail — explicit button, gated on
                                         the member page's permission so it never appears
                                         to someone who'd 403 on click. --}}
                                    @can('hr-manager.director')
                                        <a href="{{ route('hr-manager.members.show', ['characterId' => $alt['character_id'], 'corporation_id' => $corporationId]) }}"
                                           class="btn btn-sm btn-hr-secondary btn-block mt-2"
                                           style="font-size: 0.78rem;">
                                            <i class="fas fa-id-card"></i> {{ trans('hr-manager::players.view_member') }}
                                        </a>
                                    @endcan
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- History timeline (Phase 5 — player + character + corp events
                 from HistoryEventService, including CWM wallet signals
                 routed via WalletEventHandler). Each event_type gets a
                 dedicated icon + color so wallet flags / classifier
                 transitions / purge milestones are visually distinct. --}}
            @php
                // event_type -> [icon, color css var]
                $eventIcons = [
                    // CWM wallet events
                    'wallet_stalled'                     => ['fa-pause-circle',     'var(--hr-warning, #ffc107)'],
                    'wallet_milestone'                   => ['fa-trophy',           'var(--hr-success, #28a745)'],
                    'wallet_compliance_dropped'          => ['fa-exclamation-triangle', 'var(--hr-danger, #dc3545)'],
                    'wallet_contribution_drop'           => ['fa-chart-line',       'var(--hr-warning, #ffc107)'],
                    'wallet_unusual_recipient'           => ['fa-user-secret',      'var(--hr-warning, #ffc107)'],
                    // Security policy events
                    'player.token_revoked'               => ['fa-key',              'var(--hr-danger, #dc3545)'],
                    'hr.player.flagged_wallet_stalled'   => ['fa-pause-circle',     'var(--hr-warning, #ffc107)'],
                    'hr.player.flagged_wallet_compliance_low' => ['fa-exclamation-triangle', 'var(--hr-warning, #ffc107)'],
                    'hr.player.flagged_negative_contribution' => ['fa-arrow-down',  'var(--hr-warning, #ffc107)'],
                    'hr.player.silent_wallet_director'   => ['fa-skull-crossbones', 'var(--hr-danger, #dc3545)'],
                    'hr.player.milestone_reached'        => ['fa-trophy',           'var(--hr-success, #28a745)'],
                    // Classifier transitions
                    'hr.player.classification_changed'   => ['fa-exchange-alt',     'var(--hr-text-muted, #9ca3af)'],
                    'hr.player.inactive_director'        => ['fa-user-times',       'var(--hr-danger, #dc3545)'],
                    // Purge workflow
                    'hr.purge.scheduled'                 => ['fa-calendar-times',   'var(--hr-danger, #dc3545)'],
                    'hr.purge.cancelled'                 => ['fa-undo',             'var(--hr-success, #28a745)'],
                    'hr.purge.executed'                  => ['fa-user-slash',       'var(--hr-danger, #dc3545)'],
                    'hr.purge.reminder_t7'               => ['fa-bell',             'var(--hr-text-muted, #9ca3af)'],
                    'hr.purge.reminder_t3'               => ['fa-bell',             'var(--hr-warning, #ffc107)'],
                    'hr.purge.reminder_t48'              => ['fa-bell',             'var(--hr-danger, #dc3545)'],
                    'hr.purge.reminder_t0'               => ['fa-bell',             'var(--hr-danger, #dc3545)'],
                    // LOA / status
                    'hr.player.loa_marked'               => ['fa-umbrella-beach',   'var(--hr-warning, #ffc107)'],
                    'hr.player.loa_ended'                => ['fa-suitcase-rolling', 'var(--hr-success, #28a745)'],
                    'hr.player.status_cleared'           => ['fa-check-circle',     'var(--hr-success, #28a745)'],
                    // Onboarding
                    'hr.onboarding.welcome_sent'         => ['fa-hand-holding-heart', 'var(--hr-success, #28a745)'],
                    // Squad removals
                    'hr.squad.removed'                   => ['fa-user-minus',       'var(--hr-text-muted, #9ca3af)'],
                    // Watchlist / intel screening
                    'watchlist_application_hit'          => ['fa-user-secret',      'var(--hr-danger, #dc3545)'],
                    'watchlist_added'                    => ['fa-user-lock',        'var(--hr-warning, #ffc107)'],
                    'watchlist_cleared'                  => ['fa-user-check',       'var(--hr-info, #17a2b8)'],
                    'hr.player.blacklist_override'       => ['fa-ban',              'var(--hr-danger, #dc3545)'],
                    // Mining Manager bills and theft incidents
                    'mining.tax_created'                 => ['fa-file-invoice-dollar', 'var(--hr-text-muted, #9ca3af)'],
                    'mining.invoice_sent'                => ['fa-paper-plane',      'var(--hr-text-muted, #9ca3af)'],
                    'mining.tax_paid'                    => ['fa-check-circle',     'var(--hr-success, #28a745)'],
                    'mining.tax_overdue'                 => ['fa-exclamation-circle', 'var(--hr-danger, #dc3545)'],
                    'mining.tax_written_off'             => ['fa-hand-holding-usd', 'var(--hr-info, #17a2b8)'],
                    'mining.tax_reopened'                => ['fa-redo',             'var(--hr-warning, #ffc107)'],
                    'mining.theft_detected'              => ['fa-user-secret',      'var(--hr-danger, #dc3545)'],
                    'mining.theft_resolved'              => ['fa-user-check',       'var(--hr-success, #28a745)'],
                    // Ratting Manager
                    'ratting.gone_quiet'                 => ['fa-crosshairs',       'var(--hr-warning, #ffc107)'],
                    'ratting.departed'                   => ['fa-door-open',        'var(--hr-text-muted, #9ca3af)'],
                ];

                // event_type -> human-readable label. Unknown keys fall back to
                // a humanized form (strip the plugin prefix, dots/underscores ->
                // spaces, sentence case) so mining.* / blueprint.request.* and
                // any future event still read cleanly instead of as a raw key.
                $eventLabels = [
                    'player.token_revoked'                    => 'ESI token revoked',
                    'hr.player.flagged_wallet_stalled'        => 'Wallet contribution stalled',
                    'hr.player.flagged_wallet_compliance_low' => 'Tax compliance dropped',
                    'hr.player.flagged_negative_contribution' => 'Net contribution went negative',
                    'hr.player.silent_wallet_director'        => 'Silent wallet director',
                    'hr.player.milestone_reached'             => 'Contribution milestone reached',
                    'hr.player.classification_changed'        => 'Classification changed',
                    'hr.player.inactive_director'             => 'Inactive director flagged',
                    'hr.player.blacklist_override'            => 'Accepted despite blacklist',
                    'hr.purge.scheduled'                      => 'Marked for purge',
                    'hr.purge.cancelled'                      => 'Purge cancelled',
                    'hr.purge.executed'                       => 'Purge executed',
                    'hr.purge.reminder_t7'                    => 'Purge reminder — 7 days out',
                    'hr.purge.reminder_t3'                    => 'Purge reminder — 3 days out',
                    'hr.purge.reminder_t48'                   => 'Purge reminder — 48 hours out',
                    'hr.purge.reminder_t0'                    => 'Purge reminder — final',
                    'hr.player.loa_marked'                    => 'Marked on leave (LOA)',
                    'hr.player.loa_ended'                     => 'Leave over (LOA)',
                    'hr.player.status_cleared'                => 'Status cleared',
                    'hr.onboarding.welcome_sent'              => 'Welcome message sent',
                    'hr.squad.removed'                        => 'Removed from a squad',
                    'watchlist_application_hit'               => 'Flagged character on a new application',
                    'watchlist_added'                         => 'Added to watchlist',
                    'watchlist_cleared'                       => 'Cleared from watchlist',
                    'mining.tax_created'                      => 'Mining tax bill raised',
                    'mining.invoice_sent'                     => 'Mining tax invoice sent',
                    'mining.tax_paid'                         => 'Mining tax bill paid',
                    'mining.tax_overdue'                      => 'Mining tax bill overdue',
                    'mining.tax_written_off'                  => 'Mining tax bill let off',
                    'mining.tax_reopened'                     => 'Mining tax bill open again',
                    'mining.theft_detected'                   => 'Mining theft incident opened',
                    'mining.theft_resolved'                   => 'Mining theft incident closed',
                    'ratting.gone_quiet'                      => 'Stopped ratting',
                    'ratting.departed'                        => 'Left the corporation while ratting for it',
                ];

                // Mining Manager sends machine values; the timeline says them in
                // words beside the label, as it does a reason.
                $miningDetails = [
                    'overdue_tax'      => 'overdue tax',
                    'guest_mining_off' => 'mined while guests may not',
                    'resolved'         => 'resolved',
                    'false_alarm'      => 'false alarm',
                    'removed_paid'     => 'paid up',
                    'waived'           => 'waived',
                    'exempted'         => 'exempted',
                ];
                $eventDetail = function ($event) use ($miningDetails) {
                    $payload = $event->payload ?? [];
                    if ($event->event_type === 'ratting.gone_quiet') {
                        return !empty($payload['last_tick']) ? 'last ratted ' . substr((string) $payload['last_tick'], 0, 10) : null;
                    }
                    if ($event->event_type === 'ratting.departed') {
                        return array_key_exists('left_exact', $payload) && !$payload['left_exact'] ? 'time first seen gone' : null;
                    }
                    $detail = $payload['reason'] ?? null;
                    if (in_array($event->event_type, ['mining.theft_resolved', 'mining.tax_written_off'], true)) {
                        $detail = $payload['status'] ?? null;
                    } elseif ($event->event_type === 'mining.tax_paid' && !empty($payload['late'])) {
                        return 'late';
                    } elseif ($event->event_type === 'mining.tax_overdue') {
                        return !empty($payload['part_paid']) ? 'part paid' : null;
                    } elseif ($event->event_type === 'mining.tax_reopened') {
                        $was = $payload['previous_status'] ?? null;

                        return $was ? 'was ' . ($miningDetails[$was] ?? $was) : null;
                    }

                    return $detail !== null && str_starts_with($event->event_type, 'mining.')
                        ? ($miningDetails[$detail] ?? $detail)
                        : $detail;
                };

                $humanizeEvent = function (string $type) {
                    $t = preg_replace('/^(hr|member|player)\./', '', $type);
                    $t = str_replace(['.', '_'], ' ', $t);
                    return ucfirst(trim($t));
                };

                // Mining Manager announces every invoice it raises under this one
                // name and says in sent_at whether a webhook took it. Invoices
                // from versions that did not say are left as sent.
                $eventLabel = fn ($event) => $event->event_type === 'mining.invoice_sent'
                        && array_key_exists('sent_at', $event->payload ?? []) && $event->payload['sent_at'] === null
                    ? 'Mining tax invoice raised, not sent'
                    : ($eventLabels[$event->event_type] ?? $humanizeEvent($event->event_type));

                // Events with no human actor (cron / classifier / a purge_auto
                // squad cleanup) render as "HR (automated)" when actor is NULL.
                // External-plugin events are handled by the "via <plugin>" line.
                $isAutomatedEvent = function ($event) {
                    $t = $event->event_type;
                    return str_starts_with($t, 'hr.player.flagged_')
                        || str_starts_with($t, 'hr.purge.reminder_')
                        || in_array($t, [
                            'player.token_revoked', 'hr.player.classification_changed',
                            'hr.player.inactive_director', 'hr.player.silent_wallet_director',
                            'hr.player.milestone_reached', 'hr.onboarding.welcome_sent',
                        ], true)
                        || (($event->payload['via'] ?? null) === 'purge_auto')
                        || !empty($event->payload['by_itself']);
                };
            @endphp
            <div class="card card-dark mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-history"></i> {{ trans('hr-manager::players.history_heading') }}
                        <small style="color: var(--hr-text-muted);">({{ $history->count() }})</small>
                    </h3>
                </div>
                <div class="card-body">
                    <div class="hr-collapse-list {{ $history->count() > 8 ? 'is-collapsed' : '' }}" id="collapse-history">
                    @forelse($history as $event)
                        @php
                            [$icon, $color] = $eventIcons[$event->event_type] ?? ['fa-circle', 'var(--hr-text-muted, #9ca3af)'];
                            $payloadReason = $eventDetail($event);
                            $actorId = $event->actor_user_id;
                            $actorName = $actorId ? ($historyActorNames[$actorId] ?? ('User #' . $actorId)) : null;
                            $isAuto = $isAutomatedEvent($event);
                        @endphp
                        <div class="d-flex align-items-start mb-2" style="gap: 8px;">
                            <i class="fas {{ $icon }} mt-1" style="color: {{ $color }}; width: 18px; text-align: center;"></i>
                            <div style="flex: 1; min-width: 0;">
                                <div style="color: var(--hr-text-white); font-size: 0.92rem;">
                                    <span style="font-weight: 500;" title="{{ $event->event_type }}">{{ $eventLabel($event) }}</span>
                                    @if($payloadReason)
                                        <span style="color: var(--hr-text-light); margin-left: 6px;">{{ $payloadReason }}</span>
                                    @endif
                                </div>
                                <small style="color: var(--hr-text-muted);">
                                    @hrDate($event->occurred_at)
                                    @if($event->character_id && isset($historySubjectNames[$event->character_id]))
                                        &middot;
                                        <img src="https://images.evetech.net/characters/{{ $event->character_id }}/portrait?size=32" style="width:14px;height:14px;border-radius:50%;vertical-align:middle;" alt="" onerror="this.style.display='none'">
                                        <span style="color: var(--hr-text-light);">{{ $historySubjectNames[$event->character_id] }}</span>
                                    @endif
                                    @if($actorName)
                                        &middot; {{ trans('hr-manager::players.history_by') }} <strong style="color: var(--hr-text-light);">{{ $actorName }}</strong>
                                    @elseif($event->source_plugin && $event->source_plugin !== 'hr-manager')
                                        &middot; {{ trans('hr-manager::players.history_via') }} <em>{{ $event->source_plugin }}</em>
                                    @elseif($isAuto)
                                        &middot; <em>{{ trans('hr-manager::players.history_automated') }}</em>
                                    @endif
                                </small>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted text-center mb-0">{{ trans('hr-manager::players.no_history') }}</p>
                    @endforelse
                    </div>
                    @if($history->count() > 8)
                        <button type="button" class="hr-collapse-toggle" data-target="collapse-history"
                                data-more="{{ trans('hr-manager::players.show_all', ['count' => $history->count()]) }}"
                                data-less="{{ trans('hr-manager::players.show_less') }}">
                            <i class="fas fa-chevron-down"></i> {{ trans('hr-manager::players.show_all', ['count' => $history->count()]) }}
                        </button>
                    @endif
                </div>
            </div>

            @if($security !== null)
                @include('hr-manager::players.partials._security')
            @endif

            {{-- Notes (all surfaces) --}}
            <div class="card card-dark mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-sticky-note"></i> {{ trans('hr-manager::players.all_notes') }}
                        <small style="color: var(--hr-text-muted);">({{ $notes->count() }})</small>
                    </h3>
                    <div class="card-tools">
                        <button class="btn btn-sm btn-hr-primary btn-icon" data-toggle="modal" data-target="#addPlayerNoteModal">
                            <i class="fas fa-plus"></i> {{ trans('hr-manager::players.add_player_note') }}
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="hr-collapse-list {{ $notes->count() > 8 ? 'is-collapsed' : '' }}" id="collapse-notes">
                    @forelse($notes as $note)
                        <div class="note-item {{ $note->is_private ? 'note-private' : 'note-public' }}">
                            <div class="note-meta">
                                @if((int) $note->author_id === 0)
                                    {{-- Auto-authored note. system_source names the subsystem;
                                         notes written before that column existed are all
                                         Watchdog's, so it stays the fallback. --}}
                                    @if(($note->system_source ?? null) === \HrManager\Models\Note::SOURCE_PURGE)
                                        <strong><i class="fas fa-user-minus" style="color: var(--hr-warning, #ffc107);"></i> {{ trans('hr-manager::notes.system_purge') }}</strong>
                                    @elseif(($note->system_source ?? null) === \HrManager\Models\Note::SOURCE_ALT_LINK)
                                        <strong><i class="fas fa-link" style="color: var(--hr-info, #17a2b8);"></i> {{ trans('hr-manager::notes.system_alt_link') }}</strong>
                                    @else
                                        <strong><i class="fas fa-shield-alt" style="color: var(--hr-danger, #dc3545);"></i> {{ trans('hr-manager::notes.system_watchdog') }}</strong>
                                    @endif
                                @else
                                    <strong>{{ $noteAuthorNames[$note->author_id] ?? ('User #' . $note->author_id) }}</strong>
                                @endif
                                @if(in_array((int) $note->author_id, $noteAuthorAdmins ?? [], true))
                                    <span class="badge ml-1" style="background: var(--hr-warning, #ffc107); color: #1a1a1a; font-weight: 600;" title="{{ trans('hr-manager::notes.admin_title') }}">{{ trans('hr-manager::notes.admin_badge') }}</span>
                                @endif
                                <span class="badge badge-hr {{ $note->is_private ? 'badge-private' : 'badge-public' }} ml-1">
                                    {{ $note->is_private ? trans('hr-manager::notes.private') : trans('hr-manager::notes.public') }}
                                </span>
                                <span class="badge badge-secondary ml-1" title="Note scope">{{ ucfirst($note->noteable_type) }}</span>
                                <span class="float-right">@hrDate($note->created_at)</span>
                            </div>
                            <div class="note-content">{{ $note->content }}</div>
                            @if($note->author_id === auth()->user()->id)
                                <div class="mt-2">
                                    <form method="POST" action="{{ route('hr-manager.notes.destroy', $note->id) }}" class="d-inline"
                                          onsubmit="return confirm(@js(trans('hr-manager::notes.confirm_delete')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-icon">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted text-center">{{ trans('hr-manager::notes.no_notes') }}</p>
                    @endforelse
                    </div>
                    @if($notes->count() > 8)
                        <button type="button" class="hr-collapse-toggle" data-target="collapse-notes"
                                data-more="{{ trans('hr-manager::players.show_all', ['count' => $notes->count()]) }}"
                                data-less="{{ trans('hr-manager::players.show_less') }}">
                            <i class="fas fa-chevron-down"></i> {{ trans('hr-manager::players.show_all', ['count' => $notes->count()]) }}
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- RIGHT: Status actions sidebar --}}
        <div class="col-md-4">

            <div class="card card-dark mb-3">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-tools"></i> {{ trans('hr-manager::players.actions') }}</h3>
                </div>
                <div class="card-body">
                    @if(!$playerInCorp)
                        <p style="color: var(--hr-text-muted); font-size: 0.85rem;">
                            {{ trans('hr-manager::players.actions_not_in_corp', ['corp' => optional($corporations->firstWhere('corporation_id', $corporationId))->name ?? ('#' . $corporationId)]) }}
                        </p>
                    @endif
                    {{-- LOA form --}}
                    @if($playerInCorp)
                    <details class="mb-3">
                        <summary style="cursor: pointer; color: var(--hr-text-white); font-weight: 600;">
                            <i class="fas fa-umbrella-beach text-warning"></i> {{ trans('hr-manager::players.mark_loa') }}
                        </summary>
                        <div style="padding: 10px 0;">
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.mark_loa_help') }}</small>
                            <form method="POST" action="{{ route('hr-manager.players.loa', $user->id) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                                <div class="form-group">
                                    <label style="font-size: 0.85rem;">{{ trans('hr-manager::players.until_optional') }}</label>
                                    <input type="date" name="loa_until" class="form-control form-control-sm">
                                </div>
                                <div class="form-group">
                                    <label style="font-size: 0.85rem;">{{ trans('hr-manager::players.reason_optional') }}</label>
                                    <input type="text" name="reason" class="form-control form-control-sm" maxlength="500">
                                </div>
                                <button type="submit" class="btn btn-sm btn-hr-primary btn-block">
                                    <i class="fas fa-umbrella-beach"></i> {{ trans('hr-manager::players.mark_loa') }}
                                </button>
                            </form>
                        </div>
                    </details>
                    @endif

                    {{-- Mark for Purge form (director-only at controller level) --}}
                    @if($playerInCorp && auth()->user()->can('hr-manager.director'))
                        <details class="mb-3">
                            <summary style="cursor: pointer; color: var(--hr-text-white); font-weight: 600;">
                                <i class="fas fa-user-times text-danger"></i> {{ trans('hr-manager::players.mark_for_purge') }}
                            </summary>
                            <div style="padding: 10px 0;">
                                <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.mark_for_purge_help') }}</small>
                                <form method="POST" action="{{ route('hr-manager.players.mark-for-purge', $user->id) }}" class="mt-2">
                                    @csrf
                                    <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                                    <div class="form-group">
                                        <label style="font-size: 0.85rem;">{{ trans('hr-manager::players.scheduled_for') }}</label>
                                        <input type="date" name="purge_scheduled_for" class="form-control form-control-sm">
                                    </div>
                                    <div class="form-group">
                                        <label style="font-size: 0.85rem;">{{ trans('hr-manager::players.reason_optional') }}</label>
                                        <input type="text" name="reason" class="form-control form-control-sm" maxlength="500">
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-block">
                                        <i class="fas fa-user-times"></i> {{ trans('hr-manager::players.mark_for_purge') }}
                                    </button>
                                </form>
                            </div>
                        </details>
                    @endif

                    {{-- Clear status. Overriding a security AUTO-purge (token
                         loss) needs a written reason — it's an accountable
                         director override of the Watchdog, noted on the player. --}}
                    @if($status && $status->status !== 'active')
                        @php $isAutoPurge = $status->status === 'marked_for_purge' && $status->purge_origin === \HrManager\Models\PlayerStatus::ORIGIN_TOKEN_LOSS; @endphp
                        <form method="POST" action="{{ route('hr-manager.players.clear-status', $user->id) }}" class="mb-2">
                            @csrf
                            <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                            @if($isAutoPurge)
                                <div class="form-group mb-1">
                                    <label class="mb-1" style="font-size: 0.8rem; color: var(--hr-text-muted);">
                                        <i class="fas fa-shield-alt text-danger"></i> {{ trans('hr-manager::players.override_reason_label') }}
                                    </label>
                                    <textarea name="cancel_reason" class="form-control form-control-sm" rows="2" required
                                              placeholder="{{ trans('hr-manager::players.override_reason_placeholder') }}">{{ old('cancel_reason') }}</textarea>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-sm btn-hr-secondary btn-block">
                                <i class="fas fa-undo"></i>
                                {{ $status->status === 'marked_for_purge' ? trans('hr-manager::players.cancel_purge') : trans('hr-manager::players.clear_status') }}
                            </button>
                        </form>
                    @endif

                    {{-- Refresh assessments --}}
                    <form method="POST" action="{{ route('hr-manager.players.refresh', $user->id) }}">
                        @csrf
                        <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                        <button type="submit" class="btn btn-sm btn-hr-secondary btn-block">
                            <i class="fas fa-sync-alt"></i> {{ trans('hr-manager::players.refresh_assessments') }}
                        </button>
                    </form>
                </div>
            </div>

            <a href="{{ route('hr-manager.players.index', ['corporation_id' => $corporationId]) }}" class="btn btn-hr-secondary btn-block btn-icon">
                <i class="fas fa-arrow-left"></i> {{ trans('hr-manager::players.players') }}
            </a>
        </div>
    </div>

    {{-- =================================================================
         SeAT squad memberships (account-level). Director-only. Lets a
         director see which squads the player carries and clear them as
         part of a purge. Removal mirrors SeAT's native kick, so any
         Connector-managed Discord roles cascade off.
         ================================================================= --}}
    @can('hr-manager.director')
        @php
            $removableSquads = array_values(array_filter($squads, fn ($s) => $s['removable']));
            $keptSquads      = array_values(array_filter($squads, fn ($s) => $s['type_removable'] && $s['excluded']));
            $autoSquads      = array_values(array_filter($squads, fn ($s) => ! $s['type_removable']));
        @endphp
        <div class="card card-dark mb-3">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-user-friends"></i> {{ trans('hr-manager::players.squads_heading') }}
                </h3>
            </div>
            <div class="card-body">
                @if(empty($squads))
                    <p style="color: var(--hr-text-muted); margin: 0;">{{ trans('hr-manager::players.squads_empty') }}</p>
                @else
                    <p style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::players.squads_intro') }}</p>

                    {{-- Manual / hidden squads: explicit membership, safe to remove. --}}
                    @if(!empty($removableSquads))
                        <h6 style="color: var(--hr-text-light); margin-bottom: 8px;">{{ trans('hr-manager::players.squads_manual_heading') }}</h6>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                            @foreach($removableSquads as $squad)
                                <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--hr-text-light); border: 1px solid rgba(255,255,255,0.12); padding: 6px 10px; font-size: 0.8rem; font-weight: normal;">
                                    <i class="fas fa-user-friends"></i> {{ $squad['name'] }}
                                    <small style="color: var(--hr-text-muted);">({{ ucfirst($squad['type']) }}@if($squad['member_since']), {{ $squad['member_since'] }}@endif)</small>
                                </span>
                            @endforeach
                        </div>
                        <form method="POST" action="{{ route('hr-manager.players.remove-squads', $user->id) }}"
                              onsubmit="return confirm('{{ trans('hr-manager::players.squads_remove_confirm', ['count' => count($removableSquads)]) }}');">
                            @csrf
                            <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="fas fa-user-minus"></i> {{ trans('hr-manager::players.squads_remove_all', ['count' => count($removableSquads)]) }}
                            </button>
                        </form>
                        <small style="color: var(--hr-text-muted); display: block; margin-top: 10px;">{{ trans('hr-manager::players.squads_remove_note') }}</small>
                    @else
                        <p style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::players.squads_none_manual') }}</p>
                    @endif

                    {{-- Excluded manual/hidden squads: the operator put these on the
                         never-touch list (Settings -> Squad cleanup; e.g. Former
                         Member / Alliance keep-in-touch), so HR leaves them even
                         during a purge. Shown so the director knows they were kept
                         on purpose. --}}
                    @if(!empty($keptSquads))
                        <hr style="border-color: rgba(255,255,255,0.08); margin: 14px 0 12px;">
                        <h6 style="color: var(--hr-text-light); margin-bottom: 8px;">
                            <i class="fas fa-lock"></i> {{ trans('hr-manager::players.squads_kept_heading') }}
                        </h6>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                            @foreach($keptSquads as $squad)
                                <span class="badge" style="background: rgba(255,255,255,0.03); color: var(--hr-text-muted); border: 1px dashed rgba(255,255,255,0.18); padding: 6px 10px; font-size: 0.8rem; font-weight: normal;">
                                    <i class="fas fa-lock"></i> {{ $squad['name'] }}
                                    <small>({{ ucfirst($squad['type']) }})</small>
                                </span>
                            @endforeach
                        </div>
                        <small style="color: var(--hr-text-muted); display: block;">{{ trans('hr-manager::players.squads_kept_note') }}</small>
                    @endif

                    {{-- Auto squads: SeAT manages membership from filters; HR must
                         NOT detach (it would just be re-added on the next sync).
                         Shown as information so the operator knows they resolve
                         themselves once the player no longer matches. --}}
                    @if(!empty($autoSquads))
                        <hr style="border-color: rgba(255,255,255,0.08); margin: 14px 0 12px;">
                        <h6 style="color: var(--hr-text-light); margin-bottom: 8px;">
                            <i class="fas fa-robot"></i> {{ trans('hr-manager::players.squads_auto_heading') }}
                        </h6>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                            @foreach($autoSquads as $squad)
                                <span class="badge" style="background: rgba(102,126,234,0.12); color: var(--hr-text-light); border: 1px solid rgba(102,126,234,0.35); padding: 6px 10px; font-size: 0.8rem; font-weight: normal;">
                                    <i class="fas fa-robot"></i> {{ $squad['name'] }}
                                    @if($squad['member_since'])<small style="color: var(--hr-text-muted);">({{ $squad['member_since'] }})</small>@endif
                                </span>
                            @endforeach
                        </div>
                        <small style="color: var(--hr-text-muted); display: block;">{{ trans('hr-manager::players.squads_auto_note') }}</small>
                    @endif
                @endif
            </div>
        </div>
    @endcan

    {{-- =================================================================
         Identity admin: ownership audit trail (every mapping current +
         historical), reassign action per current mapping, merge action.
         Director-only. Surfaces the data that lived on the standalone
         /identity/{id} page before the surface merge.
         ================================================================= --}}
    @can('hr-manager.director')
        @if(!empty($identity))
            <div class="card card-dark mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-user-circle"></i>
                        {{ trans('hr-manager::players.identity_admin_heading', ['n' => $identity->id]) }}
                    </h3>
                    <div class="card-tools">
                        <small style="color: var(--hr-text-muted);">
                            {{ trans('hr-manager::players.identity_admin_subtitle') }}
                        </small>
                    </div>
                </div>
                <div class="card-body">
                    {{-- Merged shell: this identity's characters were moved to
                         another human. Kept (not deleted) so this SeAT account
                         still resolves somewhere that can explain itself, rather
                         than resolving to a blank identity with no history. --}}
                    @if($identity->isMerged())
                        @php $mergeTarget = $identity->mergedInto; @endphp
                        <div class="alert" style="background: rgba(155,126,213,0.12); border: 1px solid rgba(155,126,213,0.45); color: var(--hr-text-light);">
                            <div style="font-weight: 600; color: #c9b6ee;">
                                <i class="fas fa-compress-arrows-alt"></i>
                                {{ trans('hr-manager::players.identity_merged_heading') }}
                                @if($mergeTarget)
                                    @if($mergeTarget->seat_user_id)
                                        <a href="{{ route('hr-manager.players.show', ['id' => $mergeTarget->seat_user_id, 'corporation_id' => $corporationId]) }}" style="color: #d7c8f5;">
                                            <strong>{{ $mergeTarget->primary_name }}</strong>
                                        </a>
                                    @else
                                        <strong>{{ $mergeTarget->primary_name }}</strong>
                                    @endif
                                    <small style="color: var(--hr-text-muted);">(#{{ $mergeTarget->id }})</small>
                                @endif
                            </div>
                            <small class="d-block mt-1" style="color: var(--hr-text-muted);">
                                {{ trans('hr-manager::players.identity_merged_by', [
                                    'who'  => $identityMergedByName ?? ('User #' . $identity->merged_by),
                                    'when' => optional($identity->merged_at)->format('M d, Y H:i') ?: '—',
                                ]) }}
                            </small>
                            @if($identity->merge_notes)
                                <div class="mt-2" style="padding: 8px; background: rgba(0,0,0,0.18); border-radius: 4px; white-space: pre-wrap;">{{ $identity->merge_notes }}</div>
                            @endif
                            <small class="d-block mt-2" style="color: var(--hr-text-muted);">
                                {!! trans('hr-manager::players.identity_merged_seat_note') !!}
                            </small>
                        </div>
                    @endif

                    {{-- Empty leftover from a merge made before merge tracking
                         existed. Detectable, but the target was never recorded,
                         so offer the fix rather than guess at it. --}}
                    @if(!empty($identityOrphanHint))
                        <div class="alert" style="background: rgba(255,193,7,0.10); border: 1px solid rgba(255,193,7,0.40); color: var(--hr-text-light);">
                            <div style="font-weight: 600; color: #ffe08a;">
                                <i class="fas fa-unlink"></i> {{ trans('hr-manager::players.identity_orphan_heading') }}
                            </div>
                            <small class="d-block mt-1" style="color: var(--hr-text-muted);">
                                {!! trans('hr-manager::players.identity_orphan_body', ['id' => $identity->id]) !!}
                            </small>
                        </div>
                    @endif

                    {{-- Clarify the auto-linked nature so directors don't
                         think they need to reassign correctly-linked
                         characters. Reassign is a RARE account-takeover
                         action, not routine maintenance. --}}
                    <div class="alert" style="background: rgba(23, 162, 184, 0.1); border: 1px solid rgba(23, 162, 184, 0.3); color: var(--hr-text-light); font-size: 0.85rem;">
                        <i class="fas fa-info-circle"></i>
                        {!! trans('hr-manager::players.identity_admin_note') !!}
                    </div>

                    @if($identity->notes_summary)
                        <div class="mb-3" style="padding: 12px; background: rgba(255,255,255,0.03); border: 1px solid var(--hr-border, rgba(255,255,255,0.08)); border-radius: 4px; color: var(--hr-text-light); white-space: pre-wrap;">{{ $identity->notes_summary }}</div>
                    @endif

                    @if($identity->mappings->isEmpty())
                        <p class="text-muted mb-0">{{ trans('hr-manager::identity.no_characters') }}</p>
                    @else
                        <div class="hr-collapse-list {{ $identity->mappings->count() > 8 ? 'is-collapsed' : '' }}" id="collapse-identity">
                        @foreach($identity->mappings as $mapping)
                            @php $cid = $mapping->character_id; $cname = $identityCharNames[$cid] ?? ('Character #' . $cid); @endphp
                            <div class="d-flex align-items-center mb-2" style="gap: 12px; padding: 10px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 4px;">
                                <img src="https://images.evetech.net/characters/{{ $cid }}/portrait?size=64" width="48" height="48" style="border-radius: 50%;" alt="" onerror="this.style.display='none'">
                                <div style="flex: 1;">
                                    <a href="{{ route('hr-manager.members.show', $cid) }}" style="color: var(--hr-text-white); font-weight: 600; text-decoration: none;">{{ $cname }}</a>
                                    <small class="ml-2" style="color: var(--hr-text-muted);">#{{ $cid }}</small>
                                    <div style="font-size: 0.85rem; color: var(--hr-text-muted);">
                                        @php
                                            // Humanize the raw reason code so directors
                                            // see "Auto-linked from SeAT" not "auto_seat".
                                            $reasonLabel = trans('hr-manager::identity.reason_' . $mapping->reason);
                                            if (str_starts_with($reasonLabel, 'hr-manager::')) {
                                                $reasonLabel = $mapping->reason; // unknown code → raw
                                            }
                                        @endphp
                                        {{ $reasonLabel }}
                                        · @hrDate($mapping->effective_from)
                                        @if($mapping->effective_to)
                                            &rarr; @hrDate($mapping->effective_to)
                                            <span class="badge badge-secondary ml-1">{{ trans('hr-manager::identity.historical') }}</span>
                                        @else
                                            <span class="badge badge-hr badge-accepted ml-1">{{ trans('hr-manager::identity.current') }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if(!$mapping->effective_to)
                                    {{-- Reassign is intentionally low-emphasis: it's
                                         a rare account-takeover action, not routine.
                                         Link-style button + tooltip make that clear. --}}
                                    <button type="button" class="btn btn-sm btn-link"
                                            style="color: var(--hr-text-muted); padding: 2px 6px;"
                                            data-toggle="modal" data-target="#reassignModal-{{ $cid }}"
                                            title="{{ trans('hr-manager::identity.reassign_btn_help') }}">
                                        <i class="fas fa-exchange-alt"></i> {{ trans('hr-manager::identity.reassign_btn') }}
                                    </button>
                                @endif
                            </div>

                            @if(!$mapping->effective_to)
                                @push('hr-modals')
                                {{-- Reassign modal per active mapping (rendered in the modal
                                     stack so it isn't counted as a collapse-list child). --}}
                                <div class="modal fade" id="reassignModal-{{ $cid }}" tabindex="-1" role="dialog">
                                    <div class="modal-dialog" role="document">
                                        <div class="modal-content" style="background: var(--hr-dark-card, #1e222b); color: var(--hr-text-light);">
                                            <form method="POST" action="{{ route('hr-manager.players.reassign-character', ['id' => $user->id, 'characterId' => $cid]) }}">
                                                @csrf
                                                <div class="modal-header">
                                                    <h5 class="modal-title">{{ trans('hr-manager::identity.reassign_title', ['name' => $cname]) }}</h5>
                                                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p style="color: var(--hr-text-muted);">{{ trans('hr-manager::identity.reassign_help') }}</p>
                                                    <div class="form-group">
                                                        <label>{{ trans('hr-manager::identity.target_label') }}</label>
                                                        <input type="text" name="target" class="form-control" required maxlength="96" data-hr-find="character" placeholder="{{ trans('hr-manager::identity.target_placeholder') }}">
                                                        <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::identity.target_help') }}</small>
                                                    </div>
                                                    <div class="form-group">
                                                        <label>{{ trans('hr-manager::identity.reason_input_label') }}</label>
                                                        <textarea name="reason" class="form-control" rows="2" maxlength="1000" placeholder="{{ trans('hr-manager::identity.reason_input_placeholder') }}"></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-hr-secondary" data-dismiss="modal">{{ trans('hr-manager::identity.cancel') }}</button>
                                                    <button type="submit" class="btn btn-hr-primary"><i class="fas fa-exchange-alt"></i> {{ trans('hr-manager::identity.reassign_confirm') }}</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                @endpush
                            @endif
                        @endforeach
                        </div>
                        @if($identity->mappings->count() > 8)
                            <button type="button" class="hr-collapse-toggle" data-target="collapse-identity"
                                    data-more="{{ trans('hr-manager::players.show_all', ['count' => $identity->mappings->count()]) }}"
                                    data-less="{{ trans('hr-manager::players.show_less') }}">
                                <i class="fas fa-chevron-down"></i> {{ trans('hr-manager::players.show_all', ['count' => $identity->mappings->count()]) }}
                            </button>
                        @endif
                    @endif

                    <hr style="border-color: rgba(255,255,255,0.06); margin: 16px 0;">

                    {{-- Merge identity action --}}
                    <h5 style="color: var(--hr-text-white);"><i class="fas fa-object-group"></i> {{ trans('hr-manager::identity.merge_heading') }}</h5>
                    <p style="color: var(--hr-text-muted);">{!! trans('hr-manager::identity.merge_help') !!}</p>
                    <form method="POST" action="{{ route('hr-manager.players.merge-identity', ['id' => $user->id]) }}">
                        @csrf
                        <div class="form-group">
                            <label>{{ trans('hr-manager::identity.merge_from_label') }}</label>
                            <input type="text" name="from" class="form-control" required maxlength="96" value="{{ old('from') }}" data-hr-find="character" placeholder="{{ trans('hr-manager::identity.merge_from_placeholder') }}">
                            <small style="color: var(--hr-text-muted);">{{ trans('hr-manager::identity.merge_from_help') }}</small>
                        </div>
                        <div class="form-group">
                            <label>{{ trans('hr-manager::identity.merge_notes_label') }}</label>
                            <textarea name="notes" class="form-control" rows="2" maxlength="1000"></textarea>
                        </div>
                        <button type="submit" class="btn btn-hr-primary btn-icon" onclick="return confirm(@js(trans('hr-manager::identity.merge_confirm')))">
                            <i class="fas fa-object-group"></i> {{ trans('hr-manager::identity.merge_btn') }}
                        </button>
                    </form>
                </div>
            </div>
        @endif
    @endcan

    @include('hr-manager::partials._more_plugins', ['page' => 'player'])
    @can('hr-manager.director')
        @include('hr-manager::partials._find_name')
    @endcan

</div>

{{-- Add player note modal (hoisted outside .hr-manager-wrapper) --}}
@push('hr-modals')
@include('hr-manager::partials._hr_modal_button_styles')
<div class="modal fade" id="addPlayerNoteModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST" action="{{ route('hr-manager.players.notes', $user->id) }}">
                @csrf
                <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('hr-manager::players.add_player_note') }}</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted" style="font-size: 0.85rem;">{{ trans('hr-manager::players.note_player_help') }}</p>
                    <div class="form-group">
                        <label>{{ trans('hr-manager::notes.note_content') }}</label>
                        <textarea name="content" class="form-control" rows="4" required maxlength="5000"></textarea>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="is_private" value="1" class="form-check-input" id="playerNotePrivate">
                        <label class="form-check-label" for="playerNotePrivate">
                            {{ trans('hr-manager::notes.make_private') }}
                        </label>
                    </div>

                    {{-- Destination, not a copy: the note is written to one
                         table or the other, never both, so there is no second
                         version to drift. --}}
                    @can('hr-manager.director')
                        <hr style="border-color: rgba(255,255,255,0.08); margin: 14px 0;">
                        <div class="form-check">
                            <input type="checkbox" name="as_intel" value="1" class="form-check-input" id="playerNoteAsIntel">
                            <label class="form-check-label" for="playerNoteAsIntel">
                                <i class="fas fa-user-secret"></i> {{ trans('hr-manager::intel.as_intel_label') }}
                            </label>
                        </div>
                        <small class="form-text" style="color: var(--hr-text-muted);">{{ trans('hr-manager::intel.as_intel_help') }}</small>
                    @endcan
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-hr-secondary" data-dismiss="modal">{{ trans('hr-manager::settings.cancel') }}</button>
                    <button type="submit" class="btn btn-hr-primary btn-icon">
                        <i class="fas fa-save"></i> {{ trans('hr-manager::notes.save_note') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endpush

@stack('hr-modals')

@push('javascript')
<script>
// Bootstrap puts the backdrop on <body>; a dialog left inside SeAT's
// content wrapper can end up under it and take no clicks.
$(document).on('show.bs.modal', '#addPlayerNoteModal, [id^="reassignModal-"]', function () {
    if (!$(this).parent().is('body')) {
        $(this).appendTo('body');
    }
});

$(function () {
    // Show-more toggles for the long player-profile lists (.hr-collapse-list).
    // Collapsed shows the first 8; the button reveals the rest and back.
    $(document).on('click', '.hr-collapse-toggle', function () {
        var $btn = $(this);
        var $list = $('#' + $btn.attr('data-target'));
        var collapsed = $list.toggleClass('is-collapsed').hasClass('is-collapsed');
        $btn.html('<i class="fas fa-chevron-' + (collapsed ? 'down' : 'up') + '"></i> '
            + (collapsed ? $btn.attr('data-more') : $btn.attr('data-less')));
    });
});
</script>
@endpush
@endsection
