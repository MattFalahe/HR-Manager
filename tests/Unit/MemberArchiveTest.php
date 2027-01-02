<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CorpStintService;
use HrManager\Services\MemberStatsService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Old years are kept for good, so a finished month may only ever gain, and only
 * from a character that was not in it yet.
 *
 * It is 8 November 2026 here: September to November are worked out on every
 * pass, August and before are finished.
 */
class MemberArchiveTest extends TestCase
{
    private const CORP = 98000001;
    private const SECOND = 98000002;
    private const ENEMY = 99000001;
    private const ORE = 1230;
    private const HULL = 587;

    private const ME = 1;
    private const OLD_ACCOUNT = 2;

    private const MAIN = 11;
    private const ALT = 12;

    /** @var object what SeAT has, and the real service reading it */
    private object $service;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('hr_manager_member_months', []);
        Rows::table('hr_manager_member_summaries', []);
        Rows::table('market_prices', [
            ['type_id' => self::ORE, 'average_price' => 10.0, 'adjusted_price' => 0],
            ['type_id' => self::HULL, 'average_price' => 1000.0, 'adjusted_price' => 0],
        ]);
        Rows::table('invTypes', [['typeID' => self::ORE, 'volume' => 1.0, 'groupID' => 1], ['typeID' => self::HULL, 'volume' => 1.0, 'groupID' => 25]]);
        $this->accounts([self::ME => [self::MAIN]]);

        Container::bind(CorpStintService::class, new class extends CorpStintService {
            public function __construct()
            {
            }

            public function forCharacters(array $characterIds): array
            {
                return self::build(array_map(fn ($id) => (object) [
                    'character_id' => $id, 'start_date' => '2020-01-01 00:00:00', 'corporation_id' => 98000001, 'record_id' => $id,
                ], $characterIds));
            }
        });
        $this->service = new class extends MemberStatsService {
            /** @var array<object> */
            public array $kills = [];
            /** @var array<object> */
            public array $mined = [];
            /** @var array Ratting Manager's months, by corporation, character and month */
            public array $ratted = [];
            /** @var array what the corporation got, by the same keys */
            public array $cut = [];

            private function pick(array $rows, array $characterIds, ?Carbon $from, ?Carbon $until, string $at): array
            {
                return array_values(array_filter($rows, fn ($r) => in_array($r->character_id, $characterIds, true)
                    && ($from === null || $r->$at >= $from->toDateTimeString())
                    && ($until === null || $r->$at < $until->toDateTimeString())));
            }

            protected function fetchKills(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
            {
                return array_values(array_filter($this->pick($this->kills, $characterIds, $from, $until, 'killmail_time'), fn ($r) => in_array($r->corporation_id, $corporations, true)));
            }

            protected function fetchLosses(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
            {
                return [];
            }

            protected function fetchPve(array $characterIds, ?Carbon $from, ?Carbon $until): array
            {
                return [];
            }

            protected function fetchMining(array $characterIds, ?Carbon $from, ?Carbon $until): array
            {
                return $this->pick($this->mined, $characterIds, $from, $until, 'day');
            }

            private function between(array $byCorporation, array $characterIds, ?Carbon $from, ?Carbon $until): array
            {
                return array_map(fn (array $characters) => array_map(fn (array $months) => array_filter(
                    $months,
                    fn (string $m) => ($from === null || $m >= $from->format('Y-m')) && ($until === null || $m < $until->format('Y-m')),
                    ARRAY_FILTER_USE_KEY
                ), array_intersect_key($characters, array_flip($characterIds))), $byCorporation);
            }

            protected function fetchRatting(array $characterIds, array $corporations, ?Carbon $from, ?Carbon $until): array
            {
                return $this->between($this->ratted, $characterIds, $from, $until);
            }

            protected function fetchCorpCut(array $characterIds, array $corporations, array $ratting, ?Carbon $from, ?Carbon $until): array
            {
                return $this->between($this->cut, $characterIds, $from, $until);
            }
        };
    }

    private function accounts(array $accounts): void
    {
        $rows = [];
        foreach ($accounts as $userId => $characterIds) {
            foreach ($characterIds as $characterId) {
                $rows[] = ['user_id' => $userId, 'character_id' => $characterId];
            }
        }
        Rows::table('refresh_tokens', $rows);
    }

    private function kill(int $killmail, int $character, string $day, int $corp = self::CORP): void
    {
        $this->service->kills[] = (object) [
            'killmail_id' => $killmail, 'character_id' => $character, 'corporation_id' => $corp, 'final_blow' => false,
            'killmail_time' => $day . ' 20:00:00', 'solar_system_id' => 5, 'victim_ship_type_id' => self::HULL, 'victim_corporation_id' => self::ENEMY,
        ];
    }

    private function mine(int $character, string $day, float $quantity): void
    {
        $this->service->mined[] = (object) ['character_id' => $character, 'day' => $day . ' 00:00:00', 'solar_system_id' => 5, 'type_id' => self::ORE, 'quantity' => $quantity];
    }

    private function build(array $characterIds, array $corporations = [self::CORP], bool $again = false, int $userId = self::ME): array
    {
        // A pass reads who counts what afresh, as run() does.
        (new \ReflectionProperty(MemberStatsService::class, 'countedBy'))->setValue($this->service, null);

        return $this->service->buildAccount($userId, $characterIds, $corporations, $again);
    }

    /** @return array<string, array> months of one account, "month" or "corp month" for the second corporation */
    private function months(int $userId = self::ME): array
    {
        $months = [];
        foreach (Rows::all('hr_manager_member_months') as $row) {
            if ($row['user_id'] === $userId) {
                $key = substr((string) $row['month'], 0, 7);
                $months[$row['corporation_id'] === self::CORP ? $key : $row['corporation_id'] . ' ' . $key] = $row;
            }
        }
        ksort($months);

        return $months;
    }

    /** @return array<string, int> */
    private function kills(int $userId = self::ME): array
    {
        return array_map(fn ($m) => $m['kills'], $this->months($userId));
    }

    public function test_a_finished_month_outlives_what_it_was_made_from(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(2, self::MAIN, '2026-10-05');
        $this->mine(self::MAIN, '2025-03-06', 100);
        $this->assertTrue($this->build([self::MAIN])['first']);
        $this->assertSame(['2025-03' => 1, '2026-10' => 1], $this->kills());
        $before = $this->months()['2025-03'];
        $this->assertSame(1000.0, $before['mined_isk']);

        // SeAT lost it all and the ore is worth ten times as much.
        $this->service->kills = $this->service->mined = [];
        Rows::table('market_prices', [['type_id' => self::ORE, 'average_price' => 100.0, 'adjusted_price' => 0]]);
        Carbon::setTestNow(Carbon::now()->addDay());
        $this->assertFalse($this->build([self::MAIN])['first']);

        // The recent month follows SeAT; the finished one does not move at all.
        $this->assertSame(['2025-03' => $before], $this->months());
    }

    public function test_a_new_alt_adds_its_own_past_and_nothing_else(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(2, self::MAIN, '2025-03-06');
        $this->mine(self::MAIN, '2025-03-06', 100);
        $this->build([self::MAIN]);

        // The alt was on one of the two kills, had one of its own, and mined
        // when the ore was already dearer.
        $this->kill(2, self::ALT, '2025-03-06');
        $this->kill(3, self::ALT, '2025-03-07');
        $this->kill(4, self::ALT, '2025-05-07');
        $this->mine(self::ALT, '2025-03-07', 10);
        Rows::table('market_prices', [['type_id' => self::ORE, 'average_price' => 100.0, 'adjusted_price' => 0]]);
        $this->build([self::MAIN, self::ALT]);

        $this->assertSame(['2025-03' => 3, '2025-05' => 1], $this->kills());
        $march = $this->months()['2025-03'];
        $this->assertSame([110.0, 2000.0], [$march['mined_m3'], $march['mined_isk']], '100 at the old price, 10 at the new one');

        // Once, however often the pass runs.
        $before = $this->months();
        $this->build([self::MAIN, self::ALT]);
        $this->build([self::MAIN, self::ALT]);
        $this->assertEquals($before, $this->months());
    }

    public function test_an_alt_that_leaves_the_account_leaves_its_past_behind_once(): void
    {
        $this->accounts([self::ME => [self::MAIN, self::ALT]]);
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(2, self::ALT, '2025-03-06');
        $this->build([self::MAIN, self::ALT]);

        // It goes to somebody else's account, which must not count it again.
        $this->accounts([self::ME => [self::MAIN], self::OLD_ACCOUNT => [self::ALT, 13]]);
        $this->kill(3, 13, '2025-04-01');
        $this->build([self::MAIN]);
        $this->build([self::ALT, 13], [self::CORP], false, self::OLD_ACCOUNT);
        $this->build([self::ALT, 13], [self::CORP], false, self::OLD_ACCOUNT);

        $this->assertSame(['2025-03' => 2], $this->kills());
        $this->assertSame(['2025-04' => 1], $this->kills(self::OLD_ACCOUNT));

        // And coming back does not add it a second time.
        $this->accounts([self::ME => [self::MAIN, self::ALT], self::OLD_ACCOUNT => [13]]);
        $this->build([self::MAIN, self::ALT]);
        $this->assertSame(['2025-03' => 2], $this->kills());
    }

    /** Somebody who had a second SeAT account by mistake and merged it. */
    public function test_an_account_left_empty_hands_its_months_over(): void
    {
        $this->accounts([self::ME => [self::MAIN], self::OLD_ACCOUNT => [self::ALT]]);
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(1, self::ALT, '2025-03-05');
        $this->kill(2, self::ALT, '2025-03-06');
        $this->kill(3, self::ALT, '2024-07-01');
        $this->build([self::MAIN]);
        $this->build([self::ALT], [self::CORP], false, self::OLD_ACCOUNT);
        $this->assertSame(['2024-07' => 1, '2025-03' => 2], $this->kills(self::OLD_ACCOUNT));

        // July 2024 is no longer in SeAT, only in the other account's months.
        $this->service->kills = array_values(array_filter($this->service->kills, fn ($k) => $k->killmail_id !== 3));
        $this->accounts([self::ME => [self::MAIN, self::ALT]]);
        $this->build([self::MAIN, self::ALT]);

        $this->assertSame(['2024-07' => 1, '2025-03' => 2], $this->kills(), 'the kill they shared counts once');
        $this->assertSame([], $this->months(self::OLD_ACCOUNT));
        $this->assertSame([self::ME], array_column(Rows::all('hr_manager_member_summaries'), 'user_id'));

        $this->build([self::MAIN, self::ALT]);
        $this->assertSame(['2024-07' => 1, '2025-03' => 2], $this->kills());
    }

    public function test_a_corporation_hr_starts_looking_after_brings_its_past(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(2, self::MAIN, '2025-04-05', self::SECOND);
        $this->build([self::MAIN]);
        $this->assertSame(['2025-03' => 1], $this->kills());

        $this->build([self::MAIN], [self::CORP, self::SECOND]);
        $this->assertSame(['2025-03' => 1, self::SECOND . ' 2025-04' => 1], $this->kills());

        // Dropped and taken up again: what is there stays as it is.
        $this->service->kills = [];
        $this->build([self::MAIN]);
        $this->build([self::MAIN], [self::CORP, self::SECOND]);
        $this->assertSame(['2025-03' => 1, self::SECOND . ' 2025-04' => 1], $this->kills());
    }

    /** SeAT off from 8 November to 20 February: every month in between is still made. */
    public function test_months_that_went_by_while_seat_was_off_are_caught_up(): void
    {
        $this->build([self::MAIN]);
        Carbon::setTestNow('2027-02-20 12:00:00');
        foreach (['2026-09-10', '2026-10-10', '2026-11-20', '2026-12-10', '2027-02-01'] as $i => $day) {
            $this->kill($i + 1, self::MAIN, $day);
        }
        $this->build([self::MAIN]);
        $this->assertSame(['2026-09' => 1, '2026-10' => 1, '2026-11' => 1, '2026-12' => 1, '2027-02' => 1], $this->kills());
    }

    /** Away for half a year, and SeAT no longer has all of what they did before. */
    public function test_somebody_who_comes_back_goes_on_from_where_they_were(): void
    {
        $this->kill(1, self::MAIN, '2026-08-10');
        $this->kill(2, self::MAIN, '2026-10-10');
        $this->kill(3, self::MAIN, '2026-10-11');
        $this->kill(4, self::MAIN, '2026-11-02');
        $this->mine(self::MAIN, '2026-10-12', 100);
        $this->build([self::MAIN]);

        Carbon::setTestNow('2027-05-10 12:00:00');
        $this->service->mined = [];
        $this->service->kills = array_values(array_filter($this->service->kills, fn ($k) => $k->killmail_id === 2));
        $this->kill(5, self::MAIN, '2026-11-09');
        $this->kill(6, self::MAIN, '2026-11-10');
        $this->kill(7, self::MAIN, '2027-05-09');
        $this->build([self::MAIN]);

        $this->assertSame(['2026-08' => 1, '2026-10' => 2, '2026-11' => 2, '2027-05' => 1], $this->kills());
        $this->assertSame(100.0, $this->months()['2026-10']['mined_m3']);
    }

    /** Their SeAT account was deleted in between, so they come back with a new one. */
    public function test_a_new_account_goes_on_from_the_old_one(): void
    {
        $this->accounts([self::OLD_ACCOUNT => [self::MAIN]]);
        $this->kill(1, self::MAIN, '2026-05-10');
        $this->kill(2, self::MAIN, '2026-11-02');
        $this->build([self::MAIN], [self::CORP], false, self::OLD_ACCOUNT);

        Carbon::setTestNow('2027-05-10 12:00:00');
        $this->accounts([self::ME => [self::MAIN]]);
        $this->service->kills = [];
        $this->kill(3, self::MAIN, '2027-05-09');
        $this->build([self::MAIN]);

        $this->assertSame(['2026-05' => 1, '2026-11' => 1, '2027-05' => 1], $this->kills());
        $this->assertSame([], $this->months(self::OLD_ACCOUNT));
    }

    public function test_a_corporation_hr_stops_looking_after_keeps_its_last_months(): void
    {
        $this->kill(1, self::MAIN, '2026-11-02');
        $this->kill(2, self::MAIN, '2026-11-03', self::SECOND);
        $this->build([self::MAIN], [self::CORP, self::SECOND]);
        $this->build([self::MAIN], [self::CORP]);

        $this->assertSame(['2026-11' => 1, self::SECOND . ' 2026-11' => 1], $this->kills());
    }

    /** Leaving happens between two passes, so the last days are still to come in. */
    public function test_somebody_who_just_left_is_still_looked_at(): void
    {
        $counted = fn (int $user, int $character) => ['user_id' => $user, 'counted_history' => ['characters' => [$character], 'corporations' => [self::CORP]]];
        Rows::table('hr_manager_member_summaries', [$counted(1, 11), $counted(2, 12), $counted(3, 13), $counted(4, 14)]);
        $this->accounts([1 => [11], 2 => [12, 22], 3 => [13], 5 => [15]]);
        $moved = fn (int $character, string $day) => ['character_id' => $character, 'start_date' => $day . ' 10:00:00', 'corporation_id' => self::ENEMY];
        Rows::table('character_corporation_histories', [
            $moved(11, '2026-11-01'), $moved(12, '2026-11-01'), $moved(13, '2026-08-30'), $moved(14, '2026-11-01'), $moved(15, '2026-11-01'),
        ]);
        // 1 is still in, 3 left before the open months, 4 is no longer in SeAT and 5 was never in.
        $this->assertSame([2 => [12, 22]], $this->leavers([1]));
        $this->assertSame([2 => [12, 22]], $this->leavers([1], 2));
        $this->assertSame([], $this->leavers([1], 3));
    }

    /** @return array<int, array<int>> */
    private function leavers(array $members, ?int $only = null, array $corporations = [self::CORP]): array
    {
        return (new \ReflectionMethod(MemberStatsService::class, 'leavers'))->invoke($this->service, $members, $corporations, $only);
    }

    /** They left before HR began to count, so nobody has their years yet. */
    public function test_somebody_who_left_long_ago_is_counted_once(): void
    {
        $this->accounts([self::ME => [self::MAIN], self::OLD_ACCOUNT => [self::ALT], 3 => [13]]);
        $was = fn (int $character, int $corp, string $day) => ['character_id' => $character, 'start_date' => $day . ' 10:00:00', 'corporation_id' => $corp];
        Rows::table('character_corporation_histories', [
            $was(self::MAIN, self::CORP, '2024-01-01'), $was(self::ALT, self::SECOND, '2023-01-01'), $was(self::ALT, self::CORP, '2024-01-01'), $was(self::ALT, self::ENEMY, '2025-06-01'), $was(13, self::ENEMY, '2024-01-01'),
        ]);
        $this->kill(1, self::ALT, '2025-03-05');

        // 1 is still in, and 3 was never in.
        $this->assertSame([self::OLD_ACCOUNT => [self::ALT]], $this->leavers([self::ME]));
        $this->build([self::ALT], [self::CORP], false, self::OLD_ACCOUNT);
        $this->assertSame(['2025-03' => 1], $this->kills(self::OLD_ACCOUNT));
        $this->assertSame([], $this->leavers([self::ME]), 'once is enough');

        // HR starts looking after another corporation they were in.
        $this->assertSame([self::OLD_ACCOUNT => [self::ALT]], $this->leavers([self::ME], null, [self::CORP, self::SECOND]));
    }

    public function test_looking_again_only_ever_adds(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(2, self::MAIN, '2025-03-06');
        $this->mine(self::MAIN, '2025-03-06', 100);
        $this->build([self::MAIN]);
        $before = $this->months();

        // Less than before: nothing moves, not even the price.
        array_pop($this->service->kills);
        Rows::table('market_prices', [['type_id' => self::ORE, 'average_price' => 100.0, 'adjusted_price' => 0]]);
        $this->build([self::MAIN], [self::CORP], true);
        $this->assertEquals($before, $this->months());

        // An old killmail was imported and more ore turned up.
        $this->kill(2, self::MAIN, '2025-03-06');
        $this->kill(3, self::MAIN, '2025-03-07');
        $this->mine(self::MAIN, '2025-03-08', 5);
        $this->build([self::MAIN], [self::CORP], true);
        $march = $this->months()['2025-03'];
        $this->assertSame([3, 105.0, 1500.0], [$march['kills'], $march['mined_m3'], $march['mined_isk']]);
    }

    public function test_an_alt_linked_later_brings_its_own_part_of_the_month(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->mine(self::MAIN, '2025-03-06', 100);
        $this->build([self::MAIN]);

        $this->kill(1, self::ALT, '2025-03-05');
        $this->service->ratted = [self::CORP => [self::ALT => ['2025-03' => ['received' => 700.0]]]];
        $this->service->cut = [self::CORP => [self::ALT => ['2025-03' => 70.0]]];
        $this->accounts([self::ME => [self::MAIN, self::ALT]]);
        $this->build([self::MAIN, self::ALT]);

        $march = $this->months()['2025-03'];
        $details = json_decode($march['details'], true);
        $this->assertSame([1, 700.0], [$march['kills'], $march['pve_isk']]);
        $this->assertEquals([
            self::MAIN => ['kills' => 1, 'mined_m3' => 100, 'mined_isk' => 1000],
            self::ALT  => ['kills' => 1, 'pve_isk' => 700, 'corp_cut' => 70],
        ], $details['characters']);
        $this->assertEquals(70, $details['corp_cut']);
        $this->assertSame(['ratting-manager'], $details['plugins']);
    }

    public function test_looking_again_brings_in_a_plugin_that_was_not_there_before(): void
    {
        $this->mine(self::MAIN, '2025-03-06', 100);
        $this->build([self::MAIN]);
        // As the version before this one stored it.
        Rows::table('hr_manager_member_months', array_map(
            fn (array $r) => ['details' => json_encode(array_diff_key(json_decode($r['details'], true), array_flip(['characters', 'corp_cut', 'plugins'])))] + $r,
            Rows::all('hr_manager_member_months')
        ));

        // An ordinary pass leaves a finished month alone, plugin or not.
        $this->service->mined[0]->value = 4000.0;
        $this->service->ratted = [self::CORP => [self::MAIN => ['2025-03' => ['received' => 700.0]]]];
        $this->build([self::MAIN]);
        $this->assertSame([0.0, 1000.0], [(float) $this->months()['2025-03']['pve_isk'], $this->months()['2025-03']['mined_isk']]);

        $this->build([self::MAIN], [self::CORP], true);
        $march = $this->months()['2025-03'];
        $this->assertSame([700.0, 100.0, 4000.0], [$march['pve_isk'], $march['mined_m3'], $march['mined_isk']]);
        $this->assertEquals([self::MAIN => ['pve_isk' => 700, 'mined_m3' => 100, 'mined_isk' => 4000]], json_decode($march['details'], true)['characters']);

        // Its value is settled then, so taking the plugin off changes nothing.
        $before = $this->months();
        unset($this->service->mined[0]->value);
        $this->service->ratted = [];
        $this->build([self::MAIN], [self::CORP], true);
        $this->assertEquals($before, $this->months());
    }

    /** Built by the version before this one, which kept no count of who was in. */
    public function test_an_account_from_before_the_count_is_taken_as_it_is(): void
    {
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->build([self::MAIN]);
        $forget = fn () => Rows::table('hr_manager_member_summaries', array_map(fn ($r) => ['counted_history' => null] + $r, Rows::all('hr_manager_member_summaries')));

        $forget();
        $this->service->kills = [];
        $this->assertFalse($this->build([self::MAIN])['first']);
        $this->assertSame(['2025-03' => 1], $this->kills());

        // With an alt added in the meantime there is no telling who was in, so
        // it starts over from what SeAT has.
        $forget();
        $this->kill(1, self::MAIN, '2025-03-05');
        $this->kill(4, self::ALT, '2025-03-09');
        $this->assertTrue($this->build([self::MAIN, self::ALT])['first']);
        $this->assertSame(['2025-03' => 2], $this->kills());
    }
}
