{{-- Every plugin HR Manager works with and whether this server has it: the
     crucial ones, a divider, then the optional ones. --}}
@php
    $about = [
        'manager-core' => [
            'icon' => 'fas fa-network-wired',
            'url' => 'https://github.com/MattFalahe/manager-core',
            'text' => 'The hub of the plugin ecosystem. It carries events and data between the plugins, so each one can use what the others know.',
            'here' => 'Corp Wallet Manager, Ratting Manager, Blueprint Manager, Buyback Manager, Structure Manager\'s doctrines and SeAT Broadcast all reach HR Manager through it, so without it those features are missing even with the plugins installed. It also picks up somebody joining, or leaving by choice, within about two minutes; on its own HR Manager looks every 30 minutes. From Manager Core 1.2.1 the ratting entries reach a player\'s History, and its Diagnostics shows which version of HR Manager is installed.',
        ],
        'corp-wallet-manager' => [
            'icon' => 'fas fa-coins',
            'url' => 'https://github.com/MattFalahe/Corp-Wallet-Manager',
            'text' => 'Reads the corporation wallet: income, spending, and what every member paid in.',
            'here' => 'The wallet flags on players, the Wallet Activity panel and the Wallet Audit on their profiles, and the wallet cards and Financial Pulse on Corp Health. Contribution milestones, drops and stalls go on the player\'s History. It is read through Manager Core. Before 3.0.3 it missed most ratting tax, which HR Manager makes up for from the corp wallet.',
        ],
        'mining-manager' => [
            'icon' => 'fas fa-gem',
            'url' => 'https://github.com/MattFalahe/Mining-Manager',
            'text' => 'Mining and moon tracking, with the mining tax bills and payments of every member.',
            'here' => 'What a member mined, their favourite ores and systems, their bills and tax compliance, and mining as a sign of life. HR Manager reads it directly, so this works without Manager Core. With Manager Core, bills, payments and theft incidents also go on the player\'s History, and with Corp Wallet Manager too, players who do not pay get the TAX and VTX flags.',
        ],
        'ratting-manager' => [
            'icon' => 'fas fa-crosshairs',
            'url' => 'https://github.com/MattFalahe/Ratting-Manager',
            'text' => 'Who rats, where, when and how much they earn, from the corporation and character wallet journals.',
            'here' => 'From Ratting Manager 1.0.1, what each member got from ratting and paid the corp, ESS and members with no wallet token included, the Ratter badge and the Ratters count on Corp Health, for the corporations it tracks. With Manager Core 1.2.1, a ratter who stops or leaves goes on the player\'s History. It is read through Manager Core.',
        ],
        'blueprint-manager' => [
            'icon' => 'fas fa-scroll',
            'url' => 'https://github.com/MattFalahe/Blueprint-Manager',
            'text' => 'Keeps track of the corporation\'s blueprints and of who asks for copies.',
            'here' => 'The Blueprint Activity panel on player profiles, the Blueprint Engagement card on Corp Health and the Industrialist badge. Requests go on the player\'s History, and somebody who keeps the corp supplied is held at Active. It is read through Manager Core.',
        ],
        'structure-manager' => [
            'icon' => 'fas fa-clipboard-check',
            'url' => 'https://github.com/MattFalahe/Structure-Manager',
            'text' => 'Fuel, timers and alerts for the corporation\'s structures, and the fits they should have.',
            'here' => 'The Structure Compliance tab on Corp Health, which reads the doctrines through Manager Core, and the Structure Health card with fuel and reinforcement, which works without it. Structure Manager owns the doctrines; HR Manager shows how your structures compare.',
        ],
        'buyback-manager' => [
            'icon' => 'fas fa-balance-scale',
            'url' => 'https://github.com/MattFalahe/Buyback-Manager',
            'text' => 'Runs a corporation or player buyback: sellers appraise their items, put the quote\'s key in an in-game contract, and every contract is matched to its quote and checked.',
            'here' => 'The Buyback panel on player profiles and the buyback card on Corp Health, valued by a policy you set for each corporation under Settings, Buyback Contribution. Contracts reach HR Manager through Manager Core as they complete.',
        ],
        'seat-broadcast' => [
            'icon' => 'fas fa-bullhorn',
            'url' => 'https://github.com/MattFalahe/SeAT-Discord-Pings',
            'text' => 'Sends pings and broadcasts from SeAT to Discord, plans fleets, and keeps a list of your Discord roles with their colours.',
            'here' => 'The FC Activity panel and badge on profiles and the fleet commanders on Corp Health, counted from the pings it sends through Manager Core from the day both are installed. Its role list fills the role pickers in Settings, with or without Manager Core.',
        ],
        'seat-connector' => [
            'icon' => 'fab fa-discord',
            'url' => 'https://github.com/zenobio93/seat-connector',
            'text' => 'Links SeAT accounts to your Discord server and hands out its roles.',
            'here' => 'Discord names and roles on profiles, activity tiers from Discord roles, voice tracking, and mentions in welcomes, note pings and purge notices. Applicants can be asked to link their Discord, and clearing a purged member\'s squads drops their Discord roles. HR Manager reads it directly, so this works without Manager Core.',
        ],
    ];
    $groups = [
        'crucial' => ['Crucial', 'Needed for full functionality.'],
        'optional' => ['Optional', 'Each adds to one part of HR Manager, which works without them.'],
    ];
    $inGroup = array_count_values(array_column($ecosystem['plugins'], 'role'));
@endphp
<div class="help-card">
    <h3><i class="fas fa-puzzle-piece"></i> {{ trans('hr-manager::help.plugins') }} <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span></h3>
    <p>HR Manager works on its own. These plugins add to it, and each one says whether this server has it, checked when this page opens.</p>

    @foreach($groups as $role => [$title, $line])
        @if(!$loop->first)
            <hr class="eco-divider">
        @endif
        <h4 class="eco-group">{{ $title }}</h4>
        <p class="eco-group-line">{{ ($inGroup[$role] ?? 0) > 0 ? $line : 'None.' }}</p>
        @foreach($ecosystem['plugins'] as $key => $plugin)
            @continue($plugin['role'] !== $role)
            <div class="eco-plugin">
                <div class="eco-plugin-head">
                    <i class="{{ $about[$key]['icon'] }}"></i>
                    <strong>{{ $plugin['name'] }}</strong>
                    <span class="eco-badges">
                        @foreach($plugin['badges'] as $badge)
                            <span class="badge badge-{{ $badge['tone'] }}{{ $badge['pulse'] ? ' eco-pulse' : '' }}">{{ $badge['label'] }}</span>
                        @endforeach
                    </span>
                </div>
                <p>{{ $about[$key]['text'] }}</p>
                <p><strong>In HR Manager:</strong> {{ $about[$key]['here'] }}</p>
                <a href="{{ $about[$key]['url'] }}" target="_blank" rel="noopener" class="eco-link"><i class="fab fa-github"></i> {{ $plugin['name'] }} on GitHub</a>
            </div>
        @endforeach
    @endforeach
</div>
