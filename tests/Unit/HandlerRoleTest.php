<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\Application;
use HrManager\Models\PlayerIdentity;
use HrManager\Services\ApplicantAccessService;
use HrManager\Services\AuditService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PlayerIdentityResolver;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Http;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * The temporary role a handler gets carries a name for every character.
 *
 * SeAT's edit page for a user prints the name of each character a role is
 * limited to and fails without one, so a role with ids alone took down the page
 * of everybody handling an open application.
 */
class HandlerRoleTest extends TestCase
{
    private const HANDLER = 7;
    private const MAIN = 2115386208;
    private const ALT = 2115386063;
    private const GONE = 2113307893;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('hr_manager_settings', [
            ['key' => ApplicantAccessService::SETTING_ENABLED, 'value' => '1', 'type' => 'boolean', 'corporation_id' => null],
        ]);
        foreach (['hr_manager_recruiter_access_grants', 'roles', 'role_user', 'permissions', 'permission_role', 'universe_names'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('refresh_tokens', [
            ['character_id' => self::MAIN, 'user_id' => 30, 'deleted_at' => null],
            ['character_id' => self::ALT, 'user_id' => 30, 'deleted_at' => null],
        ]);
        Rows::table('character_infos', [
            ['character_id' => self::MAIN, 'name' => 'Digital Plague'],
            ['character_id' => self::ALT, 'name' => "O'Digital Void"],
        ]);
        Http::$names = [];

        Container::bind(AuditService::class, new class {
            public function action(string $action, string $category, array $opts = []): void
            {
            }
        });
    }

    private function service(): ApplicantAccessService
    {
        $noHistory = new class extends PlayerIdentityResolver {
            public function forCharacter(int $characterId): ?PlayerIdentity
            {
                return null;
            }
        };

        return new ApplicantAccessService($noHistory, new NameResolutionService());
    }

    private function role(int $id, string $title, ?string $filters, array $permissions = [1, 2]): void
    {
        Rows::table('roles', array_merge(Rows::all('roles'), [['id' => $id, 'title' => $title]]));
        Rows::table('permission_role', array_merge(Rows::all('permission_role'), array_map(
            fn (int $permission) => ['permission_id' => $permission, 'role_id' => $id, 'not' => 0, 'filters' => $filters],
            $permissions
        )));
    }

    private function filters(int $roleId): array
    {
        return array_values(array_unique(array_column(
            array_filter(Rows::all('permission_role'), fn (array $row) => $row['role_id'] === $roleId),
            'filters'
        )));
    }

    public function test_a_new_handler_role_names_every_character_it_opens(): void
    {
        $this->service()->grant(new Application(['id' => 50, 'character_id' => self::MAIN, 'corporation_id' => 917701062]), self::HANDLER);

        $roles = Rows::all('roles');
        $this->assertSame(['hr-mgr:apply:50'], array_column($roles, 'title'));
        $this->assertCount(count(ApplicantAccessService::DEFAULT_PERMISSIONS), Rows::all('permission_role'));
        $this->assertSame(
            ['{"character":[{"id":2115386208,"text":"Digital Plague"},{"id":2115386063,"text":"O\'Digital Void"}]}'],
            $this->filters($roles[0]['id'])
        );
    }

    public function test_a_character_nobody_can_name_still_gets_a_text(): void
    {
        Rows::table('character_infos', []);

        $this->service()->grant(new Application(['id' => 50, 'character_id' => self::GONE, 'corporation_id' => 917701062]), self::HANDLER);

        $this->assertSame(['{"character":[{"id":2113307893,"text":"#2113307893"}]}'], $this->filters(Rows::all('roles')[0]['id']));
    }

    public function test_an_older_role_gets_the_names_and_opens_the_same_characters(): void
    {
        $this->role(9, 'hr-mgr:apply:8', '{"character":[{"id":2115386208},{"id":2115386063}]}');

        $this->assertSame(1, $this->service()->addMissingNames());
        $this->assertSame(
            ['{"character":[{"id":2115386208,"text":"Digital Plague"},{"id":2115386063,"text":"O\'Digital Void"}]}'],
            $this->filters(9)
        );
        $this->assertCount(2, Rows::all('permission_role'));

        $this->assertSame(0, $this->service()->addMissingNames(), 'the next night there is nothing left to do');
    }

    public function test_only_missing_names_are_written(): void
    {
        $edited = '{"character":[{"id":2115386208,"text":"Kept"},{"id":2115386063}],"corporation":[{"id":917701062,"text":"A corp"}]}';
        $this->role(9, 'hr-mgr:apply:8', $edited);

        $this->assertSame(1, $this->service()->addMissingNames());
        $this->assertSame(
            ['{"character":[{"id":2115386208,"text":"Kept"},{"id":2115386063,"text":"O\'Digital Void"}],"corporation":[{"id":917701062,"text":"A corp"}]}'],
            $this->filters(9)
        );
    }

    public function test_roles_that_are_not_hrs_or_have_no_limit_are_left_alone(): void
    {
        $theirs = '{"character":[{"id":2115386208}]}';
        $this->role(3, 'Recruiters', $theirs);
        $this->role(4, 'hr-mgr:connector:8', null);
        $this->role(5, 'hr-mgr:apply:9', null);
        $before = Rows::all('permission_role');

        $this->assertSame(0, $this->service()->addMissingNames());
        $this->assertSame($before, Rows::all('permission_role'));
    }
}
