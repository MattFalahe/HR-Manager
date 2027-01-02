<?php

namespace HrManager\Services;

use HrManager\Support\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which SeAT squads an info board post is for.
 *
 * It only ever narrows down who reads a post. The corporation comes first:
 * whoever is in the squad and has nobody in the corporation sees nothing. A
 * squad SeAT no longer has stays on the post, so deleting one closes a post
 * and never opens it to everybody.
 */
class BoardSquadService
{
    private const TABLE = 'hr_manager_board_post_squads';

    /** The posts this account may read because of a squad it is in. */
    public function postsFor(int $userId): array
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasTable('squad_member')) {
            return [];
        }
        $squads = self::ids(DB::table('squad_member')->where('user_id', $userId)->pluck('squad_id'));

        return $squads === [] ? [] : self::ids(DB::table(self::TABLE)->whereIn('squad_id', $squads)->pluck('post_id'));
    }

    /**
     * @param  array<int>  $postIds
     * @return array<int, array<int>>  squad ids by post id, without the posts that have none
     */
    public function of(array $postIds): array
    {
        $out = [];
        if ($postIds !== [] && Schema::hasTable(self::TABLE)) {
            foreach (DB::table(self::TABLE)->whereIn('post_id', $postIds)->get(['post_id', 'squad_id']) as $row) {
                $out[(int) $row->post_id][] = (int) $row->squad_id;
            }
        }

        return array_map(function (array $squads) {
            sort($squads);

            return $squads;
        }, $out);
    }

    /** @param array<int> $squadIds */
    public function set(int $postId, array $squadIds): void
    {
        DB::table(self::TABLE)->where('post_id', $postId)->delete();
        foreach ($squadIds as $squadId) {
            DB::table(self::TABLE)->insert(['post_id' => $postId, 'squad_id' => $squadId]);
        }
    }

    /**
     * What the form offers: the squads SeAT shows this person, and the ones the
     * post has already, whether they can see those or not. Otherwise saving a
     * changed text would quietly drop them.
     *
     * @param  array<int>  $kept
     * @return array<int, string>  names by id
     */
    public function choices(array $kept = []): array
    {
        $out = $this->shownToWriter();
        foreach (array_diff($kept, array_keys($out)) as $id) {
            $out[$id] = null;
        }
        $unseen = array_keys($out, null, true);
        $exists = $unseen === [] ? [] : $this->named($unseen);
        foreach ($unseen as $id) {
            $out[$id] = trans('hr-manager::board.' . (isset($exists[$id]) ? 'squad_hidden' : 'squad_gone'), ['id' => $id]);
        }

        return $out;
    }

    /**
     * The squads that were ticked, or null when one of them can't be. Never
     * less than what was sent: a post for a squad that is gone since the form
     * was opened must not turn into one for everybody.
     *
     * @param  array<int>  $kept  the ones the post has now
     * @return ?array<int>
     */
    public function ticked($typed, array $kept = []): ?array
    {
        if ($typed === null || $typed === '' || $typed === []) {
            return [];
        }
        if (!is_array($typed) || array_filter($typed, fn ($id) => !is_scalar($id) || (int) $id <= 0) !== []) {
            return null;
        }
        $ids = self::ids($typed);
        sort($ids);

        return array_diff($ids, array_keys($this->choices($kept))) === [] ? $ids : null;
    }

    /**
     * The badges on these posts for somebody reading them. A hidden squad is
     * only named to the people in it. A hidden automatic one isn't named at
     * all: SeAT shows those to their moderators and its admins, and not even
     * to the people in them.
     *
     * @param  iterable<\HrManager\Models\BoardPost>  $posts
     * @return array<int, array<int, string>>  names by post id
     */
    public function badgesFor(iterable $posts, int $userId): array
    {
        $of = $this->of(self::limited($posts));
        if ($of === []) {
            return [];
        }
        $ids  = array_values(array_unique(array_merge(...array_values($of))));
        $mine = self::ids(DB::table('squad_member')->where('user_id', $userId)->whereIn('squad_id', $ids)->pluck('squad_id'));
        $named = array_filter(
            $this->named($ids),
            fn (object $squad) => match ($squad->type) {
                'hidden'      => in_array((int) $squad->id, $mine, true),
                'hidden-auto' => false,
                default       => true,
            }
        );

        return array_map(fn (array $squads) => array_values(array_map(
            fn (object $squad) => (string) $squad->name,
            array_intersect_key($named, array_flip($squads))
        )), $of);
    }

    /**
     * The same for whoever writes them, with the squads that are gone.
     *
     * @param  iterable<\HrManager\Models\BoardPost>  $posts
     * @return array<int, array{names: array<int, string>, nobody: bool}>  by post id
     */
    public function badgesForWriter(iterable $posts): array
    {
        $limited = self::limited($posts);
        if ($limited === []) {
            return [];
        }
        $of     = $this->of($limited);
        $ids    = $of === [] ? [] : array_values(array_unique(array_merge(...array_values($of))));
        $names  = $this->choices($ids);
        $exists = $ids === [] ? [] : $this->named($ids);

        $out = [];
        foreach ($limited as $postId) {
            $squads = $of[$postId] ?? [];
            $out[$postId] = [
                'names'  => array_values(array_intersect_key($names, array_flip($squads))),
                'nobody' => array_intersect_key($exists, array_flip($squads)) === [],
            ];
        }

        return $out;
    }

    /** How many posts nobody can read, because every squad they are for is gone. */
    public function unreadable(): int
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn('hr_manager_board_posts', 'squads_only')) {
            return 0;
        }
        $limited = self::ids(DB::table('hr_manager_board_posts')->where('squads_only', true)->pluck('id'));
        $of      = $this->of($limited);
        $exists  = $of === [] ? [] : $this->named(array_values(array_unique(array_merge(...array_values($of)))));

        return count(array_filter($limited, fn (int $id) => array_intersect_key($exists, array_flip($of[$id] ?? [])) === []));
    }

    /**
     * The squads SeAT lets the person signed in see, by its own rule: a hidden
     * one only if they are in it, run it, or are a SeAT admin, and a hidden
     * automatic one only if they run it or are a SeAT admin.
     *
     * @return array<int, ?string>  names by id
     */
    protected function shownToWriter(): array
    {
        if (!class_exists(\Seat\Web\Models\Squads\Squad::class) || !Schema::hasTable('squads')) {
            return [];
        }

        return \Seat\Web\Models\Squads\Squad::orderBy('name')->get(['id', 'name'])
            ->mapWithKeys(fn ($squad) => [(int) $squad->id => (string) $squad->name])->all();
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, object>  id, name and type, by id
     */
    private function named(array $ids): array
    {
        return Schema::hasTable('squads')
            ? DB::table('squads')->whereIn('id', $ids)->get(['id', 'name', 'type'])->keyBy(fn ($squad) => (int) $squad->id)->all()
            : [];
    }

    /** @return array<int> the ids of the posts that are not for everybody */
    private static function limited(iterable $posts): array
    {
        return Collection::make($posts)->filter(fn ($post) => $post->squads_only)->map(fn ($post) => (int) $post->id)->values()->all();
    }

    /** @return array<int> */
    private static function ids(iterable $values): array
    {
        return Collection::make($values)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
