<?php

namespace HrManager\Tests\Fake;

/**
 * Stands in for Illuminate\Support\Facades\Schema. A table exists only if a
 * test declared it through Fake\Rows, which is what exercises HR's
 * hasTable guards: an install missing a sibling plugin's table has to degrade,
 * not throw.
 */
final class Schema
{
    /** @var array<string, bool> keyed "table.column"; anything absent is present. */
    public static array $missingColumns = [];

    public static function hasTable(string $table): bool
    {
        return Rows::has($table);
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return !isset(self::$missingColumns[$table . '.' . $column]);
    }

    /** How often the whole list was asked for, which is what a real hasTable costs each time. */
    public static int $lists = 0;

    public static function getFacadeRoot(): self
    {
        return new self();
    }

    /** @return array<int, array{name: string}> */
    public static function getTables(): array
    {
        self::$lists++;

        return array_map(fn (string $name) => ['name' => $name], Rows::names());
    }

    /** @return string[] the columns of the first row */
    public static function getColumnListing(string $table): array
    {
        self::$lists++;

        return array_keys(Rows::all($table)[0] ?? []);
    }

    public static function reset(): void
    {
        self::$lists = 0;
        self::$missingColumns = [];
    }
}
