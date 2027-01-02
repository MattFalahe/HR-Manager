<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\AccountCharacterResolver;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\DonationScanService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Services\SecurityIssueService;
use HrManager\Services\ShipContractService;
use HrManager\Services\StandingsReferenceService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Security issues, counted by person and not by record. Today is 8 November 2026. */
class SecurityIssueTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['settings', 'member_history_events', 'membership_events', 'watchlist_detections', 'donation_flags', 'ship_flags', 'corp_members'] as $table) {
            Rows::table('hr_manager_' . $table, []);
        }
        // Account 1 has twelve characters, 101 to 112, account 2 one and account 3 has left.
        $tokens = $places = $names = [];
        foreach (range(101, 112) as $id) {
            $tokens[] = ['user_id' => 1, 'character_id' => $id, 'deleted_at' => $id <= 110 ? '2026-10-20 12:00:00' : null];
            $places[] = ['character_id' => $id, 'corporation_id' => self::CORP];
            $names[]  = ['character_id' => $id, 'name' => 'Many ' . $id];
        }
        $tokens[] = ['user_id' => 2, 'character_id' => 201, 'deleted_at' => null];
        $places[] = ['character_id' => 201, 'corporation_id' => self::CORP];
        $names[]  = ['character_id' => 201, 'name' => 'Single'];
        $tokens[] = ['user_id' => 3, 'character_id' => 301, 'deleted_at' => null];
        $places[] = ['character_id' => 301, 'corporation_id' => self::OTHER];
        $names[]  = ['character_id' => 301, 'name' => 'Gone'];
        Rows::table('refresh_tokens', $tokens);
        Rows::table('character_affiliations', $places);
        Rows::table('character_infos', $names);
        Rows::table('users', [
            ['id' => 1, 'name' => 'Many 101', 'main_character_id' => 101],
            ['id' => 2, 'name' => 'Single', 'main_character_id' => 201],
            ['id' => 3, 'name' => 'Gone', 'main_character_id' => 301],
        ]);

        Container::bind(NameResolutionService::class, new class extends NameResolutionService {
            public function getUserNames(array $userIds): array
            {
                return array_column(Rows::all('users'), 'name', 'id');
            }
        });
        Container::bind(AccountCharacterResolver::class, new AccountCharacterResolver());
        // Only their settings are asked for here.
        foreach ([DonationScanService::class, ShipContractService::class] as $service) {
            Container::bind($service, (new \ReflectionClass($service))->newInstanceWithoutConstructor());
        }
    }

    private function issues(): SecurityIssueService
    {
        return new SecurityIssueService(app(NameResolutionService::class), new CorpPresenceService(new PublicCorpLookupService()));
    }

    /** @param array<int, array{0:int, 1:string, 2?:int}> $lost character, when, corp */
    private function keysLost(array $lost): void
    {
        $this->history(array_map(fn ($l) => ['player.token_revoked', $l[0], $l[1], $l[2] ?? self::CORP], $lost));
    }

    private function history(array $events): void
    {
        $rows = Rows::all('hr_manager_member_history_events');
        foreach ($events as [$type, $character, $at, $corp]) {
            $rows[] = [
                'id' => count($rows) + 1, 'event_type' => $type, 'character_id' => $character, 'user_id' => null,
                'corporation_id' => $corp, 'occurred_at' => $at,
                'payload' => '{"amount":-5000000,"recipient_name":"Shady Shop"}',
            ];
        }
        Rows::table('hr_manager_member_history_events', $rows);
    }

    private function transfer(int $character, string $at, string $for, string $tier = 'suspect', float $isk = 1000000, int $with = 9): void
    {
        $rows   = Rows::all('hr_manager_donation_flags');
        $rows[] = [
            'id' => count($rows) + 1, 'character_id' => $character, 'corporation_id' => self::CORP, 'occurred_at' => $at,
            'flagged_for' => $for, 'tier' => $tier, 'counterparty_id' => $with, 'counterparty_name' => 'Bad Guys', 'amount' => $isk,
        ];
        Rows::table('hr_manager_donation_flags', $rows);
    }

    private function corp(?string $kinds = null): array
    {
        return $this->issues()->forCorporation(self::CORP, SecurityIssueService::pick($kinds));
    }

    /** The months with something in them, "2026-10" => how many. */
    private static function busy(array $months): array
    {
        $busy = [];
        foreach ($months as $m) {
            if ($m['total'] > 0) {
                $busy[$m['month']->format('Y-m')] = $m['total'];
            }
        }

        return $busy;
    }

    public function test_ten_keys_taken_back_at_once_are_one_issue(): void
    {
        $this->keysLost(array_map(fn ($id) => [$id, '2026-10-20 1' . ($id % 10) . ':00:00'], range(101, 110)));

        $corp = $this->corp();

        $this->assertSame(1, $corp['total']);
        $this->assertSame(1, $corp['top'][0]['total']);
        $this->assertCount(10, $corp['latest'][0]['characters']);
        $this->assertSame('10', $corp['latest'][0]['what']);
        $this->assertSame(1, $this->issues()->forPlayer(1, null)['total']);
    }

    public function test_isk_between_two_characters_of_one_person_is_no_issue(): void
    {
        $this->transfer(101, '2026-10-20 12:00:00', 'outside', 'suspect', 5e8, 112);
        $this->transfer(112, '2026-10-22 12:00:00', 'standing', 'suspect', 5e8, 101);
        $this->assertSame(0, $this->corp('outside_isk,hostile_isk')['total']);
        $this->assertSame(0, $this->issues()->forPlayer(1, null)['total']);

        $this->transfer(101, '2026-10-24 12:00:00', 'standing', 'suspect', 5e8, 201);
        $this->assertSame(1, $this->corp('outside_isk,hostile_isk')['total']);
    }

    public function test_the_next_day_is_another_one(): void
    {
        $this->keysLost([[101, '2026-10-20 12:00:00'], [102, '2026-10-21 11:59:59'], [103, '2026-10-21 12:00:00']]);

        $this->assertSame(['2026-10' => 2], self::busy($this->corp()['months']));
    }

    /** A day counts from the first of them, so a slow drip does not run together into one. */
    public function test_a_day_is_not_stretched_by_what_follows(): void
    {
        $this->keysLost([[101, '2026-10-20 00:00:00'], [102, '2026-10-20 20:00:00'], [103, '2026-10-21 16:00:00']]);

        $this->assertSame(2, $this->corp()['total']);
    }

    public function test_two_people_are_two_issues_and_so_are_two_kinds(): void
    {
        $this->keysLost([[101, '2026-10-20 12:00:00'], [201, '2026-10-20 12:00:00']]);
        $this->transfer(102, '2026-10-20 12:00:00', 'standing');

        $corp = $this->corp();

        $this->assertSame(3, $corp['total']);
        $this->assertSame(2, $corp['people']);
        $this->assertSame([2, 1], array_column($corp['top'], 'total'));
        $this->assertSame(['key_lost' => 1, 'hostile_isk' => 1], $corp['top'][0]['kinds']);

        $this->transfer(103, '2026-10-20 13:00:00', 'standing', 'suspect', -2500000);
        $this->assertContains('2 transfers, 3.5m ISK, with Bad Guys', array_column($this->corp()['latest'], 'what'));
    }

    public function test_trade_with_outsiders_waits_to_be_asked_for(): void
    {
        $this->transfer(201, '2026-11-02 12:00:00', 'outside');
        $this->transfer(201, '2026-11-02 13:00:00', 'standing', 'neutral');

        $corp = $this->corp();
        $this->assertSame(0, $corp['total']);
        $this->assertSame(1, $corp['counts']['outside_isk']);
        $this->assertSame(0, $corp['counts']['hostile_isk'], 'from before they joined');

        $this->assertSame(1, $this->corp('outside_isk')['total']);
        $this->assertSame(0, $this->corp('none')['total']);

        $player = $this->issues()->forPlayer(2, null);
        $this->assertSame(0, $player['total']);
        $this->assertSame(1, $player['counts']['outside_isk']);
    }

    public function test_every_source_is_read(): void
    {
        $this->history([
            ['watchlist_application_hit', 201, '2026-01-05 12:00:00', self::CORP],
            ['hr.player.blacklist_override', 201, '2026-01-05 15:00:00', self::CORP],
            ['wallet_unusual_recipient', 0, '2026-02-05 12:00:00', self::CORP],
            ['wallet_milestone', 201, '2026-02-05 12:00:00', self::CORP],
            ['player.token_restored', 201, '2026-02-05 12:00:00', self::CORP],
        ]);
        $event = fn (int $id, string $as, string $type = 'joined') => ['id' => $id, 'corporation_id' => self::CORP, 'character_id' => 900 + $id, 'change_type' => $type, 'classification' => $as, 'occurred_at' => '2026-03-05 12:00:00', 'created_at' => '2026-03-05 12:00:00'];
        Rows::table('hr_manager_membership_events', [$event(1, 'no_application'), $event(2, 'unregistered'), $event(3, 'alt_no_request'), $event(4, 'applied'), $event(5, 'no_application', 'left')]);
        Rows::table('hr_manager_watchlist_detections', [
            ['id' => 1, 'character_id' => 201, 'detection_type' => 'joined_managed_corp', 'detected_corporation_id' => self::CORP, 'detected_at' => '2026-04-05 12:00:00'],
            ['id' => 2, 'character_id' => 201, 'detection_type' => 'external_change', 'detected_corporation_id' => self::CORP, 'detected_at' => '2026-05-05 12:00:00'],
        ]);
        Rows::table('hr_manager_ship_flags', [['id' => 1, 'character_id' => 201, 'corporation_id' => self::CORP, 'issued_at' => '2026-06-05 12:00:00', 'ships' => '[{"name":"Revelation","quantity":1}]', 'flagged_for' => 'never', 'state' => 'sold']]);

        $corp = $this->corp();

        $this->assertSame(['2026-01' => 1, '2026-02' => 1, '2026-03' => 1, '2026-04' => 1, '2026-06' => 1], self::busy($corp['months']));
        $this->assertSame(['key_lost' => 0, 'joined' => 1, 'blacklist' => 2, 'hostile_isk' => 0, 'ship' => 1, 'odd_payment' => 1, 'outside_isk' => 0, 'no_account' => 1], $corp['counts']);
        // The payment is the corporation's, so it is in the months but nobody's.
        $this->assertSame(2, $corp['people']);
        $this->assertSame(4, array_sum(array_column($corp['top'], 'total')));
        $this->assertSame([
            'Revelation',
            'in the corporation while on it',
            'joined without a valid one',
            '5m ISK to Shady Shop',
            'applied with a flagged character, accepted in spite of it',
        ], array_column($corp['latest'], 'what'));
        $this->assertNull($corp['latest'][3]['who']);
        $this->assertSame(['joined without one'], array_column($this->corp('no_account')['latest'], 'what'));
    }

    public function test_a_year_and_no_further_for_the_corp_but_all_of_it_for_the_player(): void
    {
        $this->keysLost([[201, '2025-11-30 23:00:00'], [201, '2025-12-01 12:00:00'], [201, '2025-12-05 12:00:00'], [201, '2024-01-05 12:00:00']]);

        // The one on the first belongs to what began the evening before.
        $this->assertSame(['2025-12' => 1], self::busy($this->corp()['months']));

        $player = $this->issues()->forPlayer(2, null);
        $this->assertSame([3, 1], [$player['total'], $player['recent']]);
        $this->assertSame('2025-12-05', $player['last']->format('Y-m-d'));
        $this->assertSame('2024-01-05', end($player['list'])['at']->format('Y-m-d'));
    }

    public function test_other_corps_stay_out_of_it(): void
    {
        $this->keysLost([[201, '2026-10-20 12:00:00', self::OTHER]]);

        $this->assertSame(0, $this->corp()['total']);
        $this->assertSame(0, $this->issues()->forPlayer(2, [self::CORP])['total'], 'nor for somebody who may not see that corp');
        $this->assertSame(1, $this->issues()->forPlayer(2, [self::CORP, self::OTHER])['total']);
        $this->assertSame(0, $this->issues()->forPlayer(2, [])['total']);
    }

    public function test_who_left_is_marked_and_a_key_given_back_too(): void
    {
        $this->keysLost([[301, '2026-10-20 12:00:00'], [101, '2026-10-21 12:00:00']]);

        $corp = $this->corp();

        $this->assertSame([['Many 101', false], ['Gone', true]], array_map(fn ($r) => [$r['name'], $r['left']], $corp['top']));
        $this->assertSame([false, true], array_column($corp['latest'], 'back'));
    }

    public function test_ten_people_at_most_the_most_and_the_newest_first(): void
    {
        $tokens = Rows::all('refresh_tokens');
        foreach (range(11, 23) as $user) {
            $tokens[] = ['user_id' => $user, 'character_id' => $user * 100, 'deleted_at' => null];
        }
        Rows::table('refresh_tokens', $tokens);
        $this->keysLost(array_merge(
            array_map(fn ($user) => [$user * 100, '2026-10-' . $user . ' 12:00:00'], range(11, 23)),
            [[1100, '2026-09-01 12:00:00']]
        ));

        $top = $this->corp()['top'];

        $this->assertCount(10, $top);
        $this->assertSame([11, 23, 22], array_slice(array_column($top, 'user_id'), 0, 3));
    }

    public function test_it_says_what_is_not_being_looked_for(): void
    {
        $watched = $this->corp()['watched'];

        $this->assertTrue($watched['key_lost']);
        $this->assertFalse($watched['hostile_isk']);
        $this->assertFalse($watched['ship']);
        $this->assertFalse($watched['odd_payment']);

        Rows::table('hr_manager_settings', [['id' => 1, 'key' => DonationScanService::SETTING_ENABLED, 'value' => '1', 'type' => 'boolean']]);
        foreach ([[], ['corporation:9' => -10]] as $standings) {
            Container::bind(StandingsReferenceService::class, new class($standings) extends StandingsReferenceService {
                public function __construct(private array $known)
                {
                }

                public function resolvedStandings(): array
                {
                    return $this->known;
                }
            });
            $watched = $this->corp()['watched'];
            $this->assertSame($standings !== [], $watched['hostile_isk'], 'no standings, nobody to find');
            $this->assertFalse($watched['outside_isk'], 'only with the wide setting');
        }
    }

    public function test_months_before_hr_knew_the_corp_are_explained(): void
    {
        Rows::table('hr_manager_corp_members', [
            ['id' => 1, 'corporation_id' => self::CORP, 'character_id' => 201, 'first_seen_at' => '2026-07-09 00:03:11'],
            ['id' => 2, 'corporation_id' => self::CORP, 'character_id' => 101, 'first_seen_at' => '2026-08-09 00:03:11'],
        ]);
        $this->assertSame('2026-07-09', $this->corp()['since']->format('Y-m-d'));

        Rows::table('hr_manager_corp_members', [['id' => 1, 'corporation_id' => self::CORP, 'character_id' => 201, 'first_seen_at' => '2024-07-09 00:03:11']]);
        $this->assertNull($this->corp()['since'], 'long enough ago to need no explaining');
    }

    public function test_the_address_decides_what_is_counted(): void
    {
        $usual = SecurityIssueService::pick(null);

        $this->assertSame(['outside_isk', 'no_account'], array_values(array_diff(SecurityIssueService::KINDS, $usual)));
        $this->assertSame($usual, SecurityIssueService::pick(''));
        $this->assertSame([], SecurityIssueService::pick('none'));
        $this->assertSame(['key_lost', 'ship'], SecurityIssueService::pick('ship,key_lost,<script>'));
    }
}
