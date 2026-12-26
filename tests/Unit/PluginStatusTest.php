<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CrossPluginDataService;
use HrManager\Services\Ecosystem\PluginStatus;
use HrManager\Services\SeatConnectorService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\TestCase;

class PluginStatusTest extends TestCase
{
    private const NONE = [
        'manager-core' => false,
        'corp-wallet-manager' => false,
        'corp-wallet-manager-figures' => false,
        'mining-manager' => false,
        'mining-manager-moons' => false,
        'ratting-manager' => false,
        'ratting-manager-figures' => false,
        'ratting-manager-months' => false,
        'blueprint-manager' => false,
        'blueprint-manager-figures' => false,
        'structure-manager' => false,
        'structure-manager-compliance' => false,
        'buyback-manager' => false,
        'seat-broadcast' => false,
        'seat-broadcast-events' => false,
        'seat-connector' => false,
        'warlof-discord' => false,
    ];

    private const WALLET = ['corp-wallet-manager' => true, 'corp-wallet-manager-figures' => true];

    private static function labels(array $badges): array
    {
        return array_map(fn (array $b) => $b['label'] . '/' . $b['tone'] . ($b['pulse'] ? '/pulse' : ''), $badges);
    }

    public function test_manager_core_is_recommended_when_missing(): void
    {
        $there = PluginStatus::resolve(['manager-core' => true] + self::NONE);
        $this->assertSame('on', $there['hub']['state']);
        $this->assertNull($there['hub']['banner']);
        $this->assertSame(['Installed/success'], self::labels($there['plugins']['manager-core']['badges']));

        $missing = PluginStatus::resolve(self::NONE);
        $this->assertSame('red', $missing['hub']['state']);
        $this->assertSame('Not installed', $missing['hub']['banner']);
        $this->assertSame(['Not installed/danger/pulse', 'Recommended/info'], self::labels($missing['plugins']['manager-core']['badges']));
    }

    /** Corp Wallet Manager without Manager Core gives HR nothing, so it is red there. */
    public function test_a_plugin_reached_through_manager_core_says_so_without_it(): void
    {
        $cutOff = PluginStatus::resolve(self::WALLET + self::NONE);
        $this->assertSame('red', $cutOff['features']['wallet-signals']['state']);
        $this->assertSame('Manager Core', $cutOff['features']['wallet-signals']['needs']);
        $this->assertSame(['Installed/success', 'Needs Manager Core/danger'], self::labels($cutOff['plugins']['corp-wallet-manager']['badges']));
    }

    /** Manager Core without Corp Wallet Manager loses that plugin's features and no others. */
    public function test_a_missing_optional_plugin_only_turns_its_own_features_yellow(): void
    {
        $all = array_fill_keys(array_keys(self::NONE), true);
        $status = PluginStatus::resolve(['corp-wallet-manager' => false, 'corp-wallet-manager-figures' => false] + $all);

        $states = array_column($status['features'], 'state');
        $states = array_combine(array_keys($status['features']), $states);
        $this->assertSame('yellow', $states['wallet-signals']);
        $this->assertSame('yellow', $states['tax-flags']);
        unset($states['wallet-signals'], $states['tax-flags']);
        $this->assertSame(['on'], array_values(array_unique($states)));

        $this->assertSame('Corp Wallet Manager 3.0.0 or newer', $status['features']['wallet-signals']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($status['plugins']['corp-wallet-manager']['badges']));
    }

    public function test_the_tax_flags_name_all_three_plugins(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('red', $none['features']['tax-flags']['state']);
        $this->assertSame('Manager Core, Corp Wallet Manager 3.0.0 or newer and Mining Manager', $none['features']['tax-flags']['needs']);

        $bills = PluginStatus::resolve(['manager-core' => true] + self::WALLET + self::NONE);
        $this->assertSame('yellow', $bills['features']['tax-flags']['state']);
        $this->assertSame('Mining Manager', $bills['features']['tax-flags']['needs']);
    }

    public function test_a_release_that_does_not_serve_the_figures_is_not_enough(): void
    {
        $older = PluginStatus::resolve(['manager-core' => true, 'ratting-manager' => true] + self::NONE);
        $this->assertSame('yellow', $older['features']['ratting']['state']);
        $this->assertSame('Ratting Manager 1.0.1 or newer', $older['features']['ratting']['needs']);
        $this->assertSame(['Installed/success'], self::labels($older['plugins']['ratting-manager']['badges']));

        $serves = PluginStatus::resolve(['manager-core' => true, 'ratting-manager' => true, 'ratting-manager-figures' => true] + self::NONE);
        $this->assertSame('on', $serves['features']['ratting']['state']);
    }

    public function test_a_page_lists_each_missing_plugin_once_with_what_it_adds(): void
    {
        $rows = array_column(PluginStatus::lacking(PluginStatus::PAGES['my-corp'], self::NONE), null, 'key');

        // Manager Core first, with nothing of its own while the others are missing too.
        $this->assertSame('manager-core', array_key_first($rows));
        $this->assertSame([], $rows['manager-core']['adds']);
        $this->assertSame(['ratting' => true, 'ratting-months' => true], $rows['ratting-manager']['adds']);
        $this->assertSame(['mining' => false, 'moon-mining' => true], $rows['mining-manager']['adds']);
        $this->assertNull($rows['ratting-manager']['update']);
        $this->assertSame([], PluginStatus::lacking(PluginStatus::PAGES['my-corp'], array_fill_keys(array_keys(self::NONE), true)));
    }

    public function test_a_page_names_the_release_an_older_plugin_has_to_reach(): void
    {
        $older = ['ratting-manager-months' => false] + array_fill_keys(array_keys(self::NONE), true);
        $rows = PluginStatus::lacking(PluginStatus::PAGES['my-corp'], $older);

        $this->assertSame(['ratting-manager'], array_column($rows, 'key'));
        $this->assertSame('Ratting Manager 1.0.2 or newer', $rows[0]['update']);
        $this->assertSame(['ratting-months' => false], $rows[0]['adds']);
    }

    public function test_what_only_waits_for_manager_core_goes_with_manager_core(): void
    {
        $noHub = ['manager-core' => false] + array_fill_keys(array_keys(self::NONE), true);
        $rows = PluginStatus::lacking(['ratting', 'mining'], $noHub);

        $this->assertSame(['manager-core'], array_column($rows, 'key'));
        $this->assertSame(['ratting' => false], $rows[0]['adds']);
    }

    /** The box at the end of a page has to have words for all it can list. */
    public function test_every_page_has_words_for_what_a_plugin_adds(): void
    {
        $words = (require __DIR__ . '/../../src/Resources/lang/en/plugins.php')['adds'];
        foreach (PluginStatus::PAGES as $page => $features) {
            $this->assertEqualsCanonicalizing($features, array_keys($words[$page]), $page);
            foreach ($features as $feature) {
                $this->assertArrayHasKey($feature, PluginStatus::FEATURES);
            }
        }
    }

    public function test_what_hr_reads_directly_does_not_wait_for_manager_core(): void
    {
        $status = PluginStatus::resolve(['mining-manager' => true, 'structure-manager' => true, 'seat-connector' => true] + self::NONE);
        foreach (['mining', 'structure-health', 'discord-identity', 'role-names'] as $feature) {
            $this->assertSame('on', $status['features'][$feature]['state'], $feature);
        }
        $this->assertSame('red', $status['features']['structure-compliance']['state']);
        $this->assertSame('red', $status['features']['moon-mining']['state']);
        $this->assertSame(['Installed/success'], self::labels($status['plugins']['mining-manager']['badges']));
    }

    public function test_role_names_need_one_discord_plugin_and_say_which(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('yellow', $none['features']['role-names']['state']);
        $this->assertSame('SeAT Broadcast or SeAT Connector', $none['features']['role-names']['needs']);

        foreach (['seat-broadcast' => 'SeAT Broadcast', 'seat-connector' => 'SeAT Connector', 'warlof-discord' => 'Warlof Discord'] as $key => $name) {
            $status = PluginStatus::resolve([$key => true] + self::NONE);
            $this->assertSame('on', $status['features']['role-names']['state'], $key);
            $this->assertSame($name, $status['features']['role-names']['using'], $key);
        }
    }

    public function test_votes_by_contribution_need_mining_manager_or_another_through_manager_core(): void
    {
        $state = fn (array $has): string => PluginStatus::resolve(array_fill_keys($has, true) + self::NONE)['features']['vote-value']['state'];

        $this->assertSame('on', $state(['mining-manager']));
        $this->assertSame('on', $state(['manager-core', 'ratting-manager-figures']));
        $this->assertSame('on', $state(['manager-core', 'seat-broadcast-events']));
        foreach ([[], ['manager-core'], ['ratting-manager-figures', 'seat-broadcast-events'], ['manager-core', 'ratting-manager']] as $notEnough) {
            $this->assertSame('yellow', $state($notEnough), implode(' ', $notEnough));
        }
        $all = PluginStatus::resolve(array_fill_keys(array_keys(self::NONE), true))['features']['vote-value'];
        $this->assertSame('Mining Manager', $all['using'], 'named once');
    }

    /** Each still has a feature nothing else serves, so one never reads as covered by the other. */
    public function test_neither_discord_plugin_replaces_the_other(): void
    {
        $connector = PluginStatus::resolve(['manager-core' => true, 'seat-connector' => true] + self::NONE);
        $this->assertSame(['Not installed/warning'], self::labels($connector['plugins']['seat-broadcast']['badges']));

        $broadcast = PluginStatus::resolve(['manager-core' => true, 'seat-broadcast' => true, 'seat-broadcast-events' => true] + self::NONE);
        $this->assertSame(['Not installed/warning'], self::labels($broadcast['plugins']['seat-connector']['badges']));
    }

    public function test_every_key_a_feature_needs_is_detected(): void
    {
        Container::bind(CrossPluginDataService::class, new CrossPluginDataService());
        Container::bind(SeatConnectorService::class, new SeatConnectorService());
        $detected = PluginStatus::detect();
        $this->assertSame(array_keys(self::NONE), array_keys($detected));

        foreach (PluginStatus::FEATURES as $feature => $needs) {
            foreach ($needs as $group) {
                foreach ($group['any'] as $key) {
                    $this->assertArrayHasKey($key, $detected, $feature);
                }
            }
        }
        foreach (array_keys(PluginStatus::PLUGINS) as $key) {
            $this->assertArrayHasKey($key, $detected);
        }
    }

    /** The views look each feature and plugin up by its key. */
    public function test_help_has_a_box_for_every_feature_and_a_row_for_every_plugin(): void
    {
        $partials = __DIR__ . '/../../src/Resources/views/help/partials/';
        $boxes = file_get_contents($partials . 'ecosystem-features.blade.php');
        foreach (array_keys(PluginStatus::FEATURES) as $feature) {
            $this->assertStringContainsString("'{$feature}'", $boxes);
        }
        $rows = file_get_contents($partials . 'ecosystem-plugins.blade.php');
        foreach (array_keys(PluginStatus::PLUGINS) as $plugin) {
            $this->assertStringContainsString("'{$plugin}' => [", $rows);
        }
    }
}
