<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Support\YearAgainstYear;
use HrManager\Tests\TestCase;

/** Two years are only fair to compare over the months both have in full. */
class YearAgainstYearTest extends TestCase
{
    private function row(string $month, float $kills): object
    {
        return (object) ['month' => $month, 'kills' => $kills];
    }

    private function build(array $rows, int $year, ?int $other, ?string $since, string $how = 'sum'): array
    {
        return YearAgainstYear::build($rows, $year, $other, ['kills' => $how], ['kills' => $since === null ? null : Carbon::parse($since)], Carbon::now())['fields']['kills'];
    }

    public function test_the_running_month_is_shown_but_not_compared(): void
    {
        // It is 8 November 2026: ten whole months.
        $rows = [];
        foreach (range(1, 12) as $m) {
            $rows[] = $this->row(sprintf('2025-%02d-01', $m), 10);
            if ($m <= 11) {
                $rows[] = $this->row(sprintf('2026-%02d-01', $m), 20);
            }
        }
        $kills = $this->build($rows, 2026, 2025, '2024-01-01');

        $this->assertSame(['from' => 1, 'to' => 10, 'now' => 200.0, 'was' => 100.0, 'change' => 100.0, 'percent' => 100], $kills['compared']);
        $this->assertSame(['now' => 20.0, 'was' => 10.0], $kills['months'][11]);
        $this->assertNull($kills['months'][12]['now']);
        $this->assertSame(10.0, $kills['months'][12]['was']);
    }

    public function test_a_quiet_month_is_nought_and_a_month_without_data_is_nothing(): void
    {
        $kills = $this->build([$this->row('2026-05-01', 3)], 2026, 2025, '2026-03-15');
        $this->assertNull($kills['months'][2]['now']);
        $this->assertSame(0.0, $kills['months'][3]['now'], 'the month the data starts in has some');
        $this->assertSame(0.0, $kills['months'][4]['now']);
        $this->assertNull($kills['months'][5]['was']);
        $this->assertNull($kills['compared']);
    }

    /** Data from 15 March 2025 says too little about March and nothing about February. */
    public function test_it_starts_with_the_first_whole_month_of_the_older_year(): void
    {
        $rows = [$this->row('2025-03-01', 50), $this->row('2025-04-01', 5), $this->row('2026-01-01', 99), $this->row('2026-04-01', 4)];
        $kills = $this->build($rows, 2026, 2025, '2025-03-15');
        $this->assertSame([4, 10, 4.0, 5.0, -1.0, -20], array_values($kills['compared']));
    }

    public function test_an_average_is_not_added_up_and_nothing_to_divide_by_gives_no_percentage(): void
    {
        $rows = [$this->row('2026-01-01', 30), $this->row('2026-02-01', 40)];
        $kills = $this->build($rows, 2026, 2025, '2024-01-01', 'average');
        $this->assertSame(7.0, $kills['compared']['now']);
        $this->assertSame(0.0, $kills['compared']['was']);
        $this->assertNull($kills['compared']['percent']);
    }

    public function test_one_year_alone_and_a_kind_seat_has_nothing_of(): void
    {
        $alone = $this->build([$this->row('2026-01-01', 7)], 2026, null, '2024-01-01');
        $this->assertNull($alone['compared']);
        $this->assertSame(['now' => 7.0, 'was' => null], $alone['months'][1]);
        $this->assertSame(7.0, $alone['max']);

        $none = $this->build([], 2026, 2025, null);
        $this->assertSame(0.0, $none['max']);
        $this->assertNull($none['months'][1]['now']);
    }
}
