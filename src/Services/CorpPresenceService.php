<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Who is in a corp, whatever has happened to their token.
 *
 * A revoked token says HR can no longer see somebody. It does not say they left,
 * and it must not hide that they did. Leavers often revoke on the way out, so
 * every question about coming and going is answered from what survives a
 * revocation: the account link SeAT keeps on the soft-deleted token row, the
 * corp's own member list, SeAT's affiliations, HR's record of who has left, and
 * CCP's public affiliation lookup, which needs no token at all.
 *
 * CurrentMemberService answers a different question: whose activity can be
 * judged. That one does need a live token.
 */
class CorpPresenceService
{
    private const CHUNK = 1000;

    /**
     * Someone new is on the corp's member list hours before their public record
     * catches up, and in between that record still names their old corp. Nobody
     * seen this recently is taken for having left on its word.
     */
    private const SETTLE_HOURS = 24;

    private const ROSTER_SCOPE = 'esi-corporations.read_corporation_membership.v1';

    /**
     * How long CCP's public record can go on naming the corp somebody has just
     * left. Until then it does not count as proof that they came back.
     */
    private const PUBLIC_LAG_HOURS = 3;

    private PublicCorpLookupService $publicLookup;

    public function __construct(PublicCorpLookupService $publicLookup)
    {
        $this->publicLookup = $publicLookup;
    }

    /** The account a character belongs to, or belonged to before its token went. */
    public function accountFor(int $characterId): ?int
    {
        if (!Schema::hasTable('refresh_tokens')) {
            return null;
        }

        $userId = DB::table('refresh_tokens')->where('character_id', $characterId)->pluck('user_id')->first();

        return (int) $userId > 0 ? (int) $userId : null;
    }

    /**
     * accountFor() for many characters at once.
     *
     * @param  array<int>  $characterIds
     * @return array<int, int>  user id by character id, without the ones that have none
     */
    public function accountsFor(array $characterIds): array
    {
        if (!Schema::hasTable('refresh_tokens')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($this->ids($characterIds), self::CHUNK) as $chunk) {
            foreach (DB::table('refresh_tokens')->whereIn('character_id', $chunk)->pluck('user_id', 'character_id') as $characterId => $userId) {
                if ((int) $userId > 0) {
                    $out[(int) $characterId] = (int) $userId;
                }
            }
        }

        return $out;
    }

    /**
     * Every character an account has linked, revoked ones included.
     *
     * @return array<int>
     */
    public function linkedCharacterIds(int $userId): array
    {
        if (!Schema::hasTable('refresh_tokens')) {
            return [];
        }

        return $this->ids(DB::table('refresh_tokens')->where('user_id', $userId)->pluck('character_id'));
    }

    /**
     * The account's characters in this corp, as far as SeAT and HR know.
     *
     * Takes the member list and the affiliation together, because either can be
     * hours behind the other, and drops anyone HR has already recorded leaving.
     *
     * @return array<int>
     */
    public function charactersInCorp(int $userId, int $corporationId): array
    {
        $linked = $this->linkedCharacterIds($userId);

        return array_values(array_diff(
            array_unique(array_merge(
                $this->listedIn($linked, $corporationId),
                $this->affiliatedWith($linked, $corporationId)
            )),
            $this->departedIds($corporationId, $linked)
        ));
    }

    public function isInCorp(int $userId, int $corporationId): bool
    {
        return $this->charactersInCorp($userId, $corporationId) !== [];
    }

    /**
     * Everybody with a character in this corp, by account, key or no key.
     *
     * The same answer as charactersInCorp() for the whole corp at once, except
     * that a member list nobody can refresh any more is left out: SeAT keeps
     * the affiliations up to date without a key, and that list never drops a
     * name again.
     *
     * @return array<int, array<int, bool>>  user id => [character id => has a working key]
     */
    public function accountsInCorp(int $corporationId): array
    {
        if (!Schema::hasTable('refresh_tokens') || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        $inside = $this->ids(DB::table('character_affiliations')
            ->where('corporation_id', $corporationId)->pluck('character_id'));
        if ($this->rosterIsLive($corporationId)) {
            $inside = array_merge($inside, $this->roster($corporationId));
        }
        $inside = array_values(array_diff(array_unique($inside), $this->departedIds($corporationId)));

        $accounts = [];
        foreach (array_chunk($inside, self::CHUNK) as $chunk) {
            foreach (DB::table('refresh_tokens')->whereIn('character_id', $chunk)
                ->get(['user_id', 'character_id', 'deleted_at']) as $token) {
                if ((int) $token->user_id > 0) {
                    $accounts[(int) $token->user_id][(int) $token->character_id] = $token->deleted_at === null;
                }
            }
        }

        return $accounts;
    }

    /** Did HR record a character of this account leaving the corp? */
    public function hasLeft(int $userId, int $corporationId): bool
    {
        return $this->departedIds($corporationId, $this->linkedCharacterIds($userId)) !== [];
    }

    /**
     * The same characters with names, for the kick list.
     *
     * @return array<int, array{character_id:int, name:string}>
     */
    public function namedCharactersInCorp(int $userId, int $corporationId): array
    {
        $ids = $this->charactersInCorp($userId, $corporationId);
        if ($ids === []) {
            return [];
        }

        // Not character_infos alone: SeAT's data cleanup deletes that row once
        // the token is gone, and a kick list without names is no use.
        $names = app(NameResolutionService::class)->getCharacterNames($ids);

        return array_map(
            fn (int $id) => ['character_id' => $id, 'name' => $names[$id] ?? ('#' . $id)],
            $ids
        );
    }

    /**
     * Corps the account has a character in, the nominated main's first.
     *
     * @return array<int>
     */
    public function corporationsOf(int $userId, ?int $mainCharacterId = null): array
    {
        $linked = $this->linkedCharacterIds($userId);
        if ($linked === [] || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        $corpOf = DB::table('character_affiliations')->whereIn('character_id', $linked)
            ->pluck('corporation_id', 'character_id')->all();

        $corps = $this->ids(array_values($corpOf));
        $mainCorp = (int) ($corpOf[$mainCharacterId] ?? 0);

        return $mainCorp > 0
            ? array_values(array_unique(array_merge([$mainCorp], $corps)))
            : $corps;
    }

    /**
     * Characters whose newest recorded change in this corp is that they left.
     *
     * The corp's member list can go on naming them: it lags by an hour or two,
     * and it stops altogether once no Director token is left to read it.
     *
     * @param  array<int>|null  $among  only these characters; null for everyone
     * @return array<int>
     */
    public function departedIds(int $corporationId, ?array $among = null): array
    {
        return array_keys($this->departures($corporationId, $among));
    }

    /**
     * Of these characters HR recorded leaving, which are in the corp again.
     *
     * The public record decides this way round too, so a name that a stale
     * member list never dropped does not read as somebody rejoining.
     *
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    public function cameBack(int $corporationId, array $characterIds): array
    {
        $settled = now()->subHours(self::PUBLIC_LAG_HOURS)->toDateTimeString();

        return $this->publiclyIn($corporationId, array_keys(array_filter(
            $this->departures($corporationId, $characterIds),
            fn (string $recordedAt) => $recordedAt < $settled
        )));
    }

    /**
     * Which of these CCP's public record places in the corp right now.
     *
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    public function publiclyIn(int $corporationId, array $characterIds): array
    {
        $characterIds = $this->ids($characterIds);

        return $characterIds === [] ? [] : array_keys(array_filter(
            $this->publicLookup->currentCorps($characterIds),
            fn (int $corp) => $corp === $corporationId
        ));
    }

    /**
     * @param  array<int>|null  $among
     * @return array<int, string>  character id => when HR recorded the leave
     */
    private function departures(int $corporationId, ?array $among): array
    {
        if ($among === [] || !Schema::hasTable('hr_manager_membership_events')
            || !Schema::hasTable('hr_manager_corp_members')) {
            return [];
        }

        $query = DB::table('hr_manager_membership_events')
            ->where('corporation_id', $corporationId)
            ->whereIn('change_type', ['joined', 'left']);
        if ($among !== null) {
            $query->whereIn('character_id', $among);
        }

        $newest = [];
        foreach ($query->get(['id', 'character_id', 'change_type', 'created_at']) as $event) {
            // By id, not by date: a departure found late is dated when it
            // happened, which can be before the join HR noticed.
            $characterId = (int) $event->character_id;
            if (!isset($newest[$characterId]) || (int) $event->id > (int) $newest[$characterId]->id) {
                $newest[$characterId] = $event;
            }
        }

        $left = array_map(
            fn ($event) => (string) $event->created_at,
            array_filter($newest, fn ($event) => $event->change_type === 'left')
        );

        // Somebody back within the hour is put on HR's member list again
        // without a second join being logged. Being on it is not enough by
        // itself: an in-game leave notification is logged before the list
        // catches up, so it has to be a newer row than the leave.
        foreach (array_chunk(array_keys($left), self::CHUNK) as $chunk) {
            $rows = DB::table('hr_manager_corp_members')
                ->where('corporation_id', $corporationId)
                ->whereIn('character_id', $chunk)
                ->pluck('first_seen_at', 'character_id');
            foreach ($rows as $characterId => $firstSeen) {
                if ((string) $firstSeen > $left[(int) $characterId]) {
                    unset($left[(int) $characterId]);
                }
            }
        }

        return $left;
    }

    /**
     * When HR started keeping track of this corp, if that is after a date and
     * so explains why there is nothing before it.
     */
    public function followedSince(int $corporationId, Carbon $from): ?Carbon
    {
        if (!Schema::hasTable('hr_manager_corp_members')) {
            return null;
        }

        $first = DB::table('hr_manager_corp_members')->where('corporation_id', $corporationId)
            ->orderBy('first_seen_at')->limit(1)->value('first_seen_at');

        return $first !== null && Carbon::parse($first)->gt($from) ? Carbon::parse($first) : null;
    }

    /**
     * Is SeAT still updating this corp's member list?
     *
     * It reads the list with a live Director token that carries the membership
     * scope. Without one the rows stay exactly as they were on the day the last
     * such token went, and everybody on them looks like a member for good.
     */
    public function rosterIsLive(int $corporationId): bool
    {
        if (!Schema::hasTable('refresh_tokens') || !Schema::hasTable('character_affiliations')
            || !Schema::hasTable('character_roles')) {
            return true; // can't tell, so trust the list as before
        }

        try {
            return DB::table('refresh_tokens')
                ->join('character_affiliations', 'character_affiliations.character_id', '=', 'refresh_tokens.character_id')
                ->join('character_roles', 'character_roles.character_id', '=', 'refresh_tokens.character_id')
                ->where('character_affiliations.corporation_id', $corporationId)
                ->whereNull('refresh_tokens.deleted_at')
                ->where('refresh_tokens.scopes', 'like', '%' . self::ROSTER_SCOPE . '%')
                ->where('character_roles.scope', 'roles')
                ->where('character_roles.role', 'Director')
                ->exists();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not tell whether corp ' . $corporationId . ' still has a roster token: ' . $e->getMessage());

            return true;
        }
    }

    /**
     * Of these characters, which are in another corp now, and which one.
     *
     * CCP's public record decides. Nobody is taken for gone on SeAT's word
     * alone, and no answer means no change, so an ESI outage only delays this.
     *
     * @param  array<int>  $characterIds  people believed to be in the corp
     * @param  bool  $askAboutAll  ask about everybody, for a corp whose member
     *                             list no longer moves; otherwise only about
     *                             those SeAT's affiliations place elsewhere
     * @return array<int, int>  character id => the corp they are in
     */
    public function movedOn(int $corporationId, array $characterIds, bool $askAboutAll): array
    {
        $characterIds = $this->ids($characterIds);

        if (!$askAboutAll) {
            $characterIds = $this->affiliatedElsewhere($characterIds, $corporationId);
        }

        $characterIds = array_values(array_diff(
            $characterIds,
            $this->recentlySeen($characterIds, $corporationId)
        ));
        if ($characterIds === []) {
            return [];
        }

        return array_filter(
            $this->publicLookup->currentCorps($characterIds),
            fn (int $corp) => $corp !== $corporationId
        );
    }

    /**
     * Is this account still in the corp?
     *
     * 'out' is only ever an answer about all of its characters: a person whose
     * main is still inside has not left because an alt is elsewhere.
     *
     * @return array{state:string, destination:?int}  state is in, out or unknown
     */
    public function whereabouts(int $userId, int $corporationId): array
    {
        $linked = $this->linkedCharacterIds($userId);
        if ($linked === []) {
            return ['state' => 'unknown', 'destination' => null];
        }

        $listed = $this->listedIn($linked, $corporationId);
        $live   = $this->hasRoster($corporationId) && $this->rosterIsLive($corporationId);

        // A list that still moves is the authority on its own. One that does
        // not is only a starting point, and so is an affiliation.
        $inside = $live
            ? $listed
            : array_unique(array_merge($listed, $this->affiliatedWith($linked, $corporationId)));
        $inside = array_values(array_diff($inside, $this->departedIds($corporationId, $linked)));

        if ($this->recentlySeen($inside, $corporationId) !== []) {
            return ['state' => 'in', 'destination' => null];
        }

        $public = $this->publicLookup->currentCorps($linked);
        if (in_array($corporationId, $public, true)) {
            return ['state' => 'in', 'destination' => null];
        }

        if (array_diff($inside, array_keys($public)) !== []) {
            return ['state' => $live ? 'in' : 'unknown', 'destination' => null];
        }

        // Where the character that was inside went, not where some alt that was
        // never in the corp happens to be.
        $first = $inside[0] ?? null;
        $destination = $first !== null ? $public[$first] : (array_values($public)[0] ?? null);

        $settled = $inside !== []
            || $live
            || count($public) === count($linked)
            || count($this->affiliatedElsewhere($linked, $corporationId)) === count($linked);

        return ['state' => $settled ? 'out' : 'unknown', 'destination' => $destination];
    }

    // -----------------------------------------------------------------

    private function hasRoster(int $corporationId): bool
    {
        foreach ($this->rosterTables() as $table) {
            if (DB::table($table)->where('corporation_id', $corporationId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string> */
    private function rosterTables(): array
    {
        return array_values(array_filter(
            ['corporation_members', 'corporation_member_trackings'],
            fn (string $table) => Schema::hasTable($table)
        ));
    }

    /**
     * Everybody the corp's member list names, whether SeAT knows them or not.
     *
     * @return array<int>
     */
    private function roster(int $corporationId): array
    {
        foreach ($this->rosterTables() as $table) {
            $ids = $this->ids(DB::table($table)->where('corporation_id', $corporationId)->pluck('character_id'));
            if ($ids !== []) {
                return $ids;
            }
        }

        return [];
    }

    /**
     * Which of these the corp's member list names. The first list that has the
     * corp is the one that counts, as everywhere else in HR.
     *
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    private function listedIn(array $characterIds, int $corporationId): array
    {
        if ($characterIds === []) {
            return [];
        }

        foreach ($this->rosterTables() as $table) {
            if (DB::table($table)->where('corporation_id', $corporationId)->exists()) {
                return $this->ids(DB::table($table)->where('corporation_id', $corporationId)
                    ->whereIn('character_id', $characterIds)->pluck('character_id'));
            }
        }

        return [];
    }

    /**
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    private function affiliatedWith(array $characterIds, int $corporationId): array
    {
        return array_keys(array_filter(
            $this->affiliations($characterIds),
            fn (int $corp) => $corp === $corporationId
        ));
    }

    /**
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    private function affiliatedElsewhere(array $characterIds, int $corporationId): array
    {
        return array_keys(array_filter(
            $this->affiliations($characterIds),
            fn (int $corp) => $corp > 0 && $corp !== $corporationId
        ));
    }

    /**
     * @param  array<int>  $characterIds
     * @return array<int, int>
     */
    private function affiliations(array $characterIds): array
    {
        if ($characterIds === [] || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($characterIds, self::CHUNK) as $chunk) {
            $rows = DB::table('character_affiliations')->whereIn('character_id', $chunk)
                ->pluck('corporation_id', 'character_id');
            foreach ($rows as $characterId => $corp) {
                $out[(int) $characterId] = (int) $corp;
            }
        }

        return $out;
    }

    /**
     * @param  array<int>  $characterIds
     * @return array<int>
     */
    private function recentlySeen(array $characterIds, int $corporationId): array
    {
        if ($characterIds === [] || !Schema::hasTable('hr_manager_corp_members')) {
            return [];
        }

        $out = [];
        foreach (array_chunk($characterIds, self::CHUNK) as $chunk) {
            $out = array_merge($out, $this->ids(
                DB::table('hr_manager_corp_members')
                    ->where('corporation_id', $corporationId)
                    ->whereIn('character_id', $chunk)
                    ->where('first_seen_at', '>', now()->subHours(self::SETTLE_HOURS))
                    ->pluck('character_id')
            ));
        }

        return $out;
    }

    /** @return array<int> */
    private function ids($values): array
    {
        $out = [];
        foreach ($values as $value) {
            if ((int) $value > 0) {
                $out[(int) $value] = (int) $value;
            }
        }

        return array_values($out);
    }
}
