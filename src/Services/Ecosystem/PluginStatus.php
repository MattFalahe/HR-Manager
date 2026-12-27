<?php

namespace HrManager\Services\Ecosystem;

use HrManager\Services\CrossPluginDataService;
use HrManager\Services\DiscordRoleResolver;
use HrManager\Services\SeatConnectorService;

/**
 * Which of the plugins HR Manager works with are on this server, and what
 * that leaves the features that need them. Help shows it, so an operator sees
 * what is missing before wondering why a feature is.
 *
 * Each plugin is found the way the feature that needs it finds it, so Help
 * never says a feature works when it does not.
 */
final class PluginStatus
{
    public const CRUCIAL = 'crucial';
    public const OPTIONAL = 'optional';

    /** The plugin that links the others. */
    public const HUB = 'manager-core';

    /**
     * The plugins Help lists. Crucial: full functionality needs it. Optional:
     * a feature needs it. ready is false while HR Manager does not connect to
     * it yet. via names the plugin it is reached through, for all or the
     * larger part of what it adds, which then has to be there too. url is
     * where it says how to install it.
     */
    public const PLUGINS = [
        'manager-core' => ['name' => 'Manager Core', 'role' => self::CRUCIAL, 'ready' => true, 'via' => null, 'url' => 'https://github.com/MattFalahe/manager-core'],
        'corp-wallet-manager' => ['name' => 'Corp Wallet Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/Corp-Wallet-Manager'],
        'mining-manager' => ['name' => 'Mining Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null, 'url' => 'https://github.com/MattFalahe/Mining-Manager'],
        'ratting-manager' => ['name' => 'Ratting Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/Ratting-Manager'],
        'blueprint-manager' => ['name' => 'Blueprint Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/Blueprint-Manager'],
        'structure-manager' => ['name' => 'Structure Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/Structure-Manager'],
        'buyback-manager' => ['name' => 'Buyback Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/Buyback-Manager'],
        'seat-broadcast' => ['name' => 'SeAT Broadcast', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core', 'url' => 'https://github.com/MattFalahe/SeAT-Discord-Pings'],
        'seat-connector' => ['name' => 'SeAT Connector', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null, 'url' => 'https://github.com/zenobio93/seat-connector'],
    ];

    /**
     * Features that need another plugin. A group is met by any one plugin in
     * it. Where HR reads figures through Manager Core, only a release that
     * serves them counts, so those go by the figures rather than by the plugin
     * being installed. Warlof's older Discord connector also feeds the role
     * picker, so it counts without being listed.
     */
    public const FEATURES = [
        'wallet-signals' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['corp-wallet-manager-figures']],
        ],
        'mining' => [['role' => self::OPTIONAL, 'any' => ['mining-manager']]],
        'moon-mining' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager-moons']],
        ],
        'tax-flags' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['corp-wallet-manager-figures']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager']],
        ],
        'ratting' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['ratting-manager-figures']],
        ],
        'ratting-months' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['ratting-manager-months']],
        ],
        'blueprints' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['blueprint-manager-figures']],
        ],
        'structure-compliance' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['structure-manager-compliance']],
        ],
        'structure-health' => [['role' => self::OPTIONAL, 'any' => ['structure-manager']]],
        'buyback' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['buyback-manager']],
        ],
        'fleet-commanders' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['seat-broadcast-events']],
        ],
        // Mining Manager alone is enough. The other two are asked through
        // Manager Core, which a list of groups can only say in two steps.
        'vote-value' => [
            ['role' => self::OPTIONAL, 'any' => ['mining-manager', 'manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['mining-manager', 'ratting-manager-figures', 'seat-broadcast-events']],
        ],
        'discord-identity' => [['role' => self::OPTIONAL, 'any' => ['seat-connector']]],
        'role-names' => [['role' => self::OPTIONAL, 'any' => ['seat-broadcast', 'seat-connector', 'warlof-discord']]],
    ];

    /**
     * The features each page shows something of, for the box at its end that
     * says which plugin would add what. The words are in lang plugins.adds.
     */
    public const PAGES = [
        'player' => [
            'wallet-signals', 'tax-flags', 'mining', 'moon-mining', 'ratting',
            'blueprints', 'buyback', 'fleet-commanders', 'discord-identity',
        ],
        'member' => ['wallet-signals', 'mining', 'ratting', 'discord-identity'],
        'my-corp' => [
            'wallet-signals', 'mining', 'moon-mining', 'ratting', 'ratting-months',
            'blueprints', 'buyback', 'fleet-commanders', 'discord-identity',
        ],
        'corp-year' => ['mining', 'ratting-months'],
        'corp-health' => [
            'wallet-signals', 'tax-flags', 'mining', 'ratting', 'blueprints', 'structure-compliance',
            'structure-health', 'buyback', 'fleet-commanders', 'discord-identity',
        ],
    ];

    /** What a feature needs where that is more exact than the plugin being installed. */
    private const UNLISTED_NAMES = [
        'corp-wallet-manager-figures' => 'Corp Wallet Manager 3.0.0 or newer',
        'mining-manager-moons' => 'Mining Manager 3.0.1 or newer',
        'ratting-manager-figures' => 'Ratting Manager 1.0.1 or newer',
        'ratting-manager-months' => 'Ratting Manager 1.0.2 or newer',
        'blueprint-manager-figures' => 'Blueprint Manager 2.0.0 or newer',
        'structure-manager-compliance' => 'Structure Manager 2.0.3 or newer',
        'seat-broadcast-events' => 'SeAT Broadcast 2.0.0 or newer',
        'warlof-discord' => 'Warlof Discord',
    ];

    /** Which plugin each of those belongs to. */
    private const PART_OF = [
        'corp-wallet-manager-figures' => 'corp-wallet-manager',
        'mining-manager-moons' => 'mining-manager',
        'ratting-manager-figures' => 'ratting-manager',
        'ratting-manager-months' => 'ratting-manager',
        'blueprint-manager-figures' => 'blueprint-manager',
        'structure-manager-compliance' => 'structure-manager',
        'seat-broadcast-events' => 'seat-broadcast',
    ];

    public static function forHelp(): array
    {
        return self::resolve(self::detect());
    }

    /**
     * What a feature still waits for, in words, or null when it has everything.
     * For a page to say which plugin is missing, not name the one it happens
     * to know about.
     */
    public static function missing(string $feature): ?string
    {
        return (self::resolve(self::detect())['features'][$feature]['needs'] ?? '') ?: null;
    }

    /**
     * The plugins that would add something to a page, and what.
     *
     * adds is by feature, true where Manager Core has to be there too and is
     * not. update names the release a plugin that is installed has to reach.
     *
     * @return array<int, array{key: string, name: string, url: string, hub: bool, update: ?string, adds: array<string, bool>}>
     */
    public static function forPage(string $page): array
    {
        return self::lacking(self::PAGES[$page] ?? [], self::detect());
    }

    /**
     * What Manager Core alone holds back goes with Manager Core. Anything else
     * goes with the plugin that shows it, so nothing is listed twice.
     *
     * @param string[]            $features
     * @param array<string, bool> $installed by plugin
     */
    public static function lacking(array $features, array $installed): array
    {
        $adds = [];
        $update = [];
        $hubMissing = false;

        foreach ($features as $feature) {
            $missing = [];
            foreach (self::FEATURES[$feature] ?? [] as $group) {
                if (array_filter($group['any'], fn (string $key) => $installed[$key] ?? false) === []) {
                    $missing[] = $group['any'][0];
                }
            }

            $waitsForHub = in_array(self::HUB, $missing, true);
            $hubMissing = $hubMissing || $waitsForHub;
            $others = array_diff($missing, [self::HUB]);
            foreach ($others as $key) {
                $plugin = self::PART_OF[$key] ?? $key;
                $adds[$plugin][$feature] = $waitsForHub;
                if ($installed[$plugin] ?? false) {
                    $update[$plugin] = self::UNLISTED_NAMES[$key] ?? null;
                }
            }
            if ($waitsForHub && $others === []) {
                $adds[self::HUB][$feature] = false;
            }
        }

        $rows = [];
        foreach (self::PLUGINS as $key => $plugin) {
            $isHub = $key === self::HUB;
            if (!isset($adds[$key]) && !($isHub && $hubMissing)) {
                continue;
            }
            $rows[] = [
                'key' => $key,
                'name' => $plugin['name'],
                'url' => $plugin['url'],
                'hub' => $isHub,
                'update' => $update[$key] ?? null,
                'adds' => $adds[$key] ?? [],
            ];
        }

        return $rows;
    }

    /** @return array<string, bool> by plugin */
    public static function detect(): array
    {
        // The check every read and subscription makes.
        $bridge = class_exists('ManagerCore\Services\PluginBridge')
            ? app(\ManagerCore\Services\PluginBridge::class)
            : null;

        $corpWallet = class_exists('CorpWalletManager\CorpWalletManagerServiceProvider');
        $mining = app(CrossPluginDataService::class)->isPluginAvailable('mining-manager');
        $ratting = class_exists('RattingManager\RattingManagerServiceProvider');
        $blueprint = class_exists('BlueprintManager\BlueprintManagerServiceProvider');
        // The check the Structure Health card makes.
        $structure = class_exists('StructureManager\StructureManagerServiceProvider');

        return [
            'manager-core' => $bridge !== null,
            'corp-wallet-manager' => $corpWallet,
            'corp-wallet-manager-figures' => self::serves($bridge, 'corp-wallet-manager', 'contribution.getLifetimeSummary', $corpWallet),
            'mining-manager' => $mining,
            'mining-manager-moons' => self::serves($bridge, 'mining-manager', 'mining.getCharacterMoonMining', $mining),
            'ratting-manager' => $ratting,
            'ratting-manager-figures' => self::serves($bridge, 'ratting-manager', 'ratting.getCharacterSummaries', $ratting),
            'ratting-manager-months' => self::serves($bridge, 'ratting-manager', 'ratting.getCharacterMonths', $ratting),
            'blueprint-manager' => $blueprint,
            'blueprint-manager-figures' => self::serves($bridge, 'blueprint-manager', 'blueprint.getCharacterStats', $blueprint),
            'structure-manager' => $structure,
            'structure-manager-compliance' => self::serves($bridge, 'structure-manager', 'compliance.getForCorporation', $structure),
            // Buyback Manager and SeAT Broadcast send events and serve HR
            // nothing to ask for, so they go by being installed. The publisher
            // came with the first Broadcast that sends them.
            'buyback-manager' => class_exists('BuybackManager\BuybackManagerServiceProvider'),
            'seat-broadcast' => class_exists('DiscordPings\DiscordPingsServiceProvider'),
            'seat-broadcast-events' => class_exists('DiscordPings\Services\BroadcastEventPublisher'),
            // The check the profiles, the tiers and the pings make.
            'seat-connector' => app(SeatConnectorService::class)->isAvailable(),
            // The check the role picker makes.
            'warlof-discord' => in_array(DiscordRoleResolver::PROVIDER_WARLOF_DISCORD, DiscordRoleResolver::detectAvailableProviders(), true),
        ];
    }

    /**
     * Whether the plugin answers for this, asked of Manager Core as the
     * feature asks it. Without Manager Core there is nobody to ask and the
     * feature waits for it anyway, so being installed is enough.
     */
    private static function serves(?object $bridge, string $plugin, string $capability, bool $installed): bool
    {
        if ($bridge === null) {
            return $installed;
        }

        try {
            return (bool) $bridge->hasCapability($plugin, $capability);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * What Help shows for what is installed.
     *
     * @param array<string, bool> $installed by plugin
     */
    public static function resolve(array $installed, array $plugins = self::PLUGINS, array $features = self::FEATURES): array
    {
        $rows = [];
        foreach ($plugins as $key => $plugin) {
            $rows[$key] = $plugin + [
                'installed' => $installed[$key] ?? false,
                'badges' => self::badges($key, $plugins, $features, $installed),
            ];
        }

        $states = [];
        foreach ($features as $key => $needs) {
            $states[$key] = self::feature($needs, $plugins, $installed);
        }

        return [
            'hub' => isset($plugins[self::HUB]) ? self::hub($plugins[self::HUB], $installed[self::HUB] ?? false) : null,
            'plugins' => $rows,
            'features' => $states,
        ];
    }

    /** The Manager Core box stays red until this plugin connects and Manager Core is there. */
    private static function hub(array $plugin, bool $installed): array
    {
        if (!$plugin['ready']) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'coming_soon' => true, 'installed' => $installed];
        }
        if (!$installed) {
            return ['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false];
        }

        return ['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true];
    }

    /**
     * Red while a crucial plugin the feature needs is missing or not connected
     * yet, yellow while only an optional one is missing.
     */
    private static function feature(array $needs, array $plugins, array $installed): array
    {
        $missing = [self::CRUCIAL => [], self::OPTIONAL => []];
        $using = [];
        $comingSoon = false;

        foreach ($needs as $group) {
            $ready = array_filter($group['any'], fn (string $key) => $plugins[$key]['ready'] ?? true);
            if ($ready === []) {
                $comingSoon = true;
                continue;
            }

            $found = array_values(array_filter($ready, fn (string $key) => $installed[$key] ?? false));
            if ($found !== []) {
                $using[] = self::name($found[0], $plugins);
                continue;
            }

            $listed = array_filter($ready, fn (string $key) => isset($plugins[$key]));
            $missing[$group['role']][] = implode(' or ', array_map(fn (string $key) => self::name($key, $plugins), $listed ?: $ready));
        }

        $needed = self::listed(array_merge($missing[self::CRUCIAL], $missing[self::OPTIONAL]));
        $using = self::listed(array_values(array_unique($using)));

        if ($comingSoon) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::CRUCIAL] !== []) {
            return ['state' => 'red', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::OPTIONAL] !== []) {
            return ['state' => 'yellow', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }

        return ['state' => 'on', 'banner' => null, 'needs' => '', 'using' => $using];
    }

    /**
     * The badges on a plugin's row. A missing crucial plugin pulses and is
     * recommended. A missing optional one is yellow, or grey when another
     * plugin already does its job, since nothing is lost without it. One
     * installed but cut off from the plugin it is reached through says which.
     */
    private static function badges(string $key, array $plugins, array $features, array $installed): array
    {
        $plugin = $plugins[$key];
        $has = $installed[$key] ?? false;

        if (!$plugin['ready']) {
            return [
                self::badge('Coming soon', 'danger', true),
                $has ? self::badge('Installed', 'success') : self::badge('Not installed', 'secondary'),
            ];
        }

        if (!$has) {
            if ($plugin['role'] === self::CRUCIAL) {
                return [self::badge('Not installed', 'danger', true), self::badge('Recommended', 'info')];
            }

            return [self::badge('Not installed', self::covered($key, $plugins, $features, $installed) ? 'secondary' : 'warning')];
        }

        $via = $plugin['via'];
        if ($via !== null && !($installed[$via] ?? false)) {
            return [self::badge('Installed', 'success'), self::badge('Needs ' . self::name($via, $plugins), 'danger')];
        }

        return [self::badge('Installed', 'success')];
    }

    /** Whether every feature this plugin could serve is already served by another one. */
    private static function covered(string $key, array $plugins, array $features, array $installed): bool
    {
        $serves = false;
        foreach ($features as $needs) {
            foreach ($needs as $group) {
                $others = array_filter($group['any'], fn (string $other) => (self::PART_OF[$other] ?? $other) !== $key);
                if (count($others) === count($group['any'])) {
                    continue;
                }
                $serves = true;
                $others = array_filter(
                    $others,
                    fn (string $other) => ($plugins[$other]['ready'] ?? true) && ($installed[$other] ?? false)
                );
                if ($others === []) {
                    return false;
                }
            }
        }

        return $serves;
    }

    private static function badge(string $label, string $tone, bool $pulse = false): array
    {
        return ['label' => $label, 'tone' => $tone, 'pulse' => $pulse];
    }

    /** @param string[] $names */
    private static function listed(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names) . ' and ' . $last;
    }

    private static function name(string $key, array $plugins): string
    {
        return $plugins[$key]['name'] ?? self::UNLISTED_NAMES[$key] ?? $key;
    }
}
