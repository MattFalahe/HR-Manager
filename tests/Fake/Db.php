<?php

namespace HrManager\Tests\Fake;

/** Stands in for Illuminate\Support\Facades\DB. */
final class Db
{
    public static function table(string $name): Query
    {
        return new Query($name);
    }

    public static function getTablePrefix(): string
    {
        return '';
    }

    /** Nothing here fails halfway, so there is nothing to roll back. */
    public static function transaction(\Closure $work)
    {
        return $work();
    }
}
