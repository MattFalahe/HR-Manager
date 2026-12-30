<?php

namespace HrManager\Tests\Fake;

use Illuminate\Support\Collection;

/**
 * As much of Eloquent's builder as HR's own models are read and written with,
 * over Fake\Rows. A scope is looked up on the model, so the real one runs.
 */
final class ModelQuery
{
    /** @var array<int, array{0:string, 1:\Closure}> joined in order, and before or as SQL would not */
    private array $tests = [];

    private ?string $newestBy = null;

    /** @var array<int, string> */
    private array $orderedBy = [];

    private ?int $limit = null;

    public function __construct(private BaseModel $model)
    {
    }

    public static function plain($value)
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
    }

    public function query(): self
    {
        return $this;
    }

    public function where($column, $operator = null, $value = null): self
    {
        if ($column instanceof \Closure) {
            $group = new self($this->model);
            $column($group);

            return $this->add('and', fn (array $row) => $group->passes($row));
        }
        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        return $this->add('and', $this->compare($column, $operator, $value));
    }

    public function orWhere($column, ?string $operator = null, $value = null): self
    {
        if ($column instanceof \Closure) {
            $group = new self($this->model);
            $column($group);

            // Laravel drops brackets with nothing in them.
            return $group->tests === [] ? $this : $this->add('or', fn (array $row) => $group->passes($row));
        }

        return $this->add('or', $this->compare($column, $operator, $value));
    }

    private function compare(string $column, string $operator, $value): \Closure
    {
        $value = self::plain($value);

        return function (array $row) use ($column, $operator, $value) {
            $held = $row[$column] ?? null;

            return $held !== null && match ($operator) {
                '='  => $held == $value,
                '!=' => $held != $value,
                '>=' => $held >= $value,
                '<=' => $held <= $value,
                '<'  => $held < $value,
                '>'  => $held > $value,
                // Contains, the only pattern the code under test writes, and
                // blind to case as MySQL's collation is.
                'like' => mb_stripos((string) $held, trim($value, '%')) !== false,
            };
        };
    }

    public function whereIn(string $column, array $values): self
    {
        return $this->add('and', fn (array $row) => in_array($row[$column] ?? null, $values));
    }

    public function whereNotIn(string $column, array $values): self
    {
        // As in SQL, nothing is not outside a list either.
        return $this->add('and', fn (array $row) => ($row[$column] ?? null) !== null && !in_array($row[$column], $values));
    }

    public function orWhereIn(string $column, array $values): self
    {
        return $this->add('or', fn (array $row) => in_array($row[$column] ?? null, $values));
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
        return $this->add('and', fn (array $row) => ($row[$column] ?? null) === null);
    }

    public function whereNotNull(string $column): self
    {
        return $this->add('and', fn (array $row) => ($row[$column] ?? null) !== null);
    }

    public function orWhereNull(string $column): self
    {
        return $this->add('or', fn (array $row) => ($row[$column] ?? null) === null);
    }

    public function orderByDesc(string $column): self
    {
        $this->newestBy = $column;

        return $this;
    }

    public function orderBy(string $column): self
    {
        $this->orderedBy[] = $column;

        return $this;
    }

    public function delete(): int
    {
        $rows = Rows::all($this->model->tableName());
        $kept = array_values(array_filter($rows, fn (array $row) => !$this->passes($row)));
        Rows::table($this->model->tableName(), $kept);

        return count($rows) - count($kept);
    }

    public function limit(int $rows): self
    {
        $this->limit = $rows;

        return $this;
    }

    public function get($columns = ['*']): Collection
    {
        $rows = array_values(array_filter(Rows::all($this->model->tableName()), fn (array $row) => $this->passes($row)));
        if ($this->newestBy !== null) {
            usort($rows, fn (array $a, array $b) => ($b[$this->newestBy] ?? null) <=> ($a[$this->newestBy] ?? null));
        }
        if ($this->orderedBy !== []) {
            $key = fn (array $row) => array_map(fn (string $column) => $row[$column] ?? null, $this->orderedBy);
            usort($rows, fn (array $a, array $b) => $key($a) <=> $key($b));
        }
        $class = get_class($this->model);

        return new Collection(array_map(fn (array $row) => new $class($row), array_slice($rows, 0, $this->limit)));
    }

    public function pluck(string $column): Collection
    {
        return $this->get()->map(fn ($model) => $model->$column);
    }

    public function first()
    {
        return $this->get()->first();
    }

    public function count(): int
    {
        return $this->get()->count();
    }

    public function exists(): bool
    {
        return $this->get()->isNotEmpty();
    }

    public function update(array $values): int
    {
        $values  = array_map([self::class, 'plain'], $values);
        $changed = 0;
        $rows    = [];
        foreach (Rows::all($this->model->tableName()) as $row) {
            $hit = $this->passes($row);
            $changed += $hit ? 1 : 0;
            $rows[] = $hit ? array_merge($row, $values) : $row;
        }
        Rows::table($this->model->tableName(), $rows);

        return $changed;
    }

    public function __call(string $method, array $arguments)
    {
        $scope = 'scope' . ucfirst($method);
        if (!method_exists($this->model, $scope)) {
            throw new \BadMethodCallException("Fake\\ModelQuery has no {$method}().");
        }

        return $this->model->$scope($this, ...$arguments);
    }

    private function add(string $join, \Closure $test): self
    {
        $this->tests[] = [$join, $test];

        return $this;
    }

    private function passes(array $row): bool
    {
        $passes = true;
        foreach ($this->tests as $i => [$join, $test]) {
            $passes = $join === 'or' && $i > 0 ? $passes || $test($row) : $passes && $test($row);
        }

        return $passes;
    }
}
