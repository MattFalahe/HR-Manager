<?php

namespace HrManager\Http\Controllers;

use HrManager\Services\DatabaseMemoryService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * HR Manager diagnostic dashboard, for SeAT admins only. Read-only health +
 * integration checks plus a notification test and an application-pipeline
 * trace.
 *
 * Tab structure follows the suite-wide diagnostic standard:
 *   Health Checks (default) / System Validation / Settings Health /
 *   Data Integrity / Notification Test / Application Trace.
 *
 * The heavy per-tab sections only build when their tab is active (?diag_tab=X);
 * Health Checks (the default landing) is always computed and stays cheap.
 */
class DiagnosticController extends Controller
{
    /** SeAT core tables HR depends on. */
    private const SEAT_TABLES = [
        'refresh_tokens', 'character_infos', 'character_affiliations',
        'corporation_infos', 'corporation_members', 'corporation_member_trackings',
        'corporation_roles', 'character_info_skills', 'universe_names',
    ];

    /** HR's own tables, also what hr-manager:diagnose goes through. */
    public const HR_TABLES = [
        'hr_manager_settings', 'hr_manager_webhook_configurations',
        'hr_manager_form_templates', 'hr_manager_form_template_questions',
        'hr_manager_applications', 'hr_manager_application_answers',
        'hr_manager_application_status_history', 'hr_manager_notes',
        'hr_manager_member_assessments', 'hr_manager_role_tier_mappings',
        'hr_manager_player_status', 'hr_manager_member_history_events',
        'hr_manager_player_classifications', 'hr_manager_purge_reminders',
        'hr_manager_recruitment_landings', 'hr_manager_recruitment_views',
        'hr_manager_watchlist_entries', 'hr_manager_watchlist_detections',
        'hr_manager_intel_notes', 'hr_manager_player_identities',
        'hr_manager_character_identity_mappings', 'hr_manager_recruiter_access_grants',
        'hr_manager_fc_activity', 'hr_manager_structure_incidents',
        'hr_manager_applicant_connector_grants', 'hr_manager_wallet_alert_state',
        'hr_manager_audit_log', 'hr_manager_onboarding_welcomes',
        'hr_manager_onboarding_templates',
        'hr_manager_suspected_alt_links',
        'hr_manager_eve_sessions', 'hr_manager_voice_sessions',
        'hr_manager_member_months', 'hr_manager_member_summaries', 'hr_manager_corp_months',
        'hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses',
        'hr_manager_survey_participants',
        'hr_manager_reports', 'hr_manager_report_messages', 'hr_manager_alt_requests', 'hr_manager_member_squads',
        'hr_manager_blacklist_proposals', 'hr_manager_leaves', 'hr_manager_board_posts', 'hr_manager_board_reads', 'hr_manager_board_post_squads',
        'hr_manager_timeline',
        'hr_manager_application_handlers', 'hr_manager_corp_members', 'hr_manager_membership_events',
        'hr_manager_member_archives', 'hr_manager_external_roster', 'hr_manager_standings',
        'hr_manager_buyback_policies', 'hr_manager_buyback_activity',
        'hr_manager_donation_flags', 'hr_manager_donation_scan_state', 'hr_manager_transfer_alerts', 'hr_manager_ship_flags',
    ];

    /** Manager Core capabilities HR consumes (plugin:capability). */
    private const CONSUMED_CAPABILITIES = [
        'corp-wallet-manager:ratting.getCorpMonthly',
        'corp-wallet-manager:contribution.getCharacterTrend',
        'corp-wallet-manager:contribution.getActivityGaps',
        'corp-wallet-manager:contribution.getNetPosition',
        'corp-wallet-manager:contribution.getLifetimeSummary',
        'corp-wallet-manager:contribution.getCharacterTaxCompliance',
        'corp-wallet-manager:contribution.getCharacterByCategory',
        'corp-wallet-manager:contribution.getCharacterEntries',
        'corp-wallet-manager:wallet.getDirectorAttribution',
        'corp-wallet-manager:wallet.getCorpOutflows',
        'corp-wallet-manager:contribution.getCorpMemberSummary',
        // Financial pulse strip on the Corp Health Economy tab (CWM v3.1+).
        'corp-wallet-manager:wallet.getCorpSummary',
        // Blueprint Manager — consumed by the Corp Health blueprint panels and
        // the classifier's blueprint-engagement signal (via CrossPluginDataService).
        'blueprint-manager:blueprint.getCharacterStats',
        'blueprint-manager:blueprint.getCorpSummary',
        // Mining Manager — the player page's moon box. Everything else of its
        // HR reads directly.
        'mining-manager:mining.getCharacterMoonMining',
        // Structure Manager — the Corp Health Structure Compliance tab consumes
        // SM's doctrine-compliance report (SM owns the feature; HR retired its
        // local copy).
        'structure-manager:compliance.getForCorporation',
        // Ratting Manager 1.0.1 and newer: the Activity breakdown, the Ratter
        // badge and the Corp Health Ratters count.
        'ratting-manager:ratting.getCharacterSummaries',
        'ratting-manager:ratting.getCorpRatters',
        // From 1.0.2 on: the months on My Corp. With an older one they come
        // from the member's own wallet.
        'ratting-manager:ratting.getCharacterMonths',
    ];

    /** EventBus subscriptions HR owns. Mirror HrManagerServiceProvider::subscribe. */
    private const OWNED_SUBSCRIPTIONS = [
        'mining.*',
        'member.contribution.stalled', 'member.contribution.milestone',
        'member.contribution.drop_detected', 'member.tax.compliance_dropped',
        'wallet.unusual_recipient_detected', 'pings.broadcast.sent',
        'pings.formup.scheduled',
        // Blueprint / Structure / Buyback (added after the initial list was written)
        'blueprint.request.*', 'structure.alert.*',
        'buyback.contract.matched', 'buyback.contract.flagged', 'buyback.contract.completed',
        'ratting.gone_quiet', 'ratting.departed',
    ];

    /** EventBus topics HR publishes (must be registered in MC). */
    private const OWNED_PUBLISHED_TOPICS = [
        'hr.application.submitted', 'hr.application.accepted', 'hr.application.rejected',
        'hr.application.withdrawn', 'hr.application.status_changed', 'hr.application.joined_corp',
        'hr.player.classification_changed', 'hr.player.flagged_at_risk', 'hr.player.flagged_inactive',
        'hr.player.flagged_dead_weight', 'hr.player.recovered', 'hr.player.flagged_wallet_stalled',
        'hr.player.flagged_wallet_compliance_low', 'hr.player.flagged_negative_contribution',
        'hr.player.inactive_director', 'hr.player.silent_wallet_director', 'hr.player.milestone_reached',
        'hr.purge.reminder', 'hr.purge.executed',
    ];

    /**
     * The HR scheduled commands (signatures) that should be on the schedule.
     * Mirror ScheduleSeeder::getSchedules() exactly — a stale entry here makes
     * the health check warn when nothing is actually wrong.
     */
    private const HR_SCHEDULE = [
        'hr-manager:cache-assessments', 'hr-manager:cleanup',
        'hr-manager:classify-players', 'hr-manager:dispatch-purge-reminders',
        'hr-manager:detect-corp-joins', 'hr-manager:detect-membership-changes',
        'hr-manager:detect-token-loss', 'hr-manager:scan-watchlist',
        'hr-manager:sweep-access-grants', 'hr-manager:token-coverage-digest',
        'hr-manager:prune-audit-log', 'hr-manager:send-onboarding-welcomes',
        'hr-manager:reconcile-suspected-alts', 'hr-manager:warm-player-profiles',
        'hr-manager:sync-external-rosters', 'hr-manager:scan-donations', 'hr-manager:scan-contracts',
        'hr-manager:record-eve-sessions', 'hr-manager:poll-voice',
        'hr-manager:member-stats', 'hr-manager:surveys', 'hr-manager:leaves',
    ];

    private const VALID_TABS = ['health', 'master', 'validation', 'ecosystem', 'settings', 'integrity', 'notifications', 'trace'];

    public function index(Request $request)
    {
        $activeTab = (string) $request->input('diag_tab', 'health');
        if (!in_array($activeTab, self::VALID_TABS, true)) {
            $activeTab = 'health';
        }

        // Health Checks (default landing) is always computed and cheap.
        $health  = $this->healthChecks();
        $summary = $this->summarise($health);

        // Heavy sections build only when their tab is active.
        $validation = $activeTab === 'validation' ? $this->systemValidation() : null;
        $settings   = $activeTab === 'settings'   ? $this->settingsHealth()   : null;
        $integrity  = $activeTab === 'integrity'  ? $this->dataIntegrity()    : null;
        $master     = $activeTab === 'master'     ? $this->masterTest()       : null;
        $ecosystem  = $activeTab === 'ecosystem'  ? $this->dataExchangeMap()  : null;

        $traceResult = null;
        if ($activeTab === 'trace' && $request->filled('application_id')) {
            $traceResult = $this->traceApplication((int) $request->input('application_id'));
        }

        $webhooks = Schema::hasTable('hr_manager_webhook_configurations')
            ? DB::table('hr_manager_webhook_configurations')->where('is_enabled', true)->get()
            : collect();

        return view('hr-manager::diagnostic.index', compact(
            'activeTab', 'health', 'summary', 'validation',
            'settings', 'integrity', 'traceResult', 'webhooks',
            'master', 'ecosystem'
        ));
    }

    /**
     * Send a test notification to a configured webhook so operators can
     * confirm Discord/Slack delivery without waiting for a real event.
     */
    public function sendTestNotification(Request $request)
    {
        $webhookId = (int) $request->input('webhook_id');
        $webhook = Schema::hasTable('hr_manager_webhook_configurations')
            ? \HrManager\Models\WebhookConfiguration::find($webhookId)
            : null;

        if (!$webhook) {
            return back()->with('error', 'Webhook not found.');
        }

        try {
            $ok = app(\HrManager\Services\WebhookService::class)->testWebhook($webhook);
            return $ok
                ? back()->with('success', 'Test message dispatched to "' . ($webhook->name ?? ('#' . $webhook->id)) . '". Check the channel.')
                : back()->with('error', 'Test send returned failure — check the webhook URL and channel permissions.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Test send failed: ' . $e->getMessage());
        }
    }

    // =================================================================
    // Tab 1 — Health Checks (always computed)
    // =================================================================

    private function healthChecks(): array
    {
        $checks = [];

        // Environment
        $cacheOk = true;
        try {
            // Probe with a string token: some cache backends round-trip scalars
            // as strings, so a strict === against an int (1) would falsely fail
            // even on a perfectly healthy cache. A string survives every driver.
            $token = bin2hex(random_bytes(8));
            \Illuminate\Support\Facades\Cache::put('hr-diag-probe', $token, 5);
            $cacheOk = (string) \Illuminate\Support\Facades\Cache::get('hr-diag-probe') === $token;
        } catch (\Throwable $e) {
            $cacheOk = false;
        }
        $checks[] = $this->result('PHP version', version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'warn', PHP_VERSION);
        $checks[] = $this->result('Cache backend', $cacheOk ? 'ok' : 'fail', $cacheOk ? 'reachable' : 'cache read/write failed');

        // Never a warning: more is a suggestion, and everything works without it.
        if ($memory = app(DatabaseMemoryService::class)->read()) {
            $size = fn (int $bytes) => DatabaseMemoryService::size($bytes);
            $checks[] = $this->result(
                'Database memory',
                $memory['enough'] ? 'ok' : 'info',
                $size($memory['set']) . ' for ' . $size($memory['data']) . ' of data'
                    . ($memory['enough'] ? '' : '. ' . $size($memory['suggested']) . ' could make SeAT faster, a suggestion only. See Help, Performance.')
            );
        }

        // SeAT tables
        $missingSeat = array_values(array_filter(self::SEAT_TABLES, fn ($t) => !Schema::hasTable($t)));
        $checks[] = $this->result(
            'SeAT core tables',
            empty($missingSeat) ? 'ok' : 'warn',
            empty($missingSeat) ? count(self::SEAT_TABLES) . ' present' : 'missing: ' . implode(', ', $missingSeat),
            $missingSeat
        );

        // HR tables
        $missingHr = array_values(array_filter(self::HR_TABLES, fn ($t) => !Schema::hasTable($t)));
        $checks[] = $this->result(
            'HR Manager tables',
            empty($missingHr) ? 'ok' : 'fail',
            empty($missingHr) ? count(self::HR_TABLES) . ' present' : 'MISSING: ' . implode(', ', $missingHr),
            $missingHr
        );

        // Manager Core presence
        $mcPresent = class_exists('\\ManagerCore\\Services\\PluginBridge');
        $checks[] = $this->result(
            'Manager Core (optional hub)',
            $mcPresent ? 'ok' : 'warn',
            $mcPresent ? 'installed — cross-plugin features active' : 'absent — HR runs standalone with reduced data'
        );

        // EventBus subscriptions persisted
        if ($mcPresent && Schema::hasTable('manager_core_event_subscriptions')) {
            $subCount = DB::table('manager_core_event_subscriptions')
                ->where('subscriber_plugin', 'hr-manager')
                // One HR no longer listens to keeps its row, and must not
                // stand in for one that is missing.
                ->whereIn('event_pattern', self::OWNED_SUBSCRIPTIONS)->count();
            $checks[] = $this->result(
                'EventBus subscriptions',
                $subCount >= count(self::OWNED_SUBSCRIPTIONS) ? 'ok' : 'warn',
                $subCount . ' of ' . count(self::OWNED_SUBSCRIPTIONS) . ' registered'
            );
        } else {
            $checks[] = $this->result('EventBus subscriptions', 'warn', 'Manager Core absent — no EventBus');
        }

        // Schedules
        $scheduleOk = Schema::hasTable('schedules');
        if ($scheduleOk) {
            $present = DB::table('schedules')
                ->where(function ($q) {
                    foreach (self::HR_SCHEDULE as $cmd) {
                        $q->orWhere('command', 'like', '%' . $cmd . '%');
                    }
                })->count();
            $checks[] = $this->result(
                'Scheduled commands',
                $present >= count(self::HR_SCHEDULE) ? 'ok' : 'warn',
                $present . ' of ' . count(self::HR_SCHEDULE) . ' HR crons on the schedule'
            );
        }

        // Webhooks (the column is is_enabled, not is_active)
        $whCount = Schema::hasTable('hr_manager_webhook_configurations')
            ? DB::table('hr_manager_webhook_configurations')->where('is_enabled', true)->count() : 0;
        $checks[] = $this->result(
            'Active webhooks',
            $whCount > 0 ? 'ok' : 'warn',
            $whCount > 0 ? $whCount . ' configured' : 'none configured — notifications will not deliver'
        );

        return $checks;
    }

    // =================================================================
    // Tab 2 — System Validation (cross-plugin contract health)
    // =================================================================

    private function systemValidation(): array
    {
        $out = ['plugins' => [], 'capabilities' => [], 'direct' => [], 'subscriptions' => [], 'received' => [], 'topics' => []];
        // Resolve via ::class, NOT a leading-backslash string. MC binds the
        // bridge as a singleton under 'ManagerCore\Services\PluginBridge';
        // app('\Manager...') with a leading backslash misses that binding and
        // builds a FRESH empty bridge, so every hasCapability() reads false even
        // though CWM registered its capabilities into the real singleton. (HR's
        // CrossPluginDataService resolves via ::class, which is why the data
        // flows in the real UI but the diagnostic falsely reported it absent.)
        $bridge = class_exists(\ManagerCore\Services\PluginBridge::class)
            ? app(\ManagerCore\Services\PluginBridge::class) : null;

        // Suite-plugin presence. Answers "is the provider even installed?" so the
        // capability rows below read as expected-absent (optional sibling not
        // installed) rather than alarming when nothing is actually wrong.
        $installed = $this->detectSuitePlugins();
        foreach ($installed as $row) {
            $out['plugins'][] = $this->result(
                $row['label'],
                $row['installed'] ? 'ok' : 'warn',
                $row['detail']
            );
        }
        // Consumed capabilities, grouped by the providing sibling. The
        // provider slug is the part before ':' in each
        // entry, so the messaging can name the exact plugin that's missing.
        foreach (self::CONSUMED_CAPABILITIES as $cap) {
            [$plugin, $name] = explode(':', $cap, 2);
            $providerInstalled = $installed[$plugin]['installed'] ?? false;
            $providerLabel = $installed[$plugin]['label'] ?? $plugin;
            $available = false;
            if ($bridge && method_exists($bridge, 'hasCapability')) {
                try {
                    $available = (bool) $bridge->hasCapability($plugin, $name);
                } catch (\Throwable $e) {
                    $available = false;
                }
            }
            if ($available) {
                $out['capabilities'][] = $this->result($cap, 'ok', 'available');
            } elseif (!$bridge) {
                $out['capabilities'][] = $this->result($cap, 'warn', 'Manager Core absent (capabilities are brokered through it)');
            } elseif (!$providerInstalled) {
                $out['capabilities'][] = $this->result($cap, 'warn', $providerLabel . ' not installed (optional)');
            } else {
                $out['capabilities'][] = $this->result($cap, 'warn', $providerLabel . ' installed but capability not exposed (check its version)');
            }
        }

        // Direct-query + event integrations (NOT bridge capabilities). HR reads
        // Mining Manager via direct model queries; SeAT Broadcast and Mining
        // Manager events arrive via the EventBus subscriptions listed below.
        try {
            $mmAvailable = app(\HrManager\Services\CrossPluginDataService::class)->isPluginAvailable('mining-manager');
        } catch (\Throwable $e) {
            $mmAvailable = false;
        }
        $out['direct'][] = $this->result(
            'Mining Manager (direct model queries)',
            $mmAvailable ? 'ok' : 'warn',
            $mmAvailable
                ? 'available — mining ledger, tax history and event attendance read directly'
                : 'Mining Manager not installed (optional)'
        );

        // Subscriptions persisted + active
        if (Schema::hasTable('manager_core_event_subscriptions')) {
            foreach (self::OWNED_SUBSCRIPTIONS as $pattern) {
                $row = DB::table('manager_core_event_subscriptions')
                    ->where('subscriber_plugin', 'hr-manager')
                    ->where('event_pattern', $pattern)->first();
                $status = !$row ? 'fail' : ((isset($row->is_active) && !$row->is_active) ? 'warn' : 'ok');
                $msg = !$row ? 'MISSING' : '-> ' . ($row->handler_capability ?? '?');
                $out['subscriptions'][] = $this->result($pattern, $status, $msg);
            }
        } else {
            $out['subscriptions'][] = $this->result('manager_core_event_subscriptions', 'warn', 'table absent — Manager Core not installed/migrated');
        }

        $out['received'] = array_map(
            fn (array $check) => $this->result($check['label'], $check['status'], $check['message']),
            app(\HrManager\Services\EventReceiptService::class)->checks(self::OWNED_SUBSCRIPTIONS)
        );

        // Published topics registered in MC
        $topicsKnown = class_exists('\\ManagerCore\\Topics');
        foreach (self::OWNED_PUBLISHED_TOPICS as $topic) {
            if (!$topicsKnown) {
                $out['topics'][] = $this->result($topic, 'warn', 'Manager Core absent — events stay local');
                continue;
            }
            $entry = \ManagerCore\Topics::describe($topic);
            $ok = $entry && (($entry['publisher'] ?? null) === 'hr-manager');
            $out['topics'][] = $this->result(
                $topic,
                $entry ? ($ok ? 'ok' : 'fail') : 'fail',
                $entry ? ($ok ? 'registered' : 'publisher mismatch') : 'NOT REGISTERED (would be dropped)'
            );
        }

        return $out;
    }

    // =================================================================
    // Tab 3 — Settings Health
    // =================================================================

    private function settingsHealth(): array
    {
        $out = [];

        $tierMaps = Schema::hasTable('hr_manager_role_tier_mappings')
            ? DB::table('hr_manager_role_tier_mappings')->count() : 0;
        $out[] = $this->result('Activity tier mappings', $tierMaps > 0 ? 'ok' : 'warn', $tierMaps . ' configured');

        // recruitment_landings is NOT soft-deletable (no deleted_at column), so
        // we count rows directly — a whereNull('deleted_at') here 500s.
        $landings = Schema::hasTable('hr_manager_recruitment_landings')
            ? DB::table('hr_manager_recruitment_landings')->count() : 0;
        $published = Schema::hasTable('hr_manager_recruitment_landings')
            ? DB::table('hr_manager_recruitment_landings')->where('is_published', true)->count() : 0;
        $out[] = $this->result('Recruitment landings', 'ok', $landings . ' total, ' . $published . ' published');

        $templates = Schema::hasTable('hr_manager_form_templates')
            ? DB::table('hr_manager_form_templates')->whereNull('deleted_at')->where('is_active', true)->count() : 0;
        $out[] = $this->result('Active application templates', $templates > 0 ? 'ok' : 'warn', $templates . ' active');

        // SSO scope-profile sufficiency — does the recruitment funnel's
        // effective profile carry the scopes HR uses to assess applicants?
        try {
            $ssoSvc = app(\HrManager\Services\RecruitmentSsoService::class);
            $sso = $ssoSvc->analyze();
            $profileLabel = $sso['profile_name'] ?: '(none)';
            if ($sso['stale']) {
                $out[] = $this->result('SSO recruitment profile', 'warn', 'Chosen profile no longer exists; falling back to SeAT default');
            }
            if (!$sso['minimal_ok']) {
                $out[] = $this->result('SSO scope sufficiency', 'fail', 'Profile "' . $profileLabel . '" is missing required publicData scope');
            } elseif (!$sso['full_ok']) {
                $missing = implode(', ', $sso['missing_recommended']);
                $out[] = $this->result('SSO scope sufficiency', 'warn', 'Profile "' . $profileLabel . '" works but lacks assessment scopes: ' . $missing);
            } else {
                $out[] = $this->result('SSO scope sufficiency', 'ok', 'Profile "' . $profileLabel . '" carries all assessment scopes');
            }

            // Scope-downgrade safety: SeAT overwrites token scopes on login,
            // so a recruitment profile narrower than the default reduces an
            // existing character's scopes on a fresh login through the funnel.
            $lost = $ssoSvc->scopesLostVsDefault();
            if (!empty($lost)) {
                $out[] = $this->result(
                    'SSO scope downgrade risk',
                    'warn',
                    'Recruitment profile is narrower than the SeAT default; a fresh login through recruitment would strip these scopes from an existing character: ' . implode(', ', $lost)
                );
            } else {
                $out[] = $this->result('SSO scope downgrade risk', 'ok', 'Recruitment login will not reduce existing characters\' scopes');
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('SSO scope sufficiency', 'warn', 'Could not analyse SSO scopes: ' . $e->getMessage());
        }

        // Member token requirement — the SSO profile member tokens are graded
        // against (drives the Members token badge + the Corp Health coverage card).
        try {
            $th = app(\HrManager\Services\TokenHealthService::class);
            $reqName = $th->requiredProfileName();
            if ($reqName === '') {
                $out[] = $this->result('Member token requirement', 'ok', 'No profile set; member tokens are checked for existence only (no scope check)');
            } elseif ($th->requirementStale()) {
                $out[] = $this->result('Member token requirement', 'warn', 'Chosen profile "' . $reqName . '" no longer exists in SeAT; the scope check is paused until you re-pick');
            } else {
                $n = count($th->requiredScopes());
                $out[] = $this->result('Member token requirement', 'ok', 'Profile "' . $reqName . '" (' . $n . ' required scope' . ($n === 1 ? '' : 's') . ')');
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('Member token requirement', 'warn', 'Could not resolve: ' . $e->getMessage());
        }

        try {
            $tracked = app(\HrManager\Services\TokenHealthService::class)->trackedProfileNames();
            $gone = array_values(array_diff($tracked, array_map(fn ($p) => (string) ($p->name ?? ''), app(\HrManager\Services\RecruitmentSsoService::class)->availableProfiles())));
            $out[] = $this->result(
                'Tracked SSO profiles',
                $gone === [] ? 'ok' : 'warn',
                $gone === []
                    ? ($tracked === [] ? 'none picked (Settings, SSO & Scopes)' : implode(', ', $tracked))
                    : ('no longer in SeAT, so Corp Health leaves them out: ' . implode(', ', $gone))
            );
        } catch (\Throwable $e) {
            $out[] = $this->result('Tracked SSO profiles', 'warn', 'Could not read them: ' . $e->getMessage());
        }

        // SeAT gives a new permission to nobody, so after an update the menu
        // entry is missing for every member until a role gets it.
        $membersIn = $this->inARole('hr-manager.member');
        $out[] = $this->result(
            'My Corp for members',
            $membersIn ? 'ok' : 'info',
            $membersIn
                ? 'a role has HR Manager\'s Member permission'
                : 'no role has HR Manager\'s Member permission, so only SeAT admins can open My Corp. Give it to your members\' role in SeAT, Settings, Access Management'
        );

        // Webhook config sanity — HTTPS + non-empty
        if (Schema::hasTable('hr_manager_webhook_configurations')) {
            $webhooks = DB::table('hr_manager_webhook_configurations')->where('is_enabled', true)->get();
            if ($webhooks->isNotEmpty() && !\HrManager\Services\NotificationCatalog::webhooksOn()) {
                $out[] = $this->result('Webhooks', 'warn', 'Enable Webhooks is off under Settings, Features, so no message goes out by itself. The Test buttons still work');
            }
            foreach ($webhooks as $wh) {
                $url = (string) ($wh->webhook_url ?? '');
                $https = str_starts_with($url, 'https://');
                $out[] = $this->result(
                    'Webhook: ' . ($wh->name ?? ('#' . $wh->id)),
                    $https ? 'ok' : 'fail',
                    $https ? ucfirst($wh->type ?? 'discord') . ', HTTPS' : 'NOT HTTPS — will be rejected'
                );
            }

            // Security-alert delivery: the token-loss alert goes nowhere if no
            // enabled webhook subscribes to the SeAT Token Revoked category.
            if ($webhooks->isNotEmpty()
                && Schema::hasColumn('hr_manager_webhook_configurations', 'notify_token_revoked')) {
                $hasTokenCat = $webhooks->contains(fn ($w) => (bool) ($w->notify_token_revoked ?? false));
                $out[] = $this->result(
                    'Token-loss alert delivery',
                    $hasTokenCat ? 'ok' : 'warn',
                    $hasTokenCat
                        ? 'A webhook subscribes to the SeAT Token Revoked category'
                        : 'No enabled webhook has the SeAT Token Revoked category, so token-loss security alerts will not be delivered'
                );
            }
        }

        try {
            foreach (app(\HrManager\Services\TokenLossService::class)->diagnosticChecks() as $check) {
                $out[] = $this->result($check['label'], $check['status'], $check['message']);
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('Token watchdog', 'warn', 'Could not read its settings: ' . $e->getMessage());
        }

        try {
            foreach (app(\HrManager\Services\TransferAlertService::class)->diagnosticChecks() as $check) {
                $out[] = $this->result($check['label'], $check['status'], $check['message']);
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('ISK transfer flags', 'warn', 'Could not read their settings: ' . $e->getMessage());
        }

        try {
            foreach (app(\HrManager\Services\ShipContractService::class)->diagnosticChecks() as $check) {
                $out[] = $this->result($check['label'], $check['status'], $check['message']);
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('Forbidden ship contracts', 'warn', 'Could not read their settings: ' . $e->getMessage());
        }

        try {
            foreach (app(\HrManager\Services\ActivityTrackingService::class)->diagnosticChecks() as $check) {
                $out[] = $this->result($check['label'], $check['status'], $check['message']);
            }
        } catch (\Throwable $e) {
            $out[] = $this->result('Activity tracking', 'warn', 'Could not read the tracker state: ' . $e->getMessage());
        }

        return $out;
    }

    // =================================================================
    // Tab 4 — Data Integrity
    // =================================================================

    private function dataIntegrity(): array
    {
        $out = [];

        // Classification freshness
        if (Schema::hasTable('hr_manager_player_classifications')) {
            $latest = DB::table('hr_manager_player_classifications')->max('classified_at');
            $total = DB::table('hr_manager_player_classifications')->count();
            $stale = $latest && \Illuminate\Support\Carbon::parse($latest)->lt(now()->subDays(2));
            $out[] = $this->result(
                'Classifier freshness',
                !$latest ? 'warn' : ($stale ? 'warn' : 'ok'),
                !$latest ? 'never run — run hr-manager:classify-players' : ($total . ' players, last run ' . \Illuminate\Support\Carbon::parse($latest)->diffForHumans())
            );
        }

        // Which corps' member lists SeAT has stopped updating. Nobody is told
        // when that happens, and the page still looks complete.
        if (Schema::hasTable('corporation_members')) {
            $listed = DB::table('corporation_members')->distinct()->pluck('corporation_id')->map(fn ($id) => (int) $id)->all();
            $presence = app(\HrManager\Services\CorpPresenceService::class);
            $frozen = array_values(array_filter($listed, fn (int $id) => !$presence->rosterIsLive($id)));
            $names = $frozen === [] ? [] : DB::table('corporation_infos')->whereIn('corporation_id', $frozen)->pluck('name')->all();
            $out[] = $this->result(
                'Corp member lists',
                $frozen === [] ? 'ok' : 'warn',
                $frozen === []
                    ? (count($listed) . ' corp(s), each with a Director token that keeps the list up to date')
                    : ('no Director token with the corp membership scope for ' . (implode(', ', $names) ?: count($frozen) . ' corp(s)')
                        . ', so SeAT no longer updates the list. HR finds who left through EVE\'s public records, but only sees new members who register.')
            );
        }

        // My Corp reads only what the hourly build wrote. Accounts left behind
        // mean the five-minute budget no longer covers the server. People who
        // left are not built any more, and their figures are kept as they are.
        if (Schema::hasTable('hr_manager_member_summaries')) {
            $here = array_keys(app(\HrManager\Services\MemberStatsService::class)->memberAccounts(
                app(\HrManager\Services\MembershipChangeService::class)->monitoredCorporations()
            ));
            $total = DB::table('hr_manager_member_summaries')->count();
            $built = DB::table('hr_manager_member_summaries')->whereIn('user_id', $here)->count();
            $left = $total - $built;
            $latest = DB::table('hr_manager_member_summaries')->max('computed_at');
            $behind = DB::table('hr_manager_member_summaries')->whereIn('user_id', $here)->where('computed_at', '<', now()->subDays(2))->count();
            $out[] = $this->result(
                'My Corp figures',
                $total === 0 || $behind > 0 ? 'warn' : 'ok',
                $total === 0
                    ? 'not built yet. hr-manager:member-stats builds them every hour, a few hundred accounts at a time'
                    : ($behind > 0
                        ? ($behind . ' of ' . $built . ' accounts not brought up to date for over two days. Each run stops after five minutes; run hr-manager:member-stats --minutes=30 once to catch up')
                        : ($built . ' accounts, last built ' . \Illuminate\Support\Carbon::parse($latest)->diffForHumans()
                            . ($left > 0 ? '. ' . $left . ' more left, and their figures are kept' : '')))
            );
        }

        // Only the newest build says anything: a corporation with nothing new
        // in its open months keeps the date of the last one that wrote a row.
        if (Schema::hasTable('hr_manager_corp_months')) {
            $corps = DB::table('hr_manager_corp_months')->distinct()->count('corporation_id');
            $latest = DB::table('hr_manager_corp_months')->max('computed_at');
            $late = $latest && \Illuminate\Support\Carbon::parse($latest)->lt(now()->subDays(2));
            $out[] = $this->result(
                'Corp Year figures',
                !$latest || $late ? 'warn' : 'ok',
                !$latest
                    ? 'not built yet. hr-manager:member-stats builds them, after the figures of the members'
                    : ($corps . ' corp(s), last built ' . \Illuminate\Support\Carbon::parse($latest)->diffForHumans()
                        . ($late ? ': is hr-manager:member-stats on the schedule?' : ''))
            );
        }

        if (Schema::hasTable('hr_manager_surveys')) {
            $open = DB::table('hr_manager_surveys')->where('status', 'open')->count();
            $overdue = DB::table('hr_manager_surveys')->where('status', 'open')
                ->whereNotNull('closes_at')->where('closes_at', '<', now()->subMinutes(30))->count();
            $out[] = $this->result(
                'Surveys',
                $overdue > 0 ? 'warn' : 'ok',
                $overdue > 0
                    ? ($overdue . ' survey(s) past their close date and still open: is hr-manager:surveys on the schedule?')
                    : ($open . ' open')
            );
            if (Schema::hasColumn('hr_manager_survey_responses', 'member_key')) {
                $kept = DB::table('hr_manager_survey_responses as r')
                    ->join('hr_manager_surveys as s', 's.id', '=', 'r.survey_id')
                    ->where('s.status', 'closed')->whereNotNull('r.member_key')->count();
                $out[] = $this->result(
                    'Anonymous answers',
                    $kept > 0 ? 'warn' : 'ok',
                    $kept > 0
                        ? ($kept . ' answer(s) on closed surveys still tied to a member. Closing should have erased that')
                        : 'nothing on a closed survey is tied to a member'
                );
            }
        }

        if (Schema::hasTable('hr_manager_reports')) {
            $open = DB::table('hr_manager_reports')->where('status', '!=', 'closed')->count();
            $forgotten = DB::table('hr_manager_reports')->where('status', '!=', 'closed')
                ->where('awaiting_hr', true)->where('updated_at', '<', now()->subDays(7))->count();
            // Nobody is told about a report unless a webhook is bound to it.
            $unheard = array_keys(array_filter([
                'Issue reported'           => $this->nobodyListens('notify_issue_reported'),
                'Technical issue reported' => $this->nobodyListens('notify_technical_reported'),
                'HR incident reported'     => $this->nobodyListens('notify_incident_reported'),
            ]));
            $nobody = array_keys(array_filter(['Handle issues' => !$this->inARole('hr-manager.issues'), 'Handle technical issues' => !$this->inARole('hr-manager.technical'), 'Handle incidents' => !$this->inARole('hr-manager.incidents')]));
            $out[] = $this->result(
                'Who handles reports',
                empty($nobody) ? 'ok' : 'info',
                empty($nobody)
                    ? 'all three permissions are in a role'
                    : ('no role has ' . implode(' or ', $nobody) . ', so only HR and SeAT admins can open those reports')
            );
            $out[] = $this->result(
                'Reports',
                $forgotten > 0 ? 'warn' : ($unheard ? 'info' : 'ok'),
                $forgotten > 0
                    ? ($forgotten . ' waiting for an answer for over a week')
                    : ($open . ' open' . ($unheard ? '. No webhook is bound to ' . implode(' or ', $unheard) . ', so nobody finds out about those without opening Reports' : ''))
            );
        }

        if (Schema::hasTable('hr_manager_alt_requests')) {
            $new = DB::table('hr_manager_alt_requests')->where('status', 'new')->count();
            $old = DB::table('hr_manager_alt_requests')->where('status', 'new')->where('created_at', '<', now()->subDays(7))->count();
            $out[] = $this->result(
                'Alt invites',
                $old > 0 ? 'warn' : ($this->nobodyListens('notify_alt_requested') ? 'info' : 'ok'),
                $old > 0
                    ? ($old . ' asked for over a week ago and not answered')
                    : ($new . ' waiting' . ($this->nobodyListens('notify_alt_requested') ? '. No webhook is bound to Alt invites, so nobody finds out about one without opening the list' : ''))
            );
        }

        if (Schema::hasTable('hr_manager_blacklist_proposals')) {
            $new = DB::table('hr_manager_blacklist_proposals')->where('status', 'waiting')->count();
            $old = DB::table('hr_manager_blacklist_proposals')->where('status', 'waiting')->where('created_at', '<', now()->subDays(7))->count();
            $missing = array_filter([
                !$this->inARole('hr-manager.blacklist') ? 'No role has Approve blacklist proposals, so only HR and SeAT admins can decide them' : null,
                $this->nobodyListens('notify_blacklist_proposed') ? 'No webhook is bound to Blacklist proposals, so nobody finds out about one without opening the list' : null,
            ]);
            $out[] = $this->result(
                'Blacklist proposals',
                $old > 0 ? 'warn' : ($missing ? 'info' : 'ok'),
                implode('. ', array_merge([$old > 0 ? ($old . ' waiting for over a week') : ($new . ' waiting')], $missing))
            );
        }

        if (Schema::hasTable('hr_manager_leaves')) {
            $new = DB::table('hr_manager_leaves')->where('status', 'new')->count();
            $on = DB::table('hr_manager_leaves')->where('status', 'running')->count();
            $late = DB::table('hr_manager_leaves')->where('status', 'new')->where('starts_on', '<', now()->toDateString())->count();
            // A day's grace: the run after midnight ends them.
            $stuck = DB::table('hr_manager_leaves')->where('status', 'running')->where('ends_on', '<', now()->subDay()->toDateString())->count();
            $missing = array_filter([
                !$this->inARole('hr-manager.leave') ? 'No role has Handle leave requests, so only HR and SeAT admins can answer them' : null,
                $this->nobodyListens('notify_leave_requested') ? 'No webhook is bound to Leave requests, so nobody finds out about one without opening the list' : null,
            ]);
            $out[] = $this->result(
                'Leave requests',
                $late + $stuck > 0 ? 'warn' : ($missing ? 'info' : 'ok'),
                implode('. ', array_merge(array_filter([
                    $stuck > 0 ? ($stuck . ' past the last day and still running: is hr-manager:leaves on the schedule?') : null,
                    $late > 0 ? ($late . ' not answered, though the first day has passed') : null,
                    $late + $stuck === 0 ? ($new . ' waiting, ' . $on . ' on leave') : null,
                ]), $missing))
            );
        }

        if (Schema::hasTable('hr_manager_board_posts')) {
            $split = Schema::hasColumn('hr_manager_board_posts', 'audience');
            $ready = $split && Schema::hasColumn('hr_manager_board_posts', 'squads_only');
            $squads = $ready ? DB::table('hr_manager_board_posts')->where('squads_only', true)->count() : 0;
            $unreadable = $squads > 0 ? app(\HrManager\Services\BoardSquadService::class)->unreadable() : 0;
            foreach ($split ? ['members', 'recruiters'] : ['members'] as $audience) {
                $mine = fn () => DB::table('hr_manager_board_posts')->when($split, fn ($q) => $q->where('audience', $audience));
                $posts = $mine()->count();
                $gone = $mine()->where('shows_until', '<', now()->toDateString())->count();
                [$board, $box, $where] = $audience === 'members'
                    ? ['Info board', 'notify_board_post', 'My Corp']
                    : ['Recruiter board', 'notify_recruiter_post', 'the HR Dashboard'];
                $out[] = $this->result(
                    $board,
                    $ready && ($audience !== 'members' || $unreadable === 0) ? 'ok' : 'warn',
                    ($posts - $gone) . ' post(s) up for ' . $audience . ($gone > 0 ? ', ' . $gone . ' past the last day' : '')
                        . ($audience === 'members' && $squads > 0 ? ', ' . $squads . ' of all posts only for some squads' : '')
                        . ($audience === 'members' && $unreadable > 0 ? '. Nobody sees ' . $unreadable . ' of them, because SeAT no longer has their squads: pick others on HR Manager > Member Content > Info Board' : '')
                        . ($this->nobodyListens($box) ? '. No webhook is bound to ' . $board . ', so posts only show on ' . $where : '')
                        . ($ready ? '' : '. Restart SeAT to run the pending migration, until then the board is closed')
                );
            }
        }

        if (Schema::hasTable('hr_manager_member_squads')) {
            $picked = DB::table('hr_manager_member_squads')->count();
            $stale = app(\HrManager\Services\MemberSquadService::class)->stale();
            $out[] = $this->result(
                'Squads on My Corp',
                $stale > 0 ? 'warn' : 'ok',
                $stale > 0
                    ? ($stale . ' picked but gone, automatic or hidden in SeAT now, so members do not see them. Save the list on HR Manager > Member Content > Message & Squads again to clear them')
                    : ($picked . ' picked')
            );
        }

        // Assessment cache staleness
        if (Schema::hasTable('hr_manager_member_assessments')) {
            $count = DB::table('hr_manager_member_assessments')->count();
            $out[] = $this->result('Assessment cache', $count > 0 ? 'ok' : 'warn', $count . ' rows');
        }

        // CWM signal traffic (last 30d)
        if (Schema::hasTable('hr_manager_member_history_events')) {
            $since = now()->subDays(30);
            $types = ['wallet_stalled', 'wallet_compliance_dropped', 'wallet_contribution_drop', 'wallet_unusual_recipient', 'wallet_milestone'];
            $counts = DB::table('hr_manager_member_history_events')
                ->where('occurred_at', '>=', $since)
                ->whereIn('event_type', $types)
                ->selectRaw('event_type, COUNT(*) as c')
                ->groupBy('event_type')->pluck('c', 'event_type')->toArray();
            $total = array_sum($counts);
            $out[] = $this->result('CWM signal traffic (30d)', 'ok', $total . ' events: ' . (empty($counts) ? 'none' : http_build_query($counts, '', ', ')));
        }

        // Orphan applications (no template)
        if (Schema::hasTable('hr_manager_applications') && Schema::hasTable('hr_manager_form_templates')) {
            $orphans = DB::table('hr_manager_applications as a')
                ->leftJoin('hr_manager_form_templates as t', 't.id', '=', 'a.template_id')
                ->whereNull('a.deleted_at')->whereNull('t.id')->count();
            $out[] = $this->result('Orphan applications', $orphans === 0 ? 'ok' : 'warn', $orphans === 0 ? 'none' : $orphans . ' reference a deleted template');
        }

        // FC activity accumulation
        if (Schema::hasTable('hr_manager_fc_activity')) {
            $fc = DB::table('hr_manager_fc_activity')->count();
            $out[] = $this->result('FC activity (EventBus)', 'ok', $fc . ' broadcasts accumulated');
        }

        // Activity log (opt-in). Show enabled/disabled + volume, and the oldest
        // entry so retention pruning (180d) is visibly working.
        if (Schema::hasTable('hr_manager_audit_log')) {
            $auditOn = (bool) \HrManager\Models\Setting::getValue('enable_audit_log', config('hr-manager.features.enable_audit_log', false));
            $auditCount = DB::table('hr_manager_audit_log')->count();
            $auditOldest = DB::table('hr_manager_audit_log')->min('occurred_at');
            $out[] = $this->result(
                'Activity log',
                'ok',
                $auditOn
                    ? ($auditCount . ' entries' . ($auditOldest ? ', oldest ' . \Illuminate\Support\Carbon::parse($auditOldest)->diffForHumans() : ''))
                    : 'disabled (opt-in — Settings → Features)'
            );
        }

        return $out;
    }

    // =================================================================
    // Tab 6 — Application Trace
    // =================================================================

    private function traceApplication(int $applicationId): array
    {
        if (!Schema::hasTable('hr_manager_applications')) {
            return ['found' => false, 'message' => 'applications table missing'];
        }
        $app = DB::table('hr_manager_applications')->where('id', $applicationId)->first();
        if (!$app) {
            return ['found' => false, 'message' => 'No application #' . $applicationId];
        }

        $steps = [];
        $submittedAt = $app->created_at ?? null;
        $steps[] = ['label' => 'Application row', 'status' => 'ok', 'detail' => 'status=' . ($app->status ?? '?') . ', corp=' . ($app->corporation_id ?? '?')
            . ($submittedAt ? ', submitted ' . \Illuminate\Support\Carbon::parse($submittedAt)->diffForHumans() : '')];

        // Template
        $tpl = Schema::hasTable('hr_manager_form_templates')
            ? DB::table('hr_manager_form_templates')->where('id', $app->template_id)->first() : null;
        $steps[] = ['label' => 'Template', 'status' => $tpl ? 'ok' : 'warn', 'detail' => $tpl ? ('#' . $tpl->id . ' ' . ($tpl->name ?? '')) : 'missing/deleted'];

        // Answers
        $answers = Schema::hasTable('hr_manager_application_answers')
            ? DB::table('hr_manager_application_answers')->where('application_id', $applicationId)->count() : 0;
        $steps[] = ['label' => 'Answers', 'status' => 'ok', 'detail' => $answers . ' submitted'];

        // Handlers
        $handlerRows = Schema::hasTable('hr_manager_application_handlers')
            ? DB::table('hr_manager_application_handlers')->where('application_id', $applicationId)->orderBy('id')->get() : collect();
        $steps[] = ['label' => 'Assigned recruiters', 'status' => 'ok', 'detail' => $handlerRows->count() . ' handler(s)'];

        // Status history
        $history = Schema::hasTable('hr_manager_application_status_history')
            ? DB::table('hr_manager_application_status_history')->where('application_id', $applicationId)->orderBy('created_at')->get() : collect();
        $revertedCount = $history->filter(fn ($h) => !empty($h->voided_at ?? null))->count();
        $steps[] = ['label' => 'Status transitions', 'status' => 'ok',
            'detail' => $history->count() . ' recorded'
                . ($revertedCount > 0 ? ' (' . $revertedCount . ' reverted as a mistake)' : '')];

        // Notes (application-scoped, excluding soft-deleted)
        $notes = Schema::hasTable('hr_manager_notes')
            ? DB::table('hr_manager_notes')->where('noteable_type', 'application')->where('noteable_id', $applicationId)
                ->whereNull('deleted_at')->orderBy('created_at')->get() : collect();
        $steps[] = ['label' => 'Notes', 'status' => 'ok', 'detail' => $notes->count() . ' recorded'];

        // Character resolution
        $charName = app(\HrManager\Services\NameResolutionService::class)->getCharacterName((int) $app->character_id) ?? ('#' . $app->character_id);
        $steps[] = ['label' => 'Applicant', 'status' => 'ok', 'detail' => $charName . ' (' . $app->character_id . ')'];

        // ---- Unified, chronological timeline ("when was what done, by whom") ----
        // Resolve every SeAT actor (status changer, note author, recruiter) to a
        // name in one batch + flag superusers, mirroring the players-page notes UI.
        $actorIds = array_values(array_unique(array_filter(array_map('intval', array_merge(
            $history->pluck('changed_by')->all(),
            // Directors who reverted a transition, so the trace can name them too.
            $history->pluck('voided_by')->all(),
            $notes->pluck('author_id')->all(),
            $handlerRows->pluck('user_id')->all()
        )), fn ($id) => $id > 0)));
        $actorNames = app(\HrManager\Services\NameResolutionService::class)->getUserNames($actorIds);
        $admins = empty($actorIds) ? [] : DB::table('users')->whereIn('id', $actorIds)->where('admin', true)
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
        $actor = function ($userId) use ($actorNames, $admins) {
            $uid = (int) $userId;
            if ($uid <= 0) {
                return ['name' => 'system', 'admin' => false];
            }
            return ['name' => $actorNames[$uid] ?? ('User #' . $uid), 'admin' => in_array($uid, $admins, true)];
        };
        $fmt = function ($when) {
            if (!$when) {
                return ['ts' => PHP_INT_MAX, 'abs' => '-', 'rel' => ''];
            }
            $c = \Illuminate\Support\Carbon::parse($when);
            return ['ts' => $c->timestamp, 'abs' => $c->format('Y-m-d H:i'), 'rel' => $c->diffForHumans()];
        };

        $timeline = [];
        $timeline[] = array_merge($fmt($submittedAt), [
            'type' => 'submitted', 'icon' => 'fa-paper-plane', 'title' => 'Application submitted',
            'actor' => null, 'admin' => false, 'private' => false, 'detail' => $charName,
        ]);
        foreach ($history as $h) {
            $a = $actor($h->changed_by);
            $from = $h->old_status ? $this->humanStatus($h->old_status) . ' -> ' : '';
            $entry = array_merge($fmt($h->created_at), [
                'type' => 'status', 'icon' => 'fa-exchange-alt',
                'title' => 'Status: ' . $from . $this->humanStatus($h->new_status),
                'actor' => $a['name'], 'admin' => $a['admin'], 'private' => false,
                'detail' => (string) ($h->comment ?? ''),
                'voided' => false,
            ]);

            // A transition a director undid as a mistake: still recorded here (the
            // trace shows the truth) but flagged, and hidden from the applicant's
            // tracking page. `?? null` keeps this safe before migration 000038.
            $voidedAt = $h->voided_at ?? null;
            if ($voidedAt) {
                $v = $actor($h->voided_by ?? 0);
                $entry['voided']       = true;
                $entry['void_by']      = $v['name'];
                $entry['void_admin']   = $v['admin'];
                $entry['void_at']      = \Illuminate\Support\Carbon::parse($voidedAt)->format('Y-m-d H:i');
                $entry['void_reason']  = (string) ($h->void_reason ?? '');
            }

            $timeline[] = $entry;
        }
        foreach ($handlerRows as $hd) {
            $a = $actor($hd->user_id);
            $timeline[] = array_merge($fmt($hd->joined_at ?? $hd->created_at), [
                'type' => 'handler', 'icon' => 'fa-user-plus',
                'title' => 'Recruiter joined' . ($hd->role_label ? ' (' . $hd->role_label . ')' : ''),
                'actor' => $a['name'], 'admin' => $a['admin'], 'private' => false, 'detail' => '',
            ]);
        }
        foreach ($notes as $n) {
            $a = $actor($n->author_id);
            $timeline[] = array_merge($fmt($n->created_at), [
                'type' => 'note', 'icon' => 'fa-sticky-note',
                'title' => $n->is_private ? 'Private note' : 'Note',
                'actor' => $a['name'], 'admin' => $a['admin'], 'private' => (bool) $n->is_private,
                'detail' => \Illuminate\Support\Str::limit((string) $n->content, 180),
            ]);
        }
        usort($timeline, fn ($x, $y) => $x['ts'] <=> $y['ts']);

        return ['found' => true, 'application' => $app, 'steps' => $steps, 'timeline' => $timeline];
    }

    // =================================================================
    // Helpers
    // =================================================================

    /**
     * Master Test — runs every check group at once for a single combined verdict
     * (the "is everything healthy?" pass other suite plugins ship). Heavier than
     * the per-tab views since it computes all of them in one request.
     */
    private function masterTest(): array
    {
        $v = $this->systemValidation();
        $groups = [
            'Health Checks'     => $this->healthChecks(),
            'System Validation' => array_merge($v['plugins'], $v['capabilities'], $v['direct'], $v['subscriptions'], $v['received'], $v['topics']),
            'Settings Health'   => $this->settingsHealth(),
            'Data Integrity'    => $this->dataIntegrity(),
        ];

        $all = [];
        foreach ($groups as $rows) {
            $all = array_merge($all, $rows);
        }

        return ['groups' => $groups, 'summary' => $this->summarise($all)];
    }

    /**
     * Ecosystem data-exchange map: for each suite plugin, what HR RECEIVES from
     * it, what HR SENDS to it, and which HR surfaces the exchange feeds —
     * annotated with live installed status. A read-only architecture view, not a
     * health check.
     */
    private function dataExchangeMap(): array
    {
        $detected = $this->detectSuitePlugins();

        $map = [
            'manager-core' => [
                'receives' => ['The hub itself: EventBus + PluginBridge route every cross-plugin exchange below', 'ESI fast-poll notifications for joins and leaves, the capability registry'],
                'sends'    => ['hr.application.* (submitted / accepted / rejected / withdrawn / status_changed / joined_corp)', 'hr.player.* (flagged / recovered / milestone ladder), hr.purge.* (reminders + executed)'],
                'surfaces' => ['Everything cross-plugin — without MC, all rows below drop to local-only'],
            ],
            'corp-wallet-manager' => [
                'receives' => ['EventBus: member.contribution.{stalled,milestone,drop_detected}, member.tax.compliance_dropped, wallet.unusual_recipient_detected', 'Bridge: wallet.getCorpSummary + per-character lifetime / net-position / tax-compliance + what every pilot\'s ratting paid the corp'],
                'sends'    => [],
                'surfaces' => ['Classifier wallet-signal layer, member Wallet Activity + Audit panels, 5 Corp Health wallet-insight cards, the Economy Financial Pulse', 'Paid to the corp on My Corp'],
            ],
            'mining-manager' => [
                'receives' => ['EventBus: mining.* (bills, payments, theft incidents, mining events)', 'Read directly, without Manager Core: the mining ledger, monthly summaries and tax bills', 'Capability: mining.getCharacterMoonMining (Mining Manager 3.0.1+)'],
                'sends'    => [],
                'surfaces' => ['Mining and tax compliance on member and player pages, moon mining on the player page, last activity, corp ore-op attendance, bills and incidents on the player History', 'Mining and moon stats on My Corp, mined ISK on Corp Year, survey votes weighed by contribution'],
            ],
            'ratting-manager' => [
                'receives' => ['EventBus: ratting.gone_quiet + ratting.departed', 'Bridge: ratting.getCharacterSummaries / getCorpRatters, and getCharacterMonths (Ratting Manager 1.0.2+)'],
                'sends'    => [],
                'surfaces' => ['Activity breakdown on member and player pages, Ratter badge, Corp Health Ratters count, player History', 'Ratting on My Corp, PvE ISK on Corp Year, survey votes weighed by contribution'],
            ],
            'blueprint-manager' => [
                'receives' => ['EventBus: blueprint.request.* (created / approved / rejected / fulfilled)', 'Bridge: blueprint.getCharacterStats / getCorpSummary'],
                'sends'    => [],
                'surfaces' => ['Player Blueprint Activity panel, Corp Health Blueprint Engagement card, Industrialist role badge, positive classifier modifier', 'Blueprint requests on My Corp'],
            ],
            'structure-manager' => [
                'receives' => ['EventBus: structure.alert.*', 'Bridge: compliance.getForCorporation'],
                'sends'    => [],
                'surfaces' => ['Corp Health Structure Compliance tab — SM owns the doctrines, HR renders the verdict + Copy / Appraise', 'Corp Health Structure Health trend, from the alerts'],
            ],
            'buyback-manager' => [
                'receives' => ['EventBus: buyback.contract.matched, .flagged + .completed'],
                'sends'    => ['Doctrine-fit hand-off to the buyback appraiser (Structure Compliance tab)'],
                'surfaces' => ['Player Buyback panel, Corp Health Economy buyback card, per-corp contribution policy, the buyback_hold classifier modifier', 'Buyback on My Corp'],
            ],
            'seat-discord-pings' => [
                'receives' => ['EventBus: pings.broadcast.sent + pings.formup.scheduled'],
                'sends'    => ['hr.* events SeAT Broadcast can consume'],
                'surfaces' => ['Player FC Activity panel, Corp Health fleet-commander roster + Organizers, FC role badge', 'Fleets called on My Corp, survey votes weighed by contribution'],
            ],
        ];

        $flows = [];
        foreach ($map as $slug => $flow) {
            $plugin = $detected[$slug] ?? ['label' => $slug, 'installed' => false, 'detail' => 'unknown'];
            $flows[] = [
                'label'     => $plugin['label'],
                'installed' => (bool) $plugin['installed'],
                'detail'    => $plugin['detail'],
                'receives'  => $flow['receives'],
                'sends'     => $flow['sends'],
                'surfaces'  => $flow['surfaces'],
            ];
        }

        return [
            'flows'     => $flows,
            // Fast-poll join/leave detection rides MC's ESI notification registry.
            // Single source of truth shared with the Settings webhook badge.
            'fast_poll' => \HrManager\Services\MembershipNotificationHandler::fastPollAvailable(),
        ];
    }

    /** Whether no enabled webhook has this category on. False until its column is there. */
    private function nobodyListens(string $column): bool
    {
        return Schema::hasColumn('hr_manager_webhook_configurations', $column)
            && DB::table('hr_manager_webhook_configurations')->where('is_enabled', true)->where($column, true)->doesntExist();
    }

    /** Whether any role in SeAT has this permission. No tier brings the add-ons, so somebody has to give them out. */
    private function inARole(string $permission): bool
    {
        return Schema::hasTable('permission_role') && DB::table('permission_role as pr')
            ->join('permissions as p', 'p.id', '=', 'pr.permission_id')->where('p.title', $permission)->exists();
    }

    private function result(string $label, string $status, string $message, array $details = []): array
    {
        return ['label' => $label, 'status' => $status, 'message' => $message, 'details' => $details];
    }

    private function summarise(array $checks): array
    {
        $counts = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($checks as $c) {
            $s = $c['status'] ?? 'ok';
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
        }
        return $counts;
    }

    /**
     * Detect which sibling plugins of the suite are installed, via Composer's
     * runtime API (authoritative for a Composer-managed SeAT). Keyed by plugin
     * SLUG (the same token capabilities use before ':') so the capability loop
     * can resolve a provider's install state + display name directly.
     *
     * @return array<string,array{label:string,package:string,installed:bool,detail:string}>
     */
    private function detectSuitePlugins(): array
    {
        // slug => [packagist name, display name]. Display names follow the suite
        // naming convention (e.g. the Discord pings package is "SeAT Broadcast").
        $suite = [
            'manager-core'        => ['mattfalahe/manager-core', 'Manager Core'],
            'corp-wallet-manager' => ['mattfalahe/corp-wallet-manager', 'Corp Wallet Manager'],
            'mining-manager'      => ['mattfalahe/mining-manager', 'Mining Manager'],
            'structure-manager'   => ['mattfalahe/structure-manager', 'Structure Manager'],
            'buyback-manager'     => ['mattfalahe/buyback-manager', 'Buyback Manager'],
            'seat-discord-pings'  => ['mattfalahe/seat-discord-pings', 'SeAT Broadcast'],
            'blueprint-manager'   => ['mattfalahe/blueprint-manager', 'Blueprint Manager'],
            'ratting-manager'     => ['mattfalahe/ratting-manager', 'Ratting Manager'],
        ];

        $hasApi = class_exists('\\Composer\\InstalledVersions');
        $out = [];
        foreach ($suite as $slug => [$pkg, $label]) {
            if (!$hasApi) {
                $out[$slug] = ['label' => $label, 'package' => $pkg, 'installed' => false, 'detail' => 'cannot detect (Composer runtime API unavailable)'];
                continue;
            }
            $isIn = false;
            $ver = null;
            try {
                $isIn = \Composer\InstalledVersions::isInstalled($pkg);
                $ver = $isIn ? \Composer\InstalledVersions::getPrettyVersion($pkg) : null;
            } catch (\Throwable $e) {
                $isIn = false;
            }
            $out[$slug] = [
                'label'     => $label,
                'package'   => $pkg,
                'installed' => $isIn,
                'detail'    => $isIn ? ('installed' . ($ver ? ' (' . $ver . ')' : '')) : 'not installed (optional)',
            ];
        }
        return $out;
    }

    /** Human-readable form of a stored status slug (e.g. "in_review" -> "In review"). */
    private function humanStatus(?string $status): string
    {
        if ($status === null || $status === '') {
            return '?';
        }
        return ucfirst(str_replace('_', ' ', $status));
    }
}
