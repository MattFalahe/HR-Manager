<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpAccessService;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Who is a Director in game, on the Access tab.
 *
 * The roles come from the corp's own key, so they are known whatever happened
 * to the Director's. Somebody who holds them and took their key back is the one
 * the page is for.
 */
class CorpAccessTest extends TestCase
{
    private const CORP = 2000;

    /** @param array<int, array{0:int, 1:int, 2:?string}> $characters id => [account, corp, key gone since] */
    private function directors(array $characters, array $holding): array
    {
        $tokens = $affiliations = $names = [];
        foreach ($characters as $id => [$user, $corp, $gone]) {
            $tokens[]       = ['character_id' => $id, 'user_id' => $user, 'deleted_at' => $gone];
            $affiliations[] = ['character_id' => $id, 'corporation_id' => $corp];
            $names[]        = ['character_id' => $id, 'name' => 'Character ' . $id];
        }
        Rows::table('refresh_tokens', $tokens);
        Rows::table('character_affiliations', $affiliations);
        Rows::table('character_infos', $names);
        Rows::table('character_roles', []);
        Rows::table('corporation_roles', array_map(
            fn (int $id) => ['corporation_id' => self::CORP, 'character_id' => $id, 'type' => 'roles', 'role' => 'Director'],
            $holding
        ));

        Container::bind(NameResolutionService::class, new NameResolutionService());
        $accounts = (new CorpPresenceService(new PublicCorpLookupService()))->accountsInCorp(self::CORP);
        $service  = (new \ReflectionClass(CorpAccessService::class))->newInstanceWithoutConstructor();
        $read     = new \ReflectionMethod($service, 'ingameDirectorUsers');
        $read->setAccessible(true);

        return $read->invoke($service, self::CORP, $accounts);
    }

    public function test_a_director_who_took_their_key_back_is_still_named(): void
    {
        $this->assertSame([500 => ['Character 1002'], 501 => ['Character 1003']], $this->directors([
            1001 => [500, self::CORP, '2026-12-24 11:20:48'],
            1002 => [500, self::CORP, '2026-12-24 11:26:39'],
            1003 => [501, self::CORP, null],
        ], [1002, 1003]));
    }

    public function test_a_role_left_over_from_somebody_in_another_corp_names_nobody(): void
    {
        $this->assertSame([], $this->directors([1001 => [500, 3000, null]], [1001, 7777]));
    }
}
