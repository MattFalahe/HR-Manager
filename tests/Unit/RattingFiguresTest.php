<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\ClassifierService;
use HrManager\Services\CorpStatusService;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\PlayerActivityService;
use HrManager\Services\RattingManagerService;
use HrManager\Services\WalletAuditService;
use HrManager\Tests\Fake\Cache;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * What a member got from ratting and what the corp took of it, with each mix
 * of Ratting Manager and Corp Wallet Manager installed.
 *
 * Panels of one page used to work these out on their own and disagree, and a
 * member who only rats read as never having paid the corp anything.
 */
class RattingFiguresTest extends TestCase
{
    private const CORP = 98000001;
    private const PILOT = 90000001;
    private const ALT = 90000002;

    protected function setUp(): void
    {
        parent::setUp();

        // Ten months of cut, and what the pilot's own wallet got over the last two.
        $corp = [];
        foreach (range(0, 9) as $back) {
            $date = Carbon::now()->startOfMonth()->subMonths($back)->addDay()->toDateTimeString();
            $corp[] = self::paid(self::PILOT, 'bounty_prizes', 10e6, $date);
            $corp[] = self::paid(self::PILOT, 'ess_escrow_transfer', 5e6, $date);
        }
        $corp[] = self::paid(self::PILOT, 'agent_mission_reward', 2e6, Carbon::now()->startOfMonth()->toDateTimeString());
        $corp[] = self::paid(self::PILOT, 'player_donation', 900e6, Carbon::now()->startOfMonth()->toDateTimeString());
        Rows::table('corporation_wallet_journals', $corp);

        $recent = Carbon::now()->subDays(3)->toDateTimeString();
        Rows::table('character_wallet_journals', [
            ['character_id' => self::PILOT, 'ref_type' => 'bounty_prizes', 'amount' => 200e6, 'date' => $recent],
            ['character_id' => self::PILOT, 'ref_type' => 'ess_escrow_transfer', 'amount' => 100e6, 'date' => $recent],
            ['character_id' => self::PILOT, 'ref_type' => 'agent_mission_reward', 'amount' => 40e6, 'date' => $recent],
            ['character_id' => self::PILOT, 'ref_type' => 'player_donation', 'amount' => 7e9, 'date' => $recent],
            ['character_id' => self::PILOT, 'ref_type' => 'bounty_prizes', 'amount' => 9e9, 'date' => Carbon::now()->subMonths(8)->toDateTimeString()],
        ]);
        Rows::table('refresh_tokens', []);
        Rows::table('mining_ledger_monthly_summaries', [
            ['character_id' => self::PILOT, 'month' => Carbon::now()->startOfMonth()->toDateString(), 'total_value' => 60e6, 'total_tax' => 6e6],
        ]);
        Rows::table('mining_ledger', [['character_id' => self::PILOT, 'date' => Carbon::now()->startOfMonth()->toDateString(), 'total_value' => 60e6, 'deleted_at' => null]]);
        Rows::table('mining_taxes', []);
    }

    private static function paid(int $pilot, string $type, float $amount, string $date): array
    {
        return ['corporation_id' => self::CORP, 'second_party_id' => $pilot, 'ref_type' => $type, 'amount' => $amount, 'date' => $date];
    }

    /**
     * @param array<string, mixed>|null $wallet Corp Wallet Manager's answers by capability, null without it
     * @param array<int, array>|null    $rm     Ratting Manager's characters, null without it
     */
    private function plugins(?array $wallet = null, ?array $rm = null): CrossPluginDataService
    {
        $cross = new class ($wallet, $rm) extends CrossPluginDataService {
            public function __construct(private ?array $wallet, private ?array $rm) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return $pluginName === 'mining-manager' || ($pluginName === 'corp-wallet-manager' && $this->wallet !== null);
            }

            protected function callBridge(string $capabilityName, array $args): array
            {
                return array_key_exists($capabilityName, $this->wallet ?? [])
                    ? ['available' => true, 'data' => $this->wallet[$capabilityName]]
                    : ['available' => false, 'reason' => 'capability_not_registered'];
            }

            public function getRattingManagerCharacters(array $characterIds, ?int $corporationId, int $months = 6): array
            {
                return $this->rm === null
                    ? ['available' => false]
                    : ['available' => true, 'data' => ['ready' => true, 'characters' => $this->rm]];
            }
        };
        // A different install, so nothing the last one read.
        Cache::reset();
        Container::bind(CrossPluginDataService::class, $cross);
        Container::bind(RattingManagerService::class, new RattingManagerService($cross));

        return $cross;
    }

    /** What Corp Wallet Manager stored: 30M of mining tax two months ago, and the ratting given by month. */
    private static function stored(array $ratting = [], float $withdrawn = 0.0): array
    {
        $taxed = Carbon::now()->startOfMonth()->subMonths(2)->format('Y-m');
        $periods = [];
        foreach ($ratting + [$taxed => 0.0] as $month => $amount) {
            $periods[] = [
                'period'      => $month,
                'ratting'     => ['amount' => $amount, 'count' => 1],
                'mission'     => ['amount' => 0.0, 'count' => 0],
                'tax_payment' => ['amount' => $month === $taxed ? 30e6 : 0.0, 'count' => 1],
                'withdrawal'  => ['amount' => $month === $taxed ? $withdrawn : 0.0, 'count' => 1],
            ];
        }
        $in = 30e6 + array_sum($ratting);

        return [
            'contribution.getCharacterByCategory' => ['mm_available' => true, 'by_period' => $periods],
            'contribution.getLifetimeSummary'     => [
                'lifetime_total_contributed' => $in, 'lifetime_total_withdrawn' => $withdrawn, 'months_active' => 1,
                'first_contribution_period' => $taxed, 'last_contribution_period' => $taxed,
            ],
            'contribution.getNetPosition'    => ['total_contributed' => $in, 'total_withdrawn' => $withdrawn, 'net_position' => $in - $withdrawn, 'is_net_positive' => $in >= $withdrawn],
            'contribution.getCharacterTrend' => ['slope' => -1.0, 'recent_vs_prior_pct' => null, 'series' => []],
            'contribution.getActivityGaps'   => ['gaps' => [], 'months_with_activity' => 1],
        ];
    }

    private static function covered(float $bounty, float $ess, float $cut): array
    {
        return ['covered' => true, 'received' => $bounty + $ess, 'bounty' => $bounty, 'ess' => $ess, 'corp_tax' => $cut, 'last_tick' => '2026-11-05 10:00:00'];
    }

    private function paidBy(int $character, int $months = 6): array
    {
        return Container::get(RattingManagerService::class)->paidToCorp([$character], self::CORP, $months)[$character];
    }

    // ---- The corp's cut

    public function test_the_cut_is_the_same_with_and_without_corp_wallet_manager(): void
    {
        $this->plugins();
        $alone = $this->paidBy(self::PILOT);

        $this->assertSame([90e6, 2e6, 92e6], [$alone['ratting'], $alone['missions'], $alone['total']]);

        // An older one has no such answer, so the corp wallet is read as without it.
        $this->plugins(self::stored());
        $this->assertSame($alone, $this->paidBy(self::PILOT));

        $read = $this->plugins()->getCorpRattingPaid(self::CORP);
        Rows::table('corporation_wallet_journals', []);
        $this->plugins(['ratting.getCorpMonthly' => ['corporation_id' => self::CORP, 'months' => 0, 'characters' => $read]]);
        $this->assertSame($alone, $this->paidBy(self::PILOT));
    }

    public function test_ratting_manager_has_the_last_word_on_whoever_it_covers(): void
    {
        $this->plugins(self::stored(), [self::PILOT => self::covered(210e6, 95e6, 91e6), self::ALT => ['covered' => false]]);

        // Missions are not its to count and still come from the corp wallet.
        $this->assertSame([91e6, 2e6], [$this->paidBy(self::PILOT)['ratting'], $this->paidBy(self::PILOT)['missions']]);
        $this->assertSame(['ratting' => 0.0, 'missions' => 0.0, 'total' => 0.0, 'last' => null], $this->paidBy(self::ALT));
    }

    // ---- What they got

    public function test_received_is_the_pilots_own_wallet_with_ess(): void
    {
        $this->plugins();
        $got = Container::get(RattingManagerService::class)->received([self::PILOT], self::CORP)[self::PILOT];

        $this->assertSame([300e6, 200e6, 100e6, 40e6, false], [$got['ratting'], $got['bounty'], $got['ess'], $got['missions'], $got['from_rm']]);
    }

    public function test_a_ratter_whose_wallet_cannot_be_read_is_not_known_rather_than_nothing(): void
    {
        Rows::table('character_wallet_journals', []);
        $this->plugins();
        $received = Container::get(RattingManagerService::class)->received([self::PILOT, self::ALT], self::CORP);

        $this->assertNull($received[self::PILOT]['ratting']);
        $this->assertSame(0.0, $received[self::ALT]['ratting']);

        // Ratting Manager works it out from the cut.
        $this->plugins(null, [self::PILOT => self::covered(210e6, 95e6, 91e6)]);
        $received = Container::get(RattingManagerService::class)->received([self::PILOT], self::CORP);
        $this->assertSame(305e6, $received[self::PILOT]['ratting']);
    }

    // ---- The panels

    /** @return array<string, array{0: ?array, 1: ?array}> */
    public static function installs(): array
    {
        $rm = [self::PILOT => self::covered(210e6, 95e6, 91e6)];

        return [
            'neither'            => [null, null],
            'corp wallet'        => [self::stored(), null],
            'ratting'            => [null, $rm],
            'both'               => [self::stored(), $rm],
        ];
    }

    /** @dataProvider installs */
    public function test_every_panel_shows_one_figure(?array $wallet, ?array $rm): void
    {
        $cross = $this->plugins($wallet, $rm);
        $audit = (new WalletAuditService($cross, new RattingManagerService($cross)))->snapshot(self::PILOT, self::CORP);
        $activity = (new PlayerActivityService())->forCharacters([self::PILOT], self::CORP, 6);
        $income = $audit['income_profile'];
        $cut = $this->paidBy(self::PILOT);

        $this->assertTrue($audit['available']);
        $this->assertSame($activity['ratting_isk'], $income['ratting_received_6mo']);
        $this->assertSame($activity['mission_isk'], $income['missions_6mo']);
        $this->assertSame($cut['total'], $income['corp_cut_6mo']);
        $this->assertSame($cut['ratting'], $activity['ratting_corp_tax_isk']);
        if ($wallet !== null) {
            $this->assertSame($cut['ratting'], array_column($income['categories'], 'amount', 'category')['ratting']);
        }

        // Six months of what they made, and nothing of what they paid in.
        $this->assertSame(($rm === null ? 300e6 : 305e6) + 40e6 + 60e6, $income['combined_income']);
    }

    public function test_the_audit_splits_what_they_got_and_the_cut_by_month(): void
    {
        $cross = $this->plugins(self::stored());
        $audit = new WalletAuditService($cross, new RattingManagerService($cross));
        $detail = $audit->snapshot(self::PILOT, self::CORP)['ratting_detail'];

        $this->assertSame(['bounties', 'ess', 'missions'], array_column($detail['sources'], 'key'));
        $this->assertSame(100.0, round(array_sum(array_column($detail['sources'], 'pct')), 6));
        $this->assertSame([15e6, 15e6, 15e6, 15e6, 15e6, 17e6], array_column($detail['series'], 'amount'));
        $this->assertSame(Carbon::now()->format('Y-m'), end($detail['series'])['month']);

        Rows::table('character_wallet_journals', []);
        $this->assertNull($audit->snapshot(self::PILOT, self::CORP)['income_profile']['combined_income']);
        // Somebody with nothing anywhere has no ratting to show.
        $this->assertSame(['sources' => [], 'series' => []], $audit->snapshot(self::ALT, self::CORP)['ratting_detail']);
    }

    // ---- What Corp Wallet Manager missed

    public function test_ratting_it_missed_counts_as_paid_in(): void
    {
        $cross = $this->plugins(self::stored([], 100e6));
        $now = Carbon::now()->format('Y-m');

        // 30M of mining tax, and 152M of ratting and missions over ten months.
        $life = $cross->getCharacterLifetimeSummary(self::PILOT, self::CORP)['data'];
        $this->assertSame(182e6, $life['lifetime_total_contributed']);
        $this->assertSame(100e6, $life['lifetime_total_withdrawn']);
        $this->assertSame([10, $now], [$life['months_active'], $life['last_contribution_period']]);

        $net = $cross->getCharacterNetPosition(self::PILOT, self::CORP, 6)['data'];
        $this->assertSame([122e6, 22e6, true], [$net['total_contributed'], $net['net_position'], $net['is_net_positive']]);

        $gaps = $cross->getCharacterActivityGaps(self::PILOT, self::CORP, 12)['data'];
        $this->assertSame([10, 2, 2, $now], [$gaps['months_with_activity'], $gaps['gap_count'], $gaps['longest_gap_months'], $gaps['last_active_period']]);

        $trend = $cross->getCharacterContributionTrend(self::PILOT, self::CORP, 6)['data'];
        $this->assertSame([17e6, 15e6, 45e6, 15e6, 15e6, 15e6], array_column($trend['series'], 'amount'));
        $this->assertEqualsWithDelta(77 / 45 - 1, $trend['recent_vs_prior_pct'], 1e-9);
        $this->assertEqualsWithDelta(20e6 / 17.5, $trend['slope'], 1);
    }

    public function test_what_it_did_count_is_not_counted_twice(): void
    {
        $months = [];
        foreach (range(0, 9) as $back) {
            $months[Carbon::now()->startOfMonth()->subMonths($back)->format('Y-m')] = $back === 0 ? 17e6 : 15e6;
        }
        // One month SeAT has since dropped from the wallet, counted at the time.
        $months['2025-01'] = 80e6;
        $stored = self::stored($months);
        $cross = $this->plugins($stored);

        $this->assertSame($stored['contribution.getLifetimeSummary'], $cross->getCharacterLifetimeSummary(self::PILOT, self::CORP)['data']);
        $this->assertSame($stored['contribution.getNetPosition'], $cross->getCharacterNetPosition(self::PILOT, self::CORP)['data']);
        $this->assertSame($stored['contribution.getCharacterTrend'], $cross->getCharacterContributionTrend(self::PILOT, self::CORP)['data']);
        $this->assertSame($stored['contribution.getActivityGaps'], $cross->getCharacterActivityGaps(self::PILOT, self::CORP)['data']);
    }

    public function test_the_corp_roll_up_has_the_ratters_it_never_heard_of(): void
    {
        $cross = $this->plugins(['contribution.getCorpMemberSummary' => ['available' => true, 'members' => [
            ['character_id' => self::ALT, 'lifetime_contribution' => 50e6, 'ratting_income' => 0.0, 'net_position' => 50e6, 'active_months' => 2],
        ]]]);
        $members = array_column($cross->getCorpMemberFinancials(self::CORP, 3)['data']['members'], null, 'character_id');

        $this->assertSame(50e6, $members[self::ALT]['lifetime_contribution']);
        $this->assertSame([47e6, 47e6, 47e6, 3], [
            $members[self::PILOT]['lifetime_contribution'], $members[self::PILOT]['ratting_income'],
            $members[self::PILOT]['net_position'], $members[self::PILOT]['active_months'],
        ]);
        $this->assertSame(50.0, $cross->getCharacterContributionPercentile(self::ALT, self::CORP)['data']['percentile']);
        $this->assertSame(152e6, array_column($cross->getCorpMemberFinancials(self::CORP)['data']['members'], null, 'character_id')[self::PILOT]['lifetime_contribution']);
    }

    /** Took 100M out, paid 122M in, and 92M of that is ratting the wallet plugin missed. */
    public function test_somebody_who_only_rats_is_not_flagged_for_it(): void
    {
        Container::bind(CorpStatusService::class, new class extends CorpStatusService {
            public function __construct() {}

            public function allianceTaxExemptChars(): array
            {
                return [];
            }
        });
        $classifier = (new \ReflectionClass(ClassifierService::class))->newInstanceWithoutConstructor();
        $signals = new \ReflectionMethod($classifier, 'applyWalletSignals');
        $signals->setAccessible(true);
        $flags = function (CrossPluginDataService $cross) use ($classifier, $signals): array {
            $at = new \ReflectionProperty(ClassifierService::class, 'crossPlugin');
            $at->setAccessible(true);
            $at->setValue($classifier, $cross);
            $account = collect([(object) ['character_id' => self::PILOT]]);

            return array_keys($signals->invoke($classifier, 500, self::CORP, $account, 'active', 0)[1]);
        };

        $this->assertSame([], $flags($this->plugins(self::stored([], 100e6))));

        Rows::table('corporation_wallet_journals', []);
        $this->assertContains('negative_contribution', $flags($this->plugins(self::stored([], 100e6))));
    }
}
