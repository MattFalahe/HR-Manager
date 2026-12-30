<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\RecruitmentSsoService;
use HrManager\Services\TokenHealthService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** What My Corp says about a key that works but lacks scopes, and how to fix it. */
class MissingScopesTest extends TestCase
{
    private const CORP = 98000001;
    private const MEMBER = 7;

    protected function setUp(): void
    {
        parent::setUp();
        Container::bind(NameResolutionService::class, new class {
            public function getCharacterNames(array $ids): array
            {
                return array_combine($ids, array_map(fn ($id) => "Pilot $id", $ids));
            }
        });
        Container::bind(TokenHealthService::class, new TokenHealthService());
        Rows::table('users', [['id' => self::MEMBER, 'main_character_id' => 1]]);
        Rows::table('character_affiliations', [
            ['character_id' => 1, 'corporation_id' => self::CORP],
            ['character_id' => 2, 'corporation_id' => self::CORP],
        ]);
        $this->profiles(['Login' => ['publicData', 'mail', 'wallet', 'plugin'], 'Minimum' => ['publicData', 'mail', 'wallet']], 'Login');
        $this->require('Minimum');
    }

    /** @param array<string, array<int,string>> $profiles */
    private function profiles(array $profiles, ?string $default): void
    {
        $list = [];
        foreach ($profiles as $name => $scopes) {
            $list[$name] = (object) ['name' => $name, 'scopes' => $scopes, 'default' => $name === $default];
        }
        Container::bind(RecruitmentSsoService::class, new class($list, $default) {
            public function __construct(private array $list, private ?string $default)
            {
            }

            public function availableProfiles(): array
            {
                return array_values($this->list);
            }

            public function defaultProfile(): ?object
            {
                return $this->list[$this->default ?? ''] ?? null;
            }
        });
    }

    private function require(string $profile): void
    {
        Rows::table('hr_manager_settings', [['id' => 1, 'key' => 'token_required_profile', 'value' => $profile, 'type' => 'string']]);
    }

    /** @return array<int, array> the member's characters by id */
    private function characters(?array $main, ?array $alt, ?string $mainLost = null): array
    {
        Rows::table('refresh_tokens', [
            ['user_id' => self::MEMBER, 'character_id' => 1, 'scopes' => json_encode($main), 'deleted_at' => $mainLost],
            ['user_id' => self::MEMBER, 'character_id' => 2, 'scopes' => json_encode($alt), 'deleted_at' => null],
        ]);

        return array_column((new MemberAreaService())->characters(self::MEMBER, self::CORP), null, 'character_id');
    }

    public function test_a_working_key_names_the_required_scopes_it_lacks(): void
    {
        $c = $this->characters(['publicData', 'mail', 'wallet'], ['publicData', 'wallet']);

        $this->assertSame([], $c[1]['missing'], 'a scope only the login profile has is not required');
        $this->assertSame(['mail'], $c[2]['missing']);
        $this->assertTrue($c[2]['token_ok']);
    }

    public function test_a_lost_key_lacks_everything_so_no_scope_is_named(): void
    {
        $c = $this->characters(['publicData'], ['mail', 'wallet'], '2026-12-01 00:00:00');

        $this->assertFalse($c[1]['token_ok']);
        $this->assertSame([], $c[1]['missing']);
    }

    public function test_nothing_is_missing_where_no_profile_is_required(): void
    {
        foreach (['', 'Gone from SeAT'] as $profile) {
            $this->require($profile);
            $c = $this->characters(['publicData'], null);
            $this->assertSame([[], []], [$c[1]['missing'], $c[2]['missing']], $profile);
        }
    }

    public function test_linking_again_only_helps_while_the_main_has_every_scope(): void
    {
        $all = ['mail', 'wallet'];
        $this->assertTrue(MemberAreaService::relinkBringsScopes($this->characters($all, ['wallet'])));
        $this->assertFalse(MemberAreaService::relinkBringsScopes($this->characters(['wallet'], ['wallet'])));
        $this->assertFalse(MemberAreaService::relinkBringsScopes($this->characters(['wallet'], $all)), 'the main itself');
        $this->assertTrue(MemberAreaService::relinkBringsScopes($this->characters(['wallet'], ['wallet'], '2026-12-01 00:00:00')), 'a lost main asks by the profile');
        $this->assertTrue(MemberAreaService::relinkBringsScopes([]));
    }

    public function test_a_main_outside_the_corporation_still_decides_what_a_link_asks_for(): void
    {
        Rows::table('character_affiliations', [['character_id' => 1, 'corporation_id' => 5], ['character_id' => 2, 'corporation_id' => self::CORP]]);
        $c = $this->characters(['wallet'], ['wallet']);

        $this->assertFalse($c[1]['in_corp']);
        $this->assertFalse(MemberAreaService::relinkBringsScopes($c));
    }

    public function test_seats_own_login_is_used_as_long_as_it_asks_for_every_required_scope(): void
    {
        $health = new TokenHealthService();
        $this->assertNull($health->signInProfile(), 'the smaller profile would take scopes away');

        $this->profiles(['Login' => ['publicData', 'mail'], 'Minimum' => ['mail', 'wallet']], 'Login');
        $this->assertSame('Minimum', $health->signInProfile());

        $this->profiles(['Minimum' => ['mail', 'wallet']], null);
        $this->assertSame('Minimum', $health->signInProfile());

        $this->require('');
        $this->assertNull($health->signInProfile());
    }
}
