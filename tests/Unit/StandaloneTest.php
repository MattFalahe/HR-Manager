<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\CorpStatusService;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\Ecosystem\PluginStatus;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PlayerService;
use HrManager\Services\RattingManagerService;
use HrManager\Services\SeatConnectorService;
use HrManager\Services\TierService;
use HrManager\Services\WalletAuditService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * HR without Manager Core, or without the plugins behind it.
 *
 * What nobody could be asked is not zero. A panel that showed it as zero
 * called every ratter a net giver, listed members as having paid nothing, and
 * said nothing was flagged where nothing had been checked. Directors decide
 * who to purge from these.
 */
class StandaloneTest extends TestCase
{
    private const CORP = 98000001;
    private const RATTER = 1001;
    private const MINER = 1002;

    /**
     * @param ?array<string, mixed> $wallet what Corp Wallet Manager answers by capability, null when it cannot be asked
     * @param bool                  $bills  whether Mining Manager is there
     */
    private function install(?array $wallet, bool $bills): CrossPluginDataService
    {
        $cross = new class ($wallet, $bills) extends CrossPluginDataService {
            public function __construct(private ?array $wallet, private bool $bills) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return $this->bills;
            }

            protected function callBridge(string $capabilityName, array $args): array
            {
                return $this->wallet === null
                    ? ['available' => false, 'reason' => 'manager_core_absent']
                    : ['available' => true, 'data' => $this->wallet[$capabilityName] ?? null];
            }
        };
        Container::bind(CrossPluginDataService::class, $cross);
        Container::bind(SeatConnectorService::class, new SeatConnectorService());
        Container::bind(CorpPresenceService::class, new class extends CorpPresenceService {
            public function __construct() {}

            public function departedIds(int $corporationId, ?array $among = null): array
            {
                return [];
            }
        });
        Container::bind(NameResolutionService::class, new class extends NameResolutionService {
            public function __construct() {}

            public function getCharacterNamesWithFallback(array $characterIds): array
            {
                return array_combine($characterIds, array_map(fn ($id) => 'Pilot ' . $id, $characterIds));
            }
        });

        return $cross;
    }

    /** @param array<int, ?float> $contributed member => what the last assessment had them paying in, null when it could not ask */
    private function corp(array $contributed, bool $miningManager = true): CorpStatusService
    {
        Rows::table('corporation_members', array_map(
            fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id],
            array_keys($contributed)
        ));
        Rows::table('hr_manager_member_assessments', array_map(fn (int $id, ?float $ever) => [
            'corporation_id' => self::CORP, 'character_id' => $id, 'lifetime_contribution' => $ever,
            'net_position_6mo' => $ever, 'total_ratting_income' => 0, 'active_months' => 2, 'total_mining_value' => 0,
        ], array_keys($contributed), $contributed));
        Rows::table('mining_taxes', [TaxComplianceTest::bill(80e6, 0, '2026-10-20', ['character_id' => self::MINER])]);
        if ($miningManager) {
            Rows::table('mining_ledger', [['character_id' => self::MINER, 'date' => '2026-10-14', 'total_value' => 800e6, 'deleted_at' => null]]);
        }

        return new class extends CorpStatusService {
            public function __construct() {}

            public function allianceTaxExemptChars(): array
            {
                return [];
            }
        };
    }

    private function call(object $service, string $method, ...$arguments)
    {
        $at = new \ReflectionMethod($service, $method);
        $at->setAccessible(true);

        return $at->invoke($service, ...$arguments);
    }

    public function test_without_the_wallet_nobody_is_listed_as_having_paid_nothing(): void
    {
        $this->install(null, true);
        $corp = $this->corp([self::RATTER => null, self::MINER => null]);

        $this->assertFalse($this->call($corp, 'walletFreeloaders', self::CORP)['available']);

        // The bills are Mining Manager's, which HR reads without Manager Core.
        $board = $this->call($corp, 'walletAnomalies', self::CORP);
        $this->assertSame([self::MINER], array_column($board['list'], 'character_id'));
        $this->assertSame(['VTX'], $board['list'][0]['flags']);
        $this->assertNull($board['list'][0]['net_position']);
        $this->assertSame([self::MINER], array_column($this->call($corp, 'untaxedEarners', self::CORP)['list'], 'character_id'));
    }

    public function test_only_who_could_be_asked_about_is_a_low_contributor(): void
    {
        $this->install(null, true);
        $corp = $this->corp([self::RATTER => 0.0, self::MINER => null]);

        $this->assertSame([self::RATTER], array_column($this->call($corp, 'walletFreeloaders', self::CORP)['list'], 'character_id'));
    }

    public function test_an_empty_board_is_not_shown_when_nothing_was_checked(): void
    {
        $this->install(null, false);
        $corp = $this->corp([self::RATTER => null, self::MINER => null]);

        foreach (['walletAnomalies', 'untaxedEarners', 'walletFreeloaders', 'walletCorpTotals'] as $card) {
            $this->assertFalse($this->call($corp, $card, self::CORP)['available'], $card);
        }

        // With the wallet and no bills there is something to check, so empty means nobody.
        $board = $this->call($this->corp([self::RATTER => 5e9]), 'walletAnomalies', self::CORP);
        $this->assertTrue($board['available']);
        $this->assertSame([], $board['list']);
    }

    /** @return array<string, mixed> */
    private function impact(): array
    {
        return $this->call(
            new PlayerService(new TierService()),
            'aggregateWalletSignals',
            collect([(object) ['character_id' => self::RATTER]]),
            self::CORP
        );
    }

    public function test_a_player_is_no_net_giver_for_want_of_an_answer(): void
    {
        $this->corp([self::RATTER => null]);

        // Not there, and there but with nothing to say.
        foreach ([null, []] as $wallet) {
            $this->install($wallet, false);
            $impact = $this->impact();
            $this->assertTrue($impact['available']);
            $this->assertSame(2, $impact['active_months']);
            $this->assertNull($impact['lifetime_contributed']);
            $this->assertNull($impact['net_position_6mo']);
            $this->assertNull($impact['is_net_positive']);
        }

        $this->install([
            'contribution.getLifetimeSummary' => ['lifetime_total_contributed' => 0, 'lifetime_total_withdrawn' => 0],
            'contribution.getNetPosition' => ['net_position' => -30e6],
        ], false);
        $impact = $this->impact();
        $this->assertSame(0.0, $impact['lifetime_contributed']);
        $this->assertSame(-30e6, $impact['net_position_6mo']);
        $this->assertFalse($impact['is_net_positive']);
    }

    public function test_the_audit_tells_no_bill_due_from_no_bills_to_read(): void
    {
        Rows::table('mining_taxes', []);
        foreach ([true, false] as $bills) {
            $cross = $this->install(null, $bills);
            $audit = new WalletAuditService($cross, new RattingManagerService($cross));
            $signals = $this->call($audit, 'buildAuditSignals', [], [], $cross->getTaxHistory(self::RATTER), []);

            $this->assertNull($signals['compliance_pct']);
            $this->assertSame($bills, $signals['tax_known']);
        }
    }

    public function test_miners_are_counted_from_seat_without_mining_manager(): void
    {
        $this->install(null, false);
        $corp = $this->corp([self::RATTER => null, self::MINER => null], false);
        Rows::table('character_minings', [
            ['character_id' => self::MINER, 'date' => '2026-10-10'],
            ['character_id' => self::MINER, 'date' => '2026-10-11'],
            ['character_id' => self::RATTER, 'date' => '2025-01-01'],
        ]);
        $miners = function () use ($corp) {
            $mix = $this->call($corp, 'roleDistribution', self::CORP);

            return [array_column($mix['roles'], 'count', 'key')['miner'], $mix['miners_from_seat']];
        };

        $this->assertSame([1, true], $miners());

        // Mining Manager knows unregistered members too, so where it is there it decides.
        Rows::table('mining_ledger', []);
        $this->assertSame([0, false], $miners());
    }

    public function test_a_page_names_the_plugin_that_is_missing(): void
    {
        $this->install(null, false);

        $this->assertStringContainsString('Manager Core', PluginStatus::missing('wallet-signals'));
        $this->assertStringContainsString('Manager Core', PluginStatus::missing('structure-compliance'));
        $this->assertNull(PluginStatus::missing('no-such-feature'));
    }
}
