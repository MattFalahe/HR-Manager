<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\BoardPost;
use HrManager\Support\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The info board: news HR writes for the members of one corporation, on a tab
 * of My Corp. Recruiters have one of their own, on the HR Dashboard.
 *
 * Members are who everything here asks for unless told otherwise, so a post
 * for recruiters can't reach My Corp because somebody forgot to say so.
 *
 * It is not the message from HR on the Overview tab. That is one text that
 * stays until it is changed. Posts have a date, pile up, and members are told
 * which ones are new to them.
 */
class BoardService
{
    public const MEMBERS = 'members';
    public const RECRUITERS = 'recruiters';

    /** Who can read a post => the permission to write one. */
    public const PERMISSIONS = [
        self::MEMBERS    => 'hr-manager.board',
        self::RECRUITERS => 'hr-manager.recruiter_board',
    ];

    /** As wide as the column. */
    public const MAX_TITLE = 150;
    public const MAX_TEXT = 10000;

    public const PER_PAGE = 15;

    /**
     * How long a post counts as new to somebody who does not open the board. A
     * pinned one always does: whoever joins should find the rules, not a year
     * of old news.
     */
    public const NEW_DAYS = 30;

    public function __construct(private BoardSquadService $squads)
    {
    }

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_board_posts') && Schema::hasTable('hr_manager_board_reads')
            && Schema::hasColumn('hr_manager_board_posts', 'audience') && Schema::hasColumn('hr_manager_board_posts', 'squads_only');
    }

    /** An add-on like surveys: directors and admins can write without it. */
    public static function mayWrite($user, string $audience = self::MEMBERS): bool
    {
        return $user !== null
            && ($user->can(self::PERMISSIONS[$audience]) || $user->can('hr-manager.director') || $user->can('hr-manager.admin'));
    }

    /** Whether this member has anything to read in this corporation. */
    public function hasAny(int $userId, int $corporationId): bool
    {
        return $this->available() && $this->visible($userId, $corporationId)->exists();
    }

    /** What a member sees, pinned posts first. */
    public function forMember(int $userId, int $corporationId)
    {
        return $this->visible($userId, $corporationId)->orderByDesc('pinned')->orderByDesc('id')->paginate(self::PER_PAGE);
    }

    /** The ones marked for the Overview tab. Every other post stays on the board. */
    public function featured(int $userId, int $corporationId): Collection
    {
        return $this->available()
            ? $this->visible($userId, $corporationId)->where('featured', true)->orderByDesc('pinned')->orderByDesc('id')->limit(self::PER_PAGE)->get()
            : collect();
    }

    /**
     * What recruiters find on the Dashboard, pinned posts first.
     *
     * @param ?int[] $corporationIds null = every one
     */
    public function forRecruiters(?array $corporationIds): Collection
    {
        if (!$this->available()) {
            return collect();
        }
        $query = self::current(self::RECRUITERS);
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }

        return $query->orderByDesc('pinned')->orderByDesc('id')->limit(self::PER_PAGE)->get();
    }

    /** Posts this account has not had on screen yet, newest first. Never their own. */
    public function unread(int $userId, int $corporationId): Collection
    {
        if (!$this->available()) {
            return collect();
        }

        $seen = (int) DB::table('hr_manager_board_reads')->where('user_id', $userId)
            ->where('corporation_id', $corporationId)->value('last_post_id');
        $since = Carbon::now()->subDays(self::NEW_DAYS);

        return $this->visible($userId, $corporationId)->where('id', '>', $seen)->orderByDesc('id')
            ->get(['id', 'title', 'pinned', 'created_by_user_id', 'created_at'])
            ->filter(fn ($post) => $post->created_by_user_id !== $userId && ($post->pinned || $post->created_at->gte($since)))
            ->values();
    }

    /** They have had the board open with everything up to this post on it. */
    public function markRead(int $userId, int $corporationId, int $postId): void
    {
        // Two tabs can open the board at the same moment, so the row is made
        // first and only ever moved forward.
        DB::table('hr_manager_board_reads')->insertOrIgnore(['user_id' => $userId, 'corporation_id' => $corporationId]);
        DB::table('hr_manager_board_reads')->where('user_id', $userId)->where('corporation_id', $corporationId)
            ->where('last_post_id', '<', $postId)
            ->update(['last_post_id' => $postId, 'seen_at' => Carbon::now()->format('Y-m-d H:i:s')]);
    }

    /**
     * The caller has made sure they may write for this corporation.
     *
     * @return ?string lang key of what is wrong
     */
    public function post(int $userId, int $corporationId, array $typed, ?BoardPost &$made = null, string $audience = self::MEMBERS): ?string
    {
        [$values, $problem] = self::read($typed, $audience);
        $squads = $audience === self::MEMBERS ? $this->squads->ticked($typed['squads'] ?? null) : [];
        $problem ??= $squads === null ? 'bad_squad' : null;
        if ($problem !== null) {
            return $problem;
        }

        return DB::transaction(function () use ($userId, $corporationId, $values, $audience, $squads, &$made) {
            // Two clicks on the button arrive together, and each post can ping
            // a Discord role. The second waits here and finds the first.
            $main = (int) DB::table('users')->where('id', $userId)->lockForUpdate()->value('main_character_id');
            $twins = BoardPost::where('corporation_id', $corporationId)->where('audience', $audience)->where('created_by_user_id', $userId)
                ->where('title', $values['title'])->where('body', $values['body'])
                ->where('created_at', '>=', Carbon::now()->subMinutes(5)->format('Y-m-d H:i:s'))
                ->get(['id'])->map(fn ($post) => (int) $post->id)->all();
            // The same words for another squad are meant.
            $for = $this->squads->of($twins);
            if (array_filter($twins, fn (int $id) => ($for[$id] ?? []) === $squads) !== []) {
                return 'already_there';
            }

            $made = BoardPost::create($values + [
                'corporation_id'          => $corporationId,
                'audience'                => $audience,
                'squads_only'             => $squads !== [],
                'created_by_user_id'      => $userId,
                'created_by_character_id' => $main > 0 ? $main : null,
            ]);
            if ($squads !== []) {
                $this->squads->set((int) $made->id, $squads);
            }

            return null;
        });
    }

    /** @return ?string lang key of what is wrong */
    public function change(BoardPost $post, int $userId, array $typed): ?string
    {
        [$values, $problem] = self::read($typed, $post->audience, $post->shows_until?->toDateString());
        $now = $this->squads->of([$post->id])[$post->id] ?? [];
        $squads = $post->audience === self::MEMBERS ? $this->squads->ticked($typed['squads'] ?? null, $now) : [];
        // Somebody else can have picked squads since this form was opened, and
        // it would open the post to everybody again without a word.
        $stale = $now !== [] && self::text($typed['squads_were'] ?? null) !== implode(',', $now);
        $problem = $stale ? 'squads_changed' : ($problem ?? ($squads === null ? 'bad_squad' : null));
        if ($problem !== null) {
            return $problem;
        }
        // Pinning it, putting it on Overview, giving it another last day or
        // other squads is no change to what it says.
        if ($values['title'] !== $post->title || $values['body'] !== $post->body) {
            $main = (int) DB::table('users')->where('id', $userId)->value('main_character_id');
            $values += ['edited_at' => Carbon::now(), 'edited_by_character_id' => $main > 0 ? $main : null];
        }
        DB::transaction(function () use ($post, $values, $squads, $now) {
            if ($squads !== $now) {
                $this->squads->set((int) $post->id, $squads);
            }
            $post->update($values + ['squads_only' => $squads !== []]);
        });

        return null;
    }

    public function delete(BoardPost $post): void
    {
        DB::transaction(function () use ($post) {
            if ($post->squads_only) {
                $this->squads->set((int) $post->id, []);
            }
            $post->delete();
        });
    }

    /**
     * Both have to fit, the corporation and the squad. Who is in the
     * corporation is for the caller to know.
     */
    private function visible(int $userId, int $corporationId)
    {
        $mine = $this->squads->postsFor($userId);

        return self::current(self::MEMBERS)->where('corporation_id', $corporationId)
            ->where(fn ($q) => $q->where('squads_only', false)->orWhereIn('id', $mine));
    }

    /** Posts for them whose last day has not passed. */
    private static function current(string $audience)
    {
        return BoardPost::where('audience', $audience)
            ->where(fn ($q) => $q->whereNull('shows_until')->orWhere('shows_until', '>=', Carbon::today()->toDateString()));
    }

    /**
     * What was typed, ready to store, or what is wrong with it.
     *
     * @param  ?string $was the last day it has now, which may stay though it has passed
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private static function read(array $typed, string $audience, ?string $was = null): array
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', self::text($typed['title'] ?? null)));
        $body = self::text($typed['body'] ?? null);
        $until = self::text($typed['shows_until'] ?? null);

        $problem = match (true) {
            $title === ''                       => 'need_title',
            mb_strlen($title) > self::MAX_TITLE => 'title_too_long',
            $body === ''                        => 'need_text',
            mb_strlen($body) > self::MAX_TEXT   => 'text_too_long',
            $until !== '' && !self::isDay($until) => 'bad_day',
            $until !== '' && $until !== $was && $until < Carbon::today()->toDateString() => 'day_passed',
            default => null,
        };

        return [[
            'title'       => $title,
            'body'        => $body,
            'pinned'      => !empty($typed['pinned']),
            'featured'    => $audience === self::MEMBERS && !empty($typed['featured']),
            'shows_until' => $until === '' ? null : $until,
        ], $problem];
    }

    private static function isDay(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function text($value): string
    {
        return is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
    }
}
