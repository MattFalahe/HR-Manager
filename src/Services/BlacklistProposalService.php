<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\BlacklistProposal;
use HrManager\Models\SuspectedAltLink;
use HrManager\Models\WatchlistEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Recruiters propose characters for the blacklist and somebody with a
 * permission of its own decides. Nothing a recruiter types reaches the
 * blacklist before that.
 */
class BlacklistProposalService
{
    public const MAX_TEXT = 2000;
    public const MAX_CHARACTERS = 50;

    /** Each one can ping a Discord role, so a day has a limit. */
    public const A_DAY = 20;

    public const SEVERITIES = [WatchlistEntry::SEVERITY_LOW, WatchlistEntry::SEVERITY_MEDIUM, WatchlistEntry::SEVERITY_HIGH];

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_blacklist_proposals');
    }

    /** Directors put people on the blacklist themselves, so they have nothing to propose. */
    public static function mayPropose($user): bool
    {
        return $user !== null && $user->can('hr-manager.recruiter') && !$user->can('hr-manager.director');
    }

    public static function mayDecide($user): bool
    {
        return $user !== null && ($user->can('hr-manager.blacklist') || $user->can('hr-manager.admin'));
    }

    /**
     * @param array{one_player: bool, main: string, others: string, corporation_id: ?int, severity: string, reason: string} $in
     * @param array<int>|null $allowed corporations the recruiter can see, null = every one
     * @return array{problem: ?string, names: string, proposal: ?BlacklistProposal, skipped: array<int, string>}
     *         problem is a lang key, names what it is about
     */
    public function propose(int $userId, array $in, ?array $allowed): array
    {
        $wrong = fn (string $problem, array $names = []) => ['problem' => $problem, 'names' => implode(', ', $names), 'proposal' => null, 'skipped' => []];

        $reason = self::text($in['reason']);
        if ($reason === '') {
            return $wrong('need_reason');
        }
        if (mb_strlen($reason) > self::MAX_TEXT) {
            return $wrong('too_long');
        }
        $main = self::text($in['main']);
        if ($in['one_player'] && $main === '') {
            return $wrong('need_main');
        }
        $typed = self::lines(($in['one_player'] ? $main . "\n" : '') . $in['others']);
        if (empty($typed)) {
            return $wrong('need_characters');
        }
        if (count($typed) > self::MAX_CHARACTERS) {
            return $wrong('too_many_characters');
        }
        if ($this->madeToday($userId) >= self::A_DAY) {
            return $wrong('too_many');
        }

        [$characters, $unknown] = $this->resolve($typed);
        if (!empty($unknown)) {
            return $wrong('unknown', $unknown);
        }

        $mainId = $in['one_player'] ? array_key_first($characters) : null;
        $listed = $this->entriesFor(array_keys($characters), $in['corporation_id'])[WatchlistEntry::TYPE_BLACKLIST];
        $proposal = null;
        $skipped = [];
        DB::transaction(function () use ($userId, $in, $allowed, $reason, $characters, $mainId, $listed, &$proposal, &$skipped) {
            // Two clicks on the button arrive together. The second waits here
            // and then finds the first one's proposal.
            $own = (int) DB::table('users')->where('id', $userId)->lockForUpdate()->value('main_character_id');

            $skipped = array_intersect_key($characters, $listed + $this->waitingFor(array_keys($characters), $allowed));
            $new = array_diff_key($characters, $skipped);
            if (empty($new)) {
                return;
            }
            if ($mainId !== null) {
                // The alts are somebody's alts, so the main stays on it even
                // when the main is on the blacklist already.
                $new = [$mainId => $characters[$mainId]] + $new;
                unset($skipped[$mainId]);
            }
            $proposal = BlacklistProposal::create([
                'user_id'           => $userId,
                'main_character_id' => $own > 0 ? $own : null,
                'corporation_id'    => $in['corporation_id'],
                'one_player'        => $in['one_player'],
                'characters'        => array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($new), $new),
                'severity'          => in_array($in['severity'], self::SEVERITIES, true) ? $in['severity'] : WatchlistEntry::SEVERITY_MEDIUM,
                'reason'            => $reason,
                'status'            => BlacklistProposal::STATUS_WAITING,
                'unread'            => false,
            ]);
        });
        if ($proposal === null) {
            return $wrong('nothing_new', $skipped);
        }
        $this->tell($proposal);

        return ['problem' => null, 'names' => '', 'proposal' => $proposal, 'skipped' => $skipped];
    }

    /** @return ?string lang key of what is wrong */
    public function withdraw(BlacklistProposal $proposal): ?string
    {
        // Two clicks arrive together, and the channel should hear of it once.
        $took = BlacklistProposal::where('id', $proposal->id)->where('status', BlacklistProposal::STATUS_WAITING)
            ->update(['status' => BlacklistProposal::STATUS_WITHDRAWN]);
        if (!$took) {
            return 'already_decided';
        }
        $proposal->status = BlacklistProposal::STATUS_WITHDRAWN;
        $this->tell($proposal);

        return null;
    }

    /** @return ?string lang key of what is wrong */
    public function decline(BlacklistProposal $proposal, int $handlerId, $answer): ?string
    {
        $answer = self::text($answer);
        if ($answer === '') {
            return 'need_answer';
        }
        if (mb_strlen($answer) > self::MAX_TEXT) {
            return 'too_long';
        }
        $problem = DB::transaction(function () use ($proposal, $handlerId, $answer) {
            if ($problem = $this->claim($proposal, $handlerId)) {
                return $problem;
            }
            $this->settle($proposal, $handlerId, BlacklistProposal::STATUS_DECLINED, $answer, $proposal->characters);

            return null;
        });
        if ($problem === null) {
            $this->tell($proposal);
        }

        return $problem;
    }

    /**
     * Put the ticked characters on the blacklist.
     *
     * @param array{characters: array, corporation_id: ?int, severity: string, reason: string, answer: string, expires_at: ?Carbon} $in
     * @return ?string lang key of what is wrong
     */
    public function approve(BlacklistProposal $proposal, int $handlerId, array $in): ?string
    {
        $reason = self::text($in['reason']);
        $answer = self::text($in['answer']);
        if ($reason === '') {
            return 'need_reason';
        }
        if (mb_strlen($reason) > self::MAX_TEXT || mb_strlen($answer) > self::MAX_TEXT) {
            return 'too_long';
        }

        // Only what was on the page can be ticked: the proposal and the
        // characters HR knows to be theirs.
        $proposed = $proposal->proposed();
        $known = $this->alsoTheirs($proposed);
        $ticked = array_flip(array_map('intval', array_filter($in['characters'], 'is_scalar')));
        $chosen = array_intersect_key($proposed + array_map(fn ($k) => $k['name'], $known), $ticked);
        if (empty($chosen)) {
            return 'need_one';
        }

        $entries = [];
        $watchlist = app(WatchlistService::class);
        $problem = DB::transaction(function () use ($proposal, $handlerId, $in, $reason, $answer, $proposed, $known, $chosen, $watchlist, &$entries) {
            if ($problem = $this->claim($proposal, $handlerId)) {
                return $problem;
            }
            foreach (array_keys($chosen) as $id) {
                $added = $watchlist->addEntry(WatchlistEntry::TYPE_BLACKLIST, $handlerId, (string) $id, $in['corporation_id'], $reason, $in['severity'], $in['expires_at']);
                if (empty($added['success'])) {
                    throw new \RuntimeException('character ' . $id . ': ' . ($added['reason'] ?? 'unknown'));
                }
                // An entry from before can be tied to an alliance, and this
                // decision is about one corporation or all of them.
                $added['entry']->update(['scope_alliance_id' => null]);
                $entries[$id] = $added['entry'];
            }

            $characters = [];
            foreach ($proposed as $id => $name) {
                $characters[] = ['id' => $id, 'name' => $name, 'listed' => isset($chosen[$id])];
            }
            foreach (array_intersect_key($known, $chosen) as $id => $k) {
                $characters[] = ['id' => $id, 'name' => $k['name'], 'listed' => true, 'known' => true];
            }
            $this->settle($proposal, $handlerId, BlacklistProposal::STATUS_APPROVED, $answer, $characters);

            return null;
        });
        if ($problem !== null) {
            return $problem;
        }

        $this->after($proposal, $entries, $handlerId);
        $this->tell($proposal);

        return null;
    }

    /**
     * What to know before deciding.
     *
     * @return array{proposed: array<int, array>, known: array<int, array>} by character id
     */
    public function review(BlacklistProposal $proposal): array
    {
        $proposed = $proposal->proposed();
        $known = $this->alsoTheirs($proposed);
        $ids = array_merge(array_keys($proposed), array_keys($known));
        $entries = $this->entriesFor($ids, $proposal->corporation_id);
        $corporations = array_map(fn ($a) => $a['corporation_id'], app(NameResolutionService::class)->resolveAffiliations($ids));

        $facts = fn (int $id, string $name) => [
            'name'           => $name,
            'corporation_id' => $corporations[$id] ?? null,
            'blacklisted'    => $entries[WatchlistEntry::TYPE_BLACKLIST][$id] ?? null,
            'whitelisted'    => $entries[WatchlistEntry::TYPE_WHITELIST][$id] ?? null,
        ];
        $out = ['proposed' => [], 'known' => []];
        foreach ($proposed as $id => $name) {
            $out['proposed'][$id] = $facts($id, $name);
        }
        foreach ($known as $id => $k) {
            $out['known'][$id] = $facts($id, $k['name']) + ['of' => $k['of']];
        }

        return $out;
    }

    /**
     * Whether any of these characters is proposed and still waiting, for
     * somebody about to accept them. Says which one and nothing about why.
     *
     * @param array<int> $characterIds
     * @return ?array{proposal: BlacklistProposal, names: array<int, string>}
     */
    public function pendingFor(array $characterIds, ?int $corporationId): ?array
    {
        if (!$this->available()) {
            return null;
        }
        foreach ($this->waiting()->get() as $proposal) {
            $names = array_intersect_key($proposal->proposed(), array_flip(array_map('intval', $characterIds)));
            if (!empty($names) && in_array($proposal->corporation_id, [null, $corporationId], true)) {
                return ['proposal' => $proposal, 'names' => $names];
            }
        }

        return null;
    }

    /** How many wait for this person. Their own wait for somebody else. */
    public function toDecide($user, ?array $allowed): int
    {
        if (!self::mayDecide($user) || !$this->available()) {
            return 0;
        }

        return $this->within($this->waiting(), $allowed)->where('user_id', '!=', (int) $user->id)->count();
    }

    /** How many of somebody's own were decided since they last looked. */
    public function unread(int $userId): int
    {
        return $this->available()
            ? DB::table('hr_manager_blacklist_proposals')->where('user_id', $userId)->where('unread', true)->count()
            : 0;
    }

    /** Leaves updated_at alone: nothing about the proposal changed. */
    public function markRead(int $userId): void
    {
        DB::table('hr_manager_blacklist_proposals')->where('user_id', $userId)->where('unread', true)->update(['unread' => false]);
    }

    /**
     * Everybody reads their own, and whoever decides reads the ones they could
     * decide too.
     *
     * @param array<int>|null $allowed null = every corporation
     */
    public function readableBy($user, ?array $allowed)
    {
        $decides = self::mayDecide($user);
        // Somebody who may see every corporation needs no condition. Written
        // as an empty one below, it would vanish and leave them their own only.
        if ($decides && $allowed === null) {
            return BlacklistProposal::query();
        }

        return BlacklistProposal::query()->where(function ($q) use ($user, $allowed, $decides) {
            $q->where('user_id', (int) $user->id);
            if ($decides) {
                $q->orWhere(fn ($any) => $this->within($any, $allowed));
            }
        });
    }

    /** @param array<int>|null $allowed null = every corporation */
    public function within($query, ?array $allowed)
    {
        if ($allowed === null) {
            return $query;
        }

        return $query->where(function ($q) use ($allowed) {
            $q->whereNull('corporation_id')->orWhereIn('corporation_id', $allowed);
        });
    }

    private function waiting()
    {
        return BlacklistProposal::where('status', BlacklistProposal::STATUS_WAITING);
    }

    private function madeToday(int $userId): int
    {
        return DB::table('hr_manager_blacklist_proposals')->where('user_id', $userId)
            ->where('created_at', '>=', Carbon::now()->subDay()->format('Y-m-d H:i:s'))->count();
    }

    /**
     * Characters out of these that somebody has proposed already, as far as
     * whoever asks may know.
     *
     * @param array<int> $characterIds
     * @return array<int, string>
     */
    private function waitingFor(array $characterIds, ?array $allowed): array
    {
        $out = [];
        foreach ($this->within($this->waiting(), $allowed)->get() as $proposal) {
            $out += array_intersect_key($proposal->proposed(), array_flip($characterIds));
        }

        return $out;
    }

    /**
     * The entries that already say something about these characters where this
     * proposal would count.
     *
     * @param array<int> $characterIds
     * @return array<string, array<int, WatchlistEntry>> by list, then character
     */
    private function entriesFor(array $characterIds, ?int $corporationId): array
    {
        $out = [WatchlistEntry::TYPE_BLACKLIST => [], WatchlistEntry::TYPE_WHITELIST => []];
        $query = WatchlistEntry::active()->whereIn('character_id', $characterIds);
        if ($corporationId === null) {
            $query->whereNull('scope_corporation_id')->whereNull('scope_alliance_id');
        } else {
            $alliance = (int) DB::table('corporation_infos')->where('corporation_id', $corporationId)->value('alliance_id');
            $query->forCorporation($corporationId, $alliance ?: null);
        }
        foreach ($query->get() as $entry) {
            $out[$entry->list_type][$entry->character_id] = $entry;
        }

        return $out;
    }

    /**
     * Characters HR can prove belong to the same people, and that nobody typed.
     *
     * @param array<int, string> $characters
     * @return array<int, array{name: string, of: string}>
     */
    private function alsoTheirs(array $characters): array
    {
        $resolver = app(AccountCharacterResolver::class);
        $out = [];
        $seen = [];
        foreach ($resolver->accountKeysFor(array_keys($characters)) as $id => $key) {
            // A character on no account has nobody else to find.
            if (isset($seen[$key]) || str_starts_with($key, 'char:')) {
                continue;
            }
            $seen[$key] = true;
            foreach ($resolver->siblingsFor($id) as $sibling) {
                if (!isset($characters[$sibling['character_id']])) {
                    $out[$sibling['character_id']] = ['name' => $sibling['name'], 'of' => $characters[$id]];
                }
            }
        }

        return $out;
    }

    /**
     * @param array<int, string> $typed names or ids
     * @return array{0: array<int, string>, 1: array<int, string>} names by id, and what was not found
     */
    private function resolve(array $typed): array
    {
        $watchlist = app(WatchlistService::class);
        // One question to ESI for the whole list, so that a long one does not
        // ask for every name by itself while the recruiter waits.
        app(NameResolutionService::class)->resolveNamesToEntities(array_filter($typed, fn ($t) => !ctype_digit($t)));

        $characters = [];
        $unknown = [];
        foreach ($typed as $token) {
            $found = $watchlist->resolveCharacter($token);
            if (!$found['resolved']) {
                $unknown[] = $token;
                continue;
            }
            $characters[$found['character_id']] = $found['character_name'] ?: ('Character #' . $found['character_id']);
        }

        return [$characters, $unknown];
    }

    /**
     * Two people can have the same proposal open. The second waits here and
     * finds it decided. Runs inside the transaction that decides.
     */
    private function claim(BlacklistProposal $proposal, int $handlerId): ?string
    {
        $now = DB::table('hr_manager_blacklist_proposals')->where('id', $proposal->id)->lockForUpdate()->value('status');
        if ($now !== BlacklistProposal::STATUS_WAITING) {
            return 'already_decided';
        }

        return $proposal->user_id === $handlerId ? 'own' : null;
    }

    private function settle(BlacklistProposal $proposal, int $handlerId, string $status, string $answer, array $characters): void
    {
        $main = (int) DB::table('users')->where('id', $handlerId)->value('main_character_id');
        $proposal->update([
            'status'                  => $status,
            'answer'                  => $answer === '' ? null : $answer,
            'characters'              => $characters,
            'handled_by_user_id'      => $handlerId,
            'handled_by_character_id' => $main > 0 ? $main : null,
            'handled_at'              => Carbon::now(),
            'unread'                  => true,
        ]);
    }

    /**
     * What follows a new entry on the blacklist, as when a director adds one by
     * hand. The characters are on it by now, so nothing here may undo that.
     *
     * @param array<int, WatchlistEntry> $entries by character id
     */
    private function after(BlacklistProposal $proposal, array $entries, int $handlerId): void
    {
        $proposed = $proposal->proposed();
        $mainId = $proposal->mainId();
        foreach ($entries as $id => $entry) {
            try {
                if ($mainId !== null && $id !== $mainId && isset($proposed[$id])) {
                    app(SuspectedAltService::class)->record($id, $mainId, $proposed[$id], $proposed[$mainId], SuspectedAltLink::SOURCE_WATCHLIST, (int) $entry->id, $handlerId);
                }
                app(WatchlistMonitorService::class)->checkEntryNow($entry->fresh());
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] after approving proposal ' . $proposal->id . ', character ' . $id . ': ' . $e->getMessage());
            }
        }
    }

    /** A webhook that is down must not cost anybody their proposal or their decision. */
    private function tell(BlacklistProposal $proposal): void
    {
        try {
            $names = app(NameResolutionService::class)->getCharacterNames(array_values(array_filter([$proposal->main_character_id, $proposal->handled_by_character_id])));
            app(NotificationService::class)->notifyBlacklistProposal(
                $proposal,
                $names[$proposal->main_character_id] ?? ('User #' . $proposal->user_id),
                $names[$proposal->handled_by_character_id] ?? ('User #' . $proposal->handled_by_user_id)
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not announce blacklist proposal ' . $proposal->id . ': ' . $e->getMessage());
        }
    }

    /** @return array<int, string> one name or id per line, each once */
    private static function lines($value): array
    {
        $out = [];
        foreach (explode("\n", self::text($value)) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out[mb_strtolower($line)] = $line;
            }
        }

        return array_values($out);
    }

    private static function text($value): string
    {
        return is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
    }
}
