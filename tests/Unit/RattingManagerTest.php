<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CharacterRoleClassifier;
use HrManager\Services\CrossPluginDataService;
use HrManager\Services\FcActivityService;
use HrManager\Services\HistoryEventService;
use HrManager\Services\PlayerActivityService;
use HrManager\Services\RattingManagerService;
use HrManager\Services\ZkillService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\TestCase;

/**
 * Ratting Manager's figures replace HR's own sums only where Ratting Manager
 * can answer: Manager Core and Ratting Manager installed, its first import
 * done, and the character or corp one it tracks. Everywhere else HR keeps
 * what it did before.
 */
class RattingManagerTest extends TestCase
{
    /** What Ratting Manager answers through the bridge, as callPluginBridge wraps it. */
    private function bridge(?array $characters = null, ?array $ratters = null): CrossPluginDataService
    {
        return new class ($characters, $ratters) extends CrossPluginDataService {
            public array $asked = [];

            public function __construct(private ?array $characters, private ?array $ratters) {}

            public function getRattingManagerCharacters(array $characterIds, ?int $corporationId, int $months = 6): array
            {
                $this->asked[] = $characterIds;

                return $this->characters === null ? ['available' => false, 'reason' => 'capability_not_registered'] : ['available' => true, 'data' => $this->characters];
            }

            public function getRattingManagerCorpRatters(int $corporationId, int $months = 6): array
            {
                return $this->ratters === null ? ['available' => false, 'reason' => 'capability_not_registered'] : ['available' => true, 'data' => $this->ratters];
            }
        };
    }

    private static function figures(float $received, float $corpTax): array
    {
        return ['covered' => true, 'received' => $received, 'corp_tax' => $corpTax, 'ratted' => $received + $corpTax, 'ticks' => 10, 'last_tick' => '2026-11-01 10:00:00'];
    }

    public function test_without_manager_core_nothing_is_answered(): void
    {
        // The real wrapper: Manager Core's bridge class is not loaded here.
        $rm = new RattingManagerService(new CrossPluginDataService());

        $this->assertSame([], $rm->characters([1001, 1002], 98000001));
        $this->assertNull($rm->corpRatters(98000001));
    }

    public function test_only_covered_characters_come_back(): void
    {
        $rm = new RattingManagerService($this->bridge([
            'ready' => true,
            'characters' => [
                1001 => self::figures(500_000_000, 55_000_000),
                1002 => ['covered' => false, 'received' => 0.0, 'corp_tax' => 0.0],
                1003 => ['covered' => true, 'received' => 0.0, 'corp_tax' => 0.0],
            ],
        ]));

        $covered = $rm->characters([1001, 1002, 1003], 98000001);

        $this->assertSame([1001, 1003], array_keys($covered));
        $this->assertSame(500_000_000.0, (float) $covered[1001]['received']);
    }

    public function test_before_the_first_import_nothing_counts(): void
    {
        $rm = new RattingManagerService($this->bridge(
            ['ready' => false, 'characters' => [1001 => self::figures(500_000_000, 55_000_000)]],
            ['ready' => false, 'tracked' => true, 'characters' => [1001 => self::figures(500_000_000, 55_000_000)]]
        ));

        $this->assertSame([], $rm->characters([1001], 98000001));
        $this->assertNull($rm->corpRatters(98000001));
    }

    public function test_an_untracked_corp_has_no_ratters_list(): void
    {
        $untracked = new RattingManagerService($this->bridge(null, ['ready' => true, 'tracked' => false, 'characters' => []]));
        $this->assertNull($untracked->corpRatters(98000002));

        $tracked = new RattingManagerService($this->bridge(null, ['ready' => true, 'tracked' => true, 'characters' => ['1001' => self::figures(1, 0)]]));
        $this->assertSame([1001], array_keys($tracked->corpRatters(98000001)));
    }

    public function test_more_than_a_thousand_characters_are_asked_in_parts(): void
    {
        $bridge = $this->bridge(['ready' => true, 'characters' => []]);
        (new RattingManagerService($bridge))->characters(range(1, 2500), 98000001);

        $this->assertSame([1000, 1000, 500], array_map('count', $bridge->asked));
    }

    public function test_activity_takes_ratting_manager_figures_for_covered_characters(): void
    {
        Container::bind(RattingManagerService::class, new RattingManagerService($this->bridge([
            'ready' => true,
            'characters' => [
                1001 => self::figures(400_000_000, 40_000_000),
                1002 => self::figures(100_000_000, 10_000_000),
                1003 => ['covered' => false],
            ],
        ])));

        $activity = (new PlayerActivityService())->forCharacters([1001, 1002, 1003], 98000001, 6);

        $this->assertTrue($activity['ratting_from_rm']);
        $this->assertSame(500_000_000.0, $activity['bounty_isk']);
        $this->assertSame(50_000_000.0, $activity['ratting_corp_tax_isk']);
        $this->assertTrue($activity['has_data']);
    }

    public function test_activity_without_ratting_manager_is_as_before(): void
    {
        // Nothing bound: app() hands back null, as a missing plugin would leave it.
        $activity = (new PlayerActivityService())->forCharacters([1001], 98000001, 6);

        $this->assertFalse($activity['ratting_from_rm']);
        $this->assertSame(0.0, $activity['bounty_isk']);
        $this->assertSame(0.0, $activity['ratting_corp_tax_isk']);
    }

    public function test_the_ratter_badge_goes_by_what_ratting_manager_counts(): void
    {
        Container::bind(RattingManagerService::class, new RattingManagerService($this->bridge([
            'ready' => true,
            'characters' => [1001 => self::figures(250_000_000, 25_000_000)],
        ])));

        $classifier = new CharacterRoleClassifier(new CrossPluginDataService(), $this->createStub(ZkillService::class), $this->createStub(FcActivityService::class));
        $profile = $classifier->classify(1001, 98000001, 6);
        $ratter = array_values(array_filter($profile['roles'], fn ($r) => $r['key'] === 'ratter'))[0] ?? null;

        $this->assertNotNull($ratter);
        $this->assertStringContainsString('from ratting', $ratter['detail']);
    }

    public function test_a_character_ratting_manager_does_not_cover_gets_no_badge_from_it(): void
    {
        Container::bind(RattingManagerService::class, new RattingManagerService($this->bridge([
            'ready' => true,
            'characters' => [1001 => ['covered' => false, 'received' => 900_000_000.0]],
        ])));

        $classifier = new CharacterRoleClassifier(new CrossPluginDataService(), $this->createStub(ZkillService::class), $this->createStub(FcActivityService::class));
        $keys = array_column($classifier->classify(1001, 98000001, 6)['roles'], 'key');

        $this->assertNotContains('ratter', $keys);
    }

    public function test_events_go_on_the_timeline_under_the_right_character(): void
    {
        $history = new class extends HistoryEventService {
            public array $recorded = [];

            public function record(string $eventType, array $payload, array $context = []): ?\HrManager\Models\MemberHistoryEvent
            {
                $this->recorded[] = [$eventType, $context];

                return null;
            }
        };
        Container::bind(HistoryEventService::class, $history);
        $rm = new RattingManagerService(new CrossPluginDataService());

        $rm->recordGoneQuiet('ratting.gone_quiet', 'ratting-manager', [
            'corporation_id' => 98000001, 'main_id' => 1001, 'character_ids' => [1001, 1002],
            'last_tick' => '2026-10-20 18:00:00', 'ticks' => 400, 'idempotency_key' => 'ratting.gone_quiet:98000001:1001:2026-10-20 18:00:00',
        ]);
        $rm->recordDeparted('ratting.departed', 'ratting-manager', [
            'corporation_id' => 98000001, 'character_id' => 1002, 'main_id' => 1001,
            'left_at' => '2026-11-02 09:30:00', 'left_exact' => true, 'idempotency_key' => 'ratting.departed:98000001:1002:2026-11-02 09:30:00',
        ]);
        $rm->recordGoneQuiet('ratting.gone_quiet', 'ratting-manager', ['corporation_id' => 98000001]);
        $rm->recordDeparted('ratting.departed', 'ratting-manager', ['corporation_id' => 98000001]);

        $this->assertCount(2, $history->recorded);

        [$type, $context] = $history->recorded[0];
        $this->assertSame('ratting.gone_quiet', $type);
        $this->assertSame(1001, $context['character_id']);
        $this->assertSame(98000001, $context['corporation_id']);
        $this->assertSame('ratting-manager', $context['source_plugin']);
        $this->assertSame('ratting.gone_quiet:98000001:1001:2026-10-20 18:00:00', $context['idempotency_key']);
        $this->assertSame(self::NOW, (string) $context['occurred_at']);

        [$type, $context] = $history->recorded[1];
        $this->assertSame('ratting.departed', $type);
        $this->assertSame(1002, $context['character_id']);
        $this->assertSame('2026-11-02 09:30:00', $context['occurred_at']);
    }
}
