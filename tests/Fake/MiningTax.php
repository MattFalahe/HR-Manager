<?php

namespace HrManager\Tests\Fake;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Stands in for Mining Manager's bill. HR asks the bill itself what is due and
 * whether it is late, so rows have to come back as something that can answer.
 */
final class MiningTax extends Model
{
    protected static string $table = 'mining_taxes';

    /** @param array<string, mixed> $bill */
    public function __construct(private array $bill) {}

    public static function whereIn(string $column, $values): object
    {
        return new class (parent::whereIn($column, $values)) {
            public function __construct(private Query $query) {}

            public function where($column, $operator = null, $value = null): self
            {
                $this->query->where($column, $operator, $value);

                return $this;
            }

            public function orderBy(string $column, string $direction = 'asc'): self
            {
                return $this;
            }

            public function get(): Collection
            {
                return $this->query->get()->map(fn (object $row) => new MiningTax((array) $row));
            }
        };
    }

    public function __get(string $name)
    {
        return $this->bill[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->bill[$name]);
    }

    public function getAmountDue(): float
    {
        return max(0.0, $this->bill['amount_owed'] - ($this->bill['waived_amount'] ?? 0));
    }

    public function isOverdue(): bool
    {
        return !in_array($this->bill['status'], ['paid', 'waived', 'exempted'], true)
            && now()->greaterThan(Carbon::parse($this->bill['due_date'])->endOfDay());
    }
}
