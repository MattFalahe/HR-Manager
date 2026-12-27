<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\MemberArchiveService;
use HrManager\Services\MembershipChangeService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Which corps Former Members opens on.
 *
 * Leavers are recorded for every corp SeAT has a member list for. One big corp
 * nobody here runs filled the whole list, so the page opens on the corps HR is
 * used for and the rest are one pick away.
 */
class FormerMemberPickerTest extends TestCase
{
    private const OURS = 144534752;
    private const SECOND = 98000001;
    private const BIG = 917701062;
    private const SMALL = 98785126;
    private const NPC = 1000045;

    protected function setUp(): void
    {
        parent::setUp();

        // The lookups under test read tables and nothing the constructor takes.
        $changes = (new \ReflectionClass(MembershipChangeService::class))->newInstanceWithoutConstructor();
        Container::bind(MembershipChangeService::class, $changes);
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(CorpPresenceService::class, new CorpPresenceService(new PublicCorpLookupService()));

        foreach (['character_infos', 'universe_names', 'users', 'hr_manager_recruitment_landings',
            'hr_manager_webhook_configurations', 'hr_manager_player_status'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('corporation_members', [['corporation_id' => self::BIG, 'character_id' => 1]]);
    }

    private function archive(array $countPerCorp): void
    {
        $rows = [];
        $id   = 90000000;
        foreach ($countPerCorp as $corporationId => $count) {
            for ($i = 0; $i < $count; $i++) {
                $id++;
                $rows[] = [
                    'id' => $id, 'character_id' => $id, 'corporation_id' => $corporationId,
                    'character_name' => 'Pilot ' . $id, 'user_id' => null, 'main_character_id' => null,
                    // Ours left first, so without the filter they come last.
                    'left_at' => $corporationId === self::OURS ? '2026-09-01 12:00:00' : '2026-10-01 12:00:00',
                    'days_in_corp' => 30, 'departure_type' => 'resigned', 'source' => 'recorded',
                    'token_valid_at_departure' => 0, 'was_blacklisted' => 0,
                ];
            }
        }
        Rows::table('hr_manager_member_archives', $rows);
    }

    private function picker(?array $allowed = null, ?string $asked = null): array
    {
        return (new MemberArchiveService())->corporationPicker($allowed, $asked);
    }

    public function test_hr_is_used_for_a_corp_with_a_page_a_webhook_or_a_status_set_by_hand(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS]]);
        Rows::table('hr_manager_webhook_configurations', [
            ['corporation_id' => self::SECOND], ['corporation_id' => self::OURS], ['corporation_id' => null],
        ]);
        Rows::table('hr_manager_player_status', [
            ['corporation_id' => self::SMALL, 'status_set_by' => 4],
            ['corporation_id' => self::BIG, 'status_set_by' => 0],
            ['corporation_id' => self::NPC, 'status_set_by' => 4],
        ]);

        $service = Container::get(MembershipChangeService::class);

        $this->assertEqualsCanonicalizing([self::OURS, self::SECOND, self::SMALL], $service->corporationsInUse());
        // A webhook decides what this page opens on, not who HR follows.
        $this->assertEqualsCanonicalizing([self::OURS, self::BIG, self::SMALL], $service->monitoredCorporations());
    }

    public function test_it_opens_on_the_one_corp_hr_is_used_for(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS]]);
        $this->archive([self::OURS => 2, self::BIG => 3, self::SMALL => 1]);

        $picker = $this->picker();

        $this->assertSame((string) self::OURS, $picker['choice']);
        $this->assertSame([self::OURS], $picker['corporations']);
        $this->assertSame([self::OURS], $picker['used']);
        $this->assertEqualsCanonicalizing([self::BIG, self::SMALL], $picker['others']);
        $this->assertSame(2, $picker['elsewhere']);
        // There is no group of one to pick.
        $this->assertSame((string) self::OURS, $this->picker(null, 'used')['choice']);
    }

    public function test_it_opens_on_all_of_them_when_hr_is_used_for_several(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS], ['corporation_id' => self::SECOND]]);
        $this->archive([self::OURS => 1, self::BIG => 1]);

        $picker = $this->picker();

        $this->assertSame('used', $picker['choice']);
        $this->assertEqualsCanonicalizing([self::OURS, self::SECOND], $picker['corporations']);
        $this->assertSame(1, $picker['elsewhere']);
    }

    public function test_it_opens_on_everything_when_hr_is_used_for_none(): void
    {
        $this->archive([self::BIG => 1]);

        $this->assertSame('all', $this->picker()['choice']);
        $this->assertNull($this->picker()['corporations']);
        $this->assertSame([self::BIG], $this->picker([self::BIG])['corporations']);
    }

    public function test_a_pick_is_kept_and_nonsense_is_not(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS]]);
        $this->archive([self::BIG => 1]);

        $this->assertSame([self::BIG], $this->picker(null, (string) self::BIG)['corporations']);
        $this->assertNull($this->picker(null, 'all')['corporations']);
        $this->assertSame([self::SECOND], $this->picker(null, (string) self::SECOND)['corporations']);
        $this->assertContains(self::SECOND, $this->picker(null, (string) self::SECOND)['others']);
        foreach (['', '0', '-5', 'x', '1 OR 1=1'] as $nonsense) {
            $this->assertSame((string) self::OURS, $this->picker(null, $nonsense)['choice'], $nonsense);
        }
    }

    public function test_a_director_is_only_offered_corps_they_can_see(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS], ['corporation_id' => self::SECOND]]);
        $this->archive([self::OURS => 1, self::SECOND => 1, self::BIG => 1, self::SMALL => 1]);

        $picker = $this->picker([self::SECOND, self::SMALL]);

        $this->assertSame([self::SECOND], $picker['corporations']);
        $this->assertSame([self::SECOND], $picker['used']);
        $this->assertSame([self::SMALL], $picker['others']);
        $this->assertSame([self::SECOND, self::SMALL], $this->picker([self::SECOND, self::SMALL], 'all')['corporations']);

        $nothing = $this->picker([]);
        $this->assertSame([[], [], []], [$nothing['corporations'], $nothing['used'], $nothing['others']]);
    }

    public function test_a_big_corp_does_not_push_our_leavers_off_the_list(): void
    {
        Rows::table('hr_manager_recruitment_landings', [['corporation_id' => self::OURS]]);
        $this->archive([self::OURS => 2, self::BIG => MemberArchiveService::LIST_LIMIT + 1]);
        $service = new MemberArchiveService();
        $ours    = fn (array $list) => array_filter($list['people'], fn (array $p) => $p['corporation_ids'] === [self::OURS]);

        $everybody = $service->formerMembers(null);
        $this->assertCount(MemberArchiveService::LIST_LIMIT, $everybody['people']);
        $this->assertTrue($everybody['cut']);
        $this->assertCount(0, $ours($everybody));

        $opened = $service->formerMembers($this->picker()['corporations']);
        $this->assertCount(2, $opened['people']);
        $this->assertFalse($opened['cut']);
        $this->assertCount(2, $ours($opened));
    }

    public function test_a_list_that_just_fits_is_not_called_cut(): void
    {
        $this->archive([self::BIG => 5]);
        $service = new MemberArchiveService();

        $this->assertFalse($service->formerMembers(null, null, 5)['cut']);
        $this->assertTrue($service->formerMembers(null, null, 4)['cut']);
        $this->assertSame(['people' => [], 'cut' => false], $service->formerMembers([self::SMALL]));
    }
}
