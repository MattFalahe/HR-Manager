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

    private function assemble(array $kills = [], array $losses = [], array $pve = [], array $mining = [], array $stints = [], array $prices = [], array $volumes = [], array $capsules = []): array
    {
        $out = [];
        foreach (MemberStatsService::assemble($kills, $losses, $pve, $mining, $stints, [self::CORP], $prices, $volumes, $capsules) as $m) {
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
