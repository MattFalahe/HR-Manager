<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\StandingEntry;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NameSearchService;
use HrManager\Services\StandingsAdminService;
use HrManager\Services\StandingsReferenceService;
use HrManager\Tests\Fake\Http;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * The search on fields that take names, and that what it puts into a field is
 * read back as the one that was picked.
 */
class NameSearchTest extends TestCase
{
    private const ALL = StandingEntry::TYPES;

    protected function setUp(): void
    {
        parent::setUp();

        Rows::table('alliances', [
            ['alliance_id' => 99000001, 'name' => 'Iron Harvest', 'ticker' => 'IRONH'],
            ['alliance_id' => 99000002, 'name' => 'Same Name', 'ticker' => 'SAME'],
        ]);
        Rows::table('corporation_infos', [
            ['corporation_id' => 98000001, 'name' => 'Pig Iron Works', 'ticker' => 'PIGS'],
            ['corporation_id' => 98000002, 'name' => 'Same Name', 'ticker' => 'S4ME'],
        ]);
        Rows::table('character_infos', [
            ['character_id' => 1001, 'name' => 'Iron Ann'],
            ['character_id' => 1002, 'name' => 'Unknown'],
        ]);
        Rows::table('universe_names', [
            ['entity_id' => 1001, 'name' => 'Iron Ann', 'category' => 'character'],
            ['entity_id' => 1003, 'name' => 'Environment Bob', 'category' => 'character'],
            ['entity_id' => 1004, 'name' => '100% Iron', 'category' => 'character'],
            ['entity_id' => 98000009, 'name' => 'Far Away Ironmen', 'category' => 'corporation'],
            ['entity_id' => 34, 'name' => 'Iron Charge L', 'category' => 'inventory_type'],
        ]);
        Rows::table('character_affiliations', [
            ['character_id' => 1001, 'corporation_id' => 98000001],
            ['character_id' => 1003, 'corporation_id' => 98000009],
        ]);
    }

    public function test_part_of_a_name_finds_everybody_who_has_it(): void
    {
        $names = array_column($this->search()->search('iron', self::ALL), 'name');

        // Names that begin with it, then a word that does, then the rest.
        $this->assertSame(['Iron Harvest', 'Iron Ann', 'Far Away Ironmen', 'Pig Iron Works', '100% Iron', 'Environment Bob'], $names);
    }

    public function test_only_what_the_field_takes_is_offered(): void
    {
        $this->assertSame([99000001], array_column($this->search()->search('iron', ['alliance']), 'id'));
        $this->assertSame([1001, 1004, 1003], array_column($this->search()->search('iron', ['character']), 'id'));
    }

    public function test_a_ticker_finds_its_corporation(): void
    {
        $found = $this->search()->search('PIGS', self::ALL);

        $this->assertSame([['Pig Iron Works', 'PIGS']], array_map(fn ($r) => [$r['name'], $r['ticker']], $found));
    }

    public function test_a_character_says_which_corporation_it_is_in(): void
    {
        $found = array_column($this->search()->search('iron', ['character']), 'corporation', 'id');

        $this->assertSame([1001 => 'Pig Iron Works', 1004 => null, 1003 => 'Far Away Ironmen'], $found);
    }

    public function test_a_percent_sign_is_a_character_like_any_other(): void
    {
        $this->assertSame([1004], array_column($this->search()->search('00%', ['character']), 'id'));
        $this->assertSame([], $this->search()->search('i%n', self::ALL));
    }

    public function test_short_and_unknown_names_find_nobody(): void
    {
        $this->assertSame([], $this->search()->search('ir', self::ALL));
        $this->assertSame([], $this->search()->search('nown', ['character']), 'a name SeAT failed to load is not a name');
        $this->assertSame([], $this->search()->search('No Such Pilot', self::ALL));
        $this->assertSame([], Http::$calls, 'the typing never asks EVE');
    }

    public function test_a_name_that_two_of_them_have_goes_in_as_the_id(): void
    {
        $fill = fn (array $types) => array_column($this->search()->search('same', $types), 'fill', 'id');

        $this->assertSame([99000002 => '99000002', 98000002 => '98000002'], $fill(self::ALL));
        $this->assertSame([99000002 => 'Same Name'], $fill(['alliance']), 'a field for alliances cannot mean the corporation');
    }

    public function test_the_whole_name_is_looked_up_in_eve(): void
    {
        Http::$names = [2001 => ['Far Stranger', 'character'], 98000050 => ['Far Stranger', 'corporation']];
        $search = $this->search();

        $found = $search->inEve('far stranger', self::ALL);
        $this->assertSame([98000050 => '98000050', 2001 => '2001'], array_column($found, 'fill', 'id'));
        $this->assertSame([2001 => 'Far Stranger'], array_column($search->inEve('far stranger', ['character']), 'fill', 'id'));
        $this->assertSame([], $search->inEve('far strange', ['character']), 'EVE only knows whole names');

        $asked = count(Http::$calls);
        $search->inEve('Far Stranger', self::ALL);
        $this->assertCount($asked, Http::$calls, 'the same question twice is asked once');
    }

    public function test_eve_not_answering_is_not_the_same_as_nobody(): void
    {
        Http::$down = true;
        $this->assertNull($this->search()->inEve('Far Stranger', self::ALL));

        Http::$down = false;
        Http::$names = [2001 => ['Far Stranger', 'character']];
        $this->assertCount(1, $this->search()->inEve('Far Stranger', self::ALL), 'and is not remembered');
    }

    public function test_a_list_reads_back_as_what_was_picked(): void
    {
        $lists = $this->lists();
        $picked = array_column($this->search()->search('same', self::ALL), 'fill');
        $entries = $lists->identify(implode("\n", $picked))['entities'];
        $this->assertSame([99000002, 98000002], array_column($entries, 'id'));

        // Two of the same name on one list are kept apart, one alone has its name.
        $this->assertSame("99000002\n98000002", $lists->asLines($entries));
        $this->assertSame('Same Name', $lists->asLines([$entries[0]]));
        $this->assertSame([99000002], array_column($lists->identify('Same Name', [$entries[0]])['entities'], 'id'));
    }

    public function test_a_list_for_characters_takes_nobody_else(): void
    {
        Http::$names = [2001 => ['Iron Harvest', 'character'], 99000001 => ['Iron Harvest', 'alliance']];

        $list = $this->lists()->identify("Iron Harvest\niron ann\n98000001\nPig Iron Works", [], ['character']);

        $this->assertSame([2001, 1001], array_column($list['entities'], 'id'));
        $this->assertSame(['98000001 (corporation)', 'Pig Iron Works'], $list['unresolved']);
    }

    public function test_ids_can_still_be_pasted_with_commas(): void
    {
        $list = $this->lists()->identify("1001, 1003\n98000001 99000001\nBane, Inc.");

        $this->assertSame([1001, 1003, 98000001, 99000001], array_column($list['entities'], 'id'));
        $this->assertSame(['Bane, Inc.'], $list['unresolved'], 'a comma can be part of a name');
    }

    public function test_what_is_on_a_list_stays_there_while_eve_is_down(): void
    {
        Http::$down = true;
        $lists = $this->lists();
        $known = $lists->entriesFor([1001, 5005]);

        $this->assertSame("Iron Ann\n5005", $lists->asLines($known));
        $list = $lists->identify($lists->asLines($known), $known, ['character']);
        $this->assertEqualsCanonicalizing([1001, 5005], array_column($list['entities'], 'id'));
        $this->assertSame([], $list['unresolved']);
    }

    public function test_a_stored_name_only_counts_while_eve_is_down(): void
    {
        $names = new NameResolutionService();
        $this->assertSame([], $names->resolveNamesToEntities(['Environment Bob']), 'EVE says nobody has this name any more');

        Http::$down = true;
        $this->assertSame(1003, $names->resolveNamesToEntities(['environment bob'])['environment bob']['id']);
        $this->assertSame([], $names->resolveNamesToEntities(['environment bob'], ['corporation']));
    }

    public function test_only_people_with_such_a_field_can_search(): void
    {
        $may = fn (string ...$has) => NameSearchService::mayUse(new class ($has) {
            public function __construct(private array $has)
            {
            }

            public function can(string $ability): bool
            {
                return in_array($ability, $this->has, true);
            }
        });

        $this->assertFalse($may('hr-manager.member', 'hr-manager.view'));
        $this->assertFalse(NameSearchService::mayUse(null));
        foreach (['recruiter', 'director', 'admin'] as $role) {
            $this->assertTrue($may('hr-manager.' . $role));
        }
    }

    private function search(): NameSearchService
    {
        return new NameSearchService(new NameResolutionService());
    }

    private function lists(): StandingsAdminService
    {
        return new StandingsAdminService(new NameResolutionService(), new StandingsReferenceService());
    }
}
