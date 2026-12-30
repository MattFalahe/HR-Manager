<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CorpStintService;
use HrManager\Services\MemberAreaService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * My Corp's tabs: which one a link opens, and the header above them.
 */
class MyCorpTabsTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_page_opens_on_the_overview(): void
    {
        $this->assertSame('overview', MemberAreaService::tab(null, false, true));
    }

    public function test_every_tab_can_be_asked_for(): void
    {
        foreach (MemberAreaService::TABS as $tab) {
            $this->assertSame($tab, MemberAreaService::tab($tab, false, true));
        }
    }

    public function test_a_link_that_only_names_a_year_opens_that_year(): void
    {
        $this->assertSame('year', MemberAreaService::tab(null, true, false));
        $this->assertSame('history', MemberAreaService::tab('history', true, false));
    }

    public function test_the_surveys_tab_needs_a_survey(): void
    {
        $this->assertSame('overview', MemberAreaService::tab('surveys', false, false));
    }

    public function test_the_squads_tab_needs_a_squad(): void
    {
        $this->assertSame('overview', MemberAreaService::tab('squads', false, true, true, false));
        $this->assertSame('surveys', MemberAreaService::tab('surveys', false, true, false, false));
    }

    public function test_the_leave_tab_needs_its_table(): void
    {
        $this->assertSame('overview', MemberAreaService::tab('leave', false, true, true, true, false));
    }

    public function test_the_board_tab_needs_a_post(): void
    {
        $this->assertSame('overview', MemberAreaService::tab('board', false, true, true, true, true, false));
        $this->assertSame('leave', MemberAreaService::tab('leave', false, true, true, true, true, false));
    }

    public function test_an_unknown_tab_opens_the_overview(): void
    {
        $this->assertSame('overview', MemberAreaService::tab('../settings', false, true));
        $this->assertSame('overview', MemberAreaService::tab('', false, true));
    }

    public function test_every_tab_has_a_view_and_a_name(): void
    {
        $root = dirname(__DIR__, 2);
        $words = require $root . '/src/Resources/lang/en/my-corp.php';

        foreach (MemberAreaService::TABS as $tab) {
            $this->assertFileExists($root . "/src/Resources/views/my-corp/tabs/$tab.blade.php");
            $this->assertNotEmpty($words['tab_' . $tab] ?? null, "tab_$tab has no name");
        }
    }

    public function test_the_header_counts_the_whole_account_not_one_character(): void
    {
        Carbon::setTestNow('2026-12-22 00:00:00');
        Container::bind(CorpStintService::class, new CorpStintService());
        Rows::table('refresh_tokens', [
            ['user_id' => 7, 'character_id' => 1, 'deleted_at' => null],
            ['user_id' => 7, 'character_id' => 2, 'deleted_at' => null],
            ['user_id' => 8, 'character_id' => 3, 'deleted_at' => null],
        ]);
        Rows::table('character_corporation_histories', [
            ['character_id' => 1, 'corporation_id' => self::CORP, 'record_id' => 1, 'start_date' => '2026-12-02 00:00:00'],
            ['character_id' => 2, 'corporation_id' => self::OTHER, 'record_id' => 2, 'start_date' => '2026-11-01 00:00:00'],
            ['character_id' => 2, 'corporation_id' => self::CORP, 'record_id' => 3, 'start_date' => '2026-12-12 00:00:00'],
            ['character_id' => 3, 'corporation_id' => self::CORP, 'record_id' => 4, 'start_date' => '2020-01-01 00:00:00'],
        ]);

        $in = (new MemberAreaService())->timeIn(7, self::CORP);

        $this->assertSame('2026-12-02', $in['since']->toDateString());
        $this->assertSame(20, $in['days']);
    }

    public function test_the_header_names_no_date_for_somebody_who_was_never_in(): void
    {
        Container::bind(CorpStintService::class, new CorpStintService());
        Rows::table('refresh_tokens', []);
        Rows::table('character_corporation_histories', []);

        $this->assertSame(['since' => null, 'days' => 0], (new MemberAreaService())->timeIn(7, self::CORP));
    }
}
