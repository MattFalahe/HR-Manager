<?php

namespace HrManager\Services;

use HrManager\Models\Application;
use HrManager\Models\PlayerIdentity;
use HrManager\Models\RecruiterAccessGrant;
use HrManager\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Temporary-SeAT-role grant manager for recruiters handling applications.
 *
 * Architecture:
 *
 *   Recruiter joins handler list on application N
 *     │
 *     ▼
 *   grant() runs:
 *     1. Resolve applicant's character IDs (main + alts via PlayerIdentity)
 *     2. Find or create SeAT role "hr-mgr:apply:N"
 *     3. For each permission in the configured set, insert a
 *        permission_role pivot row scoped to those character IDs
 *        via the filters JSON column ({"character":[{"id":X,"text":"name"}, ...]})
 *     4. Insert role_user pivot row for the recruiter
 *     5. Insert hr_manager_recruiter_access_grants row for audit
 *
 *   Recruiter leaves handler list / app closes / grant expires
 *     │
 *     ▼
 *   revoke() runs:
 *     1. Delete role_user pivot row for that (user, role)
 *     2. If zero recruiters remain attached → delete role entirely
 *        (cascades permission_role)
 *     3. Mark grant.revoked_at + revoke_reason
 *
 * Safety guarantees (also documented in feedback memory):
 *   - Strict namespace prefix `hr-mgr:apply:` — we never delete or
 *     modify a SeAT role that doesn't match this prefix
 *   - Detach-by-pivot, never delete-by-role-id-alone, so other roles
 *     a recruiter has are NEVER touched
 *   - Only delete the role itself when zero users remain attached
 *   - Every grant + revoke logs to hr_manager_recruiter_access_grants
 *     with reason for the audit trail
 *   - Daily cron sweeper backstop catches any expired grant where a
 *     lifecycle hook missed the revoke
 */
class ApplicantAccessService
{
    public const ROLE_TITLE_PREFIX = 'hr-mgr:apply:';

    // Setting keys
    public const SETTING_ENABLED      = 'recruiter_access_enabled';
    public const SETTING_PERMISSIONS  = 'recruiter_access_permissions';
    public const SETTING_MAX_DURATION = 'recruiter_access_max_duration_days';
    public const SETTING_INCLUDE_ALTS = 'recruiter_access_include_alts';

    // The full menu of SeAT character permissions (taken from
    // web/src/Config/package.character.menu.php).
    public const AVAILABLE_PERMISSIONS = [
        'character.asset', 'character.calendar', 'character.contact',
        'character.contract', 'character.fitting', 'character.blueprint',
        'character.industry', 'character.intel', 'character.killmail',
        'character.mail', 'character.market', 'character.mining',
        'character.notification', 'character.planetary', 'character.research',
        'character.sheet', 'character.skill', 'character.standing',
        'character.journal', 'character.transactions', 'character.loyalty_points',
    ];

    // Sensible default — the "due diligence" set most recruiters need.
    // SeAT splits wallet into 'journal' + 'transactions' — both included
    // to give a complete wallet picture. No 'character.wallet' literal
    // because that's not actually a SeAT permission key.
    public const DEFAULT_PERMISSIONS = [
        'character.sheet',
        'character.journal',
        'character.transactions',
        'character.asset',
        'character.mail',
        'character.skill',
    ];

    public const DEFAULT_MAX_DURATION_DAYS = 7;

    public function __construct(
        private PlayerIdentityResolver $playerIdentity,
        private NameResolutionService $names
    ) {}

    // -----------------------------------------------------------------
    // Public lifecycle hooks
    // -----------------------------------------------------------------

    /**
     * Grant a recruiter temporary access to the applicant's character
     * data. Idempotent — re-running for the same (application, user)
     * returns the existing grant (refreshed if expired).
     *
     * Returns the grant row, or null when:
     *   - The feature is disabled in settings
     *   - SeAT's ACL tables are missing (defensive — shouldn't happen)
     *   - The applicant has no resolvable character IDs
     */
    public function grant(Application $application, int $recruiterUserId): ?RecruiterAccessGrant
    {
        if (!$this->isFeatureEnabled()) {
            return null;
        }
        if (!$this->seatAclAvailable()) {
            return null;
        }

        try {
            $characterIds = $this->resolveCharacterIds($application);
            if (empty($characterIds)) {
                Log::info('[HR Manager] grant: no characters resolved for application', [
                    'application_id' => $application->id,
                ]);
                return null;
            }

            $permissions = $this->resolvePermissions();
            $duration    = $this->resolveMaxDurationDays();
            $expiresAt   = now()->addDays($duration);

            // Before the transaction: a name SeAT doesn't have yet is asked of ESI.
            $filters = $this->buildFilters($characterIds);

            $grant = DB::transaction(function () use ($application, $recruiterUserId, $characterIds, $filters, $permissions, $expiresAt) {
                $roleId = $this->findOrCreateRole($application, $filters, $permissions);
                $this->attachUserToRole($roleId, $recruiterUserId);

                return RecruiterAccessGrant::updateOrCreate(
                    [
                        'application_id' => $application->id,
                        'user_id'        => $recruiterUserId,
                    ],
                    [
                        'role_id'        => $roleId,
                        'character_ids'  => array_values($characterIds),
                        'permission_set' => $permissions,
                        'granted_at'     => now(),
                        'expires_at'     => $expiresAt,
                        'revoked_at'     => null,
                        'revoke_reason'  => null,
                    ]
                );
            });

            // Audit trail: who was granted temporary applicant access, over which
            // characters, with what permissions and until when. Actor auto-resolves
            // to the current user (or null/system for retroactive/cron grants).
            app(AuditService::class)->action('access.grant', AuditService::CAT_PRIVILEGE, [
                'target_type' => 'application',
                'target_id'   => (int) $application->id,
                'summary'     => 'Granted temporary applicant access',
                'corporation_id' => $application->corporation_id ? (int) $application->corporation_id : null,
                'context'     => [
                    'subject_user_id' => $recruiterUserId,
                    'permission_set'  => array_values($permissions),
                    'characters'      => count($characterIds),
                    'expires_at'      => $expiresAt->toDateTimeString(),
                ],
            ]);

            return $grant;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] grant failed: ' . $e->getMessage(), [
                'application_id' => $application->id,
                'user_id'        => $recruiterUserId,
            ]);
            return null;
        }
    }

    /**
     * Grant access to EVERY current handler of every open application.
     * Called when the feature is toggled on so existing handlers get
     * access retroactively (the per-join grant only fires going forward).
     * Returns the number of grants created/refreshed.
     */
    public function grantAllCurrentHandlers(): int
    {
        if (!$this->isFeatureEnabled() || !$this->seatAclAvailable()) {
            return 0;
        }

        $count = 0;
        Application::whereIn('status', ['applied', 'under_review', 'interview'])
            ->whereNull('deleted_at')
            ->with('handlers')
            ->chunk(50, function ($apps) use (&$count) {
                foreach ($apps as $app) {
                    foreach ($app->handlers as $handler) {
                        if ($this->grant($app, (int) $handler->user_id)) {
                            $count++;
                        }
                    }
                }
            });

        return $count;
    }

    /**
     * Revoke a specific (application, user) grant. Detaches the user
     * from the role, deletes the role if no users remain. Idempotent —
     * already-revoked grants no-op.
     */
    public function revoke(int $applicationId, int $recruiterUserId, string $reason = 'manual'): bool
    {
        $grant = RecruiterAccessGrant::where('application_id', $applicationId)
            ->where('user_id', $recruiterUserId)
            ->whereNull('revoked_at')
            ->first();
        if (!$grant) {
            return false;
        }
        return $this->revokeGrant($grant, $reason);
    }

    /**
     * Revoke ALL grants on an application. Called when the application
     * closes (accepted / rejected / withdrawn) so every handler loses
     * access at once.
     */
    public function revokeAllForApplication(int $applicationId, string $reason = 'application_closed'): int
    {
        $count = 0;
        $grants = RecruiterAccessGrant::where('application_id', $applicationId)
            ->whereNull('revoked_at')
            ->get();
        foreach ($grants as $grant) {
            if ($this->revokeGrant($grant, $reason)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Sweep expired grants. Called from the daily cron — backstop for
     * any case where a lifecycle hook missed the revoke. Returns count
     * of grants forcibly revoked.
     */
    public function sweepExpired(): int
    {
        $count = 0;
        RecruiterAccessGrant::expired()->chunk(50, function ($grants) use (&$count) {
            foreach ($grants as $grant) {
                if ($this->revokeGrant($grant, 'expired_sweep')) {
                    $count++;
                }
            }
        });
        return $count;
    }

    /**
     * Roles made before the names were written with the ids would keep a
     * handler's user page in SeAT broken until their application closes.
     * This adds the missing names and nothing else: the characters a role
     * opens stay the same. Returns the number of roles that got them.
     */
    public function addMissingNames(): int
    {
        if (!$this->seatAclAvailable()) {
            return 0;
        }

        $roleIds = DB::table('roles')
            ->where('title', 'like', self::ROLE_TITLE_PREFIX . '%')
            ->pluck('id')
            ->all();
        if (!$roleIds) {
            return 0;
        }

        $nameless = [];
        foreach (DB::table('permission_role')->whereIn('role_id', $roleIds)->get(['role_id', 'permission_id', 'filters']) as $row) {
            $filters = json_decode((string) $row->filters, true);
            foreach ((array) ($filters['character'] ?? []) as $entry) {
                if (isset($entry['id']) && !isset($entry['text'])) {
                    $nameless[] = [$row, $filters];
                    break;
                }
            }
        }
        if (!$nameless) {
            return 0;
        }

        $ids = [];
        foreach ($nameless as [, $filters]) {
            $ids = array_merge($ids, array_column($filters['character'], 'id'));
        }
        $names = $this->names->getCharacterNamesWithFallback(array_values(array_unique(array_map('intval', $ids))));

        $roles = [];
        foreach ($nameless as [$row, $filters]) {
            foreach ($filters['character'] as &$entry) {
                if (isset($entry['id']) && !isset($entry['text'])) {
                    $entry['text'] = $names[(int) $entry['id']] ?? '#' . (int) $entry['id'];
                }
            }
            unset($entry);

            DB::table('permission_role')
                ->where('role_id', $row->role_id)
                ->where('permission_id', $row->permission_id)
                ->update(['filters' => $this->encodeFilters($filters)]);
            $roles[$row->role_id] = true;
        }

        return count($roles);
    }

    /**
     * Active grants for a user (for the "your current access" panel).
     */
    public function activeGrantsForUser(int $userId)
    {
        return RecruiterAccessGrant::active()
            ->where('user_id', $userId)
            ->where('expires_at', '>=', now())
            ->orderBy('expires_at')
            ->get();
    }

    // -----------------------------------------------------------------
    // Settings resolvers
    // -----------------------------------------------------------------

    public function isFeatureEnabled(): bool
    {
        return (bool) Setting::getValue(self::SETTING_ENABLED, false);
    }

    public function shouldIncludeAlts(): bool
    {
        return (bool) Setting::getValue(self::SETTING_INCLUDE_ALTS, true);
    }

    public function resolvePermissions(): array
    {
        $raw = Setting::getValue(self::SETTING_PERMISSIONS, null);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) return array_values(array_filter($decoded, 'is_string'));
        }
        if (is_array($raw)) {
            return array_values(array_filter($raw, 'is_string'));
        }
        return self::DEFAULT_PERMISSIONS;
    }

    public function resolveMaxDurationDays(): int
    {
        $days = (int) Setting::getValue(self::SETTING_MAX_DURATION, self::DEFAULT_MAX_DURATION_DAYS);
        return max(1, min(30, $days));
    }

    // -----------------------------------------------------------------
    // SeAT ACL plumbing
    // -----------------------------------------------------------------

    private function seatAclAvailable(): bool
    {
        return Schema::hasTable('roles')
            && Schema::hasTable('role_user')
            && Schema::hasTable('permissions')
            && Schema::hasTable('permission_role');
    }

    /**
     * Resolve applicant's character IDs. Main character always
     * included; alts pulled when settings allow.
     *
     * Primary resolution is the live shared-account lookup via
     * refresh_tokens.user_id — the exact same canonical resolver the
     * assessment + screening services use. It reflects the account the
     * instant an alt registers a token, so the grant (and therefore the
     * temporary-access panel + the SeAT role filters) is alt-aware
     * immediately, without waiting for HR's own identity-mapping sync to
     * catch up. The PlayerIdentity mapping is kept as a secondary union so
     * historically-tracked alts whose tokens have since been removed are
     * still covered.
     */
    private function resolveCharacterIds(Application $application): array
    {
        $mainId = (int) $application->character_id;
        $ids = [$mainId];

        if (!$this->shouldIncludeAlts()) {
            return $ids;
        }

        // Primary: live account resolution via shared refresh_tokens.user_id.
        try {
            if (Schema::hasTable('refresh_tokens')) {
                $userId = (int) DB::table('refresh_tokens')
                    ->where('character_id', $mainId)
                    ->whereNull('deleted_at')
                    ->value('user_id');
                if ($userId > 0) {
                    $altIds = DB::table('refresh_tokens')
                        ->where('user_id', $userId)
                        ->whereNull('deleted_at')
                        ->pluck('character_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $ids = array_merge($ids, $altIds);
                }
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] token-based alt resolution failed: ' . $e->getMessage());
        }

        // Secondary: HR's own PlayerIdentity mapping (union — catches alts we
        // still track whose live tokens have since been removed).
        try {
            $identity = $this->playerIdentity->forCharacter($mainId);
            if ($identity instanceof PlayerIdentity) {
                $altIds = DB::table('hr_manager_character_identity_mappings')
                    ->where('player_identity_id', $identity->id)
                    ->whereNull('effective_to')
                    ->pluck('character_id')
                    ->map(fn($id) => (int) $id)
                    ->all();
                $ids = array_merge($ids, $altIds);
            }
        } catch (\Throwable $e) {
            Log::info('[HR Manager] PlayerIdentity alt resolution failed: ' . $e->getMessage());
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Find existing role for this application, else create it +
     * attach the configured permission set with filters scoped to
     * the applicant's characters. Returns the role.id.
     */
    private function findOrCreateRole(Application $application, array $filters, array $permissions): int
    {
        $title = self::ROLE_TITLE_PREFIX . $application->id;
        $row = DB::table('roles')->where('title', $title)->first();
        if ($row) {
            // Refresh affiliation in case the alt list grew since the
            // first grant.
            $this->refreshRolePermissions((int) $row->id, $filters, $permissions);
            return (int) $row->id;
        }

        $roleId = DB::table('roles')->insertGetId([
            'title'       => $title,
            'description' => sprintf(
                'Temporary HR Manager grant for application #%d. Auto-managed; do not modify manually.',
                $application->id
            ),
        ]);
        $this->refreshRolePermissions($roleId, $filters, $permissions);
        return $roleId;
    }

    /**
     * Replace the role's permission_role attachments with the
     * configured set, all scoped to the same characters.
     * Idempotent — drop and re-insert keeps the role aligned with
     * current settings + applicant identity state.
     */
    private function refreshRolePermissions(int $roleId, array $filters, array $permissions): void
    {
        $filtersJson = $this->encodeFilters($filters);

        DB::table('permission_role')->where('role_id', $roleId)->delete();

        foreach ($permissions as $permissionTitle) {
            $permissionId = $this->findOrCreatePermissionId($permissionTitle);
            if (!$permissionId) continue;

            DB::table('permission_role')->insert([
                'permission_id' => $permissionId,
                'role_id'       => $roleId,
                'not'           => 0,
                'filters'       => $filtersJson,
            ]);
        }
    }

    private function findOrCreatePermissionId(string $title): ?int
    {
        $row = DB::table('permissions')->where('title', $title)->first();
        if ($row) return (int) $row->id;

        try {
            return (int) DB::table('permissions')->insertGetId(['title' => $title]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] failed to create permission row for ' . $title . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Build the filters JSON SeAT's policy layer reads:
     *   {"character": [{"id": 12345, "text": "Some Pilot"}]}
     *
     * Access goes by the id alone (AbstractEntityPolicy::isGrantedByFilter),
     * but SeAT's edit page for a user prints the text of every entry and
     * fails with an error 500 when one has none.
     */
    private function buildFilters(array $characterIds): array
    {
        $ids   = array_values(array_map('intval', $characterIds));
        $names = $this->names->getCharacterNamesWithFallback($ids);

        return [
            'character' => array_map(fn (int $id) => ['id' => $id, 'text' => $names[$id] ?? '#' . $id], $ids),
        ];
    }

    private function encodeFilters(array $filters): string
    {
        return json_encode($filters, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function attachUserToRole(int $roleId, int $userId): void
    {
        // Composite-PK table — exists() guard avoids primary key
        // collision on re-grant.
        $exists = DB::table('role_user')
            ->where('role_id', $roleId)
            ->where('user_id', $userId)
            ->exists();
        if ($exists) return;

        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => $userId,
        ]);
    }

    /**
     * Internal revoke step — detach user from role, mark grant, drop
     * role if abandoned. Strict namespace guard prevents accidental
     * deletion of operator-managed roles even if grant data has been
     * corrupted.
     */
    private function revokeGrant(RecruiterAccessGrant $grant, string $reason): bool
    {
        $ok = DB::transaction(function () use ($grant, $reason) {
            $roleId = (int) $grant->role_id;
            if ($roleId > 0) {
                $role = DB::table('roles')->where('id', $roleId)->first();
                if ($role && str_starts_with((string) $role->title, self::ROLE_TITLE_PREFIX)) {
                    DB::table('role_user')
                        ->where('role_id', $roleId)
                        ->where('user_id', $grant->user_id)
                        ->delete();

                    $remainingUsers = DB::table('role_user')
                        ->where('role_id', $roleId)
                        ->count();
                    if ($remainingUsers === 0) {
                        DB::table('permission_role')->where('role_id', $roleId)->delete();
                        DB::table('roles')->where('id', $roleId)->delete();
                    }
                }
            }

            $grant->update([
                'revoked_at'    => now(),
                'revoke_reason' => $reason,
            ]);

            return true;
        });

        // Audit trail: privilege lost, and WHY (manual / application_closed /
        // expired). Actor auto-resolves; cron sweeps have no auth user → System.
        if ($ok) {
            app(AuditService::class)->action('access.revoke', AuditService::CAT_PRIVILEGE, [
                'target_type' => 'application',
                'target_id'   => (int) $grant->application_id,
                'summary'     => 'Revoked applicant access',
                'context'     => [
                    'subject_user_id' => (int) $grant->user_id,
                    'reason'          => $reason,
                ],
            ]);
        }

        return $ok;
    }
}
