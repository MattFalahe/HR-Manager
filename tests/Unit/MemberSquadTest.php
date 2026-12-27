<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\AuditService;
use HrManager\Services\MemberSquadService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** The squads a corporation shows its members, and where a member stands with each. */
class MemberSquadTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;
    private const MEMBER = 14;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('hr_manager_member_squads', []);
        Rows::table('squads', [
            // By name, as the database would hand them over.
            ['id' => 2, 'name' => 'Capitals', 'type' => 'manual', 'description' => '', 'logo' => 'data:image/png;base64,AAAA'],
            ['id' => 1, 'name' => 'Miners', 'type' => 'manual', 'description' => '<p>We mine.</p><p>Moons&nbsp;&amp; belts</p>', 'logo' => 'https://example.com/tracker.png'],
            ['id' => 3, 'name' => 'Everybody', 'type' => 'auto', 'description' => '', 'logo' => null],
            ['id' => 4, 'name' => 'Counter intel', 'type' => 'hidden', 'description' => '', 'logo' => null],
        ]);
        Rows::table('squad_member', []);
        Rows::table('squad_moderator', [['squad_id' => 2, 'user_id' => 99]]);
        Rows::table('squad_applications', []);
    }

    /** @param array<int, ?bool> $answers what SeAT says about each squad */
    private function service(array $answers = []): MemberSquadService
    {
        return new class($answers) extends MemberSquadService {
            public array $asked = [];

            public function __construct(private array $answers)
            {
            }

            protected function eligible(int $squadId, int $userId): ?bool
            {
                $this->asked[] = $squadId;

                return array_key_exists($squadId, $this->answers) ? $this->answers[$squadId] : true;
            }
        };
    }

    private function pick(int ...$ids): void
    {
        $this->assertNull($this->service()->save(self::CORP, array_fill_keys($ids, ['show' => '1', 'note' => ''])));
    }

    private function states(array $answers = []): array
    {
        return array_column($this->service($answers)->forMember(self::MEMBER, self::CORP), 'state', 'name');
    }

    public function test_only_ticked_manual_squads_are_kept(): void
    {
        $this->assertNull($this->service()->save(self::CORP, [
            1 => ['show' => '1', 'note' => '  Ask Ann first '],
            2 => ['note' => 'Not ticked'],
            3 => ['show' => '1'],
            4 => ['show' => '1'],
            77 => ['show' => '1'],
            'x' => 'nonsense',
        ]));

        $rows = Rows::all('hr_manager_member_squads');
        $this->assertCount(1, $rows);
        $this->assertSame([self::CORP, 1, 'Ask Ann first'], [$rows[0]['corporation_id'], $rows[0]['squad_id'], $rows[0]['note']]);
    }

    public function test_saving_replaces_the_list_of_that_corporation_only(): void
    {
        $this->pick(1, 2);
        $this->service()->save(self::OTHER, [1 => ['show' => '1']]);
        $this->pick(2);

        $this->assertSame(['Capitals'], array_keys($this->states()));
        $this->assertTrue($this->service()->hasAny(self::OTHER));
        $this->assertNull($this->service()->save(self::CORP, []));
        $this->assertFalse($this->service()->hasAny(self::CORP));
        $this->assertTrue($this->service()->hasAny(self::OTHER));
    }

    public function test_an_explanation_that_is_too_long_changes_nothing(): void
    {
        $this->pick(1);
        $this->assertSame('squad_note_long', $this->service()->save(self::CORP, [2 => ['show' => '1', 'note' => str_repeat('x', 501)]]));
        $this->assertSame(['Miners'], array_keys($this->states()));
    }

    public function test_where_a_member_stands(): void
    {
        $this->pick(1, 2);
        $this->assertSame(['Capitals' => 'open', 'Miners' => 'open'], $this->states());
        $this->assertSame(['Capitals' => 'no', 'Miners' => 'unknown'], $this->states([1 => null, 2 => false]));

        Rows::table('squad_member', [['squad_id' => 1, 'user_id' => self::MEMBER], ['squad_id' => 2, 'user_id' => 99]]);
        Rows::table('squad_applications', [['squad_id' => 2, 'user_id' => self::MEMBER, 'created_at' => '2026-12-01 10:00:00']]);
        $service = $this->service();
        [$capitals, $miners] = $service->forMember(self::MEMBER, self::CORP);
        $this->assertSame(['applied', '2026-12-01', true], [$capitals['state'], $capitals['applied_at']->format('Y-m-d'), $capitals['moderated']]);
        $this->assertSame(['in', null, false], [$miners['state'], $miners['applied_at'], $miners['moderated']]);
        $this->assertSame([], $service->asked, 'SeAT is only asked about squads the member could still join');
    }

    public function test_somebody_elses_application_is_not_mine(): void
    {
        $this->pick(2);
        Rows::table('squad_applications', [['squad_id' => 2, 'user_id' => 99, 'created_at' => '2026-12-01 10:00:00']]);
        $this->assertSame(['Capitals' => 'open'], $this->states());
    }

    public function test_what_a_squad_says_about_itself(): void
    {
        $this->service()->save(self::CORP, [1 => ['show' => '1'], 2 => ['show' => '1', 'note' => 'Dread pilots']]);
        [$capitals, $miners] = $this->service()->forMember(self::MEMBER, self::CORP);
        $this->assertSame(['Dread pilots', 'data:image/png;base64,AAAA'], [$capitals['about'], $capitals['logo']]);
        $this->assertSame(['We mine. Moons & belts', null], [$miners['about'], $miners['logo']]);
    }

    /** Somebody can turn a picked squad automatic or hidden in SeAT later. */
    public function test_a_pick_that_stopped_being_manual_disappears(): void
    {
        $this->pick(1);
        Rows::table('squads', [['id' => 1, 'name' => 'Miners', 'type' => 'hidden', 'description' => '', 'logo' => 'x']]);
        $this->assertSame([], $this->states());
        $this->assertFalse($this->service()->hasAny(self::CORP));
        $this->assertSame([], $this->service()->choices(self::CORP));
        $this->assertSame(1, $this->service()->stale());
    }

    public function test_what_a_director_can_choose_from(): void
    {
        $this->service()->save(self::CORP, [2 => ['show' => '1', 'note' => 'Dread pilots']]);
        $this->assertSame([
            ['id' => 2, 'name' => 'Capitals', 'picked' => true, 'note' => 'Dread pilots'],
            ['id' => 1, 'name' => 'Miners', 'picked' => false, 'note' => ''],
        ], $this->service()->choices(self::CORP));
        $this->assertSame(0, $this->service()->stale());
    }

    public function test_the_activity_log_has_words_for_it(): void
    {
        $this->assertArrayHasKey('hr-manager.member-page.squads', AuditService::WRITE_ACTIONS);
        $this->assertArrayHasKey('hr-manager.member-page.message', AuditService::WRITE_ACTIONS);
    }
}
