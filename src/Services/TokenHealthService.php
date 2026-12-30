<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Setting;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * Token + scope health for an existing corp roster. Answers two questions:
 *   1. Who has a working SeAT token at all (can the install see them)?
 *   2. Of those, whose token carries the scopes the corp REQUIRES?
 *
 * The corp requirement is expressed as a SeAT SSO scope PROFILE — the same
 * {id,name,scopes[]} objects SeAT stores in the global `sso_scopes` setting and
 * uses for login (see RecruitmentSsoService). The operator picks one in
 * Settings; its scope list is the bar each member's token is measured against.
 * No profile chosen = no scope check (tokens are judged on existence only).
 *
 * More profiles can be tracked beside it. How many members cover each of those
 * is shown and never makes a token insufficient: a scope that some plugin
 * offers and the corp can do without belongs there.
 *
 * Per-character status:
 *   valid        - has a live token AND (no requirement OR token scopes cover it)
 *   insufficient - has a live token but is MISSING one or more required scopes
 *   lost         - had a token that is now soft-deleted (delink / CCP rejection)
 *   never_linked - no token row at all
 *
 * Reads only already-synced SeAT tables (corp member roster + refresh_tokens)
 * and HR's own setting. No ESI calls. Standalone-safe.
 */
class TokenHealthService
{
    /** HR setting key: SSO profile NAME defining required member scopes (empty = no scope check). */
    public const SETTING_REQUIRED_PROFILE = 'token_required_profile';

    /** HR setting key: NAMES of the profiles tracked beside it, as a JSON list. */
    public const SETTING_TRACKED_PROFILES = 'token_tracked_profiles';

    public const STATUS_VALID        = 'valid';
    public const STATUS_INSUFFICIENT = 'insufficient';
    public const STATUS_LOST         = 'lost';
    public const STATUS_NEVER        = 'never_linked';

    /** The operator-chosen requirement profile NAME (empty string = none). */
    public function requiredProfileName(): string
    {
        return trim((string) Setting::getValue(self::SETTING_REQUIRED_PROFILE, ''));
    }

    /**
     * Required scopes resolved from the chosen profile (publicData stripped —
     * it is always implied). Empty when no profile is chosen OR the chosen
     * profile no longer exists in SeAT (self-heals to "no scope check").
     *
     * @return array<int,string>
     */
    public function requiredScopes(): array
    {
        $name = $this->requiredProfileName();
        if ($name === '') {
            return [];
        }

        return $this->profileScopes()[$name] ?? [];
    }

    /** @return array<string, array<int,string>> the scopes of every profile SeAT has, by name */
    private function profileScopes(): array
    {
        $out = [];
        foreach (app(RecruitmentSsoService::class)->availableProfiles() as $p) {
            $out[(string) ($p->name ?? '')] ??= array_values(array_filter(
                array_map('strval', (array) ($p->scopes ?? [])),
                fn ($s) => $s !== 'publicData'
            ));
        }

        return $out;
    }

    /** @return array<int,string> what was picked, also a profile that is gone from SeAT since */
    public function trackedProfileNames(): array
    {
        $names = json_decode((string) Setting::getValue(self::SETTING_TRACKED_PROFILES, '[]'), true);

        return is_array($names) ? array_values(array_unique(array_filter($names, 'is_string'))) : [];
    }

    /** Keep the profiles to track, out of the ones SeAT has. */
    public function saveTracked(array $names): void
    {
        $names = array_values(array_intersect(array_map('strval', array_keys($this->profileScopes())), array_filter($names, 'is_string')));
        Setting::setValue(self::SETTING_TRACKED_PROFILES, json_encode($names), 'string', 'SSO profiles tracked beside the required one');
    }

    /**
     * The tracked profiles that say something: not the required one again, and
     * none SeAT no longer has or that asks for nothing.
     *
     * @return array<string, array<int,string>> scopes by profile name
     */
    public function trackedProfiles(): array
    {
        $all = $this->profileScopes();
        $out = [];
        foreach ($this->trackedProfileNames() as $name) {
            if ($name !== $this->requiredProfileName() && !empty($all[$name])) {
                $out[$name] = $all[$name];
            }
        }

        return $out;
    }

    /**
     * Scopes a plugin added to the ones SeAT offers. SeAT keeps them all in one
     * list, so they are the ones missing from the list it ships with. Which
     * plugin it was is nowhere to be read.
     *
     * @return array<int,string>
     */
    public function pluginScopes(): array
    {
        try {
            $file = dirname((new \ReflectionClass(\Seat\Eveapi\EveapiServiceProvider::class))->getFileName()) . '/Config/eveapi.scopes.php';

            return is_file($file) ? self::addedTo((array) require $file, (array) config('eveapi.scopes', [])) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Pure. */
    public static function addedTo(array $shipped, array $offered): array
    {
        return array_values(array_unique(array_diff($offered, $shipped)));
    }

    /**
     * How a set of tokens measures up to one profile: how many cover it, and
     * which scopes the others miss, the most missed first. Pure.
     *
     * @param array<int, array<int,string>> $held scopes by character, live tokens only
     * @param array<int,string> $wanted
     * @return array{covered: int, missing: array<int, array<int,string>>, by_scope: array<string,int>}
     */
    public static function measure(array $held, array $wanted): array
    {
        $missing = [];
        $byScope = [];
        foreach ($held as $characterId => $scopes) {
            $lacks = array_values(array_diff($wanted, $scopes));
            if ($lacks !== []) {
                $missing[$characterId] = $lacks;
            }
            foreach ($lacks as $scope) {
                $byScope[$scope] = ($byScope[$scope] ?? 0) + 1;
            }
        }
        arsort($byScope);

        return ['covered' => count($held) - count($missing), 'missing' => $missing, 'by_scope' => $byScope];
    }

    /** True when a usable requirement profile is set (drives the scope check). */
    public function requirementActive(): bool
    {
        return $this->requiredScopes() !== [];
    }

    /** True when a profile name is set but no longer resolves (renamed/deleted in SeAT). */
    public function requirementStale(): bool
    {
        $name = $this->requiredProfileName();
        if ($name === '') {
            return false;
        }
        foreach (app(RecruitmentSsoService::class)->availableProfiles() as $p) {
            if ((string) ($p->name ?? '') === $name) {
                return false;
            }
        }

        return true;
    }

    /**
     * Classify one character from its (optionally trashed) refresh_tokens row.
     *
     * @param  object|null  $token  row with ->scopes (json) + ->deleted_at, or null
     * @param  array<int,string>  $required  required scopes (computed once by the caller)
     * @return array{status:string, missing:array<int,string>}
     */
    public function classify(?object $token, array $required): array
    {
        if ($token === null) {
            return ['status' => self::STATUS_NEVER, 'missing' => []];
        }
        if (($token->deleted_at ?? null) !== null) {
            return ['status' => self::STATUS_LOST, 'missing' => []];
        }
        if (empty($required)) {
            return ['status' => self::STATUS_VALID, 'missing' => []];
        }

        $have    = $this->decodeScopes($token->scopes ?? null);
        $missing = array_values(array_diff($required, $have));

        return [
            'status'  => empty($missing) ? self::STATUS_VALID : self::STATUS_INSUFFICIENT,
            'missing' => $missing,
        ];
    }

    /**
     * The profile a signed-out member has to sign in through to get every
     * required scope, or null when SeAT's own login already asks for them. That
     * one goes first: a profile made only to measure by asks for less, and
     * signing in through it would take scopes away.
     */
    public function signInProfile(): ?string
    {
        $default = app(RecruitmentSsoService::class)->defaultProfile();
        if (array_diff($this->requiredScopes(), array_map('strval', (array) ($default->scopes ?? []))) === []) {
            return null;
        }

        return $this->requiredProfileName();
    }

    /**
     * Token health for a whole corp roster: headline counts + drill-down lists.
     *
     * @return array{
     *   available:bool, requirement_active:bool, requirement_stale:bool,
     *   profile_name:?string, required_scopes:array<int,string>,
     *   total:int, valid:int, insufficient:int, lost:int, never_linked:int, lost_recent:int,
     *   linked:int, by_scope:array<string,int>, plugin_scopes:array<int,string>,
     *   tracked:array<int, array{name:string, scopes:int, covered:int, by_scope:array<string,int>, list:array}>,
     *   lists:array{insufficient:array, lost:array, never_linked:array}
     * }
     */
    public function corpTokenHealth(int $corporationId, int $recentDays = 7): array
    {
        $source = $this->resolveRosterSource($corporationId);
        if ($source === null) {
            return $this->emptyResult();
        }

        $charIds = DB::table($source)
            ->where('corporation_id', $corporationId)
            ->whereNotIn('character_id', app(CorpPresenceService::class)->departedIds($corporationId))
            ->pluck('character_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($charIds)) {
            return $this->emptyResult();
        }

        $required = $this->requiredScopes();

        // refresh_tokens via DB::table returns soft-deleted rows too (no global
        // scope), which is exactly how we tell "lost" from "never linked".
        $tokens = DB::table('refresh_tokens')
            ->whereIn('character_id', $charIds)
            ->get(['character_id', 'scopes', 'deleted_at'])
            ->keyBy(fn ($r) => (int) $r->character_id);

        $recentCut = now()->subDays(max(1, $recentDays));
        $counts    = ['valid' => 0, 'insufficient' => 0, 'lost' => 0, 'never_linked' => 0, 'lost_recent' => 0];

        // First pass: classify everyone, stash the non-valid ones so we only
        // resolve names (potential ESI hit) for the drill-down members.
        $insufficient = [];
        $lost         = [];
        $never        = [];
        foreach ($charIds as $cid) {
            $token = $tokens->get($cid);
            $c     = $this->classify($token, $required);
            $counts[$c['status']]++;

            if ($c['status'] === self::STATUS_INSUFFICIENT) {
                $insufficient[$cid] = $c['missing'];
            } elseif ($c['status'] === self::STATUS_LOST) {
                $lostAt = ($token->deleted_at ?? null) ? Carbon::parse($token->deleted_at) : null;
                if ($lostAt && $lostAt->gte($recentCut)) {
                    $counts['lost_recent']++;
                }
                $lost[$cid] = $lostAt;
            } elseif ($c['status'] === self::STATUS_NEVER) {
                $never[$cid] = true;
            }
        }

        // Everybody with a live token, against the required profile and against
        // each of the ones tracked beside it.
        $held = [];
        foreach ($charIds as $cid) {
            $token = $tokens->get($cid);
            if ($token !== null && ($token->deleted_at ?? null) === null) {
                $held[$cid] = $this->decodeScopes($token->scopes ?? null);
            }
        }
        $tracked = array_map(fn (array $scopes) => self::measure($held, $scopes) + ['scopes' => count($scopes)], $this->trackedProfiles());

        $nonValidIds = array_values(array_unique(array_merge(
            array_keys($insufficient), array_keys($lost), array_keys($never),
            ...array_values(array_map(fn (array $m) => array_keys($m['missing']), $tracked))
        )));
        $names = empty($nonValidIds)
            ? []
            : app(NameResolutionService::class)->getCharacterNames($nonValidIds);
        $nameOf = fn (int $cid) => $names[$cid] ?? ('#' . $cid);

        $lists = [
            'insufficient' => array_map(
                fn ($cid) => ['character_id' => $cid, 'name' => $nameOf($cid), 'missing' => $insufficient[$cid]],
                array_keys($insufficient)
            ),
            'lost' => array_map(
                fn ($cid) => ['character_id' => $cid, 'name' => $nameOf($cid), 'lost_at' => $lost[$cid]?->toDateString()],
                array_keys($lost)
            ),
            'never_linked' => array_map(
                fn ($cid) => ['character_id' => $cid, 'name' => $nameOf($cid)],
                array_keys($never)
            ),
        ];

        return [
            'available'          => true,
            'requirement_active' => $this->requirementActive(),
            'requirement_stale'  => $this->requirementStale(),
            'profile_name'       => $this->requiredProfileName() ?: null,
            'required_scopes'    => $required,
            'total'              => count($charIds),
            'valid'              => $counts['valid'],
            'insufficient'       => $counts['insufficient'],
            'lost'               => $counts['lost'],
            'never_linked'       => $counts['never_linked'],
            'lost_recent'        => $counts['lost_recent'],
            'linked'             => count($held),
            'by_scope'           => self::measure($held, $required)['by_scope'],
            'plugin_scopes'      => $this->pluginScopes(),
            'tracked'            => array_map(fn ($name) => [
                'name'     => (string) $name,
                'scopes'   => $tracked[$name]['scopes'],
                'covered'  => $tracked[$name]['covered'],
                'by_scope' => $tracked[$name]['by_scope'],
                'list'     => array_map(
                    fn ($cid) => ['character_id' => $cid, 'name' => $nameOf($cid), 'missing' => $tracked[$name]['missing'][$cid]],
                    array_keys($tracked[$name]['missing'])
                ),
            ], array_keys($tracked)),
            'lists'              => $lists,
        ];
    }

    private function decodeScopes($raw): array
    {
        if (is_array($raw)) {
            return array_map('strval', $raw);
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_map('strval', $decoded);
            }
        }

        return [];
    }

    /** First synced roster table that actually has rows for this corp, or null. */
    private function resolveRosterSource(int $corporationId): ?string
    {
        foreach (['corporation_members', 'corporation_member_trackings'] as $table) {
            if (Schema::hasTable($table)
                && DB::table($table)->where('corporation_id', $corporationId)->exists()) {
                return $table;
            }
        }

        return null;
    }

    private function emptyResult(): array
    {
        return [
            'available'          => false,
            'requirement_active' => $this->requirementActive(),
            'requirement_stale'  => $this->requirementStale(),
            'profile_name'       => $this->requiredProfileName() ?: null,
            'required_scopes'    => $this->requiredScopes(),
            'total' => 0, 'valid' => 0, 'insufficient' => 0,
            'lost' => 0, 'never_linked' => 0, 'lost_recent' => 0,
            'linked' => 0, 'by_scope' => [], 'plugin_scopes' => [], 'tracked' => [],
            'lists' => ['insufficient' => [], 'lost' => [], 'never_linked' => []],
        ];
    }
}
