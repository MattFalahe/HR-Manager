<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\CorpPresenceService;
use HrManager\Services\MemberArchiveService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Http;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Former Members shows people, not numbers.
 *
 * Somebody who deleted their character leaves the corp for Doomheim, is in none
 * of SeAT's tables and is a 404 at ESI's character endpoint, so their record was
 * taken without a name and the page showed "Character #2113307893".
 */
class FormerMemberNamesTest extends TestCase
{
    private const CORP = 917701062;
    private const DELETED = 2113307893;
    private const OTHER = 93433919;

    protected function setUp(): void
    {
        parent::setUp();

        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(CorpPresenceService::class, new CorpPresenceService(new PublicCorpLookupService()));
        Rows::table('character_infos', []);
        Rows::table('universe_names', []);
        Rows::table('users', []);
        Http::$names = [self::DELETED => ['Iruene', 'character'], self::OTHER => ['Allysin 3K', 'character']];
    }

    private function record(int $characterId, ?string $name, array $extra = []): array
    {
        return array_merge([
            'id' => $characterId, 'character_id' => $characterId, 'corporation_id' => self::CORP,
            'character_name' => $name, 'user_id' => null, 'main_character_id' => null,
            'left_at' => '2026-10-01 12:00:00', 'days_in_corp' => 30, 'departure_type' => 'resigned',
            'source' => 'recorded', 'token_valid_at_departure' => 0, 'was_blacklisted' => 0,
        ], $extra);
    }

    private function names(?string $search = null, ?array $corps = null): array
    {
        return array_column((new MemberArchiveService())->formerMembers($corps, $search)['people'], 'display_name');
    }

    public function test_a_deleted_character_gets_a_name_when_looked_up_alone(): void
    {
        $this->assertSame('Iruene', (new NameResolutionService())->getCharacterName(self::DELETED));
        $this->assertSame(['https://esi.evetech.net/latest/universe/names/'], Http::$calls);
    }

    public function test_a_record_taken_without_a_name_shows_one_and_stays_as_it_was(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::DELETED, null), $this->record(self::OTHER, 'Unknown')]);

        $this->assertEqualsCanonicalizing(['Iruene', 'Allysin 3K'], $this->names());
        $this->assertSame([null, 'Unknown'], array_column(Rows::all('hr_manager_member_archives'), 'character_name'));
    }

    public function test_everybody_is_asked_for_in_one_request_and_only_once(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::DELETED, null), $this->record(self::OTHER, null)]);

        $this->names();
        $this->names();

        $this->assertCount(1, Http::$calls);
    }

    public function test_a_page_where_everybody_has_a_name_asks_nobody(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::OTHER, 'Allysin 3K')]);

        $this->assertSame(['Allysin 3K'], $this->names());
        $this->assertSame([], Http::$calls);
    }

    public function test_the_name_they_left_with_is_kept(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::OTHER, 'Name At Departure')]);

        $this->assertSame(['Name At Departure'], $this->names());
    }

    public function test_a_search_finds_them_by_name(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::DELETED, null), $this->record(self::OTHER, 'Allysin 3K')]);

        $this->assertSame(['Iruene'], $this->names('irue'));
        $this->assertSame(['Allysin 3K'], $this->names('allysin'));
        $this->assertSame(['Iruene'], $this->names((string) self::DELETED));
        $this->assertSame([], $this->names('nobody by this name'));
    }

    public function test_a_search_never_reaches_a_corp_the_director_cannot_see(): void
    {
        Rows::table('hr_manager_member_archives', [$this->record(self::DELETED, null)]);

        $this->assertSame([], $this->names('Iruene', [98000001]));
        $this->assertSame([], Http::$calls);
    }

    public function test_with_esi_down_the_page_still_opens(): void
    {
        Http::$down = true;
        Rows::table('hr_manager_member_archives', [$this->record(self::DELETED, null), $this->record(self::OTHER, 'Allysin 3K')]);

        $this->assertEqualsCanonicalizing(['Character #' . self::DELETED, 'Allysin 3K'], $this->names());
    }

    /** One person, two characters: the newer record has no name anybody knows. */
    public function test_a_known_name_is_not_replaced_by_a_number(): void
    {
        Http::$names = [];
        Rows::table('hr_manager_member_archives', [
            $this->record(self::OTHER, 'Allysin 3K', ['main_character_id' => self::OTHER, 'left_at' => '2026-10-05 12:00:00']),
            $this->record(self::DELETED, null, ['main_character_id' => self::OTHER, 'left_at' => '2026-10-01 12:00:00']),
        ]);

        $this->assertSame(['Allysin 3K'], $this->names());
    }
}
