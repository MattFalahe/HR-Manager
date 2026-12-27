<?php

namespace HrManager\Tests\Fake;

use Carbon\Carbon;

/**
 * Stands in for Eloquent's own base class, so HR's models can be loaded, read
 * and written over Fake\Rows with the casts and scopes they declare themselves.
 *
 * A method it does not have throws, as a query builder with no such method
 * would, so a test cannot pass on an answer nobody gave.
 */
abstract class BaseModel
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function __construct(array $values = [])
    {
        $this->values = $values;
    }

    public static function __callStatic(string $method, array $arguments)
    {
        return (new ModelQuery(new static()))->$method(...$arguments);
    }

    public static function create(array $values): static
    {
        $table  = (new static())->tableName();
        $values = array_map([ModelQuery::class, 'plain'], $values);
        $values += ['id' => count(Rows::all($table)) + 1, 'created_at' => Carbon::now()->toDateTimeString()];
        Rows::table($table, array_merge(Rows::all($table), [$values]));

        return new static($values);
    }

    public static function updateOrCreate(array $match, array $values): static
    {
        $found = static::__callStatic('where', [array_key_first($match), reset($match)]);
        foreach (array_slice($match, 1, null, true) as $column => $value) {
            $found = $found->where($column, $value);
        }
        $found = $found->first();
        if ($found === null) {
            return static::create($match + $values);
        }
        $found->update($values);

        return $found;
    }

    public function update(array $values): bool
    {
        $this->values = array_merge($this->values, array_map([ModelQuery::class, 'plain'], $values));
        static::where('id', $this->values['id'])->update($values);

        return true;
    }

    /** A new row the first time, the same row after that. */
    public function save(): bool
    {
        if (!isset($this->values['id'])) {
            $this->values = static::create($this->values)->values;

            return true;
        }

        return $this->update($this->values);
    }

    public function hasMany(string $related, string $foreignKey): ModelQuery
    {
        return $related::where($foreignKey, $this->values['id'] ?? null);
    }

    public function delete(): bool
    {
        $table = $this->tableName();
        Rows::table($table, array_values(array_filter(
            Rows::all($table),
            fn (array $row) => $row['id'] !== $this->values['id']
        )));

        return true;
    }

    public function tableName(): string
    {
        return $this->table;
    }

    public function __get(string $name)
    {
        $value = $this->values[$name] ?? null;
        if ($value === null) {
            return null;
        }

        return match ($this->casts[$name] ?? null) {
            'datetime' => Carbon::parse($value),
            'date' => Carbon::parse($value)->startOfDay(),
            'boolean'  => (bool) $value,
            'integer'  => (int) $value,
            'array'    => is_array($value) ? $value : json_decode($value, true),
            default    => $value,
        };
    }

    public function __set(string $name, $value): void
    {
        $this->values[$name] = ModelQuery::plain($value);
    }

    public function __isset(string $name): bool
    {
        return $this->__get($name) !== null;
    }
}
