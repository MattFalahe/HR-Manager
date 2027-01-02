<?php

namespace HrManager\Services;

use HrManager\Models\CharacterIdentityMapping;
use HrManager\Models\PlayerIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * "Which other characters are the SAME HUMAN as this one?"
 *
 * Used by the watchlist + intel bulk-add so a director can list an entire
 * account in one action instead of typing each alt. Deliberately narrow: it
 * only ever returns characters HR can prove belong to the same person, never a
 * guess from name similarity, shared corp, or anything else circumstantial.
 * Blacklisting the wrong pilot is a real harm, so an unproven link is no link.
 *
 * Two sources of proof, unioned:
 *   1. SeAT account — characters sharing a refresh_tokens.user_id are the same
 *      human by definition (one person authed them all).
 *   2. HR PlayerIdentity — HR's canonical human record. Catches characters a
 *      director has mapped to the person but which aren't authed in SeAT, and
 *      survives an account-takeover reassignment.
 *
 * Returns [] when the character is unknown to both, which is the common case
 * for a hostile who was never in your SeAT — the caller then just adds the one
 * character, exactly as before.
 */
class AccountCharacterResolver
{
    /** Mappings a director made by hand, as opposed to those HR keeps by itself. */
    private const DIRECTOR_DECIDED = [
        CharacterIdentityMapping::REASON_MANUAL,
        CharacterIdentityMapping::REASON_ACCOUNT_TAKEOVER,
        CharacterIdentityMapping::REASON_MERGE,
    ];

    /**
     * Every character belonging to the same human as $characterId, INCLUDING
     * the character itself. Names resolved in bulk.
     *
     * @return array<int, array{character_id:int, name:string, is_seed:bool}>
     *         Seed character first, then the rest alphabetically. Empty when
     *         no account or identity link exists.
     */
    public function siblingsFor(int $characterId): array
    {
        if ($characterId <= 0) {
            return [];
        }

        $ids = array_merge(
            $this->viaSeatAccount($characterId),
            $this->viaPlayerIdentity($characterId)
        );

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        // Nothing beyond the seed itself means there is no account to expand.
        if (count($ids) <= 1) {
            return [];
        }

        $names = app(NameResolutionService::class)->getCharacterNamesWithFallback($ids);

        $out = [];
        foreach ($ids as $id) {
            $out[] = [
                'character_id' => $id,
                'name'         => $names[$id] ?? ('Character #' . $id),
                'is_seed'      => $id === $characterId,
            ];
        }

        // Seed first so the operator sees what they typed at the top; the rest
        // alphabetical so a long alt list is scannable.
        usort($out, function ($a, $b) {
            return ($b['is_seed'] <=> $a['is_seed']) ?: strcmp($a['name'], $b['name']);
        });

        return $out;
    }

    /**
     * Group many characters by the human they belong to, in a fixed number of
     * queries regardless of how many characters are passed.
     *
     * siblingsFor() answers the same question one character at a time and
     * resolves display names while it is at it, which is right for a form and
     * ruinous for a roster-wide pass: a 500-character corp would mean 500 round
     * trips plus name lookups nobody asked for. This returns bare grouping keys
     * and nothing else.
     *
     * The key is opaque and only meaningful within one call. Characters with no
     * account and no identity are their own group, which is the correct answer
     * for an unregistered member rather than a special case.
     *
     * @param array<int> $characterIds
     * @return array<int, string> character_id => account key
     */
    public function accountKeysFor(array $characterIds): array
    {
        $characterIds = array_values(array_unique(array_filter(
            array_map('intval', $characterIds), fn ($v) => $v > 0
        )));
        if (empty($characterIds)) {
            return [];
        }

        // Revoked tokens still count: someone who delinked an alt is still the
        // same human.
        $accounts = [];
        foreach ($this->batched('refresh_tokens', 'character_id', $characterIds, ['character_id', 'user_id']) as $row) {
            if ($row->user_id !== null) {
                $accounts[(int) $row->character_id] = (int) $row->user_id;
            }
        }

        // Only the mapping that holds now. An older one would drag in a
        // character that was reassigned away, who is a different human today.
        $identities = $decided = [];
        foreach ($this->batched('hr_manager_character_identity_mappings', 'character_id', $characterIds,
            ['character_id', 'player_identity_id', 'reason'], 'effective_to') as $row) {
            if ($row->player_identity_id !== null) {
                $identities[(int) $row->character_id] = (int) $row->player_identity_id;
                $decided[(int) $row->character_id] = in_array($row->reason, self::DIRECTOR_DECIDED, true);
            }
        }

        $ofAccount = $this->identitiesOfAccounts(array_values(array_unique($accounts)));

        // What a director said about a character comes first, then the SeAT
        // account it is on. A mapping HR made by itself comes last: it is only
        // written once somebody opens the character, so one alt can have it and
        // the next one not, and it stays behind when a character is linked to
        // an account later on.
        $keys = [];
        foreach ($characterIds as $cid) {
            $identity = $identities[$cid] ?? null;
            $account  = $accounts[$cid] ?? null;

            if ($account !== null && !($decided[$cid] ?? false)) {
                $keys[$cid] = isset($ofAccount[$account]) ? 'identity:' . $ofAccount[$account] : 'user:' . $account;
            } else {
                $keys[$cid] = $identity !== null ? 'identity:' . $identity : 'char:' . $cid;
            }
        }

        return $keys;
    }

    /**
     * Who runs each corporation, as far as SeAT knows. It keeps the sheet of
     * every corporation a linked character is in, and only a linked character
     * can turn out to be somebody's own, so nothing has to be asked of ESI.
     *
     * @param  array<int> $corporationIds ids of anything else are left out
     * @return array<int, int> corporation_id => character_id of its CEO
     */
    public function ceosOf(array $corporationIds): array
    {
        $ceos = [];
        foreach ($this->batched('corporation_infos', 'corporation_id', array_values($corporationIds), ['corporation_id', 'ceo_id']) as $row) {
            $ceos[(int) $row->corporation_id] = (int) $row->ceo_id;
        }

        return array_filter($ceos);
    }

    /**
     * Leaves out the rows where both sides are the same human: two of their
     * characters, or one and a corporation another of them runs.
     *
     * For findings that were written down when HR did not know that yet: an alt
     * linked since, or two accounts a director merged. The rows stay as they
     * are, and count again if the character ever turns out to be somebody else's.
     *
     * @param  iterable<object> $rows each with a character_id and a counterparty_id
     * @return array<int, object>
     */
    public function betweenDifferentPeople(iterable $rows): array
    {
        $rows   = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $others = array_unique(array_map(fn (object $row) => (int) $row->counterparty_id, $rows));
        $ceos   = $this->ceosOf($others);
        $keys   = $this->accountKeysFor(array_merge(
            array_map(fn (object $row) => (int) $row->character_id, $rows), $others, array_values($ceos)
        ));

        return array_values(array_filter($rows, function (object $row) use ($keys, $ceos) {
            $member = $keys[(int) $row->character_id] ?? null;
            $other  = (int) $row->counterparty_id;

            return $member === null || $member !== ($keys[$ceos[$other] ?? $other] ?? null);
        }));
    }

    /**
     * The identity behind each SeAT account, following merges to the one that
     * holds the characters now.
     *
     * @param  array<int> $userIds
     * @return array<int, int> user_id => identity id
     */
    private function identitiesOfAccounts(array $userIds): array
    {
        $out = $mergedInto = [];
        foreach ($this->batched('hr_manager_player_identities', 'seat_user_id', $userIds, ['id', 'seat_user_id', 'merged_into_id'], 'deleted_at') as $row) {
            $out[(int) $row->seat_user_id] ??= (int) $row->id;
            $mergedInto[(int) $row->id] = (int) $row->merged_into_id;
        }

        // Capped like the single lookup, so a loop made by hand ends here too.
        for ($hops = 0; $hops < 10; $hops++) {
            $next = array_filter(array_map(fn (int $id) => $mergedInto[$id] ?? 0, $out));
            if ($next === []) {
                break;
            }
            $unknown = array_values(array_diff(array_unique($next), array_keys($mergedInto)));
            foreach ($this->batched('hr_manager_player_identities', 'id', $unknown, ['id', 'merged_into_id'], 'deleted_at') as $row) {
                $mergedInto[(int) $row->id] = (int) $row->merged_into_id;
            }
            foreach ($next as $user => $id) {
                if (isset($mergedInto[$id])) {
                    $out[$user] = $id;
                } else {
                    // Merged into one that is gone, so this is as far as it leads.
                    $mergedInto[$out[$user]] = 0;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int> $ids
     * @return array<int, object>
     */
    private function batched(string $table, string $column, array $ids, array $columns, ?string $mustBeNull = null): array
    {
        if ($ids === [] || !Schema::hasTable($table)) {
            return [];
        }

        $rows = [];
        try {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $query = DB::table($table)->whereIn($column, $chunk);
                if ($mustBeNull !== null) {
                    $query->whereNull($mustBeNull);
                }
                foreach ($query->get($columns) as $row) {
                    $rows[] = $row;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] AccountCharacterResolver could not read ' . $table . ': ' . $e->getMessage());
        }

        return $rows;
    }
    /** Characters sharing this character's SeAT account. */
    private function viaSeatAccount(int $characterId): array
    {
        if (!Schema::hasTable('refresh_tokens')) {
            return [];
        }

        try {
            // Query builder, so soft-deleted (revoked) tokens still count — a
            // spy who delinked an alt is still the same human.
            $userId = DB::table('refresh_tokens')
                ->where('character_id', $characterId)
                ->value('user_id');
            if ($userId === null) {
                return [];
            }

            return DB::table('refresh_tokens')
                ->where('user_id', $userId)
                ->pluck('character_id')
                ->all();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] AccountCharacterResolver SeAT-account lookup failed: ' . $e->getMessage());
            return [];
        }
    }

    /** Characters mapped to the same HR PlayerIdentity. */
    private function viaPlayerIdentity(int $characterId): array
    {
        if (!Schema::hasTable('hr_manager_player_identities')
            || !Schema::hasTable('hr_manager_character_identity_mappings')) {
            return [];
        }

        try {
            $identity = app(PlayerIdentityResolver::class)->forCharacter($characterId);
            if (!$identity instanceof PlayerIdentity) {
                return [];
            }

            // CURRENT mappings only. allCharacterIds() includes historical ones,
            // which would drag in a character this identity used to own but that
            // was reassigned away in an account-takeover — that pilot is now a
            // different human and must not be swept into a blacklist entry.
            return $identity->currentCharacterIds();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] AccountCharacterResolver identity lookup failed: ' . $e->getMessage());
            return [];
        }
    }
}
