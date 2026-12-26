<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\TokenLossService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;
use Carbon\Carbon;

/**
 * Diagnostics: whether losing an ESI key would do anything here.
 */
class TokenWatchdogCheckTest extends TestCase
{
    /** @return array{0: array, 1: array} the armed line and the last look */
    private function checks(array $settings, ?int $lookedMinutesAgo = 5): array
    {
        $rows = [];
        foreach ($settings as $key => $value) {
            $rows[] = ['key' => 'security_token_loss_' . $key, 'value' => (string) (int) $value === (string) $value || is_bool($value) ? (string) (int) $value : $value, 'type' => is_string($value) ? 'string' : 'integer'];
        }
        if ($lookedMinutesAgo !== null) {
            $rows[] = ['key' => 'security_token_loss_last_scan_at', 'value' => Carbon::now()->subMinutes($lookedMinutesAgo)->toIso8601String(), 'type' => 'string'];
        }
        Rows::table('hr_manager_settings', $rows);

        return (new TokenLossService())->diagnosticChecks();
    }

    public function test_off_is_a_choice_and_not_a_warning(): void
    {
        [$armed, $looked] = $this->checks([]);

        $this->assertSame(['info', 'ok'], [$armed['status'], $looked['status']]);
        $this->assertStringStartsWith('Off.', $armed['message']);
    }

    public function test_it_says_what_it_would_do(): void
    {
        [$armed] = $this->checks(['enabled' => true, 'purge_hours' => 48, 'trigger_mode' => 'coverage', 'coverage_pct' => 50]);
        $this->assertSame('ok', $armed['status']);
        $this->assertStringContainsString('in 48 hours when 50% of the characters', $armed['message']);
        $this->assertStringContainsString('Squads are left alone', $armed['message']);

        [$armed] = $this->checks(['enabled' => true, 'trigger_mode' => 'main', 'squad_drop_enabled' => true, 'squad_drop_hours' => 12, 'squad_drop_director_immediate' => true]);
        $this->assertStringContainsString('in 72 hours when the main character', $armed['message']);
        $this->assertStringContainsString('dropped after 12 hours, a director\'s at once', $armed['message']);
    }

    /** Both read as armed in Settings, and neither does anything. */
    public function test_switched_on_and_doing_nothing_warns(): void
    {
        $this->assertSame('warn', $this->checks(['enabled' => true, 'purge_hours' => 0])[0]['status']);
        $this->assertSame('warn', $this->checks(['squad_drop_enabled' => true])[0]['status']);
    }

    public function test_a_watchdog_that_stopped_looking_warns(): void
    {
        $this->assertSame('warn', $this->checks([], 90)[1]['status']);
        $this->assertSame('warn', $this->checks([], null)[1]['status']);
    }
}
