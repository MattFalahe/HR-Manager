<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\ClassifierService;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Nobody stays dead weight in a corp they have left.
 *
 * Every run tidies up the corps it goes through, but it finds those by their
 * working keys. Once a corp's last key was gone, whoever was on file for it
 * stayed there.
 */
class ClassificationCleanupTest extends TestCase
{
    private const VISITED = 98000001;
    private const SILENT = 98000002;
    private const ELSEWHERE = 98000003;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('hr_manager_membership_events', []);
        Rows::table('hr_manager_corp_members', []);
        Container::bind(CorpPresenceService::class, new CorpPresenceService(new PublicCorpLookupService()));
    }

    /** @param array<int, array<int, ?int>> $accounts user => [character => corp per SeAT, null when unknown] */
    private function people(array $accounts): void
    {
        $tokens = $places = [];
        foreach ($accounts as $user => $characters) {
            foreach ($characters as $character => $corp) {
                $tokens[] = ['user_id' => $user, 'character_id' => $character, 'deleted_at' => '2026-09-01 12:00:00'];
                if ($corp !== null) {
                    $places[] = ['character_id' => $character, 'corporation_id' => $corp];
                }
            }
        }
        Rows::table('refresh_tokens', $tokens);
        Rows::table('character_affiliations', $places);
    }

    /** @param array<int, array{0:int, 1:int}> $rows user, corp */
    private function onFile(array $rows): void
    {
        Rows::table('hr_manager_player_classifications', array_map(
            fn (int $i) => ['id' => $i + 1, 'user_id' => $rows[$i][0], 'corporation_id' => $rows[$i][1], 'category' => 'dead_weight'],
            array_keys($rows)
        ));
    }

    private function prune(array $visited): int
    {
        return (new \ReflectionClass(ClassifierService::class))->newInstanceWithoutConstructor()->pruneUnvisited($visited);
    }

    private function left(): array
    {
        return array_column(Rows::all('hr_manager_player_classifications'), 'user_id');
    }

    public function test_who_is_elsewhere_goes_and_who_is_still_inside_stays(): void
    {
        $this->people([1 => [11 => self::ELSEWHERE, 12 => self::ELSEWHERE], 2 => [21 => self::ELSEWHERE, 22 => self::SILENT]]);
        $this->onFile([[1, self::SILENT], [2, self::SILENT]]);

        $this->assertSame(1, $this->prune([self::VISITED]));
        $this->assertSame([2], $this->left());
    }

    public function test_who_cannot_be_placed_stays(): void
    {
        $this->people([1 => [11 => self::ELSEWHERE, 12 => null]]);
        $this->onFile([[1, self::SILENT]]);

        $this->assertSame(0, $this->prune([self::VISITED]));
        $this->assertSame([1], $this->left());
    }

    public function test_an_account_with_no_character_left_goes(): void
    {
        $this->people([]);
        $this->onFile([[1, self::SILENT]]);

        $this->assertSame(1, $this->prune([self::VISITED]));
    }

    public function test_a_recorded_leave_counts_before_seat_catches_up(): void
    {
        $this->people([1 => [11 => self::SILENT]]);
        Rows::table('hr_manager_membership_events', [[
            'id' => 1, 'corporation_id' => self::SILENT, 'character_id' => 11, 'change_type' => 'left',
            'occurred_at' => '2026-11-08 10:00:00', 'created_at' => '2026-11-08 10:00:00',
        ]]);
        $this->onFile([[1, self::SILENT]]);

        $this->assertSame(1, $this->prune([self::VISITED]));
    }

    public function test_the_corps_the_run_went_through_are_left_to_it(): void
    {
        $this->people([1 => [11 => self::ELSEWHERE]]);
        $this->onFile([[1, self::VISITED]]);

        $this->assertSame(0, $this->prune([self::VISITED]));
        $this->assertSame(0, $this->prune([]), 'no corps means the keys could not be read');
        $this->assertSame([1], $this->left());
    }
}
