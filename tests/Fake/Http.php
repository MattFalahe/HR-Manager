<?php

namespace HrManager\Tests\Fake;

/**
 * Stands in for Illuminate\Support\Facades\Http, for the public ESI lookups HR
 * falls back on when a token is gone or SeAT does not know a name.
 *
 * A character the test did not place anywhere is left out of the answer, which
 * is how ESI's silence looks to the code. $down makes every call fail.
 */
final class Http
{
    /** @var array<int, int> character id => corp the public record shows */
    public static array $affiliations = [];

    /** @var array<int, array<int, array<string, mixed>>> character id => corporationhistory rows */
    public static array $histories = [];

    /** @var array<int, array{0:string, 1:string}> id => [name, category] the names endpoint knows */
    public static array $names = [];

    public static bool $down = false;

    /** @var array<int, int> ids ESI does not know; one of them refuses a whole batch */
    public static array $invalid = [];

    /** @var array<int, string> every URL asked for, newest last */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$affiliations = [];
        self::$histories = [];
        self::$names = [];
        self::$down = false;
        self::$invalid = [];
        self::$calls = [];
    }

    public static function withHeaders(array $headers): self
    {
        return new self();
    }

    public static function timeout(int $seconds): self
    {
        return new self();
    }

    public function post(string $url, array $ids): object
    {
        if (array_intersect($ids, self::$invalid) !== []) {
            return $this->answer($url, [], 400);
        }

        if (str_contains($url, '/universe/ids/')) {
            $asked = array_map('mb_strtolower', $ids);
            $body = [];
            foreach (self::$names as $id => [$name, $category]) {
                if (in_array(mb_strtolower($name), $asked, true)) {
                    $body[$category . 's'][] = ['id' => $id, 'name' => $name];
                }
            }

            return $this->answer($url, $body);
        }

        if (str_contains($url, '/universe/names/')) {
            return $this->answer($url, array_values(array_map(
                fn (int $id) => ['id' => $id, 'name' => self::$names[$id][0], 'category' => self::$names[$id][1]],
                array_filter($ids, fn (int $id) => isset(self::$names[$id]))
            )));
        }

        return $this->answer($url, array_values(array_map(
            fn (int $id) => ['character_id' => $id, 'corporation_id' => self::$affiliations[$id]],
            array_filter($ids, fn (int $id) => isset(self::$affiliations[$id]))
        )));
    }

    public function get(string $url): object
    {
        preg_match('~characters/(\d+)/corporationhistory~', $url, $found);

        return $this->answer($url, self::$histories[(int) ($found[1] ?? 0)] ?? []);
    }

    private function answer(string $url, array $body, int $status = 200): object
    {
        self::$calls[] = $url;

        return new class (self::$down ? 503 : $status, $body) {
            public function __construct(private int $status, private array $body)
            {
            }

            public function successful(): bool
            {
                return $this->status === 200;
            }

            public function status(): int
            {
                return $this->status;
            }

            public function json(): array
            {
                return $this->status === 200 ? $this->body : [];
            }
        };
    }
}
