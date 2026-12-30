<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\PlayerClassification;
use HrManager\Services\ClassifierService;
use HrManager\Services\CorpStatusService;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\HistoryEventService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * The wallet flags on a player: STL, NEG, TAX, VTX and SWD.
 *
 * Every answer below is shaped as Corp Wallet Manager sends it. Most of these
 * flags were wrong because HR read a name that was never in the answer, which
 * no error ever said.
 */
class WalletFlagsTest extends TestCase
{
    private const CORP = 2000;
    private const MAIN = 1001;
    private const ALT = 1002;
    private const ELSE = 1003;

    private const LATE = '2026-10-20';

    /** @param array<string, array<int, mixed>> $answers capability => character or corp id => answer */
    private function wallet(array $answers): CrossPluginDataService
    {
        return new class ($answers) extends CrossPluginDataService {
            public function __construct(private array $answers) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return true;
            }

            protected function callBridge(string $capabilityName, array $args): array
            {
                return ['available' => true, 'data' => $this->answers[$capabilityName][$args[0]] ?? null];
            }
        };
    }

    private static function net(float $in, float $out): array
    {
        return [
            'total_contributed' => $in, 'total_withdrawn' => $out,
            'net_position' => $in - $out, 'is_net_positive' => $in >= $out,
        ];
    }

    private static function lifetime(float $contributed, ?string $last): array
    {
        return ['lifetime_total_contributed' => $contributed, 'last_contribution_period' => $last];
    }

    private function classifier(array $answers, array $alliance = []): ClassifierService
    {
        Container::bind(CorpStatusService::class, new class ($alliance) extends CorpStatusService {
            public function __construct(private array $listed) {}

            public function allianceTaxExemptChars(): array
            {
                return array_fill_keys($this->listed, true);
            }
        });

        $classifier = (new \ReflectionClass(ClassifierService::class))->newInstanceWithoutConstructor();
        $this->set($classifier, 'crossPlugin', $this->wallet($answers));

        return $classifier;
    }

    private function set(object $on, string $property, $value): void
    {
        $at = new \ReflectionProperty(ClassifierService::class, $property);
        $at->setAccessible(true);
        $at->setValue($on, $value);
    }

    private function call(object $on, string $method, ...$args)
    {
        $at = new \ReflectionMethod($on, $method);
        $at->setAccessible(true);

        return $at->invoke($on, ...$args);
    }

    private function account(): \Illuminate\Support\Collection
    {
        return collect([self::MAIN, self::ALT])->map(fn (int $id) => (object) ['character_id' => $id]);
    }

    /** @return array{0: string, 1: array<int, string>} category and flags */
    private function classify(array $answers, string $from = PlayerClassification::CATEGORY_ACTIVE, array $alliance = []): array
    {
        [$category, $flags] = $this->call(
            $this->classifier($answers, $alliance), 'applyWalletSignals', 500, self::CORP, $this->account(), $from, 0
        );

        return [$category, array_keys($flags)];
    }

    /** @param array<int, array{0: float, 1: float}> $late character => what came due and what was paid of it */
    private function taxed(array $late, string $from = PlayerClassification::CATEGORY_ACTIVE, array $alliance = []): array
    {
        $bills = [];
        foreach ($late as $id => [$owed, $paid]) {
            $bills[] = TaxComplianceTest::bill($owed, $paid, self::LATE, ['character_id' => $id]);
        }
        Rows::table('mining_taxes', $bills);

        return $this->classify(['contribution.getCharacterTaxCompliance' => [self::MAIN => [], self::ALT => []]], $from, $alliance);
    }

    private const FINE = [PlayerClassification::CATEGORY_ACTIVE, []];

    // ---- STL

    public function test_stalled_goes_by_the_characters_that_paid_in_last(): void
    {
        $this->assertSame(
            [PlayerClassification::CATEGORY_AT_RISK, ['stalled']],
            $this->classify(['contribution.getLifetimeSummary' => [
                self::MAIN => self::lifetime(5, '2026-07'), self::ALT => self::lifetime(5, '2026-03'),
            ]])
        );
        $this->assertSame(self::FINE, $this->classify(['contribution.getLifetimeSummary' => [
            self::MAIN => self::lifetime(5, '2026-10'), self::ALT => self::lifetime(5, '2026-03'),
        ]]));
    }

    /** Somebody back since last week has had no time to pay in yet. */
    public function test_a_stall_is_counted_from_the_end_of_a_leave(): void
    {
        $answers = ['contribution.getLifetimeSummary' => [self::MAIN => self::lifetime(5, '2026-03'), self::ALT => self::lifetime(5, '2026-03')]];
        $flags = fn (string $back) => array_keys($this->call(
            $this->classifier($answers, []), 'applyWalletSignals', 500, self::CORP, $this->account(), PlayerClassification::CATEGORY_ACTIVE, 0, \Carbon\Carbon::parse($back)
        )[1]);
        $this->assertSame([], $flags('2026-11-01'));
        $this->assertSame(['stalled'], $flags('2026-07-01'), 'back for months and still nothing');
    }

    /** The wallet's month list covers a year, and a stall used to end with it. */
    public function test_stalled_for_two_years_is_still_stalled(): void
    {
        $this->assertSame(
            [PlayerClassification::CATEGORY_AT_RISK, ['stalled']],
            $this->classify([
                'contribution.getLifetimeSummary' => [self::MAIN => self::lifetime(5, '2024-10')],
                'contribution.getActivityGaps'    => [self::MAIN => ['last_active_period' => null, 'gaps' => []]],
            ])
        );
    }

    public function test_never_having_paid_in_is_not_stalled(): void
    {
        $this->assertSame(self::FINE, $this->classify(['contribution.getLifetimeSummary' => [
            self::MAIN => self::lifetime(0, null),
        ]]));
    }

    // ---- NEG

    public function test_negative_is_the_sum_of_the_account(): void
    {
        $small = ['contribution.getLifetimeSummary' => [self::MAIN => self::lifetime(100e6, '2026-11')]];

        // One character down, one further up: one human, who is up.
        $this->assertSame(self::FINE, $this->classify($small + ['contribution.getNetPosition' => [
            self::MAIN => self::net(100e6, 0), self::ALT => self::net(0, 90e6),
        ]]));
        // Two up and one far down used to count two against one and pass.
        $this->assertSame(
            [PlayerClassification::CATEGORY_AT_RISK, ['negative_contribution']],
            $this->classify($small + ['contribution.getNetPosition' => [
                self::MAIN => self::net(100e6, 0), self::ALT => self::net(0, 900e6),
            ]])
        );
    }

    public function test_somebody_who_has_paid_in_a_lot_is_not_a_taker(): void
    {
        $this->assertSame(self::FINE, $this->classify([
            'contribution.getLifetimeSummary' => [self::MAIN => self::lifetime(3.5e9, '2026-11')],
            'contribution.getNetPosition'     => [self::MAIN => self::net(3.5e9, 5.4e9)],
        ]));
    }

    // ---- TAX and VTX

    public function test_under_half_paid_is_the_tax_flag(): void
    {
        $this->assertSame([PlayerClassification::CATEGORY_AT_RISK, ['compliance_low']], $this->taxed([self::MAIN => [1000, 499]]));
        $this->assertSame(self::FINE, $this->taxed([self::MAIN => [1000, 500]]));
    }

    public function test_under_thirty_is_the_stronger_one_as_well(): void
    {
        $this->assertSame(
            [PlayerClassification::CATEGORY_INACTIVE, ['compliance_low', 'compliance_very_low']],
            $this->taxed([self::MAIN => [1000, 299]])
        );
    }

    public function test_the_account_pays_as_one(): void
    {
        // A small bill missed on an alt is not a member who does not pay.
        $this->assertSame(self::FINE, $this->taxed([self::MAIN => [1000, 1000], self::ALT => [10, 0]]));
        // A mining alt that never pays is, however well the main does.
        $this->assertSame(
            [PlayerClassification::CATEGORY_INACTIVE, ['compliance_low', 'compliance_very_low']],
            $this->taxed([self::MAIN => [10, 10], self::ALT => [1000, 0]])
        );
    }

    /** It never makes somebody worse than they are, and never dead weight. */
    public function test_somebody_already_gone_quiet_stays_where_they_are(): void
    {
        [$category] = $this->taxed([self::MAIN => [1000, 0]], PlayerClassification::CATEGORY_DEAD_WEIGHT);

        $this->assertSame(PlayerClassification::CATEGORY_DEAD_WEIGHT, $category);
    }

    public function test_an_account_on_the_alliance_tax_list_is_let_off(): void
    {
        $this->assertSame(self::FINE, $this->taxed([self::MAIN => [1000, 0]], PlayerClassification::CATEGORY_ACTIVE, [self::ALT]));
    }

    // ---- SWD

    private function silent(?array $attribution): bool
    {
        $classifier = $this->classifier(['wallet.getDirectorAttribution' => [self::CORP => $attribution]]);

        return $this->call($classifier, 'detectSilentWalletDirector', self::CORP, $this->account());
    }

    public function test_a_director_who_moved_corp_isk_is_not_silent(): void
    {
        $wrap = fn (array $directors) => ['corporation_id' => self::CORP, 'directors' => $directors, 'unattributable' => ['count' => 0], 'notes' => ''];

        $this->assertFalse($this->silent($wrap([['character_id' => self::ELSE], ['character_id' => self::ALT]])));
        $this->assertTrue($this->silent($wrap([['character_id' => self::ELSE]])));
        // Nobody to compare with, or an answer HR cannot read, is not knowing.
        $this->assertFalse($this->silent($wrap([])));
        $this->assertFalse($this->silent(['corporation_id' => self::CORP, 'people' => [['character_id' => self::ELSE]]]));
        $this->assertFalse($this->silent(null));
    }

    // ---- The player's history

    public function test_a_flag_is_put_on_the_history_once_when_it_starts(): void
    {
        $history = new class extends HistoryEventService {
            public array $said = [];

            public function __construct() {}

            public function record(string $eventType, array $payload, array $context = []): ?\HrManager\Models\MemberHistoryEvent
            {
                $this->said[] = $eventType;

                return null;
            }
        };
        $classifier = $this->classifier([]);
        $this->set($classifier, 'history', $history);
        Rows::table('hr_manager_member_history_events', []);
        $player = new class extends PlayerClassification {
            public $category = 'at_risk';
            public $tier_level = 0;
            public $days_inactive = 1;
            public $threshold_days = 30;
        };
        $flags = ['stalled' => true, 'negative_contribution' => true, 'compliance_low' => true];

        $this->call($classifier, 'emitWalletFlagEvents', 500, self::CORP, $player, $flags, ['stalled', 'compliance_low']);
        $this->assertSame(['hr.player.flagged_negative_contribution'], $history->said);

        $this->call($classifier, 'emitWalletFlagEvents', 500, self::CORP, $player, $flags, array_keys($flags));
        $this->assertCount(1, $history->said);
    }

    // ---- The figures on the profile

    public function test_a_member_is_ranked_over_three_months_of_contributors(): void
    {
        $wallet = $this->wallet(['contribution.getCorpMemberSummary' => [self::CORP => ['available' => true, 'members' => [
            ['character_id' => self::MAIN, 'lifetime_contribution' => 300.0],
            ['character_id' => self::ALT, 'lifetime_contribution' => 0.0],
            ['character_id' => self::ELSE, 'lifetime_contribution' => 100.0],
            ['character_id' => 1004, 'lifetime_contribution' => 200.0],
            ['character_id' => 1005, 'lifetime_contribution' => 400.0],
            ['character_id' => self::CORP, 'lifetime_contribution' => 9000.0],
        ]]]]);

        $this->assertSame(
            ['character_amount' => 300.0, 'percentile' => 50.0, 'corp_median' => 250.0, 'total_contributors' => 4],
            $wallet->getCharacterContributionPercentile(self::MAIN, self::CORP)['data']
        );
        $this->assertSame(0.0, $wallet->getCharacterContributionPercentile(self::ALT, self::CORP)['data']['percentile']);
        // Nobody to rank against is no rank, not last place.
        $this->assertNull($this->wallet([])->getCharacterContributionPercentile(self::MAIN, self::CORP)['data']);
    }

    public function test_categories_add_up_the_months_and_leave_withdrawals_out(): void
    {
        $wallet = $this->wallet(['contribution.getCharacterByCategory' => [self::MAIN => ['months' => 6, 'mm_available' => true, 'by_period' => [
            ['period' => '2026-10', 'ratting' => ['amount' => 10.0, 'count' => 1], 'tax_payment' => ['amount' => 60.0, 'count' => 1], 'industry' => ['amount' => 0.0, 'count' => 0], 'withdrawal' => ['amount' => 500.0, 'count' => 1]],
            ['period' => '2026-11', 'ratting' => ['amount' => 30.0, 'count' => 2], 'tax_payment' => ['amount' => 0.0, 'count' => 0], 'industry' => ['amount' => 0.0, 'count' => 0], 'withdrawal' => ['amount' => 0.0, 'count' => 0]],
        ]]]]);

        $this->assertSame(['categories' => [
            ['category' => 'tax_payment', 'amount' => 60.0, 'pct' => 60.0],
            ['category' => 'ratting', 'amount' => 40.0, 'pct' => 40.0],
        ]], $wallet->getCharacterCategoryBreakdown(self::MAIN, self::CORP)['data']);
    }

    public function test_withdrawals_are_found_behind_any_number_of_bounties(): void
    {
        $entries = array_fill(0, 40, ['date' => '2026-11-08', 'amount' => 5.0]);
        $entries[] = ['date' => '2026-10-01', 'amount' => -900.0];
        $wallet = $this->wallet(['contribution.getCharacterEntries' => [self::MAIN => ['entries' => $entries]]]);

        $this->assertCount(5, $wallet->getCharacterRecentEntries(self::MAIN, self::CORP)['data']['entries']);
        $this->assertSame(
            [['date' => '2026-10-01', 'amount' => -900.0]],
            $wallet->getCharacterRecentEntries(self::MAIN, self::CORP, 5, true)['data']['entries']
        );
    }

    /** What the bridge hands back, read the way callPluginBridge reads it. */
    private function read(CrossPluginDataService $service, $result, ?\Throwable $error = null): array
    {
        $at = new \ReflectionMethod(CrossPluginDataService::class, 'readAnswer');
        $at->setAccessible(true);

        return $at->invoke($service, 'corp-wallet-manager', 'contribution.getNetPosition', $result, $error);
    }

    public function testAPluginThatFailedIsNotAPluginWithNothingToSay(): void
    {
        $service = $this->wallet([]);

        $this->assertSame(['available' => true, 'data' => null], $this->read($service, null));
        $this->assertFalse($service->failedToAnswer('corp-wallet-manager'));

        // Manager Core hands back the same null, and keeps the error.
        $answer = $this->read($service, null, new \RuntimeException('Deadlock found'));
        $this->assertFalse($answer['available']);
        $this->assertSame('call_failed', $answer['reason']);
        $this->assertTrue($service->failedToAnswer('corp-wallet-manager'));
        $this->assertFalse($service->failedToAnswer('blueprint-manager'));

        $service->forgetFailures();
        $this->assertFalse($service->failedToAnswer('corp-wallet-manager'));
    }

    /** Pages read into the answer, and text or a number has nothing to read into. */
    public function testAnAnswerThatIsNoRecordCountsAsFailed(): void
    {
        foreach (['surprise', 7, true, false] as $odd) {
            $service = $this->wallet([]);
            $this->assertFalse($this->read($service, $odd)['available']);
            $this->assertTrue($service->failedToAnswer('corp-wallet-manager'));
        }

        $this->assertSame(['available' => true, 'data' => []], $this->read($this->wallet([]), []));
    }

    /** @return array{0: string, 1: array<int, string>} */
    private function kept(string $login, array $prior): array
    {
        [$category, $flags] = $this->call($this->classifier([]), 'keepWalletSignals', $login, $prior);

        return [$category, array_keys($flags)];
    }

    public function testAFailedNightKeepsWhatTheLastOneFound(): void
    {
        $this->assertSame(
            [PlayerClassification::CATEGORY_INACTIVE, ['stalled', 'compliance_low', 'compliance_very_low']],
            $this->kept(PlayerClassification::CATEGORY_ACTIVE, ['stalled', 'compliance_low', 'compliance_very_low'])
        );
        $this->assertSame(
            [PlayerClassification::CATEGORY_AT_RISK, ['compliance_low']],
            $this->kept(PlayerClassification::CATEGORY_ACTIVE, ['compliance_low'])
        );
        $this->assertSame(
            [PlayerClassification::CATEGORY_ACTIVE, ['stalled', 'loyalty_hold']],
            $this->kept(PlayerClassification::CATEGORY_ACTIVE, ['stalled', 'loyalty_hold'])
        );

        // Logins are HR's own and still count today.
        $this->assertSame(
            [PlayerClassification::CATEGORY_DEAD_WEIGHT, ['stalled']],
            $this->kept(PlayerClassification::CATEGORY_DEAD_WEIGHT, ['stalled', 'loyalty_hold'])
        );
        // Flags that aren't the wallet's are worked out again on every pass.
        $this->assertSame([PlayerClassification::CATEGORY_ACTIVE, []], $this->kept(PlayerClassification::CATEGORY_ACTIVE, ['dormant_alts']));
    }
}
