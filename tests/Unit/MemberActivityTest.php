<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\MemberActivityService;
use HrManager\Services\MemberStatsService;
use HrManager\Services\PlayerActivityService;
use HrManager\Services\RattingManagerService;
use HrManager\Services\SeatMiningService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * The Activity tab of My Corp: a member's characters together and apart, by
 * the figures the player page has.
 */
class MemberActivityTest extends TestCase
{
    private const CORP = 98000001;
    private const ENEMY = 99000001;
    private const MAIN = 90000011;
    private const ALT = 90000012;
    private const ORE = 1230;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 12:00:00');

        Rows::table('character_wallet_journals', [
            ['character_id' => self::MAIN, 'ref_type' => 'bounty_prizes', 'amount' => 200e6, 'date' => '2026-12-01 10:00:00'],
            ['character_id' => self::ALT, 'ref_type' => 'agent_mission_reward', 'amount' => 30e6, 'date' => '2026-12-02 10:00:00'],
        ]);
        Rows::table('corporation_wallet_journals', []);
        Rows::table('character_industry_jobs', [['character_id' => self::ALT], ['character_id' => self::ALT]]);
        Rows::table('character_minings', [
            ['character_id' => self::MAIN, 'date' => '2026-12-05', 'solar_system_id' => 1, 'type_id' => self::ORE, 'quantity' => 100],
            ['character_id' => self::ALT, 'date' => '2026-11-05', 'solar_system_id' => 1, 'type_id' => self::ORE, 'quantity' => 50],
        ]);
        Rows::table('market_prices', [['type_id' => self::ORE, 'average_price' => 10.0, 'adjusted_price' => 0]]);
        $kill = fn (int $id, int $character, int $victim = self::ENEMY, string $at = '2026-12-03 20:00:00') => [
            'killmail_id' => $id, 'character_id' => $character, 'corporation_id' => self::CORP,
            'victim_corporation_id' => $victim, 'killmail_time' => $at,
        ];
        Rows::table('killmail_attackers', [
            $kill(1, self::MAIN), $kill(1, self::ALT), $kill(2, self::ALT),
            $kill(3, self::MAIN, self::CORP), $kill(4, self::MAIN, self::ENEMY, '2026-01-01 00:00:00'),
        ]);
        Rows::table('killmail_details', []);
        Rows::table('killmail_victims', [$kill(9, self::ALT)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array>|null $rm Ratting Manager's characters, null without it */
    private function service(?array $rm = null, ?array $tax = null, bool $miningManager = false): MemberActivityService
    {
        $cross = new class ($rm, $tax, $miningManager) extends CrossPluginDataService {
            public function __construct(private ?array $rm, private ?array $tax, private bool $miningManager) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return $this->miningManager;
            }

            protected function callPluginBridge(string $plugin, string $capabilityName, array $args): array
            {
                return $capabilityName === 'ratting.getCharacterSummaries' && $this->rm !== null
                    ? ['available' => true, 'data' => ['ready' => true, 'characters' => $this->rm]]
                    : ['available' => false, 'reason' => 'manager_core_absent'];
            }

            public function getTaxTotals(array $characterIds, int $months = 6): ?array
            {
                return $this->tax;
            }
        };
        Container::bind(CrossPluginDataService::class, $cross);
        Container::bind(RattingManagerService::class, new RattingManagerService($cross));
        Container::bind(SeatMiningService::class, new SeatMiningService(new MemberStatsService()));

        return new MemberActivityService(new PlayerActivityService(), $cross);
    }

    public function test_the_characters_add_up_and_can_be_told_apart_on_seat_alone(): void
    {
        $activity = $this->service()->forMember(1, self::CORP, [self::MAIN, self::ALT]);

        $this->assertEquals([200e6, 30e6, 1500, 2], array_map(fn ($f) => $activity['totals'][$f], ['ratting', 'missions', 'ore', 'industry']));
        $this->assertEquals([200e6, 0, 1000, 0], array_map(fn ($f) => $activity['characters'][self::MAIN][$f], ['ratting', 'missions', 'ore', 'industry']));
        $this->assertEquals([0, 30e6, 500, 2], array_map(fn ($f) => $activity['characters'][self::ALT][$f], ['ratting', 'missions', 'ore', 'industry']));
        $this->assertSame([], $activity['sources']);
    }

    /** A member reading 0 would take it for what they paid. */
    public function test_what_nobody_could_say_is_not_nothing(): void
    {
        $activity = $this->service()->forMember(1, self::CORP, [self::MAIN]);

        $this->assertSame(['tax' => false, 'paid_in' => false], $activity['knows']);
        foreach (['ops', 'moon', 'buyback', 'blueprints', 'fleets', 'presence'] as $panel) {
            $this->assertNull($activity[$panel], $panel);
        }
    }

    public function test_a_shared_kill_is_one_kill_together_and_one_for_each(): void
    {
        $activity = $this->service()->forMember(1, self::CORP, [self::MAIN, self::ALT]);

        $this->assertSame(2, $activity['totals']['kills']);
        $this->assertSame([1, 2], [$activity['characters'][self::MAIN]['kills'], $activity['characters'][self::ALT]['kills']]);
        $this->assertSame(1, $activity['totals']['losses']);
    }

    public function test_the_plugins_figures_go_before_seats(): void
    {
        Rows::table('mining_ledger', [['character_id' => self::MAIN, 'date' => '2026-12-05', 'total_value' => 7000.0, 'deleted_at' => null]]);
        $activity = $this->service(
            [self::MAIN => ['covered' => true, 'received' => 900e6, 'bounty' => 800e6, 'ess' => 100e6, 'corp_tax' => 90e6]],
            [self::MAIN => ['owed' => 100.0, 'paid' => 60.0, 'not_due' => 25.0, 'late' => 1]],
            true
        )->forMember(1, self::CORP, [self::MAIN, self::ALT]);

        $this->assertEquals([900e6, 90e6, 7000], array_map(fn ($f) => $activity['totals'][$f], ['ratting', 'corp_cut', 'ore']));
        $this->assertSame(['ratting-manager', 'mining-manager'], $activity['sources']);
        $this->assertEquals([60, 65, 1], [$activity['totals']['tax_paid'], $activity['totals']['tax_open'], $activity['tax_late']]);
    }

    public function test_the_player_page_adds_up_to_the_same(): void
    {
        $mine = $this->service()->forMember(1, self::CORP, [self::MAIN, self::ALT])['totals'];
        $theirs = (new PlayerActivityService())->forCharacters([self::MAIN, self::ALT], self::CORP);

        $this->assertEquals(
            [$theirs['ratting_isk'], $theirs['mission_isk'], $theirs['ore_value_isk'], $theirs['industry_jobs']],
            [$mine['ratting'], $mine['missions'], $mine['ore'], $mine['industry']]
        );
    }

    public function test_somebody_with_no_character_here_has_nothing(): void
    {
        $activity = $this->service()->forMember(1, self::CORP, []);

        $this->assertSame([], $activity['characters']);
        $this->assertSame(0.0, (float) array_sum($activity['totals']));
    }
}
