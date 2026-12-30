<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Application;
use HrManager\Models\MemberAssessment;
use HrManager\Models\PlayerClassification;
use HrManager\Support\TierLevel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Aggregates "quick corp status" data from SeAT core tables + HR tables
 * + sibling plugins (via existing CrossPluginDataService) into one struct
 * the Corp Health view can render without service calls inside Blade.
 *
 * Every section returns ['available' => bool, ...] so the view can branch
 * on "this data source isn't installed / has no director scope / etc."
 * and render a muted fallback rather than crash.
 */
class CorpStatusService
{
    /**
     * @return array{
     *   overview: array,
     *   tier_distribution: array,
     *   last_login_distribution: array,
     *   membership_trend: array,
     *   director_roster: array,
     *   role_holders: array,
     *   application_funnel: array,
     *   character_quality: array,
     *   recruitment_summary: array,
     *   wallet_corp_totals: array,
     *   wallet_freeloaders: array,
     *   wallet_anomalies: array,
     *   untaxed_earners: array,
     *   loyalty_streaks: array,
     *   corp_outflows: array,
     *   role_distribution: array,
     * }
     */
    /**
     * Cache key prefix for the full status struct. Bumping the integer
     * suffix invalidates all stored copies on deploy — safer than
     * scanning the cache.
     */
    // v3: overview now reads corporation_members (authoritative roster)
    // instead of character_affiliations (sparse), so char_count + the
    // registered_pct numbers can be wildly different from v2.
    // v4: tabbed + lazy-loaded. Cache key now includes the tab so each
    // tab builds + caches independently — opening the Economy tab no
    // longer pays for building Overview's sections and vice-versa.
    // v6: earned holds the ratting itself, not the corp's cut of it.
    private const STATUS_CACHE_PREFIX = 'hr-corp-status-v6-';
    private const STATUS_CACHE_TTL    = 300; // 5 minutes

    // NEG is only meaningful when the member took corp ISK AND gave little
    // back. Net-negative alone catches every director who moves corp ISK and
    // every SRP recipient, so an account that has paid in this much over its
    // time here is never one. The classifier's NEG flag uses it too.
    public const TAKER_CONTRIBUTION_FLOOR = 1_000_000_000;

    // Director-health analysis (page-level, used by the Overview CRITICAL +
    // unauthed-director cards). Cached on its own key so it's available on
    // every tab without rebuilding a whole tab payload.
    private const DIRECTOR_HEALTH_CACHE_PREFIX = 'hr-director-health-';
    // A director dark this many days is flagged inactive (corp-survival risk),
    // regardless of whether they're registered in SeAT. Matches the roster's
    // red last-logon threshold.
    private const DIRECTOR_INACTIVE_DAYS = 30;

    // Corp-wide activity: buckets EVERY member (registered or not) by last
    // login from corporation_member_trackings, so the dashboard reflects the
    // whole corp rather than only the handful the token-based classifier
    // covers. The day boundaries mirror the real classifier's bands for an
    // ordinary Member (active < T/2, at_risk T/2..T, inactive T..T*2, dead
    // weight >= T*2) where T is the configured Member-tier threshold — so an
    // unregistered member is bucketed exactly as a registered Member would be
    // on login signal alone. Falls back to 90d if no Member threshold is set.
    // v2: counted per person, with the character counts beside it.
    private const ROSTER_ACTIVITY_CACHE_PREFIX = 'hr-roster-activity-v2-';
    private const ROSTER_FALLBACK_THRESHOLD = 90;
    // Cap on the flagged member drill-down list so a huge dormant roster can't
    // bloat the cached payload (counts are always exact; the list is a sample).
    private const ROSTER_FLAGGED_LIST_CAP = 100;

    /** Per-request memo of unified member-financial rows — the 5 Wallet
     *  Insights cards share one fetch (corp-wide CWM, else registered cache). */
    private array $memberRowsMemo = [];

    /** Current-member character ids per corp, for the length of one request. */
    private array $currentCharsMemo = [];

    // Section → tab assignment. The controller passes the active tab;
    // only its sections build. Keeping this as a map (not hardcoded per
    // builder) makes it trivial to move a section between tabs later.
    public const TABS = ['overview', 'composition', 'economy', 'structure-compliance', 'membership', 'alignment', 'access', 'security', 'recruitment', 'purge'];

    /**
     * Build ONLY the sections belonging to one tab. Cached per
     * (corp, tab) so each tab is independently lazy. Unknown tab falls
     * back to overview.
     */
    public function getCorporationStatus(int $corporationId, string $tab = 'overview'): array
    {
        if (!in_array($tab, self::TABS, true)) {
            $tab = 'overview';
        }
        return Cache::remember(
            self::STATUS_CACHE_PREFIX . $tab . '-' . $corporationId,
            self::STATUS_CACHE_TTL,
            fn() => $this->buildTab($corporationId, $tab)
        );
    }

    /**
     * Force a cache miss across ALL tabs for a corp. Called after
     * operations that materially change what the Corp Health page
     * should show: ClassifierService::classifyCorporation, the Run Now
     * button, AssessmentService refresh of any member in the corp.
     */
    public function bustCache(int $corporationId): void
    {
        foreach (self::TABS as $tab) {
            Cache::forget(self::STATUS_CACHE_PREFIX . $tab . '-' . $corporationId);
        }
        Cache::forget(self::DIRECTOR_HEALTH_CACHE_PREFIX . $corporationId);
        Cache::forget(self::ROSTER_ACTIVITY_CACHE_PREFIX . $corporationId);
    }

    /**
     * Per-tab section builder. Only the active tab's sections are
     * computed — so e.g. the Economy tab's CWM bridge calls never fire
     * unless the operator opens that tab.
     */
    private function buildTab(int $corporationId, string $tab): array
    {
        return match ($tab) {
            'composition' => [
                'role_distribution' => $this->roleDistribution($corporationId),
                'character_quality' => $this->characterQuality($corporationId),
                'role_holders'      => $this->roleSummary($corporationId),
                'director_roster'   => $this->roleRoster($corporationId, 'Director'),
                'fc_status'         => app(FcActivityService::class)->getCorpFcStatus($corporationId),
            ],
            'economy' => [
                'corp_financial_summary' => $this->corpFinancialSummary($corporationId),
                'wallet_corp_totals' => $this->walletCorpTotals($corporationId),
                'top_contributors'   => $this->topContributors($corporationId),
                'wallet_freeloaders' => $this->walletFreeloaders($corporationId),
                'wallet_anomalies'   => $this->walletAnomalies($corporationId),
                'untaxed_earners'    => $this->untaxedEarners($corporationId),
                'loyalty_streaks'    => $this->loyaltyStreaks($corporationId),
                'corp_outflows'      => $this->corpOutflows($corporationId),
                'flagged_members'    => $this->corpWalletFlaggedMembers($corporationId),
            ],
            'recruitment' => [
                'application_funnel'  => $this->applicationFunnel($corporationId),
                'recruitment_stats'   => $this->recruitmentStats($corporationId),
                'recruitment_summary' => $this->recruitmentSummary($corporationId),
                'accepted_not_joined' => $this->acceptedNotJoined($corporationId),
            ],
            'purge' => [
                'purge_board' => app(PurgeBoardService::class)->getCorpBoard($corporationId),
            ],
            // Title/role alignment is built separately (RoleAlignmentService) — no
            // $corpStatus sections here, so don't fall through to the overview build.
            'alignment' => [],
            // And so are the security figures (SecurityIssueService).
            'security' => [],
            default => [ // overview
                'overview'                => $this->overview($corporationId),
                'tier_distribution'       => $this->tierDistribution($corporationId),
                'last_login_distribution' => $this->lastLoginDistribution($corporationId),
                'membership_trend'        => $this->membershipTrend($corporationId, 90),
                'structure_health'        => $this->structureHealth($corporationId),
                'token_coverage'          => app(TokenHealthService::class)->corpTokenHealth($corporationId),
            ],
        };
    }

    /**
     * Corp infrastructure health from SeAT's authoritative
     * corporation_structures table, gated on Structure Manager being
     * installed (it is SM's domain). Read-only, no ESI, no changes to SM.
     * Returns available=false when SM is absent or there are no structures,
     * so the Corp Health overview hides the card cleanly.
     */
    private function structureHealth(int $corporationId): array
    {
        if (!class_exists('StructureManager\StructureManagerServiceProvider')
            || !Schema::hasTable('corporation_structures')) {
            return ['available' => false, 'reason' => 'structure_manager_absent'];
        }

        try {
            $hasUniverse = Schema::hasTable('universe_structures');
            // Optional SDE join for the structure-type breakdown. Guarded so a
            // stripped install with no SDE still renders totals + fuel + threat
            // (the breakdown just goes empty). Never a hard requirement.
            $hasSde = Schema::hasTable('invTypes') && Schema::hasTable('invGroups');

            $query = DB::table('corporation_structures as cs')
                ->where('cs.corporation_id', $corporationId);

            if ($hasUniverse) {
                $query->leftJoin('universe_structures as us', 'us.structure_id', '=', 'cs.structure_id');
            }
            if ($hasSde) {
                $query->leftJoin('invTypes as it', 'it.typeID', '=', 'cs.type_id')
                    ->leftJoin('invGroups as ig', 'ig.groupID', '=', 'it.groupID');
            }

            $select = ['cs.structure_id', 'cs.type_id', 'cs.state', 'cs.fuel_expires', 'cs.state_timer_end'];
            if ($hasUniverse) {
                $select[] = 'us.name as structure_name';
            }
            if ($hasSde) {
                $select[] = 'ig.groupName as group_name';
            }
            $query->select($select);

            $rows = $query->get();
            $total = $rows->count();

            $fuel = ['healthy' => 0, 'low' => 0, 'critical' => 0, 'unfuelled' => 0];
            $byGroup = [];
            $threatened = [];
            $soonest = null;
            $reinforced = ['armor_reinforce', 'hull_reinforce'];
            $now = Carbon::now();

            foreach ($rows as $r) {
                $group = $hasSde ? ($r->group_name ?? null) : null;
                if ($group !== null && $group !== '') {
                    $byGroup[$group] = ($byGroup[$group] ?? 0) + 1;
                }

                $expires = $r->fuel_expires ? Carbon::parse($r->fuel_expires) : null;
                if ($expires === null || $expires->isPast()) {
                    $fuel['unfuelled']++;
                } else {
                    $hrs = $now->diffInHours($expires);
                    if ($hrs < 12) {
                        $fuel['critical']++;
                    } elseif ($hrs < 48) {
                        $fuel['low']++;
                    } else {
                        $fuel['healthy']++;
                    }
                    if ($soonest === null || $expires->lt($soonest['at'])) {
                        $soonest = [
                            'at'   => $expires,
                            'name' => $r->structure_name ?? ('Structure #' . $r->structure_id),
                        ];
                    }
                }

                if (in_array($r->state, $reinforced, true)) {
                    $threatened[] = [
                        'name'      => $r->structure_name ?? ('Structure #' . $r->structure_id),
                        'state'     => (string) $r->state,
                        'timer_end' => $r->state_timer_end,
                    ];
                }
            }

            arsort($byGroup);

            return [
                'available'  => true,
                'total'      => $total,
                'fuel'       => $fuel,
                'by_group'   => $byGroup,
                'threatened' => $threatened,
                'soonest'    => $soonest !== null
                    ? ['name' => $soonest['name'], 'human' => $soonest['at']->diffForHumans()]
                    : null,
                // Incident trend (forward-only, accumulated from structure.alert.*
                // events). Only meaningful when Manager Core is present to carry
                // the events; without MC the snapshot above still stands.
                'incidents'  => class_exists('ManagerCore\Services\EventBus')
                    ? app(StructureIncidentService::class)->getCorpSummary($corporationId, 90)
                    : ['available' => false],
            ];
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] structureHealth failed: ' . $e->getMessage());
            return ['available' => false, 'reason' => 'query_failed'];
        }
    }

    /**
     * Legacy full-struct builder — retained for any caller that wants
     * everything at once (e.g. a future export/diagnostic). Not used by
     * the tabbed Corp Health page.
     */
    private function buildCorporationStatus(int $corporationId): array
    {
        return [
            'overview'                => $this->overview($corporationId),
            'tier_distribution'       => $this->tierDistribution($corporationId),
            'last_login_distribution' => $this->lastLoginDistribution($corporationId),
            'membership_trend'        => $this->membershipTrend($corporationId, 90),
            'director_roster'         => $this->roleRoster($corporationId, 'Director'),
            'role_holders'            => $this->roleSummary($corporationId),
            'application_funnel'      => $this->applicationFunnel($corporationId),
            'character_quality'       => $this->characterQuality($corporationId),
            'recruitment_summary'     => $this->recruitmentSummary($corporationId),
            'wallet_corp_totals'      => $this->walletCorpTotals($corporationId),
            'accepted_not_joined'     => $this->acceptedNotJoined($corporationId),
            'top_contributors'        => $this->topContributors($corporationId),
            // Wallet Insights cluster — corp-level rollups of the wallet
            // data HR already caches per-member, plus the one corp-level
            // CWM capability (outflows). All director-tier fraud/health
            // radar. Each degrades gracefully when CWM columns are
            // absent.
            'wallet_freeloaders'      => $this->walletFreeloaders($corporationId),
            'wallet_anomalies'        => $this->walletAnomalies($corporationId),
            'untaxed_earners'         => $this->untaxedEarners($corporationId),
            'loyalty_streaks'         => $this->loyaltyStreaks($corporationId),
            'corp_outflows'           => $this->corpOutflows($corporationId),
            'role_distribution'       => $this->roleDistribution($corporationId),
        ];
    }

    /**
     * Corp composition by activity — what fraction of the roster rats /
     * mines / trades / does PI / does industry. Computed from BULK
     * queries (HR's cached assessment + bulk SeAT-core scans), NOT by
     * running the per-character classifier 200 times. A 200-member corp
     * costs ~5 aggregate queries here instead of 200 classify() calls.
     *
     * Framing: ACTIVITY PARTICIPATION, not mutually-exclusive roles. A
     * multibox member can rat AND mine AND build, so the per-role
     * percentages overlap and won't sum to 100%. The "no detected
     * activity" bucket (roster minus the union of all classified chars)
     * IS exclusive and surfaces lurkers / pure-PvP / inactive members.
     *
     * PvP is deliberately excluded: zKill is a per-character network
     * call, so a corp-wide aggregate would mean N HTTP requests. Noted
     * in the view.
     */
    private function roleDistribution(int $corpId): array
    {
        $rosterSource = $this->resolveRosterSource($corpId);
        $rosterIds = DB::table($rosterSource)
            ->where('corporation_id', $corpId)
            ->pluck('character_id')
            ->map(fn($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $rosterSize = count($rosterIds);
        if ($rosterSize === 0) {
            return ['available' => false, 'reason' => 'empty_roster'];
        }

        $floor = 100_000_000; // same ISK floor the classifier uses
        $since = now()->subMonths(6);

        // --- Ratters from SeAT wallet journals (bounties and ESS across the whole
        // roster). Direct roster scan — like PI / industry / trading below —
        // rather than HR's assessment cache, which only covers members someone
        // has opened, so this reflects the whole corp instead of a sparse subset.
        // Where Ratting Manager tracks the corp, its figure is used instead:
        // it adds members with no wallet token, and counts only ratting done
        // for this corp.
        $ratterIds = [];
        $rmRatters = null;
        try {
            $rmRatters = app(RattingManagerService::class)->corpRatters($corpId, 6);
        } catch (\Throwable $e) {
            Log::info('[HR Manager] Ratting Manager ratters failed: ' . $e->getMessage());
        }
        if ($rmRatters !== null) {
            $onRoster = array_flip($rosterIds);
            foreach ($rmRatters as $id => $row) {
                if (isset($onRoster[$id]) && (float) ($row['received'] ?? 0) >= $floor) {
                    $ratterIds[] = (int) $id;
                }
            }
        } elseif (Schema::hasTable('character_wallet_journals')) {
            $ratterIds = DB::table('character_wallet_journals')
                ->whereIn('character_id', $rosterIds)
                ->where('date', '>=', $since)
                ->whereIn('ref_type', RattingManagerService::WALLET_TYPES)
                ->where('amount', '>', 0)
                ->groupBy('character_id')
                ->havingRaw('SUM(amount) >= ?', [$floor])
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        }

        // --- Miners from Mining Manager's mining_ledger (distinct roster chars
        // who mined in the window), which knows unregistered members too, from
        // the corp's moon observers. Without Mining Manager, SeAT's own ledger
        // still has everybody with a token.
        $minerIds = [];
        $seatMiners = !Schema::hasTable('mining_ledger');
        if ($seatMiners && Schema::hasTable('character_minings')) {
            $minerIds = DB::table('character_minings')
                ->whereIn('character_id', $rosterIds)
                ->where('date', '>=', $since)
                ->distinct()
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        } elseif (!$seatMiners) {
            $minerIds = DB::table('mining_ledger')
                ->whereIn('character_id', $rosterIds)
                ->whereNull('deleted_at')
                ->where('date', '>=', $since)
                ->distinct()
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        }

        // --- Traders from SeAT wallet transactions (bulk group) ---
        $traderIds = [];
        if (Schema::hasTable('character_wallet_transactions')) {
            $traderIds = DB::table('character_wallet_transactions')
                ->whereIn('character_id', $rosterIds)
                ->where('date', '>=', $since)
                ->groupBy('character_id')
                ->havingRaw('COUNT(*) >= 40 AND SUM(is_buy = 0) > 0')
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        }

        // --- PI from SeAT character_planets (distinct chars w/ colonies) ---
        $piIds = [];
        if (Schema::hasTable('character_planets')) {
            $piIds = DB::table('character_planets')
                ->whereIn('character_id', $rosterIds)
                ->distinct()
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        }

        // --- Industry from SeAT character_industry_jobs ---
        $industryIds = [];
        if (Schema::hasTable('character_industry_jobs')) {
            $industryIds = DB::table('character_industry_jobs')
                ->whereIn('character_id', $rosterIds)
                ->distinct()
                ->pluck('character_id')->map(fn($id) => (int) $id)->all();
        }

        // Union of every classified character → "no detected activity"
        // is the exclusive remainder.
        $classified = array_unique(array_merge($ratterIds, $minerIds, $traderIds, $piIds, $industryIds));
        $noActivity = max(0, $rosterSize - count($classified));

        $roles = [
            ['key' => 'ratter',   'label' => 'Ratters',         'icon' => 'fa-crosshairs', 'count' => count($ratterIds)],
            ['key' => 'miner',    'label' => 'Miners',          'icon' => 'fa-gem',        'count' => count($minerIds)],
            ['key' => 'trader',   'label' => 'Traders',         'icon' => 'fa-balance-scale', 'count' => count($traderIds)],
            ['key' => 'pi',       'label' => 'PI farmers',      'icon' => 'fa-globe',      'count' => count($piIds)],
            ['key' => 'industry', 'label' => 'Industrialists',  'icon' => 'fa-industry',   'count' => count($industryIds)],
        ];
        // Sort by count desc so the dominant activities lead.
        usort($roles, fn($a, $b) => $b['count'] <=> $a['count']);

        // Pct of roster for each (overlapping).
        foreach ($roles as &$r) {
            $r['pct'] = $rosterSize > 0 ? round(($r['count'] / $rosterSize) * 100, 1) : 0;
        }
        unset($r);

        return [
            'available'    => true,
            'roster_size'  => $rosterSize,
            'roles'        => $roles,
            'no_activity'  => $noActivity,
            'no_activity_pct' => $rosterSize > 0 ? round(($noActivity / $rosterSize) * 100, 1) : 0,
            'miners_from_seat' => $seatMiners,
        ];
    }

    // -----------------------------------------------------------------
    // Wallet Insights cluster (director-tier)
    // -----------------------------------------------------------------

    /**
     * Unified per-member financial rows feeding every Wallet Insights card.
     * Prefers CWM's corp-wide roll-up (`contribution.getCorpMemberSummary` —
     * EVERY member, registered or not), and falls back to HR's registered-only
     * assessment cache when CWM/the capability is absent. Normalized object
     * shape so both sources feed the same card logic. Memoized per request so
     * the five cards share a single fetch.
     *
     * CWM answers for everybody its wallet has ever named, which includes
     * people who left and corporations it paid. Both paths are narrowed to the
     * members the corp has now.
     *
     * Returns ['source' => 'corp-wide'|'registered'|'none', 'bills_known' => bool, 'rows' => Collection].
     * Each row: {character_id, contribution (ever), net, cut (what the corp took
     * of their ratting), mined, earned (ratting and mining), tax_owed, tax_paid,
     * compliance (?float, null when nothing has come due), active_months,
     * is_registered, wallet_known}. All but contribution and active_months cover
     * six months. Without wallet_known the contribution and net are 0 because
     * nobody could be asked, not because the member never paid.
     *
     * bills_known is false when there are no tax bills to read at all.
     */
    private function memberFinancialRows(int $corpId): array
    {
        if (array_key_exists($corpId, $this->memberRowsMemo)) {
            return $this->memberRowsMemo[$corpId];
        }

        $cross = app(CrossPluginDataService::class);
        $billsKnown = $cross->getTaxTotals([]) !== null;

        // 1. Corp-wide via CWM (covers unregistered members).
        $wrapper = $cross->getCorpMemberFinancials($corpId);
        $payload = ($wrapper['available'] ?? false) ? ($wrapper['data'] ?? null) : null;
        if (is_array($payload) && !empty($payload['available']) && !empty($payload['members'])) {
            $ever = collect($payload['members'])->keyBy('character_id');
            // Net and income over the six months the classifier looks at, so a
            // NEG here and a NEG on the player are the same finding.
            $recent = collect($cross->getCorpMemberFinancials($corpId, 6)['data']['members'] ?? [])->keyBy('character_id');

            // Somebody who mines and has never paid the corp anything has no
            // wallet row at all, and is the first one these cards should show.
            $ids = $this->keepCurrentMembers($corpId, $ever->keys()->all());
            $silent = array_diff($this->currentMemberCharacterIds($corpId) ?? [], $ids);
            $unpaid = array_filter($cross->getTaxTotals($silent) ?? [], fn ($bills) => $bills['owed'] > 0);
            $ids = array_merge($ids, array_keys($unpaid + $cross->getMiningValueTotals($silent)));

            $registered = DB::table('refresh_tokens')
                ->whereIn('character_id', $ids)
                ->whereNull('deleted_at')
                ->pluck('character_id')
                ->map(fn ($id) => (int) $id)
                ->flip()
                ->toArray();
            $rows = collect($ids)->map(fn ($id) => (object) [
                'character_id'  => (int) $id,
                'contribution'  => (float) ($ever[$id]['lifetime_contribution'] ?? 0),
                'net'           => (float) ($recent[$id]['net_position'] ?? 0),
                'cut'           => (float) ($recent[$id]['ratting_income'] ?? 0),
                'active_months' => (int) ($ever[$id]['active_months'] ?? 0),
                'is_registered' => isset($registered[(int) $id]),
                'wallet_known'  => true,
            ]);
            return $this->memberRowsMemo[$corpId] = ['source' => 'corp-wide', 'bills_known' => $billsKnown, 'rows' => $this->aggregateByPlayer($this->withIncomeAndTax($corpId, $rows))];
        }

        // 2. Fallback: registered-only assessment cache.
        if (Schema::hasColumn('hr_manager_member_assessments', 'lifetime_contribution')) {
            // Assessment rows are written while somebody is a member and never
            // removed when they leave, so reading by corporation alone folds
            // departed members into the corp's contribution figures. Narrowed
            // to the current roster; a roster we cannot read leaves the old
            // behaviour rather than emptying the page.
            $currentChars = $this->currentMemberCharacterIds($corpId);

            $rows = MemberAssessment::where('corporation_id', $corpId)
                ->when($currentChars !== null, fn ($q) => $q->whereIn('character_id', $currentChars))
                ->get(['character_id', 'lifetime_contribution', 'net_position_6mo', 'total_ratting_income', 'active_months'])
                ->map(fn ($a) => (object) [
                    'character_id'  => (int) $a->character_id,
                    'contribution'  => (float) ($a->lifetime_contribution ?? 0),
                    'net'           => $a->net_position_6mo !== null ? (float) $a->net_position_6mo : 0.0,
                    'cut'           => (float) ($a->total_ratting_income ?? 0),
                    'active_months' => (int) ($a->active_months ?? 0),
                    'is_registered' => true,
                    'wallet_known'  => $a->lifetime_contribution !== null,
                ]);
            return $this->memberRowsMemo[$corpId] = ['source' => 'registered', 'bills_known' => $billsKnown, 'rows' => $this->aggregateByPlayer($this->withIncomeAndTax($corpId, $rows))];
        }

        return $this->memberRowsMemo[$corpId] = ['source' => 'none', 'bills_known' => $billsKnown, 'rows' => collect()];
    }

    /**
     * Drop the ids that are not in the corp now. With no member list to go by,
     * only the people HR saw leave are dropped: the affiliation table names
     * just the characters SeAT has come across, so anybody unregistered would
     * go with them.
     *
     * @param  array<int>  $ids
     * @return array<int>
     */
    private function keepCurrentMembers(int $corpId, array $ids): array
    {
        $members = $this->resolveRosterSource($corpId) === 'character_affiliations'
            ? null
            : $this->currentMemberCharacterIds($corpId);

        return array_values($members !== null
            ? array_intersect($ids, $members)
            : array_diff($ids, $this->departedIds($corpId)));
    }

    /**
     * Put what each character owed, paid, mined and earned on its row. Read
     * from Mining Manager for both sources: the assessment cache holds 0% for
     * everybody when there are no bills to read, which is nobody's tax record.
     */
    private function withIncomeAndTax(int $corpId, $rows)
    {
        $cross  = app(CrossPluginDataService::class);
        $ids    = $rows->pluck('character_id')->all();
        $tax    = $cross->getTaxTotals($ids) ?? [];
        $mined  = $cross->getMiningValueTotals($ids);
        $ratted = $this->rattingReceived($corpId, $ids);

        return $rows->each(function ($row) use ($tax, $mined, $ratted) {
            $row->tax_owed   = $tax[$row->character_id]['owed'] ?? 0.0;
            $row->tax_paid   = $tax[$row->character_id]['paid'] ?? 0.0;
            $row->compliance = CrossPluginDataService::compliancePct($row->tax_owed, $row->tax_paid);
            $row->mined      = $mined[$row->character_id] ?? 0.0;
            // The corp's cut is the least they can have made, for somebody
            // whose own wallet SeAT cannot read or can only read in part.
            $row->earned     = $row->mined + max($row->cut, $ratted[$row->character_id] ?? 0.0);
        });
    }

    /**
     * What ratting and missions left each character with in six months, for
     * this corp. The corp wallet holds only the corp's share, so by that a
     * ratter looked ten times poorer than a miner with the same income.
     *
     * @param  array<int> $ids
     * @return array<int, float>
     */
    private function rattingReceived(int $corpId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            return array_map(
                fn (array $got) => (float) $got['ratting'] + $got['missions'],
                (new RattingManagerService(app(CrossPluginDataService::class)))->received($ids, $corpId, 6, true)
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Ratting income for Corp Health failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Fold per-character financial rows into per-PLAYER rows so each human
     * appears once across every Wallet Insights card — a member's alts are the
     * same person, and showing them separately double-counts and scatters them
     * (e.g. the same human landing in both Top Contributors and the anomaly
     * board). Each account is keyed to its MAIN character (the display
     * identity); characters with no linked SeAT account (unregistered members,
     * or corp / holding-corp entities that aren't a person) pass through as
     * their own single-entry row.
     *
     * Sums contribution / net / earned and the tax owed and paid across the
     * account's characters, takes the best active-months and ORs is_registered.
     * Compliance is paid against owed for the whole account, as the classifier
     * works it out. Carries an `alts` breakdown for the expandable
     * per-character view.
     *
     * @param \Illuminate\Support\Collection $charRows
     * @return \Illuminate\Support\Collection
     */
    private function aggregateByPlayer($charRows)
    {
        if ($charRows->isEmpty()) {
            return $charRows;
        }

        $charIds = $charRows->pluck('character_id')->map(fn ($id) => (int) $id)->filter()->all();

        $charToUser = !empty($charIds) && Schema::hasTable('refresh_tokens')
            ? DB::table('refresh_tokens')->whereIn('character_id', $charIds)
                ->whereNull('deleted_at')->pluck('user_id', 'character_id')->toArray()
            : [];
        $userIds = array_values(array_unique(array_filter(array_map('intval', $charToUser))));
        $userToMain = !empty($userIds) && Schema::hasTable('users')
            ? DB::table('users')->whereIn('id', $userIds)->pluck('main_character_id', 'id')->toArray()
            : [];

        // Group each character row under its account main (or itself when unlinked).
        $groups = [];
        foreach ($charRows as $row) {
            $cid  = (int) $row->character_id;
            $uid  = $charToUser[$cid] ?? null;
            $main = $uid !== null ? (int) ($userToMain[(int) $uid] ?? 0) : 0;
            $key  = $main > 0 ? $main : $cid;
            $groups[$key][] = $row;
        }

        $out = collect();
        foreach ($groups as $mainId => $rows) {
            // A single character that IS the account main (or an unlinked
            // character / corp entity) passes through unchanged.
            if (count($rows) === 1 && (int) $rows[0]->character_id === (int) $mainId) {
                $r = clone $rows[0];
                $r->alt_count = 1;
                $r->alts = [];
                $out->push($r);
                continue;
            }

            $contribution = 0.0; $net = 0.0; $earned = 0.0; $mined = 0.0; $activeMonths = 0;
            $taxOwed = 0.0; $taxPaid = 0.0;
            $isRegistered = false;
            $walletKnown = false;
            $alts = [];
            foreach ($rows as $r) {
                $contribution += (float) $r->contribution;
                $net          += (float) $r->net;
                $earned       += (float) $r->earned;
                $mined        += (float) $r->mined;
                $activeMonths  = max($activeMonths, (int) $r->active_months);
                $isRegistered  = $isRegistered || (bool) $r->is_registered;
                $walletKnown   = $walletKnown || $r->wallet_known;
                $taxOwed      += (float) $r->tax_owed;
                $taxPaid      += (float) $r->tax_paid;
                $alts[] = [
                    'character_id' => (int) $r->character_id,
                    'contribution' => (float) $r->contribution,
                    'net'          => (float) $r->net,
                    'compliance'   => $r->compliance,
                    'earned'       => (float) $r->earned,
                ];
            }

            $out->push((object) [
                'character_id'  => (int) $mainId,
                'contribution'  => $contribution,
                'net'           => $net,
                'tax_owed'      => $taxOwed,
                'tax_paid'      => $taxPaid,
                'compliance'    => CrossPluginDataService::compliancePct($taxOwed, $taxPaid),
                'earned'        => $earned,
                'mined'         => $mined,
                'active_months' => $activeMonths,
                'is_registered' => $isRegistered,
                'wallet_known'  => $walletKnown,
                'alt_count'     => count($rows),
                'alts'          => $alts,
            ]);
        }

        return $out->values();
    }

    /**
     * Bottom contributors: current members with zero or near-zero
     * lifetime contribution. The flip side of topContributors —
     * surfaces who's taking up a roster slot without paying in.
     */
    private function walletFreeloaders(int $corpId, float $threshold = 1_000_000): array
    {
        $data = $this->memberFinancialRows($corpId);
        if ($data['source'] === 'none') {
            return ['available' => false, 'reason' => 'cwm_columns_missing'];
        }

        // A member nobody could be asked about is no purge candidate.
        $known = $data['rows']->filter(fn ($r) => $r->wallet_known);
        if ($known->isEmpty()) {
            return ['available' => false, 'reason' => 'wallet_unknown'];
        }

        $rows = $known
            ->filter(fn ($r) => $r->contribution < $threshold)
            ->sortBy('contribution')
            ->take(10)
            ->values();

        $names = $this->namesFor($this->allCardCharIds($rows));
        $nonChar = $this->nonCharacterEntities($rows->pluck('character_id')->all());

        $list = $rows->map(function ($r) use ($names, $nonChar, $threshold) {
            // "Active but not paying" is the worst signal: made ISK here but
            // contributed almost nothing. Mining only, because the corp's share
            // of ratting is taken before the pilot is paid. A ratter who paid
            // nothing is in a corp that asks for nothing.
            return [
                'character_id' => $r->character_id,
                'name'         => $names[$r->character_id] ?? ('#' . $r->character_id),
                'entity_type'  => $nonChar[$r->character_id] ?? null,
                'contributed'  => $r->contribution,
                'active_months' => $r->active_months,
                'earned'       => $r->earned,
                'active_but_not_paying' => $r->mined > 100_000_000 && $r->contribution < $threshold,
                'is_registered' => $r->is_registered,
                'alt_count'    => $r->alt_count ?? 1,
                'alts'         => $this->namedAlts($r->alts ?? [], $names),
            ];
        })->all();

        return ['available' => true, 'list' => $list, 'threshold' => $threshold, 'source' => $data['source']];
    }

    /**
     * Characters the operator has marked as paying tax to the ALLIANCE
     * rather than the corp. Their corp-tax compliance reads low because the
     * corp never sees their payment, so they're exempted from the LOW/VTX
     * compliance anomaly flags (the net-position NEG flag still applies —
     * that's independent of where tax is paid). Returns [id => true] for
     * O(1) isset() lookups. Global (a character pays the alliance regardless
     * of which corp's board you're viewing).
     */
    public function allianceTaxExemptChars(): array
    {
        $raw = \HrManager\Models\Setting::getValue('alliance_tax_exempt_chars', []);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) return [];
        $ids = array_filter(array_map('intval', $raw), fn ($id) => $id > 0);
        return array_fill_keys($ids, true);
    }

    /** A whole account is let off when its main OR any alt is on the list. */
    private function paysAlliance($row, array $listed): bool
    {
        return isset($listed[$row->character_id])
            || collect($row->alts ?? [])->contains(fn ($alt) => isset($listed[(int) $alt['character_id']]));
    }

    /**
     * Wallet anomaly board: members carrying a red flag — net-negative
     * position (taking more than giving) or compliance under 50%. The
     * "5 of your 200 members need a second look" radar that's otherwise
     * buried one-profile-at-a-time. Alliance-tax-exempt members are not
     * flagged for low compliance (they pay the alliance, not the corp).
     */
    private function walletAnomalies(int $corpId): array
    {
        $data = $this->memberFinancialRows($corpId);
        if ($data['source'] === 'none') {
            return ['available' => false, 'reason' => 'cwm_columns_missing'];
        }
        // With neither the wallet nor the bills to go by, nothing was checked,
        // and an empty board would read as everybody being fine.
        if (!$data['bills_known'] && !$data['rows']->contains(fn ($r) => $r->wallet_known)) {
            return ['available' => false, 'reason' => 'nothing_to_check'];
        }

        $exempt = $this->allianceTaxExemptChars();
        $exemptFor = fn ($r) => $this->paysAlliance($r, $exempt);
        $isTaker = fn ($r) => $r->net < 0 && $r->contribution < self::TAKER_CONTRIBUTION_FLOOR;

        // Whoever took the most first, then whoever leaves the most tax unpaid.
        // By net alone a corp with many unpaid bills filled the list with
        // people who owe next to nothing.
        $flagged = $data['rows']
            ->filter(fn ($r) => $isTaker($r)
                || ($r->compliance !== null && $r->compliance < 50 && !$exemptFor($r)))
            ->sortBy(fn ($r) => [$isTaker($r) ? $r->net : 0.0, $r->tax_paid - $r->tax_owed]);
        $rows = $flagged->take(15)->values();

        $names = $this->namesFor($this->allCardCharIds($rows));
        $nonChar = $this->nonCharacterEntities($rows->pluck('character_id')->all());

        $list = $rows->map(function ($r) use ($names, $nonChar, $exemptFor, $isTaker) {
            $isExempt = $exemptFor($r);
            $flags = [];
            if ($isTaker($r)) $flags[] = 'NEG';
            if (!$isExempt && $r->compliance !== null && $r->compliance < 30) $flags[] = 'VTX';
            elseif (!$isExempt && $r->compliance !== null && $r->compliance < 50) $flags[] = 'LOW';
            return [
                'character_id'   => $r->character_id,
                'name'           => $names[$r->character_id] ?? ('#' . $r->character_id),
                'entity_type'    => $nonChar[$r->character_id] ?? null,
                'net_position'   => $r->wallet_known ? $r->net : null,
                'compliance_pct' => $r->compliance,
                'flags'          => $flags,
                'is_registered'  => $r->is_registered,
                'alliance_tax_exempt' => $isExempt,
                'alt_count'      => $r->alt_count ?? 1,
                'alts'           => $this->namedAlts($r->alts ?? [], $names),
            ];
        })->all();

        return ['available' => true, 'list' => $list, 'total' => $flagged->count(), 'source' => $data['source']];
    }

    /**
     * Untaxed-income heatmap: members who EARNED meaningful ISK
     * (ratting + mining) over the window but whose tax compliance is
     * low. The automatic tax-dodger catcher — pairs reported activity
     * against actual tax paid. The single highest-value fraud signal
     * because it's affirmative (they HAVE income, they're NOT paying)
     * rather than just "they're quiet".
     */
    private function untaxedEarners(int $corpId, float $earnedFloor = 100_000_000, float $complianceCeil = 50): array
    {
        $data = $this->memberFinancialRows($corpId);
        if ($data['source'] === 'none') {
            return ['available' => false, 'reason' => 'cwm_columns_missing'];
        }
        if (!$data['bills_known']) {
            return ['available' => false, 'reason' => 'no_tax_bills'];
        }

        // Earned >= floor AND tax compliance below the ceiling. Compliance
        // needs Mining Manager (mining_taxes); rows with null compliance have
        // no tax expectation and are not "dodging", so they're excluded.
        // Alliance-tax-exempt members are excluded too — they ARE paying,
        // just to the alliance, so they're not dodging.
        $exempt = $this->allianceTaxExemptChars();
        $flagged = $data['rows']
            ->filter(fn ($r) => $r->compliance !== null && $r->compliance < $complianceCeil && $r->earned >= $earnedFloor && !$this->paysAlliance($r, $exempt))
            ->sortBy(fn ($r) => [$r->compliance, -$r->earned]);
        $rows = $flagged->take(15)->values();

        $names = $this->namesFor($rows->pluck('character_id')->all());

        $list = $rows->map(function ($r) use ($names) {
            return [
                'character_id'   => $r->character_id,
                'name'           => $names[$r->character_id] ?? ('#' . $r->character_id),
                'compliance_pct' => (float) $r->compliance,
                'earned'         => $r->earned,
                'is_registered'  => $r->is_registered,
            ];
        })->all();

        return ['available' => true, 'list' => $list, 'total' => $flagged->count(), 'source' => $data['source']];
    }

    /**
     * Loyalty recognition: members with the strongest positive net
     * position over the window. The counterweight to all the "who's
     * failing" sections — gives directors a "who to thank / promote"
     * surface. Most plugins are purely punitive; this one earns
     * goodwill.
     */
    private function loyaltyStreaks(int $corpId): array
    {
        $data = $this->memberFinancialRows($corpId);
        if ($data['source'] === 'none') {
            return ['available' => false, 'reason' => 'cwm_columns_missing'];
        }

        $rows = $data['rows']
            ->filter(fn ($r) => $r->net > 0)
            ->sortByDesc('net')
            ->take(5)
            ->values();

        $names = $this->namesFor($this->allCardCharIds($rows));

        $list = $rows->map(fn ($r) => [
            'character_id'   => $r->character_id,
            'name'           => $names[$r->character_id] ?? ('#' . $r->character_id),
            'net_position'   => $r->net,
            'lifetime'       => $r->contribution,
            'active_months'  => $r->active_months,
            'is_registered'  => $r->is_registered,
            'alt_count'      => $r->alt_count ?? 1,
            'alts'           => $this->namedAlts($r->alts ?? [], $names),
        ])->all();

        return ['available' => true, 'list' => $list, 'total' => count($list), 'source' => $data['source']];
    }

    /**
     * Corp financial pulse: the corp's OWN wallet health (live balance + income
     * / expense / net over a window + per-month trend), from CWM's
     * wallet.getCorpSummary capability (CWM v3.1+). Distinct from the per-member
     * contribution aggregates on this tab: this answers "is the corp itself
     * making or losing ISK". Self-hides when CWM is absent or too old.
     */
    private function corpFinancialSummary(int $corpId): array
    {
        $envelope = app(CrossPluginDataService::class)->getCorpFinancialSummary($corpId, 6);
        if (!($envelope['available'] ?? false)) {
            return ['available' => false, 'reason' => $envelope['reason'] ?? 'cwm_absent'];
        }

        // The bridge wraps the capability result under 'data'; tolerate a
        // spread shape too so this stays correct regardless of wrapper changes.
        $data = (isset($envelope['data']) && is_array($envelope['data'])) ? $envelope['data'] : $envelope;

        if (!($data['available'] ?? false)) {
            return ['available' => false, 'reason' => $data['reason'] ?? 'no_corp_wallet_data'];
        }

        return [
            'available'           => true,
            'balance'             => (float) ($data['balance'] ?? 0),
            'balance_available'   => (bool) ($data['balance_available'] ?? false),
            'months'              => (int) ($data['months'] ?? 6),
            'income_total'        => (float) ($data['income_total'] ?? 0),
            'expense_total'       => (float) ($data['expense_total'] ?? 0),
            'net_total'           => (float) ($data['net_total'] ?? 0),
            'income_avg_monthly'  => (float) ($data['income_avg_monthly'] ?? 0),
            'expense_avg_monthly' => (float) ($data['expense_avg_monthly'] ?? 0),
            'net_avg_monthly'     => (float) ($data['net_avg_monthly'] ?? 0),
            'monthly'             => array_values($data['monthly'] ?? []),
        ];
    }

    /**
     * Corp wallet outflows: where the corp's ISK is going. Consumes the
     * corp-level wallet.getCorpOutflows CWM capability (the one
     * corp-scoped capability HR didn't previously surface). Top
     * recipients + unattributed bucket. Director-tier fraud radar
     * pairing with the per-character Wallet Audit panel.
     */
    private function corpOutflows(int $corpId): array
    {
        $envelope = app(CrossPluginDataService::class)->getCorpOutflows($corpId, 3);
        if (!($envelope['available'] ?? false)) {
            return ['available' => false, 'reason' => $envelope['reason'] ?? 'cwm_absent'];
        }

        // The bridge wraps the capability result under 'data'; tolerate a spread
        // shape too. (Previously read top-level and always came back empty.)
        $result = (isset($envelope['data']) && is_array($envelope['data'])) ? $envelope['data'] : $envelope;

        $byRecipient = $result['by_recipient'] ?? [];
        // Trim to the top 10 destinations so the card stays scannable.
        $top = array_slice($byRecipient, 0, 10);

        return [
            'available'           => true,
            'top_recipients'      => $top,
            'recipient_count'     => count($byRecipient),
            'unattributed_amount' => (float) ($result['unattributed_amount'] ?? 0),
            'unattributed_count'  => (int) ($result['unattributed_count'] ?? 0),
            'months'              => (int) ($result['months'] ?? 3),
        ];
    }

    /**
     * Members with recent CWM wallet-signal events (last 30 days), across
     * ALL corp members — registered or not. Sourced from HR's own event
     * history (which CWM populates for every member it reports on), so this
     * surfaces the unregistered members the assessment-cache cards above
     * cannot see. The per-member drill-down behind the Wallet signals
     * summary on the Overview tab. Names resolve via NameResolutionService.
     */
    private function corpWalletFlaggedMembers(int $corpId): array
    {
        if (!Schema::hasTable('hr_manager_member_history_events')) {
            return ['available' => false, 'reason' => 'no_history'];
        }

        $events = DB::table('hr_manager_member_history_events')
            ->where('corporation_id', $corpId)
            ->where('occurred_at', '>=', now()->subDays(30))
            ->whereIn('event_type', [
                'wallet_stalled', 'wallet_contribution_drop',
                'wallet_compliance_dropped', 'wallet_unusual_recipient',
            ])
            ->orderByDesc('occurred_at')
            ->limit(500)
            ->get(['character_id', 'event_type', 'occurred_at']);

        if ($events->isEmpty()) {
            return ['available' => true, 'list' => [], 'total' => 0];
        }

        // Aggregate per character in PHP (portable — avoids GROUP_CONCAT).
        $byChar = [];
        foreach ($events as $e) {
            $cid = (int) $e->character_id;
            if (!isset($byChar[$cid])) {
                $byChar[$cid] = ['types' => [], 'last_at' => $e->occurred_at, 'count' => 0];
            }
            $byChar[$cid]['types'][$e->event_type] = true;
            $byChar[$cid]['count']++;
            if ($e->occurred_at > $byChar[$cid]['last_at']) {
                $byChar[$cid]['last_at'] = $e->occurred_at;
            }
        }

        // Only characters CURRENTLY in this corp. A history event keeps the
        // corp_id from when it fired, so a member who has since left (or a
        // character CWM reported on that was never really in this corp) would
        // otherwise linger here. Filter against SeAT's live character->corp map.
        if (!empty($byChar) && Schema::hasTable('character_affiliations')) {
            $current = DB::table('character_affiliations')
                ->whereIn('character_id', array_keys($byChar))
                ->where('corporation_id', $corpId)
                ->pluck('character_id')->map(fn ($id) => (int) $id)->flip()->toArray();
            $byChar = array_intersect_key($byChar, $current);
        }
        if (empty($byChar)) {
            return ['available' => true, 'list' => [], 'total' => 0];
        }

        $charIds = array_keys($byChar);
        $names = app(NameResolutionService::class)->getCharacterNamesWithFallback($charIds);
        $registered = DB::table('refresh_tokens')
            ->whereIn('character_id', $charIds)
            ->whereNull('deleted_at')
            ->pluck('character_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->toArray();

        $list = [];
        foreach ($byChar as $cid => $agg) {
            $list[] = [
                'character_id'  => $cid,
                'name'          => $names[$cid] ?? ('#' . $cid),
                'is_registered' => isset($registered[$cid]),
                'types'         => array_keys($agg['types']),
                'last_at'       => $agg['last_at'],
                'count'         => $agg['count'],
            ];
        }

        // Most-recently-flagged first.
        usort($list, fn ($a, $b) => strcmp((string) $b['last_at'], (string) $a['last_at']));

        return [
            'available' => true,
            'list'      => array_slice($list, 0, 50),
            'total'     => count($list),
        ];
    }

    /**
     * Every character id a set of aggregated rows references — the main
     * (character_id) plus every alt in the breakdown — so a card can resolve
     * names for the row AND its expandable per-alt list in one batch.
     */
    private function allCardCharIds($rows): array
    {
        $ids = $rows->pluck('character_id')->all();
        foreach ($rows as $r) {
            foreach (($r->alts ?? []) as $a) {
                $ids[] = (int) $a['character_id'];
            }
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Attach resolved names to an alts breakdown (from aggregateByPlayer), for
     * the expandable per-character view. Sorted by contribution desc.
     */
    private function namedAlts(array $alts, array $names): array
    {
        $out = array_map(fn ($a) => array_merge($a, [
            'name' => $names[(int) $a['character_id']] ?? ('#' . $a['character_id']),
        ]), $alts);
        usort($out, fn ($x, $y) => $y['contribution'] <=> $x['contribution']);
        return $out;
    }

    /**
     * Batch character_infos name lookup. Shared by every Wallet
     * Insights method so they don't each re-query.
     */
    private function namesFor(array $charIds): array
    {
        if (empty($charIds)) return [];
        // Resolver (character_infos -> universe_names -> ESI) so the corp-wide
        // Wallet Insights rows show names for UNREGISTERED members too, not a
        // bare #id. Returns a #id fallback per the resolver, compatible with
        // the existing `$names[$id] ?? '#'.$id` call sites.
        $names = app(NameResolutionService::class)->getCharacterNamesWithFallback($charIds);

        // The corp-wide roll-up can include NON-character entities (a
        // corporation that moved ISK through the wallet appears as a ~98m id).
        // The character resolver leaves those as '#id'; resolve them as corp /
        // alliance names so the cards aren't littered with bare ids.
        $unresolved = array_values(array_filter(
            array_map('intval', $charIds),
            fn ($id) => $id > 0 && (!isset($names[$id]) || $names[$id] === ('#' . $id))
        ));
        if (!empty($unresolved)) {
            try {
                if (Schema::hasTable('universe_names')) {
                    DB::table('universe_names')
                        ->whereIn('entity_id', $unresolved)
                        ->whereIn('category', ['corporation', 'alliance'])
                        ->get(['entity_id', 'name'])
                        ->each(function ($r) use (&$names) {
                            if (!empty($r->name)) $names[(int) $r->entity_id] = (string) $r->name;
                        });
                }
                if (Schema::hasTable('corporation_infos')) {
                    DB::table('corporation_infos')
                        ->whereIn('corporation_id', $unresolved)
                        ->get(['corporation_id', 'name'])
                        ->each(function ($r) use (&$names) {
                            $id = (int) $r->corporation_id;
                            if (!empty($r->name) && (!isset($names[$id]) || $names[$id] === ('#' . $id))) {
                                $names[$id] = (string) $r->name;
                            }
                        });
                }
            } catch (\Throwable $e) {
                // best-effort; bare #id fallback remains
            }
        }

        return $names;
    }

    /**
     * Which of the given ids are NON-character entities (corporation /
     * alliance) — used by the Wallet Insights cards to badge a corp/alliance
     * row so it's clear it isn't a member. Returns [id => 'corporation'|
     * 'alliance']. Empty when nothing matches.
     */
    private function nonCharacterEntities(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));
        if (empty($ids)) return [];
        $out = [];
        try {
            if (Schema::hasTable('universe_names')) {
                DB::table('universe_names')
                    ->whereIn('entity_id', $ids)
                    ->whereIn('category', ['corporation', 'alliance'])
                    ->get(['entity_id', 'category'])
                    ->each(function ($r) use (&$out) {
                        $out[(int) $r->entity_id] = (string) $r->category;
                    });
            }
            // corporation_infos as a second source (catches corps universe_names hasn't cached).
            if (Schema::hasTable('corporation_infos')) {
                $known = array_keys($out);
                $remaining = array_values(array_diff($ids, $known));
                if (!empty($remaining)) {
                    DB::table('corporation_infos')
                        ->whereIn('corporation_id', $remaining)
                        ->pluck('corporation_id')
                        ->each(function ($id) use (&$out) {
                            $out[(int) $id] = 'corporation';
                        });
                }
            }
        } catch (\Throwable $e) {
            // best-effort
        }
        return $out;
    }

    /**
     * Top 5 lifetime contributors in this corp from HR's own cached
     * MemberAssessment table — no cross-plugin call. Honest labeling:
     * this is LIFETIME total, not current month, because the assessment
     * cache only stores lifetime aggregates. For monthly leaderboards
     * operators should click through to CWM.
     */
    private function topContributors(int $corpId): array
    {
        $data = $this->memberFinancialRows($corpId);
        if ($data['source'] === 'none') {
            return ['available' => false, 'reason' => 'cwm_columns_missing'];
        }

        $rows = $data['rows']
            ->filter(fn ($r) => $r->contribution > 0)
            ->sortByDesc('contribution')
            ->take(5)
            ->values();

        $names = $this->namesFor($this->allCardCharIds($rows));

        $list = $rows->map(fn ($r) => [
            'character_id'  => $r->character_id,
            'name'          => $names[$r->character_id] ?? ('#' . $r->character_id),
            'contributed'   => $r->contribution,
            'is_registered' => $r->is_registered,
            'alt_count'     => $r->alt_count ?? 1,
            'alts'          => $this->namedAlts($r->alts ?? [], $names),
        ])->all();

        return [
            'available' => true,
            'list'      => $list,
            'total'     => count($list),
            'source'    => $data['source'],
        ];
    }

    /**
     * "Accepted but never joined" backlog: applicants who were said yes
     * to but never actually showed up in the corporation. Catches
     * ghosting at a glance. Reads the joined_corp_at column populated
     * by hr-manager:detect-corp-joins.
     */
    private function acceptedNotJoined(int $corpId): array
    {
        if (!Schema::hasColumn('hr_manager_applications', 'joined_corp_at')) {
            return ['available' => false, 'reason' => 'migration_pending'];
        }

        $rows = Application::where('corporation_id', $corpId)
            ->where('status', 'accepted')
            ->whereNull('joined_corp_at')
            ->whereNotNull('decided_at')
            ->whereNull('deleted_at')
            ->get(['id', 'character_id', 'decided_at']);

        if ($rows->isEmpty()) {
            return [
                'available'    => true,
                'total'        => 0,
                'late'         => 0,
                'ghosted'      => 0,
                'sample'       => [],
            ];
        }

        $now = now();
        $late = 0;
        $ghosted = 0;
        $sample = [];

        foreach ($rows as $row) {
            $days = (int) $row->decided_at?->diffInDays($now);
            if ($days >= 14) {
                $ghosted++;
            } elseif ($days >= 3) {
                $late++;
            }
            if (count($sample) < 5) {
                $sample[] = [
                    'application_id' => $row->id,
                    'character_id'   => $row->character_id,
                    'days_since'     => $days,
                ];
            }
        }

        return [
            'available' => true,
            'total'     => $rows->count(),
            'late'      => $late,
            'ghosted'   => $ghosted,
            'sample'    => $sample,
        ];
    }

    // -----------------------------------------------------------------
    // Headline overview
    // -----------------------------------------------------------------

    private function overview(int $corpId): array
    {
        $corp = DB::table('corporation_infos')
            ->where('corporation_id', $corpId)
            ->first();

        // Resolve the authoritative roster source — same priority chain
        // as MemberController::index. Pre-fix this read from
        // character_affiliations which only contains chars SeAT has
        // touched, yielding misleading "68.8% registered" stats when
        // ESI sees 199 members but SeAT only tracks 16. Now uses
        // corporation_members when populated by a director-scoped
        // ESI token (read_corporation_membership.v1).
        $rosterSource = $this->resolveRosterSource($corpId);

        // Collapsed: total chars + registered chars + distinct humans in
        // ONE round trip against the authoritative source.
        $counts = DB::table($rosterSource . ' as cm')
            ->leftJoin('refresh_tokens', function ($j) {
                $j->on('cm.character_id', '=', 'refresh_tokens.character_id')
                  ->whereNull('refresh_tokens.deleted_at');
            })
            ->where('cm.corporation_id', $corpId)
            ->whereNotIn('cm.character_id', $this->departedIds($corpId))
            ->selectRaw('
                COUNT(DISTINCT cm.character_id)                                                      as char_count,
                COUNT(DISTINCT CASE WHEN refresh_tokens.character_id IS NOT NULL
                                    THEN cm.character_id END)                                        as registered_count,
                COUNT(DISTINCT refresh_tokens.user_id)                                               as human_count
            ')
            ->first();

        $charCount       = (int) ($counts->char_count ?? 0);
        $registeredCount = (int) ($counts->registered_count ?? 0);
        $humanCount      = (int) ($counts->human_count ?? 0);

        $unregisteredCount = max(0, $charCount - $registeredCount);
        $altsPerHuman = $humanCount > 0 ? round($registeredCount / $humanCount, 2) : 0;
        $registeredPct = $charCount > 0 ? round(($registeredCount / $charCount) * 100, 1) : 0;

        $pendingApps = Application::where('corporation_id', $corpId)
            ->whereIn('status', ['applied', 'under_review', 'interview'])
            ->whereNull('deleted_at')
            ->count();

        // Active vs inactive counts from the classifier, for the people in
        // the corp now. Someone who left keeps their row until the nightly
        // prune, and a corp the prune never reaches keeps it for good.
        $members = app(CurrentMemberService::class)->userIds($corpId);
        $activeCount = PlayerClassification::onRoster($corpId, $members)
            ->where('category', PlayerClassification::CATEGORY_ACTIVE)
            ->count();
        $concernCount = PlayerClassification::onRoster($corpId, $members)
            ->whereIn('category', [
                PlayerClassification::CATEGORY_AT_RISK,
                PlayerClassification::CATEGORY_INACTIVE,
                PlayerClassification::CATEGORY_DEAD_WEIGHT,
            ])
            ->count();

        // CEO main char name (if we can find it)
        $ceoName = null;
        if ($corp && $corp->ceo_id) {
            $ceoName = DB::table('character_infos')->where('character_id', $corp->ceo_id)->value('name');
        }

        return [
            'available'         => true,
            'corp_name'         => $corp->name ?? null,
            'ticker'            => $corp->ticker ?? null,
            'ceo_id'            => $corp->ceo_id ?? null,
            'ceo_name'          => $ceoName,
            'alliance_id'       => $corp->alliance_id ?? null,
            'esi_member_count'  => $corp->member_count ?? null, // CCP's count
            'char_count'        => $charCount,
            'registered_count'  => $registeredCount,
            'unregistered_count'=> $unregisteredCount,
            'registered_pct'    => $registeredPct,
            'human_count'       => $humanCount,
            'alts_per_human'    => $altsPerHuman,
            'active_count'      => $activeCount,
            'concern_count'     => $concernCount,
            'pending_apps'      => $pendingApps,
            'roster_source'     => $rosterSource,
            'roster_is_authoritative' => in_array(
                $rosterSource,
                ['corporation_members', 'corporation_member_trackings'],
                true
            ),
        ];
    }

    /**
     * Character ids currently in this corp.
     *
     * Cached tables keyed by (character, corporation) are written when somebody
     * IS a member and never cleaned up when they stop being one, so reading
     * them by corporation alone counts people who left. Every aggregate that
     * describes the CURRENT roster has to intersect with this.
     *
     * Returns null when the roster cannot be established. That is deliberately
     * distinct from an empty array: callers must fall back to their old
     * behaviour rather than filter everything out, because a failed roster read
     * would otherwise show a healthy corp as having no members at all.
     *
     * @return array<int>|null
     */
    private function currentMemberCharacterIds(int $corporationId): ?array
    {
        if (array_key_exists($corporationId, $this->currentCharsMemo)) {
            return $this->currentCharsMemo[$corporationId];
        }

        $departed = $this->departedIds($corporationId);

        foreach (['corporation_members', 'corporation_member_trackings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            try {
                $ids = DB::table($table)
                    ->where('corporation_id', $corporationId)
                    ->whereNotIn('character_id', $departed)
                    ->pluck('character_id')
                    ->map(fn ($c) => (int) $c)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                if (!empty($ids)) {
                    return $this->currentCharsMemo[$corporationId] = $ids;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        // Sparse fallback: only characters SeAT has resolved, but better than
        // counting departed members.
        if (Schema::hasTable('character_affiliations')) {
            try {
                $ids = DB::table('character_affiliations')
                    ->where('corporation_id', $corporationId)
                    ->whereNotIn('character_id', $departed)
                    ->pluck('character_id')
                    ->map(fn ($c) => (int) $c)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                if (!empty($ids)) {
                    return $this->currentCharsMemo[$corporationId] = $ids;
                }
            } catch (\Throwable $e) {
                // fall through
            }
        }

        return $this->currentCharsMemo[$corporationId] = null;
    }

    /**
     * People HR knows have left but SeAT's tables can go on naming. Those lag
     * by hours, and stop changing altogether once no Director token is left.
     *
     * @return array<int>
     */
    private function departedIds(int $corporationId): array
    {
        return app(CorpPresenceService::class)->departedIds($corporationId);
    }

    /**
     * Probe roster tables in priority order. Same chain as
     * MemberController::resolveRosterSource — corporation_members first
     * (full ESI roster), then corporation_member_trackings, then
     * character_affiliations as the sparse last-resort fallback.
     */
    private function resolveRosterSource(int $corporationId): string
    {
        foreach (['corporation_members', 'corporation_member_trackings'] as $table) {
            if (Schema::hasTable($table)
                && DB::table($table)->where('corporation_id', $corporationId)->limit(1)->exists()) {
                return $table;
            }
        }
        return 'character_affiliations';
    }

    // -----------------------------------------------------------------
    // Activity tier distribution (from PlayerClassification)
    // -----------------------------------------------------------------

    private function tierDistribution(int $corpId): array
    {
        $members = app(CurrentMemberService::class)->userIds($corpId);
        $rows = PlayerClassification::onRoster($corpId, $members)
            ->whereNotNull('tier_level')
            ->selectRaw('tier_level, COUNT(*) as c')
            ->groupBy('tier_level')
            ->pluck('c', 'tier_level')
            ->toArray();

        $unmappedCount = PlayerClassification::onRoster($corpId, $members)
            ->whereNull('tier_level')
            ->count();

        $byTier = [];
        $max = 0;
        foreach (TierLevel::ALL as $level) {
            $count = (int) ($rows[$level] ?? 0);
            $max = max($max, $count);
            $byTier[] = [
                'level'       => $level,
                'short_label' => TierLevel::shortLabel($level),
                'label'       => TierLevel::label($level),
                'badge_class' => TierLevel::badgeClass($level),
                'count'       => $count,
            ];
        }

        return [
            'available'      => true,
            'by_tier'        => $byTier,
            'unmapped_count' => $unmappedCount,
            'max'            => $max,
        ];
    }

    // -----------------------------------------------------------------
    // Last login bucketed (needs corp_member_trackings, populated when a
    // director-scoped token is registered with esi-corporations.track_members.v1)
    // -----------------------------------------------------------------

    private function lastLoginDistribution(int $corpId): array
    {
        if (!Schema::hasTable('corporation_member_trackings')) {
            return ['available' => false, 'reason' => 'no_director_data'];
        }

        $rows = DB::table('corporation_member_trackings')
            ->where('corporation_id', $corpId)
            ->whereNotIn('character_id', $this->departedIds($corpId))
            ->whereNotNull('logon_date')
            ->pluck('logon_date');

        if ($rows->isEmpty()) {
            return ['available' => false, 'reason' => 'no_director_data'];
        }

        $buckets = [
            '24h'     => 0,
            '7d'      => 0,
            '30d'     => 0,
            '60d'     => 0,
            '90d'     => 0,
            'dormant' => 0,
        ];

        foreach ($rows as $logon) {
            try {
                $when = Carbon::parse($logon);
            } catch (\Throwable $e) {
                continue;
            }
            $days = $when->diffInDays(now());
            $hours = $when->diffInHours(now());

            if ($hours < 24) {
                $buckets['24h']++;
            } elseif ($days < 7) {
                $buckets['7d']++;
            } elseif ($days < 30) {
                $buckets['30d']++;
            } elseif ($days < 60) {
                $buckets['60d']++;
            } elseif ($days < 90) {
                $buckets['90d']++;
            } else {
                $buckets['dormant']++;
            }
        }

        return [
            'available' => true,
            'buckets'   => $buckets,
            'total'     => array_sum($buckets),
        ];
    }

    // -----------------------------------------------------------------
    // Net membership trend over the last N days from corp history
    // -----------------------------------------------------------------

    private function membershipTrend(int $corpId, int $days): array
    {
        if (!Schema::hasTable('character_corporation_histories')) {
            return ['available' => false, 'reason' => 'no_history_table'];
        }

        $since = now()->subDays($days)->startOfDay();

        // Joins per day for this corp (start_date in window)
        $joins = DB::table('character_corporation_histories')
            ->where('corporation_id', $corpId)
            ->where('start_date', '>=', $since)
            ->selectRaw('DATE(start_date) as d, COUNT(*) as c')
            ->groupBy(DB::raw('DATE(start_date)'))
            ->pluck('c', 'd')
            ->toArray();

        // Approximate "leaves" by counting history rows for ANY OTHER corp whose
        // start_date is in the window AND whose previous row (in the character's
        // own history) referenced this corp. Skip for v1 — leaving SeAT to
        // compute the cleaner side; show joins only with a note.

        $byDay = [];
        $maxJoins = 0;
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $j = (int) ($joins[$date] ?? 0);
            $maxJoins = max($maxJoins, $j);
            $byDay[] = ['date' => $date, 'joins' => $j];
        }

        return [
            'available'  => true,
            'by_day'     => $byDay,
            'max_joins'  => $maxJoins,
            'total_joins' => array_sum(array_column($byDay, 'joins')),
        ];
    }

    // -----------------------------------------------------------------
    // Director roster (and the more general role_holders summary)
    // -----------------------------------------------------------------

    private function roleRoster(int $corpId, string $role): array
    {
        if (!Schema::hasTable('corporation_roles')) {
            return ['available' => false, 'reason' => 'no_roles_table'];
        }

        // corporation_roles is the director-token table (SeAT's
        // Corporation\Roles job, /corporations/{id}/roles/): it carries every
        // member's character_id + corporation_id + role, so it covers the
        // whole corp, not just registered alts. type='roles' is the base
        // corp-wide grant — Director / Personnel_Manager live there;
        // grantable_* (can grant, doesn't hold) and roles_at_* (structure-
        // scoped) are excluded so we count who actually HOLDS the role.
        $rows = DB::table('corporation_roles')
            ->leftJoin('character_infos', 'corporation_roles.character_id', '=', 'character_infos.character_id')
            ->where('corporation_roles.corporation_id', $corpId)
            ->whereNotIn('corporation_roles.character_id', $this->departedIds($corpId))
            ->where('corporation_roles.type', 'roles')
            ->where('corporation_roles.role', $role)
            ->select([
                'corporation_roles.character_id',
                'character_infos.name',
                'character_infos.security_status',
            ])
            ->distinct()
            ->get();

        if ($rows->isEmpty()) {
            return ['available' => false, 'reason' => 'no_role_holders'];
        }

        // Resolve names for every role-holder. corporation_roles covers the
        // whole corp, but character_infos only carries registered alts — so
        // most member ids would otherwise render as a bare #id. The resolver
        // layers character_infos -> universe_names -> a one-shot bulk ESI
        // /universe/names/ resolve (public endpoint, cached back into
        // universe_names so it's free next time). Runs on cache-miss only
        // since the whole tab payload is cached.
        $charIds = $rows->pluck('character_id')->all();
        $resolvedNames = app(NameResolutionService::class)->getCharacterNamesWithFallback($charIds);

        // Decorate with last_logon from member_trackings + classifier category
        $logons = Schema::hasTable('corporation_member_trackings')
            ? DB::table('corporation_member_trackings')
                ->whereIn('character_id', $charIds)
                ->where('corporation_id', $corpId)
                ->pluck('logon_date', 'character_id')
                ->toArray()
            : [];

        // Resolve user_id for each char to look up classifier category
        $charUserMap = DB::table('refresh_tokens')
            ->whereIn('character_id', $charIds)
            ->whereNull('deleted_at')
            ->pluck('user_id', 'character_id')
            ->toArray();

        $userClassifications = !empty($charUserMap)
            ? PlayerClassification::forCorporation($corpId)
                ->whereIn('user_id', array_unique($charUserMap))
                ->pluck('category', 'user_id')
                ->toArray()
            : [];

        $list = $rows->map(function ($row) use ($logons, $charUserMap, $userClassifications, $resolvedNames) {
            $userId = $charUserMap[$row->character_id] ?? null;
            return [
                'character_id'    => (int) $row->character_id,
                'name'            => $resolvedNames[(int) $row->character_id] ?? ($row->name ?? '#' . $row->character_id),
                'security_status' => $row->security_status,
                'last_logon'      => $logons[$row->character_id] ?? null,
                'user_id'         => $userId ? (int) $userId : null,
                'classifier'      => $userId ? ($userClassifications[$userId] ?? null) : null,
            ];
        })->all();

        // Fold role-holding characters into accounts (main + role-holding alts)
        // so one human running several director alts is a single row. Holders
        // with no SeAT account can't be grouped, so each stands alone.
        $groups = $this->groupRoleHoldersByAccount($list);

        return [
            'available'     => true,
            'list'          => $groups,
            'count'         => count($list),   // role-holding characters
            'account_count' => count($groups), // distinct humans / unlinked chars
        ];
    }

    /**
     * Fold a flat per-character role-holder list into per-account rows. The
     * header is the account MAIN (a consistent human identity even when only an
     * alt holds the role); role_chars lists the character(s) that actually hold
     * it, with the main flagged. Characters with no SeAT account pass through
     * as their own single-character row.
     *
     * @param  array<int,array<string,mixed>>  $list
     * @return array<int,array<string,mixed>>
     */
    private function groupRoleHoldersByAccount(array $list): array
    {
        $byUser = [];
        $singletons = [];
        foreach ($list as $entry) {
            if (!empty($entry['user_id'])) {
                $byUser[(int) $entry['user_id']][] = $entry;
            } else {
                $singletons[] = $entry;
            }
        }

        $groups = [];

        if (!empty($byUser)) {
            $mains = DB::table('users')->whereIn('id', array_keys($byUser))
                ->pluck('main_character_id', 'id')->toArray();
            $mainIds = array_values(array_filter(array_map('intval', $mains)));
            $mainNames = !empty($mainIds)
                ? app(NameResolutionService::class)->getCharacterNamesWithFallback($mainIds)
                : [];

            foreach ($byUser as $uid => $entries) {
                $mainId  = (int) ($mains[$uid] ?? 0);
                $mainRow = null;
                foreach ($entries as $e) {
                    if ($e['character_id'] === $mainId) { $mainRow = $e; break; }
                }

                $lastLogon = null;
                foreach ($entries as $e) {
                    if (!empty($e['last_logon']) && ($lastLogon === null || $e['last_logon'] > $lastLogon)) {
                        $lastLogon = $e['last_logon'];
                    }
                }

                $roleChars = array_map(function ($e) use ($mainId) {
                    $e['is_main'] = ($e['character_id'] === $mainId);
                    return $e;
                }, $entries);
                usort($roleChars, fn ($a, $b) => ($b['is_main'] <=> $a['is_main']) ?: strcmp((string) $a['name'], (string) $b['name']));

                $groups[] = [
                    'character_id'    => $mainId ?: (int) $entries[0]['character_id'],
                    'name'            => $mainNames[$mainId] ?? ($mainRow['name'] ?? $entries[0]['name']),
                    'user_id'         => (int) $uid,
                    'classifier'      => $entries[0]['classifier'],
                    'last_logon'      => $lastLogon,
                    'security_status' => $mainRow['security_status'] ?? $entries[0]['security_status'],
                    'role_char_count' => count($entries),
                    'role_chars'      => array_values($roleChars),
                    'main_holds'      => $mainRow !== null,
                ];
            }
        }

        foreach ($singletons as $s) {
            $char = $s;
            $char['is_main']      = true;
            $s['role_char_count'] = 1;
            $s['main_holds']      = true;   // unlinked: the character is its own identity
            $s['role_chars']      = [$char];
            $groups[] = $s;
        }

        usort($groups, fn ($a, $b) => strcmp((string) $a['name'], (string) $b['name']));

        return $groups;
    }

    /**
     * Headcount per in-game corp role. Useful for "we have 5 directors, 12
     * personnel managers" overview without dumping every roster.
     */
    private function roleSummary(int $corpId): array
    {
        if (!Schema::hasTable('corporation_roles')) {
            return ['available' => false, 'reason' => 'no_roles_table'];
        }

        // Director-token table; type='roles' = base corp-wide grants only
        // (so a member who can merely GRANT director isn't counted as one).
        $rows = DB::table('corporation_roles')
            ->where('corporation_id', $corpId)
            ->where('type', 'roles')
            ->selectRaw('role, COUNT(DISTINCT character_id) as c')
            ->groupBy('role')
            ->orderByDesc('c')
            ->get();

        if ($rows->isEmpty()) {
            return ['available' => false, 'reason' => 'no_role_holders'];
        }

        return [
            'available' => true,
            'by_role'   => $rows->map(fn($r) => ['role' => $r->role, 'count' => (int) $r->c])->all(),
        ];
    }

    // -----------------------------------------------------------------
    // Director health — inactivity + SeAT-registration coverage across
    // EVERY director (authed or not). The classifier's is_inactive_director
    // only covers registered users, so an unauthed director who has gone
    // dark is invisible to it; this reads the corp roster directly.
    // -----------------------------------------------------------------

    public function getDirectorHealth(int $corpId): array
    {
        return Cache::remember(
            self::DIRECTOR_HEALTH_CACHE_PREFIX . $corpId,
            self::STATUS_CACHE_TTL,
            fn () => $this->buildDirectorHealth($corpId)
        );
    }

    private function buildDirectorHealth(int $corpId): array
    {
        if (!Schema::hasTable('corporation_roles')) {
            return ['available' => false, 'reason' => 'no_roles_table'];
        }

        // Every director (corp-wide grant), from the director-token table.
        $directorIds = DB::table('corporation_roles')
            ->where('corporation_id', $corpId)
            ->whereNotIn('character_id', $this->departedIds($corpId))
            ->where('type', 'roles')
            ->where('role', 'Director')
            ->distinct()
            ->pluck('character_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($directorIds)) {
            return [
                'available' => true, 'total' => 0, 'threshold_days' => self::DIRECTOR_INACTIVE_DAYS,
                'active_count' => 0, 'inactive' => [], 'inactive_count' => 0,
                'unauthed' => [], 'unauthed_count' => 0, 'unauthed_inactive_count' => 0, 'unknown_count' => 0,
            ];
        }

        // Last logon (director token populates this for ALL members, not just
        // registered ones — that's what lets us catch unauthed dark directors).
        $logons = Schema::hasTable('corporation_member_trackings')
            ? DB::table('corporation_member_trackings')
                ->where('corporation_id', $corpId)
                ->whereIn('character_id', $directorIds)
                ->pluck('logon_date', 'character_id')
                ->toArray()
            : [];

        // Registration: a director is "in SeAT" if a live refresh_token exists.
        $userByChar = DB::table('refresh_tokens')
            ->whereIn('character_id', $directorIds)
            ->whereNull('deleted_at')
            ->pluck('user_id', 'character_id')
            ->toArray();

        $classByUser = !empty($userByChar)
            ? PlayerClassification::forCorporation($corpId)
                ->whereIn('user_id', array_unique(array_values($userByChar)))
                ->pluck('category', 'user_id')
                ->toArray()
            : [];

        $names = app(NameResolutionService::class)->getCharacterNamesWithFallback($directorIds);

        $threshold = self::DIRECTOR_INACTIVE_DAYS;
        $now = now();
        $inactive = [];
        $unauthed = [];
        $activeCount = 0;
        $unknownCount = 0;
        $unauthedInactive = 0;

        $dormantCharCount = 0;

        foreach ($directorIds as $cid) {
            $userId = isset($userByChar[$cid]) ? (int) $userByChar[$cid] : null;
            $isAuthed = $userId !== null;

            $logon = $logons[$cid] ?? null;
            $days = null;
            if ($logon) {
                try {
                    // abs() guards the Carbon diffInDays sign/return-type drift.
                    $days = (int) abs(\Carbon\Carbon::parse($logon)->diffInDays($now));
                } catch (\Throwable $e) {
                    $days = null;
                }
            }

            // A dark director CHARACTER doesn't make an absent PERSON. If the
            // classifier says the account is active (it measures the account's
            // most recent activity across every character, not just this one),
            // the directorship is covered — the human is around and simply
            // hasn't flown this particular character. Listing them here was the
            // panel contradicting its own Status column, which read ACTIVE.
            // Unauthed directors have no account to judge, so they keep falling
            // back to the character's own logon — catching them is the whole
            // reason this panel reads the roster instead of the classifier.
            $accountActive = $isAuthed
                && ($classByUser[$userId] ?? null) === PlayerClassification::CATEGORY_ACTIVE;

            $isDarkCharacter = $days !== null && $days >= $threshold;
            $isInactive = $isDarkCharacter && !$accountActive;
            if ($isDarkCharacter && $accountActive) {
                $dormantCharCount++;
            }

            $entry = [
                'character_id'     => $cid,
                'name'             => $names[$cid] ?? ('#' . $cid),
                'user_id'          => $userId,
                'is_authed'        => $isAuthed,
                'last_logon'       => $logon,
                'days_since_logon' => $days,
                'account_active'   => $accountActive,
                'classifier'       => $isAuthed ? ($classByUser[$userId] ?? null) : null,
            ];

            if ($isInactive) {
                $inactive[] = $entry;
            } elseif ($days !== null || $accountActive) {
                $activeCount++;
            } else {
                $unknownCount++;
            }

            if (!$isAuthed) {
                $unauthed[] = $entry;
                if ($isInactive) {
                    $unauthedInactive++;
                }
            }
        }

        // Inactive: longest-dark first. Unauthed: dark ones first, then the
        // rest (null days sort last).
        usort($inactive, fn ($a, $b) => ($b['days_since_logon'] ?? 0) <=> ($a['days_since_logon'] ?? 0));
        usort($unauthed, fn ($a, $b) => ($b['days_since_logon'] ?? -1) <=> ($a['days_since_logon'] ?? -1));

        // Group the inactive directors by HUMAN account so the UI shows one row
        // per person (with their dark director characters as expandable detail),
        // instead of a flat character list where you can't tell one human from
        // many. Unauthed directors can't be tied to an account, so each stands
        // alone.
        $groupsByUser  = [];
        $unauthedGroups = [];
        foreach ($inactive as $e) {
            if ($e['is_authed'] && $e['user_id']) {
                $groupsByUser[(int) $e['user_id']][] = $e;
            } else {
                $unauthedGroups[] = [
                    'user_id'           => null,
                    'is_authed'         => false,
                    'main_character_id' => $e['character_id'],
                    'main_name'         => $e['name'],
                    'classifier'        => null,
                    'characters'        => [$e],
                ];
            }
        }
        $authedUserIds = array_keys($groupsByUser);
        $mainIdByUser  = !empty($authedUserIds)
            ? DB::table('users')->whereIn('id', $authedUserIds)->pluck('main_character_id', 'id')->toArray()
            : [];
        $mainIds   = array_values(array_filter(array_map('intval', $mainIdByUser)));
        $mainNames = !empty($mainIds)
            ? app(NameResolutionService::class)->getCharacterNamesWithFallback($mainIds)
            : [];
        $authedGroups = [];
        foreach ($groupsByUser as $uid => $chars) {
            // LOWEST days first, so the row headline is the person's most
            // recently flown director character — the real state of the human.
            // Sorting darkest-first meant someone whose main director char was
            // 59 days dark got headlined with a long-retired alt's 251 days.
            // Unknown (null) sorts last: it says nothing about presence.
            usort($chars, fn ($a, $b) =>
                ($a['days_since_logon'] ?? PHP_INT_MAX) <=> ($b['days_since_logon'] ?? PHP_INT_MAX));
            $mainId = isset($mainIdByUser[$uid]) ? (int) $mainIdByUser[$uid] : (int) $chars[0]['character_id'];
            $authedGroups[] = [
                'user_id'           => (int) $uid,
                'is_authed'         => true,
                'main_character_id' => $mainId,
                'main_name'         => $mainNames[$mainId] ?? ($chars[0]['name'] ?? ('#' . $mainId)),
                'classifier'        => $chars[0]['classifier'] ?? null,
                'characters'        => $chars,
            ];
        }
        // Longest-absent PERSON first. characters[0] is now each account's
        // lowest days, so this ranks by how long the human has actually been
        // gone rather than by their dustiest character.
        $inactiveGrouped = array_merge($authedGroups, $unauthedGroups);
        usort($inactiveGrouped, fn ($a, $b) =>
            ($b['characters'][0]['days_since_logon'] ?? 0) <=> ($a['characters'][0]['days_since_logon'] ?? 0));

        return [
            'available'               => true,
            'total'                   => count($directorIds),
            'threshold_days'          => $threshold,
            'active_count'            => $activeCount,
            'inactive'                => $inactive,
            'inactive_grouped'        => $inactiveGrouped,
            'inactive_count'          => count($inactive),
            'inactive_player_count'   => count($inactiveGrouped),
            'dormant_char_count'      => $dormantCharCount,
            'unauthed'                => $unauthed,
            'unauthed_count'          => count($unauthed),
            'unauthed_inactive_count' => $unauthedInactive,
            'unknown_count'           => $unknownCount,
        ];
    }

    // -----------------------------------------------------------------
    // Corp-wide activity — buckets EVERYBODY in the corp by last login, so the
    // dashboard reflects the whole corp instead of only the registered
    // pilots the token-based classifier can see. The classifier stays the
    // authoritative source for registered players (it folds in wallet /
    // mining / skill signals); this is the login-only picture for everyone.
    // Counted per person, by whichever of their characters in the corp was on
    // last: one player's five parked alts are not five people going quiet. The
    // same counts per character sit beside it for the dormant-character bar.
    // -----------------------------------------------------------------

    public function getRosterActivity(int $corpId): array
    {
        return Cache::remember(
            self::ROSTER_ACTIVITY_CACHE_PREFIX . $corpId,
            self::STATUS_CACHE_TTL,
            fn () => $this->buildRosterActivity($corpId)
        );
    }

    private function buildRosterActivity(int $corpId): array
    {
        $rosterSource = $this->resolveRosterSource($corpId);
        if (!Schema::hasTable('corporation_member_trackings')
            || !in_array($rosterSource, ['corporation_members', 'corporation_member_trackings'], true)) {
            // No director-token roster/tracking — can't see unregistered
            // members at all, so a corp-wide view would be misleading.
            return ['available' => false, 'reason' => 'no_director_data'];
        }

        $memberIds = DB::table($rosterSource)
            ->where('corporation_id', $corpId)
            ->whereNotIn('character_id', $this->departedIds($corpId))
            ->pluck('character_id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $total = count($memberIds);
        if ($total === 0) {
            return ['available' => false, 'reason' => 'empty_roster'];
        }

        $logons = DB::table('corporation_member_trackings')
            ->where('corporation_id', $corpId)
            ->whereIn('character_id', $memberIds)
            ->pluck('logon_date', 'character_id')
            ->toArray();

        $tokenRows = DB::table('refresh_tokens')
            ->whereIn('character_id', $memberIds)
            ->whereNull('deleted_at')
            ->get(['character_id', 'user_id']);
        $registeredSet = [];
        $charToUser = [];
        foreach ($tokenRows as $tr) {
            $cid = (int) $tr->character_id;
            $registeredSet[$cid] = true;
            $charToUser[$cid] = (int) $tr->user_id;
        }

        // Mirror the classifier's Member-tier bands so an unregistered member
        // is bucketed exactly like a registered Member would be on login alone.
        $threshold = (int) (app(\HrManager\Services\TierService::class)
            ->defaultThresholdDays(TierLevel::MEMBER) ?? self::ROSTER_FALLBACK_THRESHOLD);
        if ($threshold < 1) {
            $threshold = self::ROSTER_FALLBACK_THRESHOLD;
        }

        // Exact mirror of ClassifierService::categorize (T*2 / T / T/2).
        $bucketOf = fn (?int $days): string => match (true) {
            $days === null         => 'unknown',
            $days >= $threshold * 2 => 'dead_weight',
            $days >= $threshold     => 'inactive',
            $days >= $threshold / 2 => 'at_risk',
            default                 => 'active',
        };

        $buckets = $charBuckets = ['active' => 0, 'at_risk' => 0, 'inactive' => 0, 'dead_weight' => 0, 'unknown' => 0];
        $now = now();
        $people = [];
        $accounts = app(AccountCharacterResolver::class)->accountKeysFor($memberIds);
        foreach ($memberIds as $cid) {
            $days = null;
            if (!empty($logons[$cid])) {
                try {
                    $days = (int) abs(\Carbon\Carbon::parse($logons[$cid])->diffInDays($now));
                } catch (\Throwable $e) {
                    $days = null;
                }
            }
            $charBuckets[$bucketOf($days)]++;
            $people[$accounts[$cid] ?? 'char:' . $cid][$cid] = $days;
        }

        $mains = Schema::hasTable('users') && $charToUser !== []
            ? DB::table('users')->whereIn('id', array_values(array_unique($charToUser)))->pluck('main_character_id', 'id')->toArray()
            : [];

        $registeredCount = 0;
        $flagged = [];
        foreach ($people as $characters) {
            $inSeat = array_intersect_key($characters, $registeredSet);
            $registeredCount += $inSeat === [] ? 0 : 1;

            $seen = array_filter($characters, fn (?int $days) => $days !== null);
            $days = $seen === [] ? null : min($seen);
            $cat = $bucketOf($days);
            $buckets[$cat]++;
            if ($cat === 'active' || $cat === 'unknown') {
                continue; // neither is part of the drill-down
            }

            // Named by the main when it is in the corp, else by whichever
            // character was on last.
            $latest = array_search($days, $characters, true);
            $userId = $inSeat === [] ? null : $charToUser[array_key_first($inSeat)];
            $main = $userId === null ? 0 : (int) ($mains[$userId] ?? 0);
            $flagged[] = [
                'character_id' => array_key_exists($main, $characters) ? $main : $latest,
                'characters'   => count($characters),
                'days'         => $days,
                'category'     => $cat,
                'logon'        => (string) $logons[$latest],
                'registered'   => $userId !== null,
                'user_id'      => $userId,
            ];
        }

        // Build the flagged drill-down (at-risk / inactive / dead-weight), most
        // overdue first, capped. Names resolved in bulk (no per-member ESI).
        usort($flagged, fn ($a, $b) => $b['days'] <=> $a['days']);
        $flaggedTotal = count($flagged);
        $flagged = array_slice($flagged, 0, self::ROSTER_FLAGGED_LIST_CAP);
        if (!empty($flagged)) {
            $names = $this->namesFor(array_column($flagged, 'character_id'));
            foreach ($flagged as &$f) {
                $f['name'] = $names[$f['character_id']] ?? ('#' . $f['character_id']);
            }
            unset($f);
        }

        return [
            'available'      => true,
            'total'          => count($people),
            'registered'     => $registeredCount,
            'unregistered'   => count($people) - $registeredCount,
            'buckets'        => $buckets,
            'characters'     => ['total' => $total, 'buckets' => $charBuckets],
            'threshold_days' => $threshold,
            'active_days'    => (int) round($threshold / 2),
            'at_risk_days'   => $threshold,
            'inactive_days'  => $threshold * 2,
            'flagged'        => $flagged,
            'flagged_total'  => $flaggedTotal,
        ];
    }

    // -----------------------------------------------------------------
    // Application funnel
    // -----------------------------------------------------------------

    private function applicationFunnel(int $corpId): array
    {
        // Collapsed: 6 separate COUNT queries replaced with one conditional
        // aggregation over the same base filter. Saves 5 round trips and
        // keeps the buffer pool cache hot for the single read.
        $since30 = now()->subDays(30);

        $row = DB::table('hr_manager_applications')
            ->where('corporation_id', $corpId)
            ->whereNull('deleted_at')
            ->selectRaw('
                SUM(CASE WHEN status IN (\'applied\',\'under_review\',\'interview\') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = \'accepted\'  AND decided_at  >= ? THEN 1 ELSE 0 END)            as accepted_30d,
                SUM(CASE WHEN status = \'rejected\'  AND decided_at  >= ? THEN 1 ELSE 0 END)            as rejected_30d,
                SUM(CASE WHEN status = \'withdrawn\' AND updated_at  >= ? THEN 1 ELSE 0 END)            as withdrew_30d,
                SUM(CASE WHEN status = \'accepted\'  THEN 1 ELSE 0 END)                                  as lifetime_accepted,
                SUM(CASE WHEN status = \'rejected\'  THEN 1 ELSE 0 END)                                  as lifetime_rejected
            ', [$since30, $since30, $since30])
            ->first();

        $pending          = (int) ($row->pending ?? 0);
        $accepted30       = (int) ($row->accepted_30d ?? 0);
        $rejected30       = (int) ($row->rejected_30d ?? 0);
        $withdrew30       = (int) ($row->withdrew_30d ?? 0);
        $lifetimeAccepted = (int) ($row->lifetime_accepted ?? 0);
        $lifetimeRejected = (int) ($row->lifetime_rejected ?? 0);

        $totalDecided  = $accepted30 + $rejected30;
        $acceptancePct = $totalDecided > 0 ? round($accepted30 / $totalDecided * 100, 1) : null;

        return [
            'available'         => true,
            'pending'           => $pending,
            'accepted_30d'      => $accepted30,
            'rejected_30d'      => $rejected30,
            'withdrew_30d'      => $withdrew30,
            'acceptance_pct'    => $acceptancePct,
            'lifetime_accepted' => $lifetimeAccepted,
            'lifetime_rejected' => $lifetimeRejected,
        ];
    }

    // -----------------------------------------------------------------
    // Recruitment stats — submission trend, decision mix, throughput
    // (time-to-decision), oldest pending, and who's processing apps.
    // Complements applicationFunnel (which is the 30d in/out snapshot).
    // -----------------------------------------------------------------

    private function recruitmentStats(int $corpId): array
    {
        if (!Schema::hasTable('hr_manager_applications')) {
            return ['available' => false];
        }

        $cols = Schema::getColumnListing('hr_manager_applications');
        $submittedCol = in_array('submitted_at', $cols, true) ? 'submitted_at' : 'created_at';
        $hasDecidedBy = in_array('decided_by', $cols, true);
        $hasDecidedAt = in_array('decided_at', $cols, true);
        $pendingStatuses = ['applied', 'under_review', 'interview'];
        $since30 = now()->subDays(30);
        $since90 = now()->subDays(90);

        $base = fn () => DB::table('hr_manager_applications')
            ->where('corporation_id', $corpId)
            ->whereNull('deleted_at');

        // Submission trend + lifetime decision mix in one aggregate.
        $agg = $base()
            ->selectRaw("
                SUM(CASE WHEN {$submittedCol} >= ? THEN 1 ELSE 0 END) as sub_30d,
                SUM(CASE WHEN {$submittedCol} >= ? THEN 1 ELSE 0 END) as sub_90d,
                COUNT(*) as lifetime,
                SUM(CASE WHEN status = 'accepted'  THEN 1 ELSE 0 END) as accepted,
                SUM(CASE WHEN status = 'rejected'  THEN 1 ELSE 0 END) as rejected,
                SUM(CASE WHEN status = 'withdrawn' THEN 1 ELSE 0 END) as withdrawn
            ", [$since30, $since90])
            ->first();

        $accepted  = (int) ($agg->accepted ?? 0);
        $rejected  = (int) ($agg->rejected ?? 0);
        $withdrawn = (int) ($agg->withdrawn ?? 0);
        $resolved  = $accepted + $rejected + $withdrawn;

        // Average days from submission to decision (accepted/rejected, last 90d).
        $avgDecisionDays = null;
        if ($hasDecidedAt) {
            $decidedRows = $base()
                ->whereIn('status', ['accepted', 'rejected'])
                ->whereNotNull('decided_at')
                ->whereNotNull($submittedCol)
                ->where('decided_at', '>=', $since90)
                ->get([$submittedCol . ' as submitted', 'decided_at']);
            $hours = 0;
            $n = 0;
            foreach ($decidedRows as $r) {
                try {
                    $s = \Carbon\Carbon::parse($r->submitted);
                    $d = \Carbon\Carbon::parse($r->decided_at);
                    if ($d->greaterThanOrEqualTo($s)) {
                        $hours += $s->diffInHours($d);
                        $n++;
                    }
                } catch (\Throwable $e) {
                    // skip unparseable row
                }
            }
            if ($n > 0) {
                $avgDecisionDays = round(($hours / $n) / 24, 1);
            }
        }

        // Oldest still-pending application, in days.
        $oldestPendingDays = null;
        $oldest = $base()->whereIn('status', $pendingStatuses)->min($submittedCol);
        if ($oldest) {
            try {
                $oldestPendingDays = (int) \Carbon\Carbon::parse($oldest)->diffInDays(now());
            } catch (\Throwable $e) {
                // leave null
            }
        }

        // Top recruiters by applications decided in the last 90 days. Each
        // counts for its main handler, whoever made the decision, and for the
        // one who decided where nobody is on the handler list any more.
        $topRecruiters = [];
        if ($hasDecidedBy && $hasDecidedAt) {
            $decided = $base()
                ->whereNotNull('decided_by')
                ->where('decided_at', '>=', $since90)
                ->pluck('decided_by', 'id')->all();
            $main = Schema::hasTable('hr_manager_application_handlers')
                ? app(HandlerService::class)->mainHandlers(array_keys($decided))
                : [];
            $counts = [];
            foreach ($decided as $applicationId => $decidedBy) {
                $userId = $main[$applicationId] ?? (int) $decidedBy;
                $counts[$userId] = ($counts[$userId] ?? 0) + 1;
            }
            arsort($counts);
            foreach (array_slice($counts, 0, 5, true) as $userId => $count) {
                $topRecruiters[] = ['name' => $this->resolveUserName($userId), 'count' => $count];
            }
        }

        return [
            'available'           => true,
            'sub_30d'             => (int) ($agg->sub_30d ?? 0),
            'sub_90d'             => (int) ($agg->sub_90d ?? 0),
            'lifetime'            => (int) ($agg->lifetime ?? 0),
            'accepted'            => $accepted,
            'rejected'            => $rejected,
            'withdrawn'           => $withdrawn,
            'accept_pct'          => $resolved > 0 ? (int) round($accepted / $resolved * 100) : null,
            'reject_pct'          => $resolved > 0 ? (int) round($rejected / $resolved * 100) : null,
            'withdraw_pct'        => $resolved > 0 ? (int) round($withdrawn / $resolved * 100) : null,
            'avg_decision_days'   => $avgDecisionDays,
            'oldest_pending_days' => $oldestPendingDays,
            'top_recruiters'      => $topRecruiters,
        ];
    }

    private function resolveUserName(int $userId): string
    {
        if (Schema::hasTable('users')) {
            $mainId = DB::table('users')->where('id', $userId)->value('main_character_id');
            if ($mainId && Schema::hasTable('character_infos')) {
                $name = DB::table('character_infos')->where('character_id', $mainId)->value('name');
                if ($name) {
                    return (string) $name;
                }
            }
        }
        return 'User #' . $userId;
    }

    // -----------------------------------------------------------------
    // Character quality aggregates (sec status, SP) — sampled across the
    // registered characters in the corp
    // -----------------------------------------------------------------

    private function characterQuality(int $corpId): array
    {
        // SeAT v5's character_infos table does NOT carry total_sp — the
        // canonical source is the character_skills table summed per char.
        // Some older SeAT versions DO carry total_sp on character_infos,
        // so we schema-probe first to stay compatible with both layouts.
        $hasInfosTotalSp = Schema::hasColumn('character_infos', 'total_sp');

        $select = [
            'character_affiliations.character_id',
            'character_infos.security_status',
        ];
        if ($hasInfosTotalSp) {
            $select[] = 'character_infos.total_sp';
        }

        $rows = DB::table('character_affiliations')
            ->leftJoin('character_infos', 'character_affiliations.character_id', '=', 'character_infos.character_id')
            ->where('character_affiliations.corporation_id', $corpId)
            ->select($select)
            ->get();

        if ($rows->isEmpty()) {
            return ['available' => false];
        }

        $charIds = $rows->pluck('character_id')->all();

        // Canonical SeAT v5 SP source is character_info_skills.total_sp — one
        // aggregate row per character (the same field CharacterInfo->skillpoints
        // exposes, and what the rest of HR reads). Prefer it. Fall back to
        // summing per-skill character_skills rows only on older installs that
        // lack the aggregate table, then to the legacy character_infos.total_sp
        // column. Degrades silently to "-" when no source is available.
        $spByChar = [];
        if (!$hasInfosTotalSp) {
            if (Schema::hasTable('character_info_skills')) {
                try {
                    $spByChar = DB::table('character_info_skills')
                        ->whereIn('character_id', $charIds)
                        ->pluck('total_sp', 'character_id')
                        ->toArray();
                } catch (\Throwable $e) {
                    Log::warning('[HR Manager] CorpStatusService: character_info_skills read failed: ' . $e->getMessage());
                }
            } elseif (Schema::hasTable('character_skills')) {
                try {
                    $skillColumns = Schema::getColumnListing('character_skills');
                    $spColumn = in_array('skillpoints_in_skill', $skillColumns, true)
                        ? 'skillpoints_in_skill'
                        : (in_array('skill_points', $skillColumns, true) ? 'skill_points' : null);

                    if ($spColumn !== null) {
                        $spByChar = DB::table('character_skills')
                            ->whereIn('character_id', $charIds)
                            ->selectRaw("character_id, SUM({$spColumn}) as total_sp")
                            ->groupBy('character_id')
                            ->pluck('total_sp', 'character_id')
                            ->toArray();
                    }
                } catch (\Throwable $e) {
                    Log::warning('[HR Manager] CorpStatusService: character_skills aggregation failed: ' . $e->getMessage());
                }
            }
        }

        $secValues = $rows->pluck('security_status')->filter(fn($v) => $v !== null)->map(fn($v) => (float) $v)->values();

        // Build SP values — prefer the per-char aggregate when present;
        // otherwise fall back to the legacy column on the row.
        $spValues = collect();
        foreach ($rows as $row) {
            $sp = $spByChar[$row->character_id] ?? ($hasInfosTotalSp ? ($row->total_sp ?? null) : null);
            if ($sp !== null && (float) $sp > 0) {
                $spValues->push((float) $sp);
            }
        }
        $spValues = $spValues->values();

        return [
            'available'      => true,
            'sec_count'      => $secValues->count(),
            'sec_avg'        => $secValues->isNotEmpty() ? round($secValues->avg(), 2) : null,
            'sec_min'        => $secValues->isNotEmpty() ? round($secValues->min(), 2) : null,
            'sec_max'        => $secValues->isNotEmpty() ? round($secValues->max(), 2) : null,
            'sec_negative'   => $secValues->filter(fn($v) => $v < 0)->count(),
            'sp_count'       => $spValues->count(),
            'sp_avg'         => $spValues->isNotEmpty() ? (int) $spValues->avg() : null,
            'sp_median'      => $spValues->isNotEmpty() ? (int) $this->median($spValues->all()) : null,
            'sp_total'       => (float) $spValues->sum(),
        ];
    }

    // -----------------------------------------------------------------
    // Recruitment summary (landings + views aggregated)
    // -----------------------------------------------------------------

    private function recruitmentSummary(int $corpId): array
    {
        if (!Schema::hasTable('hr_manager_recruitment_landings')) {
            return ['available' => false];
        }

        $landings = DB::table('hr_manager_recruitment_landings')
            ->where('corporation_id', $corpId)
            ->get(['id', 'is_published', 'view_count', 'application_count']);

        if ($landings->isEmpty()) {
            return ['available' => true, 'has_landings' => false];
        }

        $published = $landings->where('is_published', 1)->count();
        $totalViews = (int) $landings->sum('view_count');
        $totalApps = (int) $landings->sum('application_count');

        $views30 = 0;
        if (Schema::hasTable('hr_manager_recruitment_views')) {
            $views30 = DB::table('hr_manager_recruitment_views')
                ->whereIn('landing_id', $landings->pluck('id'))
                ->where('viewed_at', '>=', now()->subDays(30))
                ->count();
        }

        return [
            'available'        => true,
            'has_landings'     => true,
            'landings_total'   => $landings->count(),
            'landings_published' => $published,
            'lifetime_views'   => $totalViews,
            'lifetime_apps'    => $totalApps,
            'views_30d'        => $views30,
        ];
    }

    // -----------------------------------------------------------------
    // Wallet corp aggregates (the rows of the Wallet Insights cards, added up)
    // -----------------------------------------------------------------

    private function walletCorpTotals(int $corpId): array
    {
        $rows = $this->memberFinancialRows($corpId)['rows'];

        if ($rows->every(fn ($r) => $r->contribution == 0 && $r->net == 0)) {
            return ['available' => false, 'reason' => 'no_wallet_aggregates'];
        }

        // Nobody counts as paying in full because nothing has come due yet, or
        // as behind for a tax that goes to the alliance.
        $exempt = $this->allianceTaxExemptChars();
        $compliances = $rows
            ->filter(fn ($r) => $r->compliance !== null && !$this->paysAlliance($r, $exempt))
            ->pluck('compliance');

        return [
            'available'              => true,
            'sample_size'            => $rows->count(),
            'lifetime_contribution'  => (float) $rows->sum('contribution'),
            'net_position_6mo'       => (float) $rows->sum('net'),
            'avg_compliance_pct'     => $compliances->isNotEmpty() ? round($compliances->avg(), 1) : null,
            'low_compliance_count'   => $compliances->filter(fn($v) => $v < 50)->count(),
        ];
    }

    // -----------------------------------------------------------------

    private function median(array $values): float
    {
        sort($values);
        $n = count($values);
        if ($n === 0) return 0;
        $mid = (int) floor($n / 2);
        if ($n % 2 === 1) {
            return (float) $values[$mid];
        }
        return ((float) $values[$mid - 1] + (float) $values[$mid]) / 2.0;
    }
}
