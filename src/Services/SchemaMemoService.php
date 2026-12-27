<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What HrManager\Support\Schema remembers. Bound scoped: it lives as long as
 * one request or one queued job, so a worker that has been up for days sees a
 * table that came with an update as soon as its next job starts.
 */
class SchemaMemoService
{
    /** @var array<string, true>|null every table by name, null until the first question */
    private ?array $tables = null;

    /** @var array<string, bool> single answers, for a Laravel that cannot list the tables */
    private array $single = [];

    /** @var array<string, string[]> */
    private array $columns = [];

    public function hasTable(string $table): bool
    {
        if (!method_exists(Schema::getFacadeRoot(), 'getTables')) {
            return $this->single[$table] ??= Schema::hasTable($table);
        }

        // Only kept once the list is read, so a database that was away for a
        // moment doesn't leave the rest of the request believing there is nothing.
        $this->tables ??= array_fill_keys(array_map('strtolower', array_column(Schema::getTables(), 'name')), true);

        return isset($this->tables[strtolower(DB::getTablePrefix() . $table)]);
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array(strtolower($column), array_map('strtolower', $this->columns($table)), true);
    }

    /** @return string[] */
    public function columns(string $table): array
    {
        return $this->columns[$table] ??= Schema::getColumnListing($table);
    }

    /** Migrations have just run, so what was true a moment ago may not be. */
    public function forget(): void
    {
        $this->tables = null;
        $this->single = [];
        $this->columns = [];
    }
}
