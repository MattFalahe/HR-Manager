{{-- Features that need another plugin get boxes of their own, so a missing
     plugin shows on the feature it takes away. Red: a crucial plugin is
     missing. Yellow: only an optional one is missing. --}}
@php
    $hub = $ecosystem['hub'];
    $boxes = [
        'wallet-signals' => [
            'icon' => 'fa-wallet',
            'title' => 'Wallet flags and wallet panels',
            'text' => 'Who stopped paying in, who takes out more than they give, and which directors have no wallet activity of their own. The profiles get the Wallet Activity panel and the Wallet Audit, and Corp Health gets its wallet cards and the Financial Pulse.',
            'until' => 'Until then the wallet panels and cards stay away, and classification goes by logins, mining and ratting.',
        ],
        'tax-flags' => [
            'icon' => 'fa-file-invoice-dollar',
            'title' => 'Mining tax flags',
            'text' => 'TAX for a player who paid less than half of the mining tax that is settled or late, VTX for less than 30%. All their characters count together.',
            'until' => 'Until then nobody is flagged over tax.',
        ],
        'mining' => [
            'icon' => 'fa-gem',
            'title' => 'Mining on member and player pages',
            'text' => 'What a member mined, their favourite ores and systems, their tax bills and compliance, and the last day they mined as a sign of life. Read straight from Mining Manager, so it works without Manager Core.',
            'until' => 'Until then those pages estimate it from SeAT\'s own ledger, with no bills, moons or ops, and a member who only mines is judged by their logins.',
        ],
        'moon-mining' => [
            'icon' => 'fa-moon',
            'title' => 'Moon mining',
            'new' => true,
            'text' => 'A box on the player page with how many of your moons a player mined in the last 90 days, on how many days, during how many chunks, for how much ISK and when they last did. All their characters count together.',
            'until' => 'Until then the player page only has the moon ore value of its mining panel.',
        ],
        'ratting' => [
            'icon' => 'fa-crosshairs',
            'title' => 'Ratting from Ratting Manager',
            'new' => true,
            'text' => 'What each member got from ratting and what they paid the corp, ESS and members with no wallet token included, for the corporations Ratting Manager tracks. Their History says when a regular ratter stops, or leaves the corporation while ratting for it.',
            'until' => 'Until then ratting is the bounties and ESS in each character\'s own wallet, and the corp\'s cut comes from the corp wallet.',
        ],
        'ratting-months' => [
            'icon' => 'fa-calendar-alt',
            'title' => 'Ratting month by month on My Corp and Corp Year',
            'new' => true,
            'text' => 'Every month of a member\'s year and history has the ratting Ratting Manager counted for them, characters whose wallet SeAT cannot read included, and what the corp got of it. Corp Year has everybody who ratted for the corp, signed in to SeAT or not.',
            'until' => 'Until then those months go by what came into each character\'s own wallet, so Corp Year only has members signed in to SeAT.',
        ],
        'blueprints' => [
            'icon' => 'fa-scroll',
            'title' => 'Blueprint activity',
            'text' => 'Who asks for blueprints and what came of it: a panel on the player profile, a Blueprint Engagement card on Corp Health, and the Industrialist badge for those who keep the corp supplied.',
            'until' => 'Until then the panel and the card stay away.',
        ],
        'structure-compliance' => [
            'icon' => 'fa-clipboard-check',
            'title' => 'Structure Compliance',
            'text' => 'A tab on Corp Health with every structure checked against the fit your alliance recommends, slot by slot, with buttons to copy or appraise what is missing.',
            'until' => 'Until then the tab only says what it needs.',
        ],
        'structure-health' => [
            'icon' => 'fa-building',
            'title' => 'Structure Health',
            'text' => 'A card on Corp Health with the corporation\'s structures, how much fuel they have left and which are reinforced. Manager Core adds how many were attacked, ran low or were lost over the last 90 days.',
            'until' => 'Until then the card stays away.',
        ],
        'buyback' => [
            'icon' => 'fa-balance-scale',
            'title' => 'Buyback contribution',
            'text' => 'What a member sold to the corp buyback, on their profile and on Corp Health, weighed by a policy you set for each corporation. A recent sale keeps a member who is drifting at Active.',
            'until' => 'Until then selling to the buyback does not count.',
        ],
        'fleet-commanders' => [
            'icon' => 'fa-broadcast-tower',
            'title' => 'Fleet commanders',
            'text' => 'Who calls fleets and who plans them: the FC Activity panel and the FC badge on profiles, and the list of fleet commanders and organizers on Corp Health.',
            'until' => 'Until then nobody shows as a fleet commander.',
        ],
        'vote-value' => [
            'icon' => 'fa-balance-scale',
            'title' => 'Survey votes by contribution',
            'new' => true,
            'text' => 'A survey can count each answer by what the member brings the corp: its cut of their ratting from Ratting Manager, mining tax and mining ops from Mining Manager, and fleets called or planned from SeAT Broadcast. It uses the ones that are there.',
            'needs' => 'Mining Manager, or Manager Core with Ratting Manager 1.0.1 or SeAT Broadcast 2.0.0',
            'until' => 'Until then a survey counts everybody the same, or by how many characters they have in the corp.',
        ],
        'discord-identity' => [
            'icon' => 'fa-discord',
            'brand' => true,
            'title' => 'Discord names, tiers and voice',
            'text' => 'Each member\'s Discord name and roles on their profile, activity tiers picked by Discord role, when they were last in voice, and welcomes, note pings and purge notices that mention the right person.',
            'until' => 'Until then players have no tier from Discord, voice tracking waits, and messages give people\'s names in plain text.',
        ],
        'role-names' => [
            'icon' => 'fa-user-tag',
            'title' => 'Roles picked by name',
            'text' => 'Settings lists your Discord roles to pick from wherever a role is asked for: webhook mentions, the care team in a welcome, and the sensitive roles to watch.',
            'until' => 'Until then, type a role as its ID.',
        ],
    ];
@endphp
<h4 class="eco-heading"><i class="fas fa-project-diagram"></i> With other plugins</h4>
<p>These need another plugin. <a href="#plugins" data-goto="plugins">Plugins &amp; Ecosystem</a> says what each one adds and whether this server has it.</p>
<div class="eco-grid">
    <div class="eco-box eco-hub eco-{{ $hub['state'] }}{{ $hub['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($hub['banner'])
            <span class="eco-banner">{{ $hub['banner'] }}</span>
        @endif
        <i class="fas fa-network-wired"></i>
        <h5>Manager Core: The Ecosystem Era</h5>
        <p>Manager Core links the plugins: what happens in one reaches the others, one can ask another for what it knows, and they share prices instead of each fetching its own.</p>
        <p>Through it, HR Manager asks the other plugins what they know about a member and puts what happens there on the member's History. It tells them in turn about applications, players who are flagged or recover, and purges. Somebody joining, or leaving by choice, also shows within about two minutes instead of half an hour.</p>
        @if(!$hub['installed'])
            <p class="eco-note">Manager Core is not installed on this server. Recruitment, profiles, purges and Discord messages work the same without it. The features marked red below need it.</p>
        @endif
    </div>
    @foreach($boxes as $key => $box)
        @php $feature = $ecosystem['features'][$key]; @endphp
        <div class="eco-box eco-{{ $feature['state'] }}{{ $feature['state'] !== 'on' ? ' eco-pulse' : '' }}">
            @if($feature['banner'])
                <span class="eco-banner">{{ $feature['banner'] }}</span>
            @endif
            <i class="{{ empty($box['brand']) ? 'fas' : 'fab' }} {{ $box['icon'] }}"></i>
            <h5>
                {{ $box['title'] }}
                @if(!empty($box['new']))
                    <span class="hr-new-badge">{{ trans('hr-manager::help.new_badge') }}</span>
                @endif
            </h5>
            <p>{{ $box['text'] }}</p>
            @if($feature['state'] === 'on')
                <span class="badge badge-success eco-tag">With {{ $feature['using'] }}</span>
            @else
                <p class="eco-note">Needs {{ $box['needs'] ?? $feature['needs'] }}. {{ $box['until'] }}</p>
            @endif
        </div>
    @endforeach
</div>
