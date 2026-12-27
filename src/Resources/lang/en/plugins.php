<?php

/*
 * The box at the end of the player, member and Corp Health pages: which
 * plugins are missing and what each would add there. Only what the page shows
 * belongs in its own list.
 */
return [
    'heading'      => 'More on this page with :plugins',
    'intro'        => 'Nothing here is needed for the rest of the page. This is what each plugin would add to it.',
    'see'          => 'What it adds',
    'docs'         => 'Documentation and install',
    'update'       => 'Needs :version',
    'with_hub'     => 'with Manager Core',
    'hub_what'     => 'Links the plugins to each other. HR asks most of the others through it.',
    'hub_only'     => 'You already have the plugins for this, so Manager Core alone brings:',
    'all'          => 'Every plugin HR works with',

    'adds' => [
        'player' => [
            'wallet-signals'   => 'What they paid the corp and took out, and flags for who stopped paying in.',
            'tax-flags'        => 'Flags for unpaid mining tax. These need Corp Wallet Manager and Mining Manager.',
            'mining'           => 'Their mining as the corp counts it: value on the day, tax bills and how they pay, mining ops and moon ore.',
            'moon-mining'      => 'Which of your moons they mined in the last 90 days, how often and for how much.',
            'ratting'          => 'What they got from ratting and what the corp got of it, also for characters with no key.',
            'blueprints'       => 'The blueprints they asked for and what came of it.',
            'buyback'          => 'What they sold to the corp buyback.',
            'fleet-commanders' => 'The fleets they called and planned.',
            'discord-identity' => 'Their Discord name, tier and time in voice.',
        ],
        'member' => [
            'wallet-signals'   => 'The wallet panel and the wallet audit: what this character paid in and took out.',
            'mining'           => 'Mining value on the day, tax bills and how they pay, mining ops and moon ore.',
            'ratting'          => 'What they got from ratting and what the corp got of it, also with no key.',
            'discord-identity' => 'Their Discord name and roles.',
        ],
        'my-corp' => [
            'wallet-signals'   => 'What each member has paid into the corp wallet, all time.',
            'mining'           => 'Ore at the price of the day, mining tax paid and still to pay, and the mining ops they joined.',
            'moon-mining'      => 'Moon ore they mined for the corp in the last 90 days.',
            'ratting'          => 'What they got from ratting, also for characters whose wallet SeAT cannot read.',
            'ratting-months'   => 'The same for every month of their year and history.',
            'blueprints'       => 'The blueprints they asked for and what came of it.',
            'buyback'          => 'What they sold to the corp buyback.',
            'fleet-commanders' => 'The fleets they called and planned.',
            'discord-identity' => 'Their own time in voice.',
        ],
        'corp-year' => [
            'mining'         => 'Ore at the price of the day it was mined.',
            'ratting-months' => 'Everybody who ratted for the corp, also those who are not signed in to SeAT.',
        ],
        'corp-health' => [
            'wallet-signals'       => 'What members pay in and take out, who pays least and most, wallet flags and the Financial Pulse.',
            'tax-flags'            => 'Flags for unpaid mining tax. These need Corp Wallet Manager and Mining Manager.',
            'mining'               => 'Who mines without paying tax, and miners who have no key.',
            'ratting'              => 'Who rats and what the corp gets of it, also for members with no key.',
            'blueprints'           => 'Who asks for blueprints and who keeps the corp supplied.',
            'structure-compliance' => 'Every structure checked against the fit your alliance recommends.',
            'structure-health'     => 'Structures with their fuel, and which are reinforced.',
            'buyback'              => 'Who sells to the corp buyback, and how much.',
            'fleet-commanders'     => 'Who calls fleets, and who stopped.',
            'discord-identity'     => 'Activity tiers from Discord roles and time in voice.',
        ],
    ],
];
