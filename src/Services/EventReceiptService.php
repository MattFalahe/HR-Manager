<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * What became of the events other plugins sent HR.
 *
 * Manager Core knows what it handed over and whether HR's handler threw. It
 * cannot know that a handler returned without storing anything, which is how a
 * broken one looks from the outside. HR's own tables do, so the two are read
 * side by side: sent, and stored.
 */
class EventReceiptService
{
    private const LOG = 'manager_core_event_log';
    private const SUBSCRIPTIONS = 'manager_core_event_subscriptions';

    /** How far back a failed delivery is still worth a warning. */
    private const FAILURE_DAYS = 7;

    /**
     * Where a handler keeps what it was sent, for the ones that don't put it on
     * the member timeline under the event's own name:
     * table, column and value to look for, where it shows.
     */
    private const KEPT_IN = [
        'member.contribution.stalled'       => ['hr_manager_member_history_events', 'event_type', 'wallet_stalled', 'player History'],
        'member.contribution.milestone'     => ['hr_manager_member_history_events', 'event_type', 'wallet_milestone', 'player History'],
        'member.contribution.drop_detected' => ['hr_manager_member_history_events', 'event_type', 'wallet_contribution_drop', 'player History'],
        'member.tax.compliance_dropped'     => ['hr_manager_member_history_events', 'event_type', 'wallet_compliance_dropped', 'player History'],
        'wallet.unusual_recipient_detected' => ['hr_manager_member_history_events', 'event_type', 'wallet_unusual_recipient', 'Corp Health'],
        'pings.broadcast.sent'              => ['hr_manager_fc_activity', 'kind', 'broadcast', 'FC activity'],
        'pings.formup.scheduled'            => ['hr_manager_fc_activity', 'kind', 'formup', 'FC activity'],
        'structure.alert.*'                 => ['hr_manager_structure_incidents', null, null, 'Structure Health'],
        'buyback.contract.matched'          => ['hr_manager_buyback_activity', 'stage', 'offer', 'Buyback activity'],
        'buyback.contract.flagged'          => ['hr_manager_buyback_activity', 'stage', 'offer', 'Buyback activity'],
        'buyback.contract.completed'        => ['hr_manager_buyback_activity', 'stage', 'completed', 'Buyback activity'],
    ];

    /**
     * One check per subscription.
     *
     * @param array<int, string> $patterns
     * @return array<int, array{label: string, status: string, message: string}>
     */
    public function checks(array $patterns): array
    {
        if (!Schema::hasTable(self::LOG) || !Schema::hasTable(self::SUBSCRIPTIONS)) {
            return [['label' => 'Events received', 'status' => 'info', 'message' => 'Manager Core is not installed, so no other plugin can send HR anything']];
        }

        try {
            $sent = $this->sent();
            $failures = $this->failures();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Reading Manager Core\'s event log failed: ' . $e->getMessage());

            return [['label' => 'Events received', 'status' => 'warn', 'message' => 'Could not read Manager Core\'s event log: ' . $e->getMessage()]];
        }

        $checks = [];
        foreach ($patterns as $pattern) {
            $checks[] = ['label' => $pattern] + $this->check($pattern, $sent, $failures);
        }

        return $checks;
    }

    private function check(string $pattern, array $sent, array $failures): array
    {
        $day = 0;
        $last = null;
        foreach ($sent as $name => $row) {
            if (fnmatch($pattern, $name)) {
                $day += $row['day'];
                $last = max($last, $row['last']);
            }
        }
        $kept = $this->kept($pattern);

        $failed = array_values(array_filter($failures, fn (array $failure) => fnmatch($pattern, $failure['event'])));
        if ($failed !== []) {
            // Once a handler has failed often enough Manager Core skips it for
            // a while, and those entries bury the error that started it.
            $why = array_values(array_diff(array_column($failed, 'error'), ['circuit_open']))[0] ?? 'circuit_open';

            return ['status' => 'warn', 'message' => 'HR missed ' . count($failed) . ' in the last ' . self::FAILURE_DAYS
                . ' days, the latest ' . $this->ago($failed[0]['at']) . '. Last error: ' . match ($why) {
                    'circuit_open'              => 'Manager Core is skipping HR after repeated failures',
                    'capability_not_registered' => 'HR had not registered its handler with Manager Core',
                    default                     => $why,
                }];
        }

        if ($last === null) {
            return ['status' => 'info', 'message' => $kept['last'] === null
                ? 'None sent yet'
                : 'None in Manager Core\'s log. HR last stored one ' . $this->ago($kept['last']) . ' (' . $kept['shown'] . ')'];
        }

        $arrived = 'Last sent ' . $this->ago($last) . ', ' . $day . ' in 24 hours. ';
        if ($kept['last'] !== null) {
            return ['status' => 'ok', 'message' => $arrived . 'HR last stored one ' . $this->ago($kept['last'])
                . ', ' . $kept['day'] . ' in 24 hours (' . $kept['shown'] . ')'];
        }

        // Everything in the log can be older than the subscription, on a
        // server where HR arrived after the plugin that sends them.
        $since = DB::table(self::SUBSCRIPTIONS)
            ->where('subscriber_plugin', 'hr-manager')->where('event_pattern', $pattern)->value('created_at');

        return $since === null || $last <= (string) $since
            ? ['status' => 'info', 'message' => $arrived . 'None since HR started listening']
            : ['status' => 'warn', 'message' => $arrived . 'HR has never stored one. Either none of them named somebody HR could use, or its handler is not working'];
    }

    /** @return array<string, array{day: int, last: string}> by event name */
    private function sent(): array
    {
        $rows = DB::table(self::LOG)->groupBy('event_name')
            ->selectRaw('event_name, MAX(created_at) AS newest')->get();
        $day = DB::table(self::LOG)->where('created_at', '>=', now()->subDay())->groupBy('event_name')
            ->selectRaw('event_name, COUNT(*) AS total')->get()->pluck('total', 'event_name');

        $sent = [];
        foreach ($rows as $row) {
            $sent[$row->event_name] = ['day' => (int) ($day[$row->event_name] ?? 0), 'last' => (string) $row->newest];
        }

        return $sent;
    }

    /**
     * Deliveries HR's own handler failed on, newest first. The log keeps one
     * row per event with an error for each subscriber that failed, so another
     * plugin's failure on the same event is not HR's.
     *
     * @return array<int, array{event: string, at: string, error: string}>
     */
    private function failures(): array
    {
        $rows = DB::table(self::LOG)
            ->whereIn('status', ['failed', 'partial_failure'])
            ->where('created_at', '>=', now()->subDays(self::FAILURE_DAYS))
            ->orderBy('created_at', 'desc')
            ->limit(500)
            ->get(['event_name', 'created_at', 'errors']);

        $failures = [];
        foreach ($rows as $row) {
            foreach (json_decode((string) $row->errors, true) ?: [] as $error) {
                if (($error['subscriber'] ?? null) === 'hr-manager') {
                    $failures[] = [
                        'event' => (string) $row->event_name,
                        'at'    => (string) $row->created_at,
                        'error' => mb_substr((string) ($error['error'] ?? 'no reason given'), 0, 200),
                    ];
                    break;
                }
            }
        }

        return $failures;
    }

    /** @return array{last: ?string, day: int, shown: string} */
    private function kept(string $pattern): array
    {
        [$table, $column, $value, $shown] = self::KEPT_IN[$pattern]
            ?? ['hr_manager_member_history_events', 'event_type', str_replace('*', '%', $pattern), 'player History'];
        if (!Schema::hasTable($table)) {
            return ['last' => null, 'day' => 0, 'shown' => $shown];
        }

        // When HR stored it, not when it happened: a late import would
        // otherwise read as an event HR sat on.
        $query = fn () => $column === null
            ? DB::table($table)
            : DB::table($table)->where($column, str_contains($value, '%') ? 'like' : '=', $value);
        $last = $query()->max('created_at');

        return [
            'last'  => $last === null ? null : (string) $last,
            'day'   => $query()->where('created_at', '>=', now()->subDay())->count(),
            'shown' => $shown,
        ];
    }

    private function ago(string $when): string
    {
        return Carbon::parse($when)->diffForHumans();
    }
}
