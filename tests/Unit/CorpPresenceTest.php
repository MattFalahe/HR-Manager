<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Services\TokenLossService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Http;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Who is in a corp once their token is gone.
 *
 * A director reported the purge button answering 404 for members who had taken
 * their token back, and people who had left still counting against the corp. Both
 * came from asking a live token about somebody who no longer had one.
 */
class CorpPresenceTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000002;

    private const MAIN = 1001;
    private const ALT = 1002;
    private const PLAYER = 500;

    private const MEMBERSHIP = '["esi-corporations.read_corporation_membership.v1"]';

    private function presence(): CorpPresenceService
    {
        return new CorpPresenceService(new PublicCorpLookupService());
    }

    /** @param array<int, array{0:int, 1:?string}> $characters id => [corp per SeAT, token deleted_at] */
    private function account(array $characters): void
    {
        $tokens = $affiliations = [];
        foreach ($characters as $id => [$corp, $deletedAt]) {
            $tokens[] = ['character_id' => $id, 'user_id' => self::PLAYER, 'deleted_at' => $deletedAt];
            if ($corp !== null) {
                $affiliations[] = ['character_id' => $id, 'corporation_id' => $corp];
            }
        }
        Rows::table('refresh_tokens', $tokens);
        Rows::table('character_affiliations', $affiliations);
        Rows::table('character_roles', []);
    }

    /** The corp's member list, with or without a Director left to update it. */
    private function roster(array $characterIds, bool $live): void
    {
        Rows::table('corporation_members', array_map(
            fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id],
            $characterIds
        ));
        if ($live) {
            // Joins are flat in the fake, so one row carries all three tables.
            Rows::table('refresh_tokens', array_merge(Rows::all('refresh_tokens'), [[
                'character_id' => 9999, 'user_id' => 900, 'deleted_at' => null,
                'corporation_id' => self::CORP, 'scopes' => self::MEMBERSHIP,
                'scope' => 'roles', 'role' => 'Director',
            ]]));
        }
    }

    private function event(int $id, int $characterId, string $type, string $at): array
    {
        return [
            'id' => $id, 'corporation_id' => self::CORP, 'character_id' => $characterId,
            'change_type' => $type, 'created_at' => $at,
        ];
    }

    private function members(array $firstSeen = []): void
    {
        $rows = [];
        foreach ($firstSeen as $id => $at) {
            $rows[] = ['corporation_id' => self::CORP, 'character_id' => $id, 'first_seen_at' => $at];
        }
        Rows::table('hr_manager_corp_members', $rows);
    }

    // ---- the Players list ---------------------------------------------

    /** Reported on production: a player up for purge was gone from the list with their last key. */
    public function test_somebody_without_a_single_working_key_is_still_listed(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-12-24 11:20:48'], self::ALT => [self::CORP, '2026-12-24 11:26:39'], 1003 => [3000, null]]);

        $this->assertSame([self::PLAYER => [self::MAIN => false, self::ALT => false]], $this->presence()->accountsInCorp(self::CORP));
    }

    public function test_a_key_that_works_is_told_from_one_that_does_not(): void
    {
        $this->account([self::MAIN => [self::CORP, null], self::ALT => [self::CORP, '2026-12-24 11:26:39']]);

        $this->assertSame([self::PLAYER => [self::MAIN => true, self::ALT => false]], $this->presence()->accountsInCorp(self::CORP));
    }

    public function test_whoever_left_is_not_listed_key_or_no_key(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-12-24 11:20:48'], self::ALT => [self::CORP, null]]);
        Rows::table('hr_manager_membership_events', [
            $this->event(1, self::MAIN, 'left', '2026-12-29 10:00:00'),
            $this->event(2, self::ALT, 'left', '2026-12-29 10:00:00'),
        ]);
        $this->members();

        $this->assertSame([], $this->presence()->accountsInCorp(self::CORP));
    }

    public function test_a_member_list_that_still_moves_names_people_seat_places_elsewhere(): void
    {
        $this->account([self::MAIN => [3000, null]]);
        $this->roster([self::MAIN], true);
        $this->assertSame([self::MAIN => true], $this->presence()->accountsInCorp(self::CORP)[self::PLAYER] ?? null);

        $this->account([self::MAIN => [3000, null]]);
        $this->roster([self::MAIN], false);
        $this->assertSame([], $this->presence()->accountsInCorp(self::CORP), 'an old list says nothing');
    }

    // ---- the 404 ------------------------------------------------------

    public function test_a_revoked_token_does_not_take_a_member_out_of_the_corp(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-07 22:00:00']]);

        $this->assertTrue($this->presence()->isInCorp(self::PLAYER, self::CORP));
        $this->assertSame([self::MAIN], $this->presence()->charactersInCorp(self::PLAYER, self::CORP));
    }

    public function test_a_player_in_another_corp_is_not_in_this_one(): void
    {
        $this->account([self::MAIN => [self::ELSEWHERE, null]]);

        $this->assertFalse($this->presence()->isInCorp(self::PLAYER, self::CORP));
        $this->assertSame([self::ELSEWHERE], $this->presence()->corporationsOf(self::PLAYER));
    }

    public function test_the_main_characters_corp_comes_first(): void
    {
        $this->account([self::ALT => [self::ELSEWHERE, null], self::MAIN => [self::CORP, null]]);

        $this->assertSame([self::CORP, self::ELSEWHERE], $this->presence()->corporationsOf(self::PLAYER, self::MAIN));
    }

    // ---- recorded departures ------------------------------------------

    public function test_somebody_recorded_leaving_is_out_whatever_the_list_still_says(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-01 00:00:00']]);
        $this->roster([self::MAIN], false);
        $this->members();
        Rows::table('hr_manager_membership_events', [$this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00')]);

        $this->assertSame([self::MAIN], $this->presence()->departedIds(self::CORP));
        $this->assertFalse($this->presence()->isInCorp(self::PLAYER, self::CORP));
        $this->assertTrue($this->presence()->hasLeft(self::PLAYER, self::CORP));
    }

    public function test_joining_again_cancels_the_departure(): void
    {
        $this->members();
        Rows::table('hr_manager_membership_events', [
            $this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00'),
            $this->event(2, self::MAIN, 'joined', '2026-11-06 10:00:00'),
        ]);

        $this->assertSame([], $this->presence()->departedIds(self::CORP));
    }

    /** Back inside the hour: no second join is logged, only a newer member row. */
    public function test_a_newer_member_row_cancels_it_too_and_an_older_one_does_not(): void
    {
        Rows::table('hr_manager_membership_events', [
            $this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00'),
            $this->event(2, self::ALT, 'left', '2026-11-05 10:00:00'),
        ]);
        $this->members([self::MAIN => '2026-11-05 10:40:00', self::ALT => '2026-01-01 00:00:00']);

        $this->assertSame([self::ALT], $this->presence()->departedIds(self::CORP));
    }

    public function test_coming_back_needs_the_public_record_and_a_departure_it_has_caught_up_with(): void
    {
        $this->members();
        Rows::table('hr_manager_membership_events', [
            $this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00'),
            $this->event(2, self::ALT, 'left', '2026-11-08 11:30:00'),
        ]);
        Http::$affiliations = [self::MAIN => self::CORP, self::ALT => self::CORP];

        $this->assertSame([self::MAIN], $this->presence()->cameBack(self::CORP, [self::MAIN, self::ALT]));
    }

    // ---- finding departures -------------------------------------------

    public function test_the_member_list_is_live_only_with_a_director_token_for_it(): void
    {
        $this->account([self::MAIN => [self::CORP, null]]);
        $this->roster([self::MAIN], false);
        $this->assertFalse($this->presence()->rosterIsLive(self::CORP));

        $this->roster([self::MAIN], true);
        $this->assertTrue($this->presence()->rosterIsLive(self::CORP));
    }

    public function test_the_public_record_finds_who_left_without_any_token(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-01 00:00:00'], self::ALT => [self::CORP, '2026-11-01 00:00:00']]);
        $this->members();
        Http::$affiliations = [self::MAIN => self::ELSEWHERE, self::ALT => self::CORP];

        $this->assertSame(
            [self::MAIN => self::ELSEWHERE],
            $this->presence()->movedOn(self::CORP, [self::MAIN, self::ALT], true)
        );
    }

    public function test_no_answer_means_nobody_is_taken_for_gone(): void
    {
        $this->account([self::MAIN => [self::ELSEWHERE, null]]);
        $this->members();
        Http::$down = true;

        $this->assertSame([], $this->presence()->movedOn(self::CORP, [self::MAIN], true));
    }

    /** Their public record still names the corp they came from. */
    public function test_somebody_seen_for_the_first_time_today_has_not_left(): void
    {
        $this->account([self::MAIN => [self::ELSEWHERE, null]]);
        $this->members([self::MAIN => '2026-11-08 09:00:00']);
        Http::$affiliations = [self::MAIN => self::ELSEWHERE];

        $this->assertSame([], $this->presence()->movedOn(self::CORP, [self::MAIN], true));
    }

    public function test_on_a_live_list_only_those_seat_places_elsewhere_are_asked_about(): void
    {
        $this->account([self::MAIN => [self::CORP, null]]);
        $this->members();

        $this->assertSame([], $this->presence()->movedOn(self::CORP, [self::MAIN], false));
        $this->assertSame([], Http::$calls);
    }

    /** ESI refuses a batch for one id it does not know. */
    public function test_one_bad_id_does_not_hide_the_others(): void
    {
        $this->members();
        $this->account([]);
        $ids = range(2001, 2040);
        foreach ($ids as $id) {
            Http::$affiliations[$id] = self::ELSEWHERE;
        }
        Http::$invalid = [2013];

        $this->assertCount(39, $this->presence()->movedOn(self::CORP, $ids, true));
    }

    // ---- is this player still here ------------------------------------

    private function state(): string
    {
        return $this->presence()->whereabouts(self::PLAYER, self::CORP)['state'];
    }

    public function test_one_character_left_inside_keeps_the_player_in(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-01 00:00:00'], self::ALT => [self::ELSEWHERE, null]]);
        $this->members();
        Http::$affiliations = [self::MAIN => self::CORP, self::ALT => self::ELSEWHERE];

        $this->assertSame('in', $this->state());
    }

    public function test_the_same_player_with_esi_down_is_unknown_not_gone(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-01 00:00:00'], self::ALT => [self::ELSEWHERE, null]]);
        $this->members();
        Http::$down = true;

        $this->assertSame('unknown', $this->state());
    }

    public function test_revoked_and_gone_is_out_with_where_they_went(): void
    {
        $this->account([self::MAIN => [self::CORP, '2026-11-01 00:00:00'], self::ALT => [98000003, null]]);
        $this->roster([self::MAIN], false);
        $this->members();
        Http::$affiliations = [self::MAIN => self::ELSEWHERE, self::ALT => 98000003];

        $this->assertSame(
            ['state' => 'out', 'destination' => self::ELSEWHERE],
            $this->presence()->whereabouts(self::PLAYER, self::CORP)
        );
    }

    public function test_a_live_member_list_settles_it_without_esi(): void
    {
        $this->account([self::MAIN => [self::CORP, null]]);
        $this->members();
        Http::$down = true;

        $this->roster([self::MAIN], true);
        $this->assertSame('in', $this->state());

        $this->roster([7777], true);
        $this->assertSame('out', $this->state());
    }

    // ---- a key taken back after leaving -------------------------------

    private function isFormerMember(int $corporationNow): bool
    {
        Container::bind(CorpPresenceService::class, $this->presence());
        $method = new \ReflectionMethod(TokenLossService::class, 'isFormerMember');
        $method->setAccessible(true);

        return $method->invoke(
            (new \ReflectionClass(TokenLossService::class))->newInstanceWithoutConstructor(),
            self::PLAYER,
            $corporationNow,
            [self::CORP]
        );
    }

    public function test_revoking_after_leaving_is_a_former_members_business(): void
    {
        $this->account([self::MAIN => [self::ELSEWHERE, '2026-11-08 00:00:00']]);
        $this->members();
        Rows::table('hr_manager_membership_events', [$this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00')]);

        $this->assertTrue($this->isFormerMember(self::ELSEWHERE));
    }

    /** Only a recorded departure says so: anyone else still raises the alarm. */
    public function test_somebody_with_no_departure_on_record_is_not(): void
    {
        $this->account([self::MAIN => [self::ELSEWHERE, '2026-11-08 00:00:00']]);
        $this->members();

        $this->assertFalse($this->isFormerMember(self::ELSEWHERE));
    }

    public function test_nor_is_somebody_with_another_character_still_inside(): void
    {
        $this->account([
            self::MAIN => [self::ELSEWHERE, '2026-11-08 00:00:00'],
            self::ALT  => [self::CORP, null],
        ]);
        $this->members();
        Rows::table('hr_manager_membership_events', [$this->event(1, self::MAIN, 'left', '2026-11-05 10:00:00')]);

        $this->assertFalse($this->isFormerMember(self::ELSEWHERE));
    }

    // ---- dates from the public history --------------------------------

    public function test_the_last_stint_is_the_one_dated(): void
    {
        Http::$histories = [self::MAIN => [
            ['corporation_id' => self::ELSEWHERE, 'record_id' => 5, 'start_date' => '2026-11-03T08:00:00Z'],
            ['corporation_id' => self::CORP,      'record_id' => 4, 'start_date' => '2026-05-01T00:00:00Z'],
            ['corporation_id' => 1000045,         'record_id' => 3, 'start_date' => '2025-02-01T00:00:00Z'],
            ['corporation_id' => self::CORP,      'record_id' => 2, 'start_date' => '2025-01-01T00:00:00Z'],
            ['corporation_id' => 1000045,         'record_id' => 1, 'start_date' => '2024-01-01T00:00:00Z'],
        ]];

        $stint = (new PublicCorpLookupService())->lastStint(self::MAIN, self::CORP);

        $this->assertSame('2026-05-01', $stint['joined_at']->toDateString());
        $this->assertSame('2026-11-03', $stint['left_at']->toDateString());
        $this->assertSame(self::ELSEWHERE, $stint['next_corp']);
    }

    public function test_still_in_the_corp_has_no_leaving_date(): void
    {
        Http::$histories = [self::MAIN => [
            ['corporation_id' => self::CORP, 'record_id' => 2, 'start_date' => '2025-01-01T00:00:00Z'],
            ['corporation_id' => 1000045,    'record_id' => 1, 'start_date' => '2024-01-01T00:00:00Z'],
        ]];

        $stint = (new PublicCorpLookupService())->lastStint(self::MAIN, self::CORP);

        $this->assertSame('2025-01-01', $stint['joined_at']->toDateString());
        $this->assertNull($stint['left_at']);
    }

    public function test_an_unreadable_history_dates_nothing(): void
    {
        Http::$down = true;

        $this->assertSame(
            ['joined_at' => null, 'left_at' => null, 'next_corp' => null],
            (new PublicCorpLookupService())->lastStint(self::MAIN, self::CORP)
        );
    }
}
