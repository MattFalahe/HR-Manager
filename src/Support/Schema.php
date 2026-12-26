<?php

namespace HrManager\Support;

use HrManager\Services\SchemaMemoService;
use Illuminate\Support\Facades\Schema as Database;

/**
 * Which tables and columns there are, looked up once per request.
 *
 * Every hasTable of Laravel's own reads the list of all of SeAT's tables, close
 * to five hundred, and HR asks before it touches anything another plugin may or
 * may not have brought. A player page asked well over a hundred times.
 *
 * Migrations ask Laravel directly, because there the answer changes as they run.
 */
final class Schema
{
    public static function hasTable(string $table): bool
    {
        $memo = app(SchemaMemoService::class);

        return $memo instanceof SchemaMemoService ? $memo->hasTable($table) : Database::hasTable($table);
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $memo = app(SchemaMemoService::class);

        return $memo instanceof SchemaMemoService ? $memo->hasColumn($table, $column) : Database::hasColumn($table, $column);
    }

    /** @return string[] */
    public static function getColumnListing(string $table): array
    {
        $memo = app(SchemaMemoService::class);

        return $memo instanceof SchemaMemoService ? $memo->columns($table) : Database::getColumnListing($table);
    }
}
