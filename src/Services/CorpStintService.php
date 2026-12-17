<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A character's time in each corporation, read from the corporation history
 * SeAT keeps for every registered character.
 *
 * The history is a list of join dates. A stint runs from one join to the next,
 * and the last one is still running. That is all EVE publishes: there is no
 * leave date of its own, so leaving one corporation and joining the next are
 * the same moment.
 */
class CorpStintService
{
    /**
     * @param iterable<object> $rows character_corporation_histories rows
     * @return array<int, array<int, array{corporation_id:int, start:Carbon, end:?Carbon, previous:?int, next:?int}>>
     *         keyed by character, stints oldest first
     */
    public static function build(iterable $rows): array
    {
        $byCharacter = [];
        foreach ($rows as $row) {
            $byCharacter[(int) $row->character_id][] = $row;
        }

        $out = [];
        foreach ($byCharacter as $characterId => $list) {
            // record_id breaks ties: two joins logged in the same minute are
            // still in the order EVE numbered them.
            usort($list, fn ($a, $b) => [strtotime((string) $a->start_date), (int) $a->record_id]
                <=> [strtotime((string) $b->start_date), (int) $b->record_id]);

            $count = count($list);
            for ($i = 0; $i < $count; $i++) {
                $out[$characterId][] = [
                    'corporation_id' => (int) $list[$i]->corporation_id,
                    'start'          => Carbon::parse($list[$i]->start_date),
                    'end'            => $i + 1 < $count ? Carbon::parse($list[$i + 1]->start_date) : null,
                    'previous'       => $i > 0 ? (int) $list[$i - 1]->corporation_id : null,
                    'next'           => $i + 1 < $count ? (int) $list[$i + 1]->corporation_id : null,
                ];
            }
        }

        return $out;
    }

    /**
     * The corporation a character was in on a day.
     *
     * Day-level on purpose: the wallet and mining figures this attributes are
     * summed per day before they get here. On the day somebody moves, the day
     * goes to the corporation they joined.
     *
     * @param array<int, array{corporation_id:int, start:Carbon}> $stints one character's, oldest first
     */
    public static function corpOn(array $stints, string $day): ?int
    {
        $found = null;
        foreach ($stints as $stint) {
            if ($stint['start']->toDateString() <= $day) {
                $found = $stint['corporation_id'];
            } else {
                break;
            }
        }

        return $found;
    }

    /**
     * When the account was in a corporation, with all its characters' stints
     * there merged: an alt joining while the main is already in adds nothing,
     * and a gap is only a gap when no character was in.
     *
     * @return array<int, array{start:Carbon, end:?Carbon}> oldest first; end null while still in
     */
    public static function presence(array $stintsByCharacter, int $corporationId): array
    {
        $spans = [];
        foreach ($stintsByCharacter as $stints) {
            foreach ($stints as $stint) {
                if ($stint['corporation_id'] === $corporationId) {
                    $spans[] = ['start' => $stint['start']->copy(), 'end' => $stint['end'] ? $stint['end']->copy() : null];
                }
            }
        }

        usort($spans, fn ($a, $b) => $a['start'] <=> $b['start']);

        $merged = [];
        foreach ($spans as $span) {
            $last = count($merged) - 1;
            if ($last >= 0 && ($merged[$last]['end'] === null || $span['start']->lte($merged[$last]['end']))) {
                if ($merged[$last]['end'] !== null && ($span['end'] === null || $span['end']->gt($merged[$last]['end']))) {
                    $merged[$last]['end'] = $span['end'];
                }
                continue;
            }
            $merged[] = $span;
        }

        return $merged;
    }

    /**
     * Days covered by the merged presence, optionally only those inside a
     * window. Partial days count, rounded down at the end.
     */
    public static function daysIn(array $presence, ?Carbon $from = null, ?Carbon $to = null): int
    {
        $now = Carbon::now();
        $seconds = 0;

        foreach ($presence as $span) {
            $start = $span['start'];
            $end = $span['end'] ?? $now;
            if ($from !== null && $start->lt($from)) {
                $start = $from;
            }
            if ($to !== null && $end->gt($to)) {
                $end = $to;
            }
            if ($end->gt($start)) {
                $seconds += $end->getTimestamp() - $start->getTimestamp();
            }
        }

        return intdiv($seconds, 86400);
    }

    /**
     * Stints for a set of characters straight from SeAT.
     *
     * @param array<int> $characterIds
     */
    public function forCharacters(array $characterIds): array
    {
        if (empty($characterIds) || !Schema::hasTable('character_corporation_histories')) {
            return [];
        }

        return self::build(DB::table('character_corporation_histories')
            ->whereIn('character_id', $characterIds)
            ->get(['character_id', 'start_date', 'corporation_id', 'record_id']));
    }
}
