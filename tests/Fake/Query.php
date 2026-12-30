<?php

namespace HrManager\Tests\Fake;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * As much of Laravel's query builder as HR's reads use, over Fake\Rows.
 *
 * Only the call shapes the code under test actually writes are supported. A
 * shape it does not support throws rather than quietly answering wrongly,
 * because a fake that invents an answer turns a test into a rubber stamp.
 */
final class Query
{
    private string $table;
    private array $wheres = [];
    private array $groupBy = [];
    private ?string $selectRaw = null;
    private bool $distinct = false;

    public function __construct(string $table)
    {
        // "killmail_attackers as ka" is the table before the "as".
        $this->table = preg_replace('/\s+as\s+\w+$/i', '', $table);
    }

    public function where($column, $operator = null, $value = null): self
    {
        // Closure wheres are nested groups and the reads under test have none.
        // Checked with instanceof rather than is_callable, which is true for
        // 'date' (a PHP function) and would silently drop that clause.
        if ($column instanceof \Closure) {
            throw new \RuntimeException('Fake\Query does not support a closure where.');
        }

        if ($value === null && $operator !== null) {
            $value = $operator;
            $operator = '=';
        }

        $this->wheres[] = ['kind' => 'compare', 'column' => $column, 'operator' => $operator, 'value' => $value];

        return $this;
    }

    public function whereIn(string $column, $values): self
    {
        if (preg_match('/^LOWER\((\w+)\)$/', $column, $found)) {
            $this->wheres[] = ['kind' => 'in lowercase', 'column' => $found[1], 'value' => (array) $values];

            return $this;
        }

        $this->wheres[] = [
            'kind'   => 'in',
            'column' => $column,
            'value'  => $values instanceof Collection ? $values->all() : (array) $values,
        ];

        return $this;
    }

    /** Only the one raw condition HR writes: a floor under an amount of either sign. */
    public function whereRaw(string $sql, array $bindings = []): self
    {
        if (!preg_match('/^ABS\((\w+)\) >= \?$/', $sql, $found)) {
            throw new \RuntimeException('Fake\Query cannot answer ' . $sql);
        }
        $this->wheres[] = ['kind' => 'abs', 'column' => $found[1], 'value' => $bindings[0]];

        return $this;
    }

    public function whereNotIn(string $column, $values): self
    {
        $this->whereIn($column, $values);
        $this->wheres[count($this->wheres) - 1]['kind'] = 'not in';

        return $this;
    }

    /** In front of exists() or first(), which stop at one, or a cap no fixture reaches. */
    public function limit(int $rows): self
    {
        return $this;
    }

    public function when($condition, \Closure $then): self
    {
        if ($condition) {
            $then($this);
        }

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->wheres[] = ['kind' => 'null', 'column' => $column];

        return $this;
    }

    public function groupBy(...$columns): self
    {
        $this->groupBy = $columns;

        return $this;
    }

    public function selectRaw(string $raw): self
    {
        $this->selectRaw = $raw;

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        return $this;
    }

    /** Which rows come first only matters to a limit, and that keeps them all. */
    public function orderByRaw(string $sql, array $bindings = []): self
    {
        return $this;
    }

    public function distinct(): self
    {
        $this->distinct = true;

        return $this;
    }

    /**
     * A join is a no-op: the fixtures are one flat row set per table, and a
     * joined read is written against whichever table carries the columns.
     */
    public function join(...$arguments): self
    {
        return $this;
    }

    public function get($columns = ['*']): Collection
    {
        $this->recordRead($this->groupBy ? 'grouped' : 'rows');

        $rows = $this->matching();

        if (empty($this->groupBy)) {
            return new Collection(array_map(fn (array $row) => (object) $row, $rows));
        }

        return new Collection($this->aggregate($rows));
    }

    public function sum(string $column)
    {
        $this->recordRead('sum ' . $column);

        return array_sum(array_map(fn (array $row) => (float) ($row[$this->bare($column)] ?? 0), $this->matching()));
    }

    public function max(string $column)
    {
        $this->recordRead('max ' . $column);

        $best = null;
        foreach ($this->matching() as $row) {
            $value = $row[$this->bare($column)] ?? null;
            if ($value !== null && ($best === null || (string) $value > (string) $best)) {
                $best = $value;
            }
        }

        return $best;
    }

    public function pluck(string $column, ?string $key = null): Collection
    {
        $this->recordRead('pluck ' . $column);

        $column = $this->bare($column);
        $out = [];
        foreach ($this->matching() as $row) {
            if ($key !== null) {
                $out[$row[$this->bare($key)]] = $row[$column] ?? null;
            } else {
                $out[] = $row[$column] ?? null;
            }
        }

        $plucked = new Collection($out);

        return $this->distinct ? $plucked->unique()->values() : $plucked;
    }

    public function count(): int
    {
        $this->recordRead('count');

        return count($this->matching());
    }

    public function exists(): bool
    {
        $this->recordRead('exists');

        return $this->matching() !== [];
    }

    public function value(string $column)
    {
        return ((array) $this->first())[$this->bare($column)] ?? null;
    }

    /** One row, or a list of them. */
    public function insert(array $values): bool
    {
        Rows::table($this->table, array_merge(Rows::all($this->table), array_is_list($values) ? $values : [$values]));

        return true;
    }

    public function insertGetId(array $values): int
    {
        $id = 1 + (int) max([0, ...array_column(Rows::all($this->table), 'id')]);
        $this->insert(['id' => $id] + $values);

        return $id;
    }

    /** The one table written this way is keyed on every column it is given. */
    public function insertOrIgnore(array $values): int
    {
        foreach (Rows::all($this->table) as $row) {
            if (array_intersect_key($row, $values) == $values) {
                return 0;
            }
        }
        $this->insert($values);

        return 1;
    }

    public function update(array $values): int
    {
        $hits = $this->matching();
        Rows::table($this->table, array_map(
            fn (array $row) => in_array($row, $hits, true) ? array_merge($row, $values) : $row,
            Rows::all($this->table)
        ));

        return count($hits);
    }

    public function delete(): int
    {
        $hits = $this->matching();
        Rows::table($this->table, array_values(array_filter(Rows::all($this->table), fn (array $row) => !in_array($row, $hits, true))));

        return count($hits);
    }

    /** One process, so there is nobody to lock out. */
    public function lockForUpdate(): self
    {
        return $this;
    }

    public function updateOrInsert(array $match, array $values): bool
    {
        $rows = Rows::all($this->table);
        foreach ($rows as $i => $row) {
            if (array_intersect_assoc($match, $row) === $match) {
                $rows[$i] = array_merge($row, $values);
                Rows::table($this->table, $rows);

                return true;
            }
        }
        Rows::table($this->table, array_merge($rows, [array_merge($match, $values)]));

        return true;
    }

    public function first($columns = ['*'])
    {
        $this->recordRead('first');

        $rows = $this->matching();

        return $rows === [] ? null : (object) $rows[0];
    }

    // -----------------------------------------------------------------

    /**
     * SUM(), MAX(), a month out of DATE_FORMAT() and plain columns, grouped by
     * the plain columns and the month, as a driver would answer them.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, object>
     */
    private function sums(array $rows, string $raw): array
    {
        $fields = [];
        foreach (preg_split('/,(?![^(]*\))/', $raw) as $field) {
            if (!preg_match('/^\s*(?:(SUM|MAX|COUNT|DATE_FORMAT)\((\w+|\*)[^)]*\)\s+AS\s+(\w+)|(\w+))\s*$/i', $field, $found)) {
                throw new \RuntimeException('Fake\Query cannot answer ' . $field);
            }
            $fields[] = isset($found[4]) ? ['PLAIN', $found[4], $found[4]] : [strtoupper($found[1]), $found[2], $found[3]];
        }

        $out = [];
        foreach ($rows as $row) {
            $key = [];
            foreach ($fields as [$what, $column, $alias]) {
                if ($what === 'PLAIN') {
                    $key[$alias] = $row[$column];
                } elseif ($what === 'DATE_FORMAT') {
                    $key[$alias] = substr((string) $row[$column], 0, 7);
                }
            }
            if (array_diff(array_map([$this, 'bare'], $this->groupBy), array_keys($key)) !== []) {
                throw new \RuntimeException('Fake\Query was asked to group by a column that is not selected.');
            }

            $at = implode('|', $key);
            $record = $out[$at] ?? (object) $key;
            foreach ($fields as [$what, $column, $alias]) {
                if ($what === 'SUM') {
                    $record->$alias = ($record->$alias ?? 0) + ($row[$column] ?? 0);
                } elseif ($what === 'COUNT') {
                    $record->$alias = ($record->$alias ?? 0) + 1;
                } elseif ($what === 'MAX') {
                    $record->$alias = max($record->$alias ?? '', (string) $row[$column]);
                }
            }
            $out[$at] = $record;
        }

        return array_values($out);
    }

    private function recordRead(string $kind): void
    {
        Rows::$reads[] = $this->table . ' [' . $kind . ']';
    }

    /** A joined read qualifies its columns; the fixture holds them bare. */
    private function bare(string $column): string
    {
        $at = strrpos($column, '.');

        return $at === false ? $column : substr($column, $at + 1);
    }

    /** @return array<int, array<string, mixed>> */
    private function matching(): array
    {
        $out = [];

        foreach (Rows::all($this->table) as $row) {
            foreach ($this->wheres as $where) {
                if (!$this->passes($row, $where)) {
                    continue 2;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    private function passes(array $row, array $where): bool
    {
        $have = $row[$this->bare($where['column'])] ?? null;

        if ($where['kind'] === 'null') {
            return $have === null;
        }

        if ($where['kind'] === 'abs') {
            return abs((float) $have) >= (float) $where['value'];
        }

        if ($where['kind'] === 'in') {
            foreach ($where['value'] as $candidate) {
                if ((string) $have === (string) $candidate) {
                    return true;
                }
            }

            return false;
        }

        if ($where['kind'] === 'in lowercase') {
            return in_array(mb_strtolower((string) $have), $where['value'], true);
        }

        if ($where['kind'] === 'not in') {
            return !in_array((string) $have, array_map('strval', $where['value']), true);
        }

        $want = $where['value'] instanceof Carbon
            ? $where['value']->toDateTimeString()
            : (string) $where['value'];

        return match ($where['operator']) {
            '='  => (string) $have === $want,
            // As in SQL, nothing is not unequal to something.
            '!=' => $have !== null && (string) $have !== $want,
            '>=' => (string) $have >= $want,
            '>'  => (string) $have > $want,
            '<=' => (string) $have <= $want,
            '<'  => (string) $have < $want,
            // Contains, the only pattern the code under test writes. An escaped
            // % or _ is that character, and case does not matter, as in MySQL.
            'like' => str_contains(mb_strtolower((string) $have), mb_strtolower(stripslashes(substr($want, 1, -1)))),
            default => throw new \RuntimeException('Fake\Query does not support the operator ' . $where['operator']),
        };
    }

    /**
     * Grouped aggregate. The aliases come out of the selectRaw the caller
     * wrote, which is how a real driver would label them, so a renamed alias
     * shows up as a failing test rather than a silently empty column.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, object>
     */
    private function aggregate(array $rows): array
    {
        $raw = (string) $this->selectRaw;

        if (preg_match('/SUM\(|COUNT\(|AS newest\b/', $raw)) {
            return $this->sums($rows, $raw);
        }

        if (!preg_match('/MAX\(`?([a-z_]+)`?\)/i', $raw, $found)) {
            throw new \RuntimeException('Fake\Query only aggregates MAX() and SUM(): ' . $raw);
        }
        $dateColumn = $found[1];
        $keyColumn = $this->bare($this->groupBy[count($this->groupBy) - 1]);

        $newest = [];
        foreach ($rows as $row) {
            $bucket = implode('|', array_map(fn ($c) => (string) ($row[$this->bare($c)] ?? ''), $this->groupBy));
            if (!isset($newest[$bucket]) || (string) $row[$dateColumn] > (string) $newest[$bucket][$dateColumn]) {
                $newest[$bucket] = $row;
            }
        }

        $out = [];
        foreach ($newest as $row) {
            $record = new \stdClass();
            if (str_contains($raw, 'AS char_key')) {
                $record->char_key = $row[$keyColumn];
            }
            if (str_contains($raw, 'AS corp_key')) {
                $record->corp_key = $row['corporation_id'];
            }
            if (str_contains($raw, 'AS last_seen')) {
                $record->last_seen = $row[$dateColumn];
            }
            $out[] = $record;
        }

        return $out;
    }
}
