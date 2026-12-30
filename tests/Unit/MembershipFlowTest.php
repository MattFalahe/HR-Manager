<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\MembershipFlowService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Who joined and who left, by character and by player. Today is 8 November 2026. */
class MembershipFlowTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('hr_manager_corp_members', []);
        Rows::table('hr_manager_membership_events', []);
        // Account 1 has characters 101 to 105, account 2 has 201 and 202.
        Rows::table('refresh_tokens', array_map(
            fn ($id) => ['user_id' => intdiv($id, 100), 'character_id' => $id, 'deleted_at' => $id === 105 ? '2026-10-01 00:00:00' : null],
            [101, 102, 103, 104, 105, 201, 202]
        ));
        $this->inCorp([]);
    }

    private function inCorp(array $characters): void
    {
        Rows::table('character_affiliations', array_map(
            fn ($id) => ['character_id' => $id, 'corporation_id' => in_array($id, $characters, true) ? self::CORP : self::OTHER],
            array_unique(array_merge([101, 102, 103, 104, 105, 201, 202], $characters))
        ));
    }

    /** @param array<int, array> $events [character, what, when, classification, still present, main] oldest first */
    private function events(array $events, int $corp = self::CORP): void
    {
        $rows = Rows::all('hr_manager_membership_events');
        foreach ($events as $e) {
            $rows[] = [
                'id' => count($rows) + 1, 'corporation_id' => $corp, 'character_id' => $e[0], 'change_type' => $e[1],
                'occurred_at' => $e[2], 'created_at' => $e[2], 'classification' => $e[3] ?? null,
                'player_still_present' => $e[4] ?? false, 'main_character_id' => $e[5] ?? null,
            ];
        }
        Rows::table('hr_manager_membership_events', $rows);
    }

    private function flow(): array
    {
        return (new MembershipFlowService(new CorpPresenceService(new PublicCorpLookupService())))->forCorporation(self::CORP);
    }

    public function test_alts_joining_and_leaving_are_characters_but_not_players(): void
    {
        $this->events([
            [101, 'joined', '2026-03-02 10:00:00', 'applied'],
            [102, 'joined', '2026-03-05 10:00:00', 'known_alt'],
            [103, 'joined', '2026-04-05 10:00:00', 'alt_no_request'],
            [103, 'left', '2026-05-05 10:00:00', null, true],
        ]);
        $this->inCorp([101, 102]);
        $flow = $this->flow();

        $this->assertSame(['joined' => 3, 'left' => 1], $flow['characters']);
        $this->assertSame(['joined' => 1, 'left' => 0], $flow['players']);
    }

    /** They are all off the list at once, so none of them is recorded as leaving somebody behind. */
    public function test_five_characters_leaving_together_are_one_player(): void
    {
        $this->events(array_map(fn ($id) => [$id, 'left', '2026-06-20 12:00:0' . ($id % 10)], [101, 102, 103, 104, 105]));
        $flow = $this->flow();

        $this->assertSame(['joined' => 0, 'left' => 5], $flow['characters']);
        $this->assertSame(['joined' => 0, 'left' => 1], $flow['players']);
    }

    public function test_leaving_and_coming_back_counts_both_ways(): void
    {
        $this->events([
            [201, 'left', '2026-07-01 12:00:00'],
            [201, 'joined', '2026-09-01 12:00:00', 'no_application'],
        ]);
        $this->inCorp([201]);
        $flow = $this->flow();

        $this->assertSame(['joined' => 1, 'left' => 1], $flow['players']);
        $busy = array_values(array_filter($flow['months'], fn ($m) => array_sum($m['players']) > 0));
        $this->assertSame(['2026-07', '2026-09'], array_map(fn ($m) => $m['month']->format('Y-m'), $busy));
    }

    /** The main went first and an alt stayed on, which the row says as well. */
    public function test_a_player_leaves_with_their_last_character(): void
    {
        $this->events([
            [201, 'left', '2026-07-01 12:00:00', null, true],
            [202, 'left', '2026-08-01 12:00:00', null, false],
        ]);
        $months = array_column(array_map(fn ($m) => [$m['month']->format('Y-m'), $m['players']['left']], $this->flow()['months']), 1, 0);

        $this->assertSame(0, $months['2026-07']);
        $this->assertSame(1, $months['2026-08']);
    }

    public function test_somebody_without_an_account_is_a_player_of_their_own(): void
    {
        $this->events([
            [901, 'joined', '2026-10-01 12:00:00', 'unregistered'],
            [902, 'joined', '2026-10-01 12:00:00', 'unregistered'],
            // Their account is gone, but not the main they were known under.
            [903, 'left', '2026-10-02 12:00:00', null, true, 905],
            [904, 'left', '2026-10-03 12:00:00', null, false, 905],
        ]);
        $flow = $this->flow();

        $this->assertSame(['joined' => 2, 'left' => 1], $flow['players']);
        $this->assertSame(4, $flow['no_account']);
    }

    public function test_twelve_months_of_this_corp_and_nothing_else(): void
    {
        $this->events([
            [101, 'joined', '2025-11-30 23:59:59', 'applied'],
            [102, 'joined', '2025-12-01 00:00:00', 'applied'],
            [201, 'registered', '2026-02-01 00:00:00'],
        ]);
        $this->events([[201, 'joined', '2026-02-01 00:00:00', 'applied']], self::OTHER);
        $flow = $this->flow();

        $this->assertCount(12, $flow['months']);
        $this->assertSame('2025-12', $flow['months'][0]['month']->format('Y-m'));
        $this->assertSame('2026-11', $flow['months'][11]['month']->format('Y-m'));
        $this->assertSame(['joined' => 1, 'left' => 0], $flow['characters']);
    }

    public function test_months_before_hr_kept_a_list_are_explained(): void
    {
        $service = fn () => new MembershipFlowService(new CorpPresenceService(new PublicCorpLookupService()));
        Rows::table('hr_manager_corp_members', [['id' => 1, 'corporation_id' => self::CORP, 'character_id' => 101, 'first_seen_at' => '2026-07-01 08:00:00']]);

        $this->assertSame('2026-07-01', $this->flow()['since']->toDateString());
        $this->assertSame([self::CORP], $service()->corporations(null));
        $this->assertSame([self::CORP], $service()->corporations([self::CORP, self::OTHER]));
        $this->assertSame([], $service()->corporations([self::OTHER]));
        $this->assertSame([], $service()->corporations([]));
    }

    /** However many people came and went, the page asks the database the same few questions. */
    public function test_it_does_not_ask_once_for_every_person(): void
    {
        $reads = function (int $people): int {
            Rows::table('hr_manager_membership_events', []);
            $this->events(array_map(fn ($n) => [$n, 'joined', '2026-10-01 12:00:00', 'unregistered'], range(1000, 999 + $people)));
            $before = Rows::countReads();
            $this->flow();

            return Rows::countReads() - $before;
        };

        $this->assertSame($reads(3), $reads(300));
    }
}
