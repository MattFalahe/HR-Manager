<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CrossPluginDataService;
use HrManager\Tests\TestCase;

/**
 * The moon box on the player page shows what Mining Manager answers, and stays
 * away when it does not answer or has nothing to tell.
 */
class MoonMiningTest extends TestCase
{
    private const ANSWER = [
        'character_ids' => [7, 9], 'days_back' => 90, 'since' => '2026-09-24', 'moons' => 5, 'refineries' => 6, 'chunks' => 7,
        'mining_days' => 11, 'total_quantity' => 1200000, 'total_isk_value' => 3020000000.0, 'last_mined' => '2026-12-20',
    ];

    private function service(array $reply): CrossPluginDataService
    {
        return new class ($reply) extends CrossPluginDataService {
            public array $asked = [];

            public function __construct(private array $reply) {}

            protected function callPluginBridge(string $plugin, string $capabilityName, array $args): array
            {
                $this->asked[] = [$plugin, $capabilityName, $args];

                return $this->reply;
            }
        };
    }

    public function test_it_asks_once_for_all_their_characters(): void
    {
        $service = $this->service(['available' => true, 'data' => self::ANSWER]);

        $this->assertSame(
            ['window' => 90, 'moons' => 5, 'days' => 11, 'chunks' => 7, 'value' => 3020000000.0, 'last' => '2026-12-20'],
            $service->getMoonMining([9, '7', 9, 0])
        );
        $this->assertSame([['mining-manager', 'mining.getCharacterMoonMining', [[7, 9], 90]]], $service->asked);
    }

    public function test_there_is_no_box_without_an_answer_or_without_moons(): void
    {
        foreach ([
            'no Manager Core'       => ['available' => false, 'reason' => 'manager_core_absent'],
            'an older release'      => ['available' => false, 'reason' => 'capability_not_registered'],
            'Mining Manager failed' => ['available' => true, 'data' => ['days_back' => 90, 'error' => 'unavailable']],
            'nothing came back'     => ['available' => true, 'data' => null],
            'never at a moon'       => ['available' => true, 'data' => ['moons' => 0, 'mining_days' => 0, 'last_mined' => null] + self::ANSWER],
        ] as $case => $reply) {
            $this->assertNull($this->service($reply)->getMoonMining([7]), $case);
        }

        $nobody = $this->service(['available' => true, 'data' => self::ANSWER]);
        $this->assertNull($nobody->getMoonMining([]));
        $this->assertSame([], $nobody->asked);
    }
}
