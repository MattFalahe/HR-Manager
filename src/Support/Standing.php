<?php

namespace HrManager\Support;

/**
 * Where one person's figure stands among everybody's in a corporation. Pure.
 *
 * Only the upper half is ever told. Nobody hears that they are near the
 * bottom, and somebody who did nothing hears nothing.
 */
final class Standing
{
    /** With fewer people than this, a place says too much about the others. */
    public const FEWEST = 5;

    /** Who hears about their place: the upper half. */
    public const TOLD_UP_TO = 50.0;

    /**
     * How far up somebody is, in percent of the people: 10.0 is "one of the
     * top ten in a hundred". Everybody with as much counts as being ahead, so
     * ten people level with each other do not all read as the best. Zero is
     * for having more than anybody else, which in a small corporation would
     * otherwise be no better than its share of the people.
     *
     * @param array<int, float|int> $amounts one per person, by user id
     */
    public static function place(array $amounts, int $userId): ?float
    {
        $own = (float) ($amounts[$userId] ?? 0);
        if ($own <= 0 || count($amounts) < self::FEWEST) {
            return null;
        }

        $asMuch = count(array_filter($amounts, fn ($amount) => (float) $amount >= $own));

        return $asMuch === 1 ? 0.0 : $asMuch / count($amounts) * 100;
    }

    /** What the member is told: 0 for the most of all, 1 to 50 for "top n%", null for nothing. */
    public static function told(?float $place): ?int
    {
        return $place === null || $place > self::TOLD_UP_TO ? null : (int) ceil($place);
    }
}
