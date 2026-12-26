<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\MemberArchiveService;
use HrManager\Services\MemberStatsService;
use HrManager\Services\SeatMiningService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** What a leaver's record says they paid in and mined. */
class LeaverFiguresTest extends TestCase
{
    private const CORP = 98000001;
    private const LEAVER = 90000011;
    private const THEIR_ALT = 90000012;

    private function figures(bool $miningManager): array
    {
        $cross = new class ($miningManager) extends CrossPluginDataService {
            public function __construct(private bool $miningManager) {}

            public function isPluginAvailable(string $pluginName): bool
            {
                return $this->miningManager;
            }
        };
        Container::bind(CrossPluginDataService::class, $cross);
        Container::bind(SeatMiningService::class, new SeatMiningService(new MemberStatsService()));

        $service = (new \ReflectionClass(MemberArchiveService::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($service, 'contributionForStint');
        $method->setAccessible(true);

        return $method->invoke($service, self::LEAVER, self::CORP, Carbon::parse('2026-03-01'), Carbon::parse('2026-12-01'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $paid = fn (int $to, float $amount, string $date = '2026-06-01 10:00:00') => [
            'character_id' => self::LEAVER, 'second_party_id' => $to, 'ref_type' => 'player_donation', 'amount' => $amount, 'date' => $date,
        ];
        Rows::table('character_wallet_journals', [
            $paid(self::CORP, -25e6),
            $paid(self::THEIR_ALT, -32e9),
            $paid(self::CORP, -7e6, '2026-01-01 10:00:00'),
        ]);
        Rows::table('character_minings', [
            ['character_id' => self::LEAVER, 'date' => '2026-06-02', 'solar_system_id' => 1, 'type_id' => 1230, 'quantity' => 400],
        ]);
    }

    /** ISK moved to an alt is not a contribution. */
    public function test_only_what_went_to_the_corporation_counts(): void
    {
        $this->assertSame(25e6, $this->figures(false)['wallet_contributed']);
    }

    public function test_what_they_mined_comes_from_mining_manager_or_from_seat(): void
    {
        $this->assertSame(400.0, (float) $this->figures(false)['mining_contributed']);

        Rows::table('mining_ledger', [['character_id' => self::LEAVER, 'date' => '2026-06-02', 'quantity' => 450, 'deleted_at' => null]]);
        $this->assertSame(450.0, $this->figures(true)['mining_contributed']);
    }
}
