<?php

namespace HrManager\Support;

use Carbon\Carbon;

/**
 * A year month by month, on its own or beside another one.
 *
 * Two years are only held against each other over the months both have in full.
 * The year that is still running would otherwise always look worse than the
 * last, and so would one from before SeAT had the data.
 */
final class YearAgainstYear
{
    /**
     * @param iterable $rows month rows of either year; others are ignored
     * @param array<string, string> $fields field => sum, or average where adding months up says nothing
     * @param array<string, ?Carbon> $since field => the day its data starts, null for none at all
     * @return array{year:int, other:?int, fields:array<string, array{months:array, max:float, compared:?array}>}
     */
    public static function build(iterable $rows, int $year, ?int $other, array $fields, array $since, Carbon $now): array
    {
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[Carbon::parse($row->month)->format('Y-n')] = $row;
        }

        $out = ['year' => $year, 'other' => $other, 'fields' => []];
        foreach ($fields as $field => $how) {
            $starts = $since[$field] ?? null;
            $value = function (?int $y, int $month) use ($byMonth, $field, $starts, $now): ?float {
                if ($y === null || $starts === null) {
                    return null;
                }
                $first = Carbon::create($y, $month, 1)->startOfDay();
                if ($first->gt($now) || $first->copy()->addMonth()->lte($starts)) {
                    return null;
                }

                return (float) ($byMonth[$y . '-' . $month]->{$field} ?? 0);
            };
            $whole = function (int $y, int $month) use ($starts, $now): bool {
                $first = Carbon::create($y, $month, 1)->startOfDay();

                return $starts !== null && $first->gte($starts) && $first->copy()->addMonth()->lte($now);
            };

            $months = [];
            $both = [];
            foreach (range(1, 12) as $month) {
                $months[$month] = ['now' => $value($year, $month), 'was' => $value($other, $month)];
                if ($other !== null && $whole($year, $month) && $whole($other, $month)) {
                    $both[] = $month;
                }
            }

            $out['fields'][$field] = [
                'months'   => $months,
                'max'      => (float) max(array_merge([0], array_filter(array_merge(array_column($months, 'now'), array_column($months, 'was'))))),
                'compared' => empty($both) ? null : self::compare($months, $both, $how),
            ];
        }

        return $out;
    }

    /** @return array{from:int, to:int, now:float, was:float, change:float, percent:?int} */
    private static function compare(array $months, array $both, string $how): array
    {
        $now = 0.0;
        $was = 0.0;
        foreach ($both as $month) {
            $now += $months[$month]['now'];
            $was += $months[$month]['was'];
        }
        if ($how === 'average') {
            $now = round($now / count($both), 1);
            $was = round($was / count($both), 1);
        }

        return [
            'from'    => min($both),
            'to'      => max($both),
            'now'     => $now,
            'was'     => $was,
            'change'  => $now - $was,
            'percent' => $was > 0 ? (int) round(($now - $was) / $was * 100) : null,
        ];
    }
}
