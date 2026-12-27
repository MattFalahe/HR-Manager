<?php

namespace HrManager\Support;

/**
 * Short forms for the big numbers on the members' page, where a tile has room
 * for "4.2b" but not for "4,213,550,120.17 ISK".
 */
class Figures
{
    public static function isk(float $value): string
    {
        return self::short($value) . ' ISK';
    }

    public static function m3(float $value): string
    {
        return self::short($value) . ' m³';
    }

    public static function short(float $value): string
    {
        $abs = abs($value);
        foreach ([1e12 => 't', 1e9 => 'b', 1e6 => 'm', 1e3 => 'k'] as $size => $suffix) {
            if ($abs >= $size) {
                if ($abs >= $size * 100) {
                    return number_format($value / $size, 0, '.', '') . $suffix;
                }

                return rtrim(rtrim(number_format($value / $size, 1, '.', ''), '0'), '.') . $suffix;
            }
        }

        return number_format($value, 0);
    }
}
