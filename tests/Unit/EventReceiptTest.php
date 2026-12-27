<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\EventReceiptService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;
use Carbon\Carbon;

/**
 * Diagnostics: what was sent to HR, and what HR kept of it.
 */
class EventReceiptTest extends TestCase
{
    /** @param array<int, array{0: string, 1: int, 2?: string, 3?: string}> $log newest first: event, hours ago, who failed on it, with what */
    private function manager(array $log, int $listeningForHours = 24 * 60): void
    {
        Rows::table('manager_core_event_log', array_map(fn (array $sent) => [
            'event_name' => $sent[0], 'created_at' => self::ago($sent[1]),
            'status' => isset($sent[2]) ? 'partial_failure' : 'dispatched',
            'errors' => isset($sent[2]) ? json_encode([['subscriber' => $sent[2], 'capability' => 'x', 'error' => $sent[3] ?? 'broken by ' . $sent[2]]]) : null,
        ], $log));
        Rows::table('manager_core_event_subscriptions', array_map(fn (string $pattern) => [
            'subscriber_plugin' => 'hr-manager', 'event_pattern' => $pattern, 'created_at' => self::ago($listeningForHours),
        ], ['mining.*', 'structure.alert.*', 'member.contribution.stalled', 'pings.broadcast.sent']));
        Rows::table('hr_manager_member_history_events', []);
        Rows::table('hr_manager_structure_incidents', []);
        Rows::table('hr_manager_fc_activity', []);
    }

    private static function ago(int $hours): string
    {
        return Carbon::now()->subHours($hours)->toDateTimeString();
    }

    private function says(string $pattern): array
    {
        $check = (new EventReceiptService())->checks([$pattern])[0];
        $this->assertSame($pattern, $check['label']);

        return [$check['status'], $check['message']];
    }

    public function test_without_manager_core_there_is_nothing_to_report(): void
    {
        $checks = (new EventReceiptService())->checks(['mining.*', 'structure.alert.*']);

        $this->assertCount(1, $checks);
        $this->assertSame('info', $checks[0]['status']);
    }

    public function test_it_puts_what_was_sent_beside_what_was_stored(): void
    {
        $this->manager([['mining.tax_paid', 2], ['mining.tax_created', 5], ['mining.tax_paid', 50], ['buyback.contract.completed', 1]]);
        Rows::table('hr_manager_member_history_events', [
            ['event_type' => 'mining.tax_paid', 'created_at' => self::ago(2)],
            ['event_type' => 'mining.tax_paid', 'created_at' => self::ago(50)],
            ['event_type' => 'wallet_stalled', 'created_at' => self::ago(1)],
        ]);

        [$status, $message] = $this->says('mining.*');
        $this->assertSame('ok', $status);
        $this->assertStringContainsString('Last sent 2 hours ago, 2 in 24 hours', $message);
        $this->assertStringContainsString('stored one 2 hours ago, 1 in 24 hours', $message);
    }

    /** HR keeps wallet signals under its own names, and fleets and alerts in their own tables. */
    public function test_events_kept_under_another_name_are_found(): void
    {
        $this->manager([['member.contribution.stalled', 3], ['structure.alert.fuel_critical', 3], ['pings.broadcast.sent', 3]]);
        Rows::table('hr_manager_member_history_events', [['event_type' => 'wallet_stalled', 'created_at' => self::ago(3)]]);
        Rows::table('hr_manager_structure_incidents', [['created_at' => self::ago(3)]]);
        Rows::table('hr_manager_fc_activity', [['kind' => 'formup', 'created_at' => self::ago(3)]]);

        $this->assertSame('ok', $this->says('member.contribution.stalled')[0]);
        $this->assertSame('ok', $this->says('structure.alert.*')[0]);
        $this->assertSame('warn', $this->says('pings.broadcast.sent')[0], 'a formup is not a broadcast');
    }

    public function test_sent_and_never_stored_is_the_one_that_warns(): void
    {
        $this->manager([['mining.tax_paid', 3]]);

        $this->assertSame('warn', $this->says('mining.*')[0]);
        $this->assertSame(['info', 'None sent yet'], $this->says('structure.alert.*'));
    }

    public function test_what_was_sent_before_hr_listened_is_not_held_against_it(): void
    {
        $this->manager([['mining.tax_paid', 100]], 24);

        $this->assertSame('info', $this->says('mining.*')[0]);
    }

    public function test_only_hrs_own_failures_count(): void
    {
        $this->manager([['mining.tax_paid', 3, 'seat-broadcast'], ['structure.alert.destroyed', 4, 'hr-manager'], ['structure.alert.destroyed', 24 * 9, 'hr-manager']]);
        Rows::table('hr_manager_member_history_events', [['event_type' => 'mining.tax_paid', 'created_at' => self::ago(3)]]);
        Rows::table('hr_manager_structure_incidents', [['created_at' => self::ago(1)]]);

        $this->assertSame('ok', $this->says('mining.*')[0]);
        [$status, $message] = $this->says('structure.alert.*');
        $this->assertSame('warn', $status);
        $this->assertStringContainsString('HR missed 1 in the last 7 days', $message);
        $this->assertStringContainsString('broken by hr-manager', $message);
    }

    public function test_the_error_that_started_it_is_shown_and_not_the_skipping(): void
    {
        $this->manager([['mining.tax_paid', 2, 'hr-manager', 'circuit_open'], ['mining.tax_paid', 9, 'hr-manager', 'No such column'], ['structure.alert.destroyed', 2, 'hr-manager', 'circuit_open']]);

        $this->assertStringContainsString('missed 2 in the last 7 days, the latest 2 hours ago. Last error: No such column', $this->says('mining.*')[1]);
        $this->assertStringContainsString('skipping HR after repeated failures', $this->says('structure.alert.*')[1]);
    }

    /** A pattern the provider subscribes to and Diagnostics doesn't list would go unwatched. */
    public function test_diagnostics_lists_every_subscription_hr_makes(): void
    {
        $src = dirname(__DIR__, 2) . '/src/';
        $provider = file_get_contents($src . 'HrManagerServiceProvider.php');
        preg_match_all("/->subscribe\\(\\s*'hr-manager',\\s*'([^']+)'/", $provider, $made);
        preg_match('/OWNED_SUBSCRIPTIONS = \[(.*?)\];/s', file_get_contents($src . 'Http/Controllers/DiagnosticController.php'), $list);
        preg_match_all("/'([^']+)'/", $list[1], $listed);

        $this->assertNotEmpty($made[1]);
        $this->assertEqualsCanonicalizing(array_unique($made[1]), $listed[1]);
    }
}
