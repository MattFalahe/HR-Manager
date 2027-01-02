<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\MemberStatsService;
use HrManager\Services\RattingManagerService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** The corporation's own months: everybody in it, once, and kept for good. */
class CorpMonthsTest extends TestCase
{
    private const CORP = 98000001;
    private const MEMBER = 90000011;
    private const OUTSIDER = 90000021;
    private const ACCOUNT = 5;
    private const ORE = 45490;

    private MemberStatsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 12:00:00');
        Rows::table('hr_manager_corp_months', []);
        Rows::table('hr_manager_member_summaries', []);
        Rows::table('hr_manager_member_months', [
            ['corporation_id' => self::CORP, 'month' => '2026-12-01', 'user_id' => self::ACCOUNT, 'pve_isk' => 100.0, 'mined_m3' => 10.0, 'mined_isk' => 50.0],
        ]);
        Rows::table('refresh_tokens', [['character_id' => self::MEMBER, 'user_id' => self::ACCOUNT]]);
        Rows::table('market_prices', [['type_id' => self::ORE, 'average_price' => 3.0, 'adjusted_price' => 0]]);
        Rows::table('invTypes', [['typeID' => self::ORE, 'volume' => 10.0, 'groupID' => 1]]);
        $this->ratting([]);
        $this->service = new class extends MemberStatsService {
            public array $wallet = [];
            public array $refineries = [];

            protected function corporationMonths(int $corporationId, ?Carbon $from): array
            {
                return array_filter($this->wallet, fn ($m) => $from === null || $m >= $from->toDateString(), ARRAY_FILTER_USE_KEY);
            }

            protected function fetchRefineries(int $corporationId, ?Carbon $from): array
            {
                return array_values(array_filter($this->refineries, fn (object $row) => $from === null || $row->day >= $from->toDateString()));
            }
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array<string, float>>|null $months received by character and month, null without Ratting Manager */
    private function ratting(?array $months): void
    {
        $cross = new class ($months) extends CrossPluginDataService {
            public array $ledger = [];

            public function __construct(private ?array $months) {}

            public function miningDays(array $characterIds, ?\DateTimeInterface $from, ?\DateTimeInterface $until): array
            {
                return $this->ledger;
            }

            protected function callPluginBridge(string $plugin, string $capabilityName, array $args): array
            {
                if ($this->months === null) {
                    return ['available' => false, 'reason' => 'plugin_absent'];
                }
                $people = [];
                foreach ($this->months as $id => $received) {
                    $people[$id] = $capabilityName === 'ratting.getCorpRatters'
                        ? ['received' => array_sum($received)]
                        : ['covered' => true, 'months' => array_map(fn ($isk) => ['received' => $isk, 'corp_tax' => 0.0, 'systems' => []], $received)];
                }

                return ['available' => true, 'data' => ['ready' => true, 'tracked' => true, 'characters' => $people]];
            }
        };
        Container::bind(CrossPluginDataService::class, $cross);
        Container::bind(RattingManagerService::class, new RattingManagerService($cross));
    }

    private function mined(int $character, string $day, float $quantity): object
    {
        return (object) ['character_id' => $character, 'day' => $day, 'type_id' => self::ORE, 'quantity' => $quantity];
    }

    private function month(string $month): array
    {
        return array_column(Rows::all('hr_manager_corp_months'), null, 'month')[$month . '-01'];
    }

    /** @return array{0: float, 1: float, 2: float} */
    private function figures(string $month): array
    {
        $row = $this->month($month);

        return [(float) $row['pve_isk'], (float) $row['mined_m3'], (float) $row['mined_isk']];
    }

    public function test_people_not_signed_in_to_seat_count_and_members_count_once(): void
    {
        $this->ratting([self::MEMBER => ['2026-12' => 100.0], self::OUTSIDER => ['2026-12' => 900.0]]);
        $this->service->refineries = [$this->mined(self::MEMBER, '2026-12-03', 1), $this->mined(self::OUTSIDER, '2026-12-04', 20)];
        $this->service->buildCorporation(self::CORP);

        $this->assertSame([1000.0, 210.0, 110.0], $this->figures('2026-12'));
        $this->assertSame(1, (int) $this->month('2026-12')['active_members']);
    }

    public function test_refineries_count_without_any_other_plugin(): void
    {
        $this->ratting(null);
        $this->service->refineries = [$this->mined(self::OUTSIDER, '2026-12-04', 20)];
        $this->service->buildCorporation(self::CORP);

        $this->assertSame([100.0, 210.0, 110.0], $this->figures('2026-12'));
    }

    public function test_mining_managers_price_goes_before_todays(): void
    {
        app(CrossPluginDataService::class)->ledger = [(object) ['character_id' => self::OUTSIDER, 'day' => '2026-12-04', 'solar_system_id' => 1, 'type_id' => self::ORE, 'quantity' => 20, 'value' => 500.0]];
        $this->service->refineries = [$this->mined(self::OUTSIDER, '2026-12-04', 20)];
        $this->service->buildCorporation(self::CORP);

        $this->assertSame(550.0, $this->figures('2026-12')[2]);
    }

    /** What they did stays in their own months, so the corporation's must not add it again. */
    public function test_somebody_whose_account_is_deleted_in_seat_still_counts_once(): void
    {
        $this->ratting([self::MEMBER => ['2026-12' => 100.0]]);
        Rows::table('hr_manager_member_summaries', [['user_id' => self::ACCOUNT, 'counted_history' => ['characters' => [self::MEMBER], 'corporations' => [self::CORP]]]]);
        Rows::table('refresh_tokens', []);
        $this->service->buildCorporation(self::CORP);

        $this->assertSame(100.0, $this->figures('2026-12')[0]);
    }

    /** Dropped for half a year: what was open at the last pass is finished by now. */
    public function test_months_that_finished_since_the_last_pass_only_go_up(): void
    {
        $month = fn (int $kills, float $in) => ['kills' => $kills, 'losses' => 0, 'isk_in' => $in, 'isk_out' => 0.0, 'pve_isk' => 0.0, 'mined_m3' => 0.0,
            'mined_isk' => 0.0, 'active_members' => 0, 'details' => ['income' => $in > 0 ? ['bounty_prizes' => $in] : [], 'spending' => []]];
        $this->service->wallet = ['2026-11-01' => $month(5, 100.0), '2026-12-01' => $month(3, 50.0)];
        $this->service->buildCorporation(self::CORP);

        Carbon::setTestNow('2027-06-20 12:00:00');
        $this->service->wallet = ['2026-12-01' => $month(4, 20.0), '2027-01-01' => $month(1, 10.0), '2027-06-01' => $month(2, 10.0)];
        $this->service->buildCorporation(self::CORP);

        $this->assertSame([5, 4, 1, 2], array_map(fn ($m) => (int) $this->month($m)['kills'], ['2026-11', '2026-12', '2027-01', '2027-06']));
        $this->assertSame([100.0, 50.0], array_map(fn ($m) => (float) $this->month($m)['isk_in'], ['2026-11', '2026-12']));
    }

    /** Signing in brings an account's own past, which is the same ratting. */
    public function test_somebody_who_signs_in_later_is_not_counted_twice(): void
    {
        $this->ratting([self::OUTSIDER => ['2026-06' => 900.0]]);
        $this->service->buildCorporation(self::CORP);
        $this->assertSame(900.0, $this->figures('2026-06')[0]);

        Carbon::setTestNow('2027-01-10 12:00:00');
        Rows::table('refresh_tokens', array_merge(Rows::all('refresh_tokens'), [['character_id' => self::OUTSIDER, 'user_id' => 9]]));
        Rows::table('hr_manager_member_months', array_merge(Rows::all('hr_manager_member_months'), [
            ['corporation_id' => self::CORP, 'month' => '2026-06-01', 'user_id' => 9, 'pve_isk' => 900.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0],
        ]));
        $this->service->buildCorporation(self::CORP);

        $this->assertSame(900.0, $this->figures('2026-06')[0]);
    }

    public function test_a_year_stays_whole_when_seat_and_the_plugins_forget_it(): void
    {
        $year = [];
        foreach (range(1, 12) as $m) {
            $month = sprintf('2026-%02d', $m);
            $year[$month] = 100.0 * $m;
            $this->service->wallet[$month . '-01'] = ['kills' => $m, 'losses' => 1, 'isk_in' => 10.0 * $m, 'isk_out' => 1.0, 'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0,
                'active_members' => 0, 'details' => ['income' => ['bounty_prizes' => 10.0 * $m], 'spending' => ['office_rental_fee' => 1.0]]];
        }
        $this->ratting([self::OUTSIDER => $year]);
        $this->service->buildCorporation(self::CORP);
        // December is finished at the end of February.
        Carbon::setTestNow('2027-03-05 12:00:00');
        $this->service->buildCorporation(self::CORP);
        $whole = array_map(fn (array $row) => array_diff_key($row, ['computed_at' => 1, 'updated_at' => 1, 'created_at' => 1]), Rows::all('hr_manager_corp_months'));

        // All of it gone, and somebody asking for a full recount on top.
        Carbon::setTestNow('2029-06-05 12:00:00');
        $this->service->wallet = [];
        $this->ratting(null);
        $this->service->buildCorporation(self::CORP);
        $this->service->buildCorporation(self::CORP, true);

        $now = array_map(fn (array $row) => array_diff_key($row, ['computed_at' => 1, 'updated_at' => 1, 'created_at' => 1]), Rows::all('hr_manager_corp_months'));
        $byMonth = fn (array $rows) => array_filter(array_column($rows, null, 'month'), fn ($m) => str_starts_with($m, '2026'), ARRAY_FILTER_USE_KEY);
        $this->assertCount(12, $byMonth($now));
        $this->assertEquals($byMonth($whole), $byMonth($now));
        $this->assertSame([78, 780.0, 7900.0], [array_sum(array_column($now, 'kills')), (float) array_sum(array_column($now, 'isk_in')), (float) array_sum(array_column($now, 'pve_isk'))]);
    }

    /** One pass without an answer must not empty the months still open. */
    public function test_ratting_manager_not_answering_once_forgets_nobody(): void
    {
        $this->ratting([self::OUTSIDER => ['2026-12' => 900.0]]);
        $this->service->buildCorporation(self::CORP);
        $this->ratting(null);
        $this->service->refineries = [$this->mined(self::OUTSIDER, '2026-12-04', 20)];
        $this->service->buildCorporation(self::CORP);

        $this->assertSame([1000.0, 210.0, 110.0], $this->figures('2026-12'));
    }
}
