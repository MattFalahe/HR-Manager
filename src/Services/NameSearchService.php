<?php

namespace HrManager\Services;

use HrManager\Models\StandingEntry;
use HrManager\Support\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The search behind every field that takes the names of characters,
 * corporations or alliances.
 *
 * EVE only answers for a whole name, so part of one can only be looked for
 * among the names SeAT has come across. Anybody else is asked for by their
 * full name, and only when whoever searches wants it: a request for every
 * pause in the typing would be one for every half a name.
 */
class NameSearchService
{
    public const MIN_LENGTH = 3;
    public const MAX_LENGTH = 100;

    private const PER_TYPE = 6;
    private const ONE_TYPE = 12;

    /** What is read before the best are picked. */
    private const CANDIDATES = 40;

    private const EVE_CACHE_SECONDS = 600;

    private const TABLES = [
        StandingEntry::TYPE_ALLIANCE    => ['alliances', 'alliance_id', true],
        StandingEntry::TYPE_CORPORATION => ['corporation_infos', 'corporation_id', true],
        StandingEntry::TYPE_CHARACTER   => ['character_infos', 'character_id', false],
    ];

    public function __construct(private NameResolutionService $names)
    {
    }

    /** Whoever has a page with such a field on it. */
    public static function mayUse($user): bool
    {
        return $user !== null
            && ($user->can('hr-manager.recruiter') || $user->can('hr-manager.director') || $user->can('hr-manager.admin'));
    }

    /**
     * @param  array<string> $types
     * @return array<int, array{id:int, type:string, name:string, ticker:?string, corporation:?string, fill:string}> best match first
     */
    public function search(string $typed, array $types): array
    {
        $typed = trim($typed);
        if (mb_strlen($typed) < self::MIN_LENGTH || mb_strlen($typed) > self::MAX_LENGTH) {
            return [];
        }

        $found = [];
        foreach ($types as $type) {
            $rows = array_map(
                fn (array $row) => $row + ['rank' => $this->rank($row, $typed)],
                array_values($this->candidates($typed, $type))
            );
            usort($rows, fn ($a, $b) => [$a['rank'], mb_strtolower($a['name'])] <=> [$b['rank'], mb_strtolower($b['name'])]);
            $found = array_merge($found, array_slice($rows, 0, count($types) > 1 ? self::PER_TYPE : self::ONE_TYPE));
        }
        // Stable, so what matches equally well stays in the order of the types.
        usort($found, fn ($a, $b) => $a['rank'] <=> $b['rank']);

        return $this->finish($found, $types);
    }

    /**
     * Everybody in EVE with exactly this name.
     *
     * @param  array<string> $types
     * @return array<int, array{id:int, type:string, name:string, ticker:?string, corporation:?string, fill:string}>|null null when EVE gave no answer
     */
    public function inEve(string $name, array $types): ?array
    {
        $key = 'hr-find-' . md5(mb_strtolower($name) . '|' . implode(',', $types));
        $rows = Cache::get($key);
        if (!is_array($rows)) {
            $rows = $this->names->lookUpInEve($name, $types);
            if ($rows === null) {
                return null;
            }
            Cache::put($key, $rows, self::EVE_CACHE_SECONDS);
        }

        return $this->finish(array_map(
            fn (array $row) => ['id' => $row['id'], 'type' => $row['category'], 'name' => $row['name'], 'ticker' => null],
            $rows
        ), $types);
    }

    /** @return array<int, array{id:int, type:string, name:string, ticker:?string}> by id */
    private function candidates(string $typed, string $type): array
    {
        $like = addcslashes($typed, '\\%_');
        $first = 'CASE WHEN name LIKE ? THEN 0 WHEN name LIKE ? THEN 1 ELSE 2 END, name';
        $order = [$like . '%', '% ' . $like . '%'];
        [$table, $idColumn, $hasTicker] = self::TABLES[$type];
        $out = [];

        $keep = function ($rows, string $idColumn) use (&$out, $type) {
            foreach ($rows as $row) {
                $id = (int) $row->{$idColumn};
                if ($this->names->isUsableName($row->name)) {
                    $out[$id] ??= ['id' => $id, 'type' => $type, 'name' => (string) $row->name, 'ticker' => ($row->ticker ?? null) ?: null];
                }
            }
        };

        if (Schema::hasTable($table)) {
            $columns = $hasTicker ? [$idColumn, 'name', 'ticker'] : [$idColumn, 'name'];
            $keep(DB::table($table)->where('name', 'like', '%' . $like . '%')->orderByRaw($first, $order)->limit(self::CANDIDATES)->get($columns), $idColumn);
            if ($hasTicker) {
                $keep(DB::table($table)->where('ticker', $typed)->limit(self::CANDIDATES)->get($columns), $idColumn);
            }
        }
        if (Schema::hasTable('universe_names')) {
            $keep(DB::table('universe_names')->where('category', $type)->where('name', 'like', '%' . $like . '%')
                ->orderByRaw($first, $order)->limit(self::CANDIDATES)->get(['entity_id', 'name']), 'entity_id');
        }

        return $out;
    }

    private function rank(array $row, string $typed): int
    {
        $name = mb_strtolower($row['name']);
        $typed = mb_strtolower($typed);

        return match (true) {
            $name === $typed                                      => 0,
            mb_strtolower((string) $row['ticker']) === $typed     => 1,
            str_starts_with($name, $typed)                        => 2,
            str_contains($name, ' ' . $typed)                     => 3,
            default                                               => 4,
        };
    }

    /**
     * What tells two results apart, and what goes into the field for each.
     *
     * @param array<int, array{id:int, type:string, name:string, ticker:?string}> $rows
     * @param array<string> $types
     */
    private function finish(array $rows, array $types): array
    {
        $corporations = $this->corporationsOf(array_column(
            array_filter($rows, fn ($row) => $row['type'] === StandingEntry::TYPE_CHARACTER),
            'id'
        ));
        $shared = count($types) > 1 ? $this->shared($rows, $types) : [];

        return array_map(fn (array $row) => [
            'id'          => $row['id'],
            'type'        => $row['type'],
            'name'        => $row['name'],
            'ticker'      => $row['ticker'],
            'corporation' => $corporations[$row['id']] ?? null,
            // The field is read back by name. One that only has digits, or that
            // more than one of them has, would lead to somebody else.
            'fill'        => ctype_digit(str_replace(' ', '', $row['name'])) || isset($shared[mb_strtolower($row['name'])])
                ? (string) $row['id']
                : $row['name'],
        ], $rows);
    }

    /** @return array<int, string> corporation name by character id */
    private function corporationsOf(array $characterIds): array
    {
        if ($characterIds === [] || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        $of = DB::table('character_affiliations')->whereIn('character_id', $characterIds)->pluck('corporation_id', 'character_id')->all();
        $ids = array_values(array_unique(array_filter(array_map('intval', $of))));
        if ($ids === []) {
            return [];
        }

        $names = DB::table('corporation_infos')->whereIn('corporation_id', $ids)->pluck('name', 'corporation_id')->all();
        $missing = array_values(array_diff($ids, array_keys($names)));
        if ($missing !== [] && Schema::hasTable('universe_names')) {
            $names += DB::table('universe_names')->whereIn('entity_id', $missing)->pluck('name', 'entity_id')->all();
        }

        return array_filter(array_map(fn ($id) => $names[(int) $id] ?? null, $of));
    }

    /**
     * Names that more than one of them has, a corporation and its alliance for
     * the most part.
     *
     * @return array<string, true> by lowercased name
     */
    private function shared(array $rows, array $types): array
    {
        $names = array_values(array_unique(array_column($rows, 'name')));
        if ($names === []) {
            return [];
        }

        $ids = [];
        foreach ($types as $type) {
            [$table, $idColumn] = self::TABLES[$type];
            if (Schema::hasTable($table)) {
                foreach (DB::table($table)->whereIn('name', $names)->get([$idColumn, 'name']) as $row) {
                    $ids[mb_strtolower((string) $row->name)][(int) $row->{$idColumn}] = true;
                }
            }
        }
        if (Schema::hasTable('universe_names')) {
            foreach (DB::table('universe_names')->whereIn('category', $types)->whereIn('name', $names)->get(['entity_id', 'name']) as $row) {
                $ids[mb_strtolower((string) $row->name)][(int) $row->entity_id] = true;
            }
        }
        // What EVE has just answered may not be stored anywhere yet.
        foreach ($rows as $row) {
            $ids[mb_strtolower($row['name'])][$row['id']] = true;
        }

        return array_map(fn () => true, array_filter($ids, fn (array $having) => count($having) > 1));
    }
}
