<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\PlayerStatus;
use HrManager\Services\PlayerProfileWarmer;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

/** The player page is served from a prepared copy, but the status on it is always the current one. */
class PlayerProfileStatusTest extends TestCase
{
    private const CORP = 98000001;
    private const MEMBER = 14;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('refresh_tokens', [['user_id' => self::MEMBER, 'character_id' => 140, 'deleted_at' => null]]);
        Rows::table('hr_manager_player_status', []);
    }

    private function prepared(?PlayerStatus $status): PlayerProfileWarmer
    {
        $warmer = new PlayerProfileWarmer();
        Cache::put($warmer->bundleKey(self::MEMBER, self::CORP), [
            'summary'      => ['status' => $status, 'total_days_in_corp' => 41],
            'characterIds' => [140],
        ], 300);

        return $warmer;
    }

    private function currently(array $row): void
    {
        Rows::table('hr_manager_player_status', [$row + [
            'id' => 1, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'loa_until' => null, 'purge_scheduled_for' => null,
        ]]);
    }

    public function test_a_status_set_after_the_copy_was_made_shows_at_once(): void
    {
        $warmer = $this->prepared(null);
        $this->currently(['status' => PlayerStatus::STATUS_MARKED_FOR_PURGE]);

        $bundle = $warmer->getBundle(self::MEMBER, self::CORP);

        $this->assertSame(PlayerStatus::STATUS_MARKED_FOR_PURGE, $bundle['summary']['status']->status);
        $this->assertSame(41, $bundle['summary']['total_days_in_corp'], 'the rest still comes from the copy');
    }

    public function test_other_dates_replace_the_ones_in_the_copy(): void
    {
        $warmer = $this->prepared(new PlayerStatus(['status' => PlayerStatus::STATUS_LOA, 'loa_until' => '2026-12-29']));
        $this->currently(['status' => PlayerStatus::STATUS_LOA, 'loa_until' => '2027-01-05']);

        $status = $warmer->getBundle(self::MEMBER, self::CORP)['summary']['status'];

        $this->assertSame('2027-01-05', $status->loa_until->toDateString());
    }

    public function test_a_status_from_another_corporation_is_not_shown(): void
    {
        $warmer = $this->prepared(null);
        $this->currently(['status' => PlayerStatus::STATUS_LOA, 'corporation_id' => 98000002]);

        $this->assertNull($warmer->getBundle(self::MEMBER, self::CORP)['summary']['status']);
    }
}
