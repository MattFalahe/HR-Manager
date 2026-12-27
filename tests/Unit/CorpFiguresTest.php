<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpFiguresService;
use HrManager\Services\MemberActivityService;
use HrManager\Support\Standing;
use HrManager\Tests\TestCase;

/**
 * What members see of the corporation's own year, and where they stand in it.
 */
class CorpFiguresTest extends TestCase
{
    private const YEAR = [
        'year'                 => 2026,
        'has_any'              => true,
        'totals'               => ['kills' => 40, 'losses' => 9, 'isk_in' => 5.0e9, 'isk_out' => 4.0e9, 'pve_isk' => 3.0e9, 'mined_m3' => 2.0e6, 'mined_isk' => 1.0e8],
        'income'               => ['bounty_prizes' => 3.0e9],
        'spending'             => ['office_rental_fee' => 1.0e7],
        'busiest_month_people' => 12,
        'computed_at'          => '2026-12-26 03:00:00',
    ];

    private function user(string ...$rights): object
    {
        return new class($rights) {
            public function __construct(private array $rights)
            {
            }

            public function can($ability): bool
            {
                return in_array($ability, $this->rights, true);
            }
        };
    }

    public function test_kills_and_losses_leave_nothing_else_behind(): void
    {
        $shown = CorpFiguresService::cutTo(self::YEAR, CorpFiguresService::FIGHTS);

        $this->assertSame(['kills' => 40, 'losses' => 9], $shown['totals']);
        $this->assertSame(['year', 'has_any', 'totals', 'computed_at'], array_keys($shown));
    }

    public function test_everything_and_nothing(): void
    {
        $this->assertSame(self::YEAR, CorpFiguresService::cutTo(self::YEAR, CorpFiguresService::EVERYTHING));
        $this->assertNull(CorpFiguresService::cutTo(self::YEAR, CorpFiguresService::NOTHING));
        $this->assertNull(CorpFiguresService::cutTo(null, CorpFiguresService::FIGHTS));
    }

    public function test_a_level_nobody_knows_shows_nothing(): void
    {
        $this->assertNull(CorpFiguresService::cutTo(self::YEAR, 'surprise'));
    }

    public function test_isk_stays_hidden_until_somebody_decides(): void
    {
        $this->assertSame(CorpFiguresService::FIGHTS, CorpFiguresService::DEFAULT);
    }

    public function test_only_directors_and_admins_see_all_of_it(): void
    {
        $this->assertTrue(CorpFiguresService::seesAll($this->user('hr-manager.director')));
        $this->assertTrue(CorpFiguresService::seesAll($this->user('hr-manager.admin')));
        $this->assertFalse(CorpFiguresService::seesAll($this->user('hr-manager.surveys', 'hr-manager.member')));
        $this->assertFalse(CorpFiguresService::seesAll(null));
    }

    public function test_place_counts_everybody_with_as_much(): void
    {
        $amounts = [1 => 50, 2 => 40, 3 => 40, 4 => 10, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 0];

        $this->assertSame(0.0, Standing::place($amounts, 1));
        $this->assertSame(30.0, Standing::place($amounts, 2));
        $this->assertSame(30.0, Standing::place($amounts, 3));
        $this->assertSame(40.0, Standing::place($amounts, 4));
    }

    public function test_two_level_at_the_top_are_not_both_the_most(): void
    {
        $this->assertSame(20, Standing::told(Standing::place([1 => 5, 2 => 5] + array_fill(3, 8, 1), 1)));
    }

    public function test_nothing_done_has_no_place(): void
    {
        $this->assertNull(Standing::place([1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 4], 1));
        $this->assertNull(Standing::place([2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5], 1));
    }

    public function test_a_handful_of_people_is_too_few(): void
    {
        $this->assertNull(Standing::place([1 => 9, 2 => 1, 3 => 1, 4 => 1], 1));
        $this->assertSame(0.0, Standing::place([1 => 9, 2 => 1, 3 => 1, 4 => 1, 5 => 0], 1));
    }

    public function test_only_the_upper_half_is_told(): void
    {
        $this->assertSame(0, Standing::told(0.0));
        $this->assertSame(7, Standing::told(6.25));
        $this->assertSame(50, Standing::told(50.0));
        $this->assertNull(Standing::told(50.1));
        $this->assertNull(Standing::told(null));
    }

    public function test_the_star_takes_longer_the_more_somebody_made(): void
    {
        $this->assertSame(75, MemberActivityService::starSeconds(0.0));
        $this->assertSame(75, MemberActivityService::starSeconds(5.0));
        $this->assertSame(45, MemberActivityService::starSeconds(5.1));
        $this->assertSame(45, MemberActivityService::starSeconds(50.0));
        $this->assertSame(15, MemberActivityService::starSeconds(50.1));
        $this->assertSame(15, MemberActivityService::starSeconds(null));
    }
}
