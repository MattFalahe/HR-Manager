<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\RecruitmentSsoService;
use HrManager\Services\TokenHealthService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** What members must grant, and what is only worth knowing. */
class TokenProfilesTest extends TestCase
{
    private TokenHealthService $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        Rows::table('hr_manager_settings', [['id' => 1, 'key' => 'token_required_profile', 'value' => 'Minimum', 'type' => 'string']]);
        Container::bind(RecruitmentSsoService::class, new class {
            public function availableProfiles(): array
            {
                return [
                    (object) ['name' => 'Full', 'scopes' => ['publicData', 'mail', 'wallet', 'plugin']],
                    (object) ['name' => 'Minimum', 'scopes' => ['publicData', 'wallet']],
                    (object) ['name' => 'Public', 'scopes' => ['publicData']],
                ];
            }
        });
        $this->tokens = new TokenHealthService();
    }

    public function test_measuring_says_how_many_cover_it_and_what_the_rest_miss_most(): void
    {
        $held = [1 => ['a', 'b', 'c'], 2 => ['a'], 3 => ['a', 'b'], 4 => []];
        $this->assertSame([
            'covered'  => 1,
            'missing'  => [2 => ['b', 'c'], 3 => ['c'], 4 => ['a', 'b', 'c']],
            'by_scope' => ['c' => 3, 'b' => 2, 'a' => 1],
        ], TokenHealthService::measure($held, ['a', 'b', 'c']));
        $this->assertSame(['covered' => 0, 'missing' => [], 'by_scope' => []], TokenHealthService::measure([], ['a']));
    }

    public function test_a_scope_seat_does_not_ship_with_came_from_a_plugin(): void
    {
        $this->assertSame(['plugin'], TokenHealthService::addedTo(['mail', 'wallet'], ['wallet', 'plugin', 'mail', 'plugin']));
        $this->assertSame([], TokenHealthService::addedTo(['mail', 'wallet'], ['mail']));
    }

    public function test_only_profiles_that_say_something_are_tracked(): void
    {
        $this->tokens->saveTracked(['Full', 'Minimum', 'Public', 'Made up', ['Full']]);
        $this->assertSame(['Full', 'Minimum', 'Public'], $this->tokens->trackedProfileNames());
        $this->assertSame(['Full' => ['mail', 'wallet', 'plugin']], $this->tokens->trackedProfiles(), 'not the required one again, nor one that asks for nothing');
        $this->assertSame(['wallet'], $this->tokens->requiredScopes());

        $this->tokens->saveTracked([]);
        $this->assertSame([], $this->tokens->trackedProfiles());
    }

    public function test_a_broken_setting_tracks_nothing(): void
    {
        foreach (['', 'null', '"Full"', '{', '[1, null]'] as $value) {
            Rows::table('hr_manager_settings', [['id' => 1, 'key' => 'token_tracked_profiles', 'value' => $value, 'type' => 'string']]);
            $this->assertSame([], $this->tokens->trackedProfileNames(), $value);
        }
    }
}
