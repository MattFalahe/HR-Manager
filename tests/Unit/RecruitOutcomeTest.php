<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\HandlerService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Services\RecruitOutcomeService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;
use Illuminate\Support\Facades\DB;

/** What became of the people a recruiter got in. Today is 8 November 2026. */
class RecruitOutcomeTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;
    private const ME = 7;
    private const BOB = 14;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['applications', 'application_handlers', 'corp_members', 'membership_events'] as $table) {
            Rows::table('hr_manager_' . $table, []);
        }
        // Account 1 has 101 and 102, and so on. Only these are in the corp.
        Rows::table('refresh_tokens', array_map(
            fn ($id) => ['user_id' => intdiv($id, 100), 'character_id' => $id, 'deleted_at' => null],
            [101, 102, 201, 301, 401]
        ));
        $this->inCorp([102, 201]);
    }

    private function inCorp(array $characters): void
    {
        Rows::table('character_affiliations', array_map(
            fn ($id) => ['character_id' => $id, 'corporation_id' => in_array($id, $characters, true) ? self::CORP : self::OTHER],
            [101, 102, 201, 301, 401]
        ));
    }

    /** @param array<int> $handlers in the order they joined */
    private function application(int $id, int $character, array $handlers, array $more = []): void
    {
        $rows   = Rows::all('hr_manager_applications');
        $rows[] = $more + [
            'id' => $id, 'character_id' => $character, 'corporation_id' => self::CORP, 'status' => 'accepted',
            'submitted_at' => '2026-08-01 12:00:00', 'decided_at' => '2026-08-05 12:00:00', 'updated_at' => '2026-08-05 12:00:00', 'joined_corp_at' => null,
        ];
        Rows::table('hr_manager_applications', $rows);

        $on = Rows::all('hr_manager_application_handlers');
        foreach ($handlers as $user) {
            $on[] = ['id' => count($on) + 1, 'application_id' => $id, 'user_id' => $user];
        }
        Rows::table('hr_manager_application_handlers', $on);
    }

    private function mine(): array
    {
        $handlers = new class extends HandlerService {
            public function handledBy(int $userId, ?array $corporationIds)
            {
                $mine = array_filter(Rows::all('hr_manager_application_handlers'), fn ($row) => $row['user_id'] === $userId);

                return DB::table('hr_manager_applications')->whereIn('id', array_column($mine, 'application_id'));
            }
        };

        return (new RecruitOutcomeService($handlers, new CorpPresenceService(new PublicCorpLookupService())))->forHandler(self::ME, null);
    }

    private static function sums(array $scope): array
    {
        return [$scope['here'], $scope['left'], $scope['waiting']];
    }

    public function test_somebody_stays_as_long_as_one_of_their_characters_does(): void
    {
        $this->application(1, 101, [self::ME], ['joined_corp_at' => '2026-08-06 12:00:00']);
        $this->assertSame([1, 0, 0], self::sums($this->mine()['main']));

        $this->inCorp([]);
        $this->assertSame([0, 1, 0], self::sums($this->mine()['main']));
    }

    public function test_never_seen_in_the_corp_is_not_the_same_as_having_left(): void
    {
        $this->application(1, 301, [self::ME]);
        $this->application(2, 401, [self::ME]);
        // In and out again before the hourly look put a join date on the application.
        Rows::table('hr_manager_membership_events', [
            ['id' => 1, 'corporation_id' => self::CORP, 'character_id' => 401, 'change_type' => 'joined', 'occurred_at' => '2026-08-06 12:00:00', 'created_at' => '2026-08-06 12:00:00'],
            ['id' => 2, 'corporation_id' => self::CORP, 'character_id' => 401, 'change_type' => 'left', 'occurred_at' => '2026-08-06 13:00:00', 'created_at' => '2026-08-06 13:00:00'],
            // A stint from before they applied says nothing about this one.
            ['id' => 3, 'corporation_id' => self::CORP, 'character_id' => 301, 'change_type' => 'left', 'occurred_at' => '2026-02-01 12:00:00', 'created_at' => '2026-02-01 12:00:00'],
        ]);

        $this->assertSame([0, 1, 1], self::sums($this->mine()['main']));
    }

    public function test_the_main_handler_owns_it_and_the_rest_helped(): void
    {
        $this->application(1, 101, [self::ME, self::BOB]);
        $this->application(2, 201, [self::BOB, self::ME]);
        $this->application(3, 301, [self::BOB]);
        $mine = $this->mine();

        $this->assertSame([1, 0, 0], self::sums($mine['main']));
        $this->assertSame([2, 0, 0], self::sums($mine['all']));
    }

    public function test_accepted_twice_is_still_one_person(): void
    {
        $this->application(1, 101, [self::ME], ['decided_at' => '2026-02-05 12:00:00']);
        $this->application(2, 102, [self::ME], ['decided_at' => '2026-09-05 12:00:00']);
        $main = $this->mine()['main'];

        $this->assertSame([1, 0, 0], self::sums($main));
        $this->assertSame(['2026-09'], array_values(array_map(fn ($m) => $m['month']->format('Y-m'), array_filter($main['months'], fn ($m) => $m['here'] > 0))));
    }

    /** SeAT forgets an account whose owner deleted it. The corp's list does not. */
    public function test_without_an_account_the_member_list_decides(): void
    {
        $this->application(1, 901, [self::ME]);
        $this->application(2, 902, [self::ME], ['joined_corp_at' => '2026-08-06 12:00:00']);
        Rows::table('hr_manager_corp_members', [['id' => 1, 'corporation_id' => self::CORP, 'character_id' => 901, 'first_seen_at' => '2026-08-06 12:00:00']]);

        $this->assertSame([1, 1, 0], self::sums($this->mine()['main']));
    }

    public function test_the_numbers_are_everybody_and_the_chart_twelve_months(): void
    {
        $this->application(1, 201, [self::ME], ['decided_at' => '2025-06-05 12:00:00']);
        $main = $this->mine()['main'];

        $this->assertSame([1, 0, 0], self::sums($main));
        $this->assertCount(12, $main['months']);
        $this->assertSame(0, array_sum(array_column($main['months'], 'here')));
    }

    public function test_nothing_handled_is_nothing_counted(): void
    {
        $this->application(1, 101, [self::BOB]);
        $this->application(2, 201, [self::ME], ['status' => 'rejected']);

        $this->assertSame([0, 0, 0], self::sums($this->mine()['all']));
    }
}
