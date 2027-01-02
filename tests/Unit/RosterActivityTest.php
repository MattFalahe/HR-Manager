<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\AccountCharacterResolver;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\CorpStatusService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\TierService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;
use Carbon\Carbon;

/**
 * The Corp-wide activity panel: how long everybody in the corp has been away.
 *
 * It counted characters, so one player with five parked alts read as five
 * people going quiet, and a corp full of alts always looked half dead.
 */
class RosterActivityTest extends TestCase
{
    private const CORP = 98000001;

    /** @param array<int, ?int> $away character => days since they were on, null when SeAT has no login */
    private function panel(array $away, array $accounts = [], array $mains = [], array $identities = [], array $revoked = []): array
    {
        Rows::table('corporation_members', array_map(fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id], array_keys($away)));
        Rows::table('corporation_member_trackings', array_map(fn (int $id, ?int $days) => [
            'corporation_id' => self::CORP, 'character_id' => $id,
            'logon_date' => $days === null ? null : Carbon::now()->subDays($days)->toDateTimeString(),
        ], array_keys($away), $away));
        Rows::table('refresh_tokens', array_map(fn (int $id, int $user) => [
            'character_id' => $id, 'user_id' => $user, 'deleted_at' => in_array($id, $revoked, true) ? '2026-11-01 00:00:00' : null,
        ], array_keys($accounts), $accounts));
        Rows::table('users', array_map(fn (int $user, int $main) => ['id' => $user, 'main_character_id' => $main], array_keys($mains), $mains));
        Rows::table('hr_manager_character_identity_mappings', array_map(fn (int $id, int $who) => [
            'character_id' => $id, 'player_identity_id' => $who, 'reason' => isset($accounts[$id]) ? 'auto_seat' : 'account_takeover', 'effective_to' => null,
        ], array_keys($identities), $identities));
        // HR's record of a person names the SeAT account it was made from.
        $people = [];
        foreach ($identities as $id => $who) {
            $people[$who] = ['id' => $who, 'seat_user_id' => $accounts[$id] ?? $people[$who]['seat_user_id'] ?? null, 'merged_into_id' => null, 'deleted_at' => null];
        }
        Rows::table('hr_manager_player_identities', array_values($people));

        Container::bind(AccountCharacterResolver::class, new AccountCharacterResolver());
        Container::bind(CorpPresenceService::class, new class extends CorpPresenceService {
            public function __construct() {}

            public function departedIds(int $corporationId, ?array $among = null): array
            {
                return [];
            }
        });
        Container::bind(NameResolutionService::class, new class extends NameResolutionService {
            public function __construct() {}

            public function getCharacterNamesWithFallback(array $characterIds): array
            {
                return array_combine($characterIds, array_map(fn ($id) => 'Pilot ' . $id, $characterIds));
            }
        });
        // Thirty days: at risk from 15, inactive from 30, dead weight from 60.
        Container::bind(TierService::class, new class extends TierService {
            public function __construct() {}

            public function defaultThresholdDays(int $tier): ?int
            {
                return 30;
            }
        });

        $panel = (new CorpStatusService())->getRosterActivity(self::CORP);
        $this->assertTrue($panel['available']);

        return $panel;
    }

    private static function counts(int $active, int $atRisk, int $inactive, int $dead, int $unknown): array
    {
        return ['active' => $active, 'at_risk' => $atRisk, 'inactive' => $inactive, 'dead_weight' => $dead, 'unknown' => $unknown];
    }

    public function test_parked_alts_do_not_make_an_active_player_inactive(): void
    {
        $panel = $this->panel(
            [1001 => 1, 1002 => 90, 1003 => 90, 1004 => 200, 1005 => null],
            array_fill_keys([1001, 1002, 1003, 1004, 1005], 500),
            [500 => 1001]
        );

        $this->assertSame([1, 1, 0], [$panel['total'], $panel['registered'], $panel['unregistered']]);
        $this->assertSame(self::counts(1, 0, 0, 0, 0), $panel['buckets']);
        $this->assertSame([], $panel['flagged']);

        // The dormant-character bar still counts every one of them.
        $this->assertSame(['total' => 5, 'buckets' => self::counts(1, 0, 0, 3, 1)], $panel['characters']);
    }

    public function test_somebody_away_is_one_row_under_their_main(): void
    {
        $panel = $this->panel([1001 => 80, 1002 => 40], [1001 => 500, 1002 => 500], [500 => 1001]);

        $this->assertSame(self::counts(0, 0, 1, 0, 0), $panel['buckets']);
        $this->assertSame(1, $panel['flagged_total']);
        $row = $panel['flagged'][0];
        $this->assertSame([1001, 'Pilot 1001', 2, 40, 'inactive', 500, true], [
            $row['character_id'], $row['name'], $row['characters'], $row['days'], $row['category'], $row['user_id'], $row['registered'],
        ]);
    }

    public function test_a_main_outside_the_corp_does_not_name_the_row(): void
    {
        $panel = $this->panel([1002 => 90, 1003 => 70], [1002 => 500, 1003 => 500], [500 => 1001]);

        $this->assertSame(1003, $panel['flagged'][0]['character_id']);
    }

    public function test_a_character_nobody_can_place_is_its_own_person(): void
    {
        $panel = $this->panel([1001 => 1, 2001 => 20, 2002 => 100], [1001 => 500], [500 => 1001]);

        $this->assertSame([3, 1, 2], [$panel['total'], $panel['registered'], $panel['unregistered']]);
        $this->assertSame(self::counts(1, 1, 0, 1, 0), $panel['buckets']);
        $this->assertSame([2002, 2001], array_column($panel['flagged'], 'character_id'), 'longest away first');
        $this->assertSame([null, null], array_column($panel['flagged'], 'user_id'));
    }

    public function test_an_alt_a_director_linked_belongs_to_the_player_without_a_key(): void
    {
        $panel = $this->panel([1001 => 2, 2001 => 100], [1001 => 500], [500 => 1001], [1001 => 7, 2001 => 7]);

        $this->assertSame([1, 1], [$panel['total'], $panel['registered']]);
        $this->assertSame(self::counts(1, 0, 0, 0, 0), $panel['buckets']);
    }

    public function test_somebody_whose_every_key_is_gone_is_one_person_not_in_seat(): void
    {
        $panel = $this->panel([1001 => 100, 1002 => 70], [1001 => 500, 1002 => 500], [500 => 1001], [], [1001, 1002]);

        $this->assertSame([1, 0, 1], [$panel['total'], $panel['registered'], $panel['unregistered']]);
        $this->assertNull($panel['flagged'][0]['user_id']);
    }
}
