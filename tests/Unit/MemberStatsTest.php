<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CorpStintService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\MemberStatsService;
use HrManager\Support\Figures;
use HrManager\Tests\TestCase;

/**
 * The figures on My Corp and above a survey.
 *
 * Every number a member sees about their own year comes through these, so a
 * kill counted twice or a month's ratting put in the wrong corporation is a
 * wrong number on somebody's page with nothing to show it.
 */
class MemberStatsTest extends TestCase
{
    private const CORP = 144534752;
    private const OTHER = 98000001;
    private const NPC = 1000169;

    private function history(int $characterId, array $joins): array
    {
        $rows = [];
        foreach ($joins as $i => [$date, $corp]) {
            $rows[] = (object) ['character_id' => $characterId, 'start_date' => $date, 'corporation_id' => $corp, 'record_id' => 100 + $i];
        }

        return $rows;
    }

    public function test_a_stint_runs_from_one_join_to_the_next(): void
    {
        $stints = CorpStintService::build($this->history(1, [
            ['2020-01-01 10:00:00', self::NPC],
            ['2024-03-05 18:00:00', self::CORP],
            ['2025-06-01 12:00:00', self::OTHER],
        ]));

        $this->assertCount(3, $stints[1]);
        $this->assertSame(self::CORP, $stints[1][1]['corporation_id']);
        $this->assertSame('2025-06-01 12:00:00', $stints[1][1]['end']->toDateTimeString());
        $this->assertSame(self::NPC, $stints[1][1]['previous']);
        $this->assertSame(self::OTHER, $stints[1][1]['next']);
        $this->assertNull($stints[1][2]['end']);
    }

    public function test_history_rows_in_any_order_come_out_oldest_first(): void
    {
        $rows = array_reverse($this->history(1, [['2020-01-01 10:00:00', self::NPC], ['2024-03-05 18:00:00', self::CORP]]));

        $this->assertSame(self::CORP, CorpStintService::build($rows)[1][1]['corporation_id']);
    }

    public function test_the_day_somebody_moves_counts_for_the_corporation_they_joined(): void
    {
        $stints = CorpStintService::build($this->history(1, [
            ['2020-01-01 10:00:00', self::NPC],
            ['2024-03-05 18:00:00', self::CORP],
        ]))[1];

        $this->assertSame(self::NPC, CorpStintService::corpOn($stints, '2024-03-04'));
        $this->assertSame(self::CORP, CorpStintService::corpOn($stints, '2024-03-05'));
        $this->assertNull(CorpStintService::corpOn($stints, '2019-12-31'));
    }

    public function test_an_alt_joining_while_the_main_is_in_adds_no_days(): void
    {
        $stints = CorpStintService::build(array_merge(
            $this->history(1, [['2026-01-01 00:00:00', self::CORP]]),
            $this->history(2, [['2026-03-01 00:00:00', self::CORP], ['2026-04-01 00:00:00', self::OTHER]])
        ));

        $presence = CorpStintService::presence($stints, self::CORP);

        $this->assertCount(1, $presence);
        $this->assertNull($presence[0]['end']);
        // 1 January to the fixed test clock, 8 November 12:00.
        $this->assertSame(311, CorpStintService::daysIn($presence));
    }

    public function test_a_gap_is_only_a_gap_when_no_character_was_in(): void
    {
        $stints = CorpStintService::build(array_merge(
            $this->history(1, [['2025-01-01 00:00:00', self::CORP], ['2025-02-01 00:00:00', self::OTHER]]),
            $this->history(2, [['2025-03-01 00:00:00', self::CORP], ['2025-03-11 00:00:00', self::OTHER]])
        ));

        $presence = CorpStintService::presence($stints, self::CORP);

        $this->assertCount(2, $presence);
        $this->assertSame(41, CorpStintService::daysIn($presence));
        $this->assertSame(10, CorpStintService::daysIn($presence, Carbon::parse('2025-02-15'), Carbon::parse('2025-12-31')));
    }

    private function kill(int $killmail, int $corp, string $at, array $extra = []): object
    {
        return (object) array_merge([
            'killmail_id' => $killmail, 'corporation_id' => $corp, 'final_blow' => false, 'killmail_time' => $at,
            'solar_system_id' => 30000142, 'victim_ship_type_id' => 587, 'victim_corporation_id' => self::OTHER,
        ], $extra);
    }

    private function assemble(array $kills = [], array $losses = [], array $pve = [], array $mining = [], array $stints = [], array $prices = [], array $volumes = [], array $capsules = [], array $ratting = [], array $cut = []): array
    {
        $out = [];
        foreach (MemberStatsService::assemble($kills, $losses, $pve, $mining, $stints, [self::CORP], $prices, $volumes, $capsules, $ratting, $cut) as $m) {
            $out[$m['corporation_id'] . '|' . $m['month']] = $m;
        }

        return $out;
    }

    public function test_two_of_the_accounts_characters_on_one_killmail_are_one_kill(): void
    {
        $months = $this->assemble([
            $this->kill(9001, self::CORP, '2026-05-02 20:00:00'),
            $this->kill(9001, self::CORP, '2026-05-02 20:00:00', ['final_blow' => true]),
            $this->kill(9002, self::CORP, '2026-05-20 21:00:00'),
        ]);

        $may = $months[self::CORP . '|2026-05-01'];
        $this->assertSame(2, $may['kills']);
        $this->assertSame(1, $may['final_blows']);
        $this->assertSame('2026-05-02 20:00:00', $may['details']['first_kill_at']);
    }

    public function test_a_kill_on_somebody_of_the_same_corporation_is_not_a_kill(): void
    {
        $months = $this->assemble([$this->kill(9001, self::CORP, '2026-05-02 20:00:00', ['victim_corporation_id' => self::CORP])]);

        $this->assertSame([], $months);
    }

    public function test_activity_in_a_corporation_hr_does_not_look_after_gets_no_row(): void
    {
        $months = $this->assemble([$this->kill(9001, self::OTHER, '2026-05-02 20:00:00')]);

        $this->assertSame([], $months);
    }

    public function test_the_biggest_kill_is_the_dearest_hull_and_never_a_pod(): void
    {
        $months = $this->assemble(
            [
                $this->kill(1, self::CORP, '2026-05-01 10:00:00', ['victim_ship_type_id' => 670]),
                $this->kill(2, self::CORP, '2026-05-02 10:00:00', ['victim_ship_type_id' => 587]),
                $this->kill(3, self::CORP, '2026-05-03 10:00:00', ['victim_ship_type_id' => 24690]),
            ],
            [],
            [],
            [],
            [],
            [670 => 900000000.0, 587 => 400000.0, 24690 => 180000000.0],
            [],
            [670 => 0]
        );

        $this->assertSame(24690, $months[self::CORP . '|2026-05-01']['details']['biggest_kill']['type_id']);
    }

    public function test_pve_and_mining_go_to_the_corporation_the_character_was_in_that_day(): void
    {
        $stints = CorpStintService::build($this->history(7, [
            ['2026-01-01 00:00:00', self::OTHER],
            ['2026-03-10 18:00:00', self::CORP],
        ]));

        $months = $this->assemble(
            [],
            [],
            [
                (object) ['character_id' => 7, 'day' => '2026-03-09', 'system_id' => 30002053, 'total' => 50000000.0],
                (object) ['character_id' => 7, 'day' => '2026-03-10', 'system_id' => 30002053, 'total' => 30000000.0],
                (object) ['character_id' => 7, 'day' => '2026-03-11', 'system_id' => 30002054, 'total' => 20000000.0],
                // An ESS payout that went the other way is not income.
                (object) ['character_id' => 7, 'day' => '2026-03-12', 'system_id' => null, 'total' => -5000000.0],
            ],
            [
                (object) ['character_id' => 7, 'day' => '2026-03-08', 'solar_system_id' => 30002053, 'type_id' => 1230, 'quantity' => 1000],
                (object) ['character_id' => 7, 'day' => '2026-03-15', 'solar_system_id' => 30002053, 'type_id' => 1230, 'quantity' => 10000],
            ],
            $stints,
            [1230 => 20.0],
            [1230 => 0.1]
        );

        $march = $months[self::CORP . '|2026-03-01'];
        $this->assertEqualsWithDelta(50000000.0, $march['pve_isk'], 0.01);
        $this->assertEqualsWithDelta(1000.0, $march['mined_m3'], 0.001);
        $this->assertEqualsWithDelta(200000.0, $march['mined_isk'], 0.01);
        $this->assertSame([30002053 => 30000000.0, 30002054 => 20000000.0], $march['details']['pve_systems']);
    }

    public function test_a_character_with_no_corporation_history_counts_nowhere(): void
    {
        $months = $this->assemble([], [], [(object) ['character_id' => 8, 'day' => '2026-03-09', 'system_id' => 1, 'total' => 1000.0]]);

        $this->assertSame([], $months);
    }

    /** Both characters in the corporation all along. */
    private function twoPilots(): array
    {
        $joined = [['2020-01-01 00:00:00', self::CORP]];

        return CorpStintService::build(array_merge($this->history(7, $joined), $this->history(8, $joined)));
    }

    public function test_each_character_keeps_its_own_part_of_a_month(): void
    {
        $months = $this->assemble(
            [
                $this->kill(9001, self::CORP, '2026-05-02 20:00:00', ['character_id' => 7]),
                $this->kill(9001, self::CORP, '2026-05-02 20:00:00', ['character_id' => 8, 'final_blow' => true]),
                $this->kill(9002, self::CORP, '2026-05-03 20:00:00', ['character_id' => 8]),
            ],
            [(object) ['killmail_id' => 9003, 'character_id' => 7, 'corporation_id' => self::CORP, 'ship_type_id' => 587, 'killmail_time' => '2026-05-04 20:00:00', 'solar_system_id' => 1]],
            [(object) ['character_id' => 7, 'day' => '2026-05-09', 'system_id' => null, 'kind' => 'ratting', 'total' => 50.0]],
            [(object) ['character_id' => 8, 'day' => '2026-05-10', 'solar_system_id' => 1, 'type_id' => 1230, 'quantity' => 10]],
            $this->twoPilots(),
            [1230 => 3.0],
            [1230 => 2.0]
        );

        $may = $months[self::CORP . '|2026-05-01'];
        $this->assertSame(2, $may['kills']);
        $this->assertEquals([
            7 => ['kills' => 1, 'losses' => 1, 'pve_isk' => 50],
            8 => ['kills' => 2, 'final_blows' => 1, 'mined_m3' => 20, 'mined_isk' => 30],
        ], $may['details']['characters']);
        $this->assertSame([], $may['details']['plugins']);
    }

    public function test_ratting_managers_month_stands_in_for_the_wallets_bounties_but_not_its_missions(): void
    {
        $pve = fn (int $id, string $day, string $kind, float $total) => (object) ['character_id' => $id, 'day' => $day, 'system_id' => 30000001, 'kind' => $kind, 'total' => $total];
        $months = $this->assemble(
            [], [],
            [
                $pve(7, '2026-09-25', 'ratting', 100.0),
                $pve(7, '2026-09-25', 'missions', 5.0),
                $pve(7, '2026-10-02', 'ratting', 70.0),
                $pve(8, '2026-09-26', 'ratting', 40.0),
            ],
            [], $this->twoPilots(), [], [], [],
            // From before the wallet starts too, and worked out from the corp's cut.
            [self::CORP => [7 => [
                '2026-08' => ['received' => 900.0, 'corp_tax' => 90.0, 'systems' => [30000002 => 900.0]],
                '2026-09' => ['received' => 500.0, 'corp_tax' => 50.0, 'systems' => [30000002 => 450.0, 30000001 => 50.0]],
            ]]],
            [self::CORP => [7 => ['2026-08' => 90.0, '2026-09' => 51.0], 8 => ['2026-09' => 4.0]]]
        );

        $this->assertSame(900.0, $months[self::CORP . '|2026-08-01']['pve_isk']);
        $september = $months[self::CORP . '|2026-09-01'];
        $this->assertSame(545.0, $september['pve_isk']);
        $this->assertSame(55.0, $september['details']['corp_cut']);
        $this->assertEquals([7 => ['pve_isk' => 505, 'corp_cut' => 51], 8 => ['pve_isk' => 40, 'corp_cut' => 4]], $september['details']['characters']);
        $this->assertEquals([30000002 => 450, 30000001 => 95], $september['details']['pve_systems']);
        $this->assertSame(['ratting-manager'], $september['details']['plugins']);
        // A month Ratting Manager has nothing for stays the wallet's.
        $this->assertSame(70.0, $months[self::CORP . '|2026-10-01']['pve_isk']);
        $this->assertSame([], $months[self::CORP . '|2026-10-01']['details']['plugins']);
    }

    public function test_mining_managers_value_goes_before_todays_price(): void
    {
        $row = fn (string $day, int $ore, float $quantity, ?float $value) => (object) (['character_id' => 7, 'day' => $day, 'solar_system_id' => 1, 'type_id' => $ore, 'quantity' => $quantity] + ($value === null ? [] : ['value' => $value]));
        $rows = MemberStatsService::minedBy(
            [$row('2026-09-19', 1230, 100, 900.0), $row('2026-09-20', 1230, 10, 0.0)],
            [$row('2026-09-19', 1230, 90, null), $row('2026-09-19', 1231, 50, null), $row('2026-09-20', 1230, 10, null)]
        );
        $this->assertCount(3, $rows);

        $months = $this->assemble([], [], [], $rows, $this->twoPilots(), [1230 => 3.0, 1231 => 2.0], [1230 => 1.0, 1231 => 1.0]);
        $september = $months[self::CORP . '|2026-09-01'];
        $this->assertSame(160.0, $september['mined_m3']);
        // 900 as Mining Manager valued it, 50 x 2 it does not have, 10 x 3 it has no price for.
        $this->assertSame(1030.0, $september['mined_isk']);
        $this->assertSame(['mining-manager'], $september['details']['plugins']);
    }

    public function test_the_characters_of_a_year_add_up_over_its_months(): void
    {
        $summary = MemberAreaService::summarise([
            $this->monthRow('2026-02-01', ['pve_isk' => 30.0, 'details' => ['corp_cut' => 3.0, 'plugins' => ['ratting-manager'], 'characters' => [7 => ['pve_isk' => 10.0], 8 => ['pve_isk' => 20.0, 'kills' => 1]]]]),
            $this->monthRow('2026-03-01', ['pve_isk' => 5.0, 'details' => ['corp_cut' => 1.0, 'plugins' => ['mining-manager'], 'characters' => [7 => ['pve_isk' => 5.0]]]]),
            // From before HR kept the characters apart.
            $this->monthRow('2026-01-01', ['pve_isk' => 100.0]),
        ]);

        $this->assertEquals([7 => ['pve_isk' => 15], 8 => ['pve_isk' => 20, 'kills' => 1]], $summary['characters']);
        $this->assertSame(4.0, $summary['corp_cut']);
        $this->assertSame(135.0, $summary['totals']['pve_isk']);
        $this->assertEqualsCanonicalizing(['ratting-manager', 'mining-manager'], $summary['plugins']);
    }

    private function monthRow(string $month, array $fields): object
    {
        return (object) array_merge([
            'month' => $month, 'kills' => 0, 'final_blows' => 0, 'losses' => 0,
            'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0, 'details' => [],
        ], $fields);
    }

    public function test_best_month_is_one_per_kind_not_one_mixed_score(): void
    {
        $summary = MemberAreaService::summarise([
            $this->monthRow('2026-02-01', ['kills' => 12, 'pve_isk' => 100.0]),
            $this->monthRow('2026-05-01', ['kills' => 3, 'pve_isk' => 900.0, 'mined_m3' => 50.0]),
        ]);

        $this->assertSame('2026-02', $summary['best']['kills']['month']->format('Y-m'));
        $this->assertSame('2026-05', $summary['best']['pve_isk']['month']->format('Y-m'));
        $this->assertSame('2026-05', $summary['best']['mined_m3']['month']->format('Y-m'));
        $this->assertSame(15, $summary['totals']['kills']);
        $this->assertTrue($summary['has_any']);
    }

    public function test_a_kind_with_nothing_has_no_best_month(): void
    {
        $summary = MemberAreaService::summarise([$this->monthRow('2026-02-01', ['kills' => 1])]);

        $this->assertNull($summary['best']['pve_isk']);
        $this->assertNull($summary['best']['mined_m3']);
    }

    public function test_highlights_and_systems_add_up_across_months(): void
    {
        $summary = MemberAreaService::summarise([
            $this->monthRow('2026-02-01', ['details' => [
                'biggest_kill' => ['type_id' => 1, 'value' => 10.0, 'at' => '2026-02-03 10:00:00', 'system_id' => 5],
                'first_kill_at' => '2026-02-03 10:00:00',
                'pve_systems' => [5 => 100.0, 6 => 40.0],
            ]]),
            $this->monthRow('2026-03-01', ['details' => [
                'biggest_kill' => ['type_id' => 2, 'value' => 99.0, 'at' => '2026-03-03 10:00:00', 'system_id' => 5],
                'first_kill_at' => '2026-03-01 09:00:00',
                'pve_systems' => [6 => 100.0],
            ]]),
        ]);

        $this->assertSame(2, $summary['biggest_kill']['type_id']);
        $this->assertSame('2026-02-03 10:00:00', $summary['first_kill_at']);
        $this->assertSame([6 => 140.0, 5 => 100.0], $summary['pve_systems']);
    }

    public function test_the_chart_fills_empty_months_and_marks_the_best(): void
    {
        $chart = MemberAreaService::chart(
            [$this->monthRow('2026-09-01', ['kills' => 4]), $this->monthRow('2026-11-01', ['kills' => 9])],
            Carbon::parse('2026-11-08'),
            4
        );

        $this->assertSame(['2026-08', '2026-09', '2026-10', '2026-11'], array_map(fn ($m) => $m['month']->format('Y-m'), $chart['months']));
        $this->assertSame([0, 4, 0, 9], array_column($chart['months'], 'kills'));
        $this->assertSame([false, false, false, true], array_column($chart['months'], 'best_kills'));
        $this->assertSame([false, false, false, false], array_column($chart['months'], 'best_pve_isk'));
    }

    public function test_anniversaries_count_from_the_current_stretch(): void
    {
        $this->assertSame(2, MemberAreaService::anniversary(Carbon::parse('2024-03-05'), 2026));
        $this->assertNull(MemberAreaService::anniversary(Carbon::parse('2026-03-05'), 2026));
        $this->assertNull(MemberAreaService::anniversary(null, 2026));
    }

    public function test_january_opens_on_the_year_that_just_ended(): void
    {
        foreach ([
            ['2027-01-01 00:10:00', [2027, 2026, 2025], 2026],
            ['2027-01-31 23:50:00', [2027, 2026], 2026],
            ['2027-02-01 00:10:00', [2027, 2026], 2027],
            // New here, or nothing from last year.
            ['2027-01-10 12:00:00', [2027], 2027],
            ['2027-01-10 12:00:00', [2027, 2025], 2027],
            ['2026-12-31 12:00:00', [2026, 2025], 2026],
        ] as [$now, $years, $expected]) {
            Carbon::setTestNow($now);
            $this->assertSame($expected, MemberAreaService::openingYear($years), $now . ' ' . implode(',', $years));
        }
        Carbon::setTestNow();
    }

    public function test_big_numbers_get_short_forms(): void
    {
        $this->assertSame('4.2b', Figures::short(4213550120.17));
        $this->assertSame('120m', Figures::short(120000000));
        $this->assertSame('950k', Figures::short(950000));
        $this->assertSame('1.5t', Figures::short(1.5e12));
        $this->assertSame('12', Figures::short(12));
        $this->assertSame('3m ISK', Figures::isk(3000000));
    }
}
