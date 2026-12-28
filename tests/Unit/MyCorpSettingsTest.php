<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\Setting;
use HrManager\Services\AltJoinService;
use HrManager\Services\CorpFiguresService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\MembershipChangeService;
use HrManager\Services\MyCorpSettingsService;
use HrManager\Services\VoteValueService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Settings, My Corp. It used to write three fields for each corporation SeAT
 * has a member list for, a hundred of them on a larger server.
 */
class MyCorpSettingsTest extends TestCase
{
    private const OURS = 98000001;
    private const HOSTED = 98000002;
    private const ALSO_HOSTED = 98000003;
    private const STRANGER = 98000009;

    private const DEFAULTS = ['level' => 'fights', 'alt_days' => 30, 'alt_requests' => true];

    private MyCorpSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        Rows::table('hr_manager_settings');
        Rows::table('corporation_infos', [
            ['corporation_id' => self::OURS, 'name' => 'Our Corp'],
            ['corporation_id' => self::HOSTED, 'name' => 'zebra'],
            ['corporation_id' => self::ALSO_HOSTED, 'name' => 'Aardvark'],
            ['corporation_id' => self::STRANGER, 'name' => 'Stranger'],
        ]);
        Container::bind(CorpFiguresService::class, new CorpFiguresService());
        Container::bind(MemberAreaService::class, new class extends MemberAreaService {
            public function __construct()
            {
            }
        });
        $this->looksAfter(self::OURS, self::HOSTED, self::ALSO_HOSTED);
        $this->settings = new MyCorpSettingsService();
    }

    private function looksAfter(int ...$ids): void
    {
        Container::bind(MembershipChangeService::class, new class($ids, [self::OURS, self::STRANGER]) extends MembershipChangeService {
            public function __construct(private array $monitored, private array $used)
            {
            }

            public function monitoredCorporations(): array
            {
                return $this->monitored;
            }

            public function corporationsInUse(): array
            {
                return $this->used;
            }
        });
    }

    private function listed(): array
    {
        return array_keys($this->settings->page()['listed']);
    }

    public function test_nothing_is_listed_until_somebody_sets_it_up(): void
    {
        $page = $this->settings->page();

        $this->assertSame([], $page['listed']);
        $this->assertSame([self::OURS => 'Our Corp'], $page['in_use'], 'a webhook alone is no member list');
        $this->assertSame([self::ALSO_HOSTED => 'Aardvark', self::HOSTED => 'zebra'], $page['others']);
        $this->assertSame(self::DEFAULTS, $this->settings->choices(self::HOSTED));
    }

    public function test_one_that_is_added_is_listed_with_what_was_picked(): void
    {
        $this->settings->save([self::HOSTED => 'all'], [self::HOSTED => '90'], [self::HOSTED => '0'], [(string) self::HOSTED]);

        $this->assertSame([self::HOSTED => ['name' => 'zebra', 'level' => 'all', 'alt_days' => 90, 'alt_requests' => false]], $this->settings->page()['listed']);
        $this->assertSame(self::DEFAULTS, $this->settings->choices(self::OURS));
    }

    /** Else it would be gone again after saving, as if the button did nothing. */
    public function test_one_that_is_added_stays_with_the_defaults_picked_too(): void
    {
        $this->settings->save([self::OURS => 'fights'], [self::OURS => '30'], [self::OURS => '1'], [self::OURS]);

        $this->assertSame([self::OURS], $this->listed());
        $this->assertSame(self::DEFAULTS, $this->settings->choices(self::OURS));
    }

    public function test_back_to_the_defaults_takes_it_off_the_page(): void
    {
        $this->settings->save([self::OURS => 'all', self::HOSTED => 'none'], [], [], [self::OURS, self::HOSTED]);
        $this->settings->save([self::HOSTED => 'none'], [self::HOSTED => '30'], [self::HOSTED => '1'], [], [self::OURS]);

        $this->assertSame([self::HOSTED], $this->listed());
        $this->assertSame(self::DEFAULTS, $this->settings->choices(self::OURS));
        $this->assertSame('none', $this->settings->choices(self::HOSTED)['level']);
        $this->assertCount(3, Rows::all('hr_manager_settings'));
    }

    public function test_taken_off_and_added_again_before_saving_is_kept(): void
    {
        $this->settings->save([self::OURS => 'all'], [], [], [self::OURS]);
        $this->settings->save([self::OURS => 'none'], [], [], [self::OURS], [self::OURS]);

        $this->assertSame('none', $this->settings->choices(self::OURS)['level']);
    }

    /** What was picked in 1.1.0, where only a choice that differed was kept. */
    public function test_one_choice_kept_by_an_older_version_is_enough_to_be_listed(): void
    {
        Setting::setValue(AltJoinService::SETTING_PREFIX . self::HOSTED, 0, 'integer');

        $this->assertSame([self::HOSTED => ['name' => 'zebra', 'level' => 'fights', 'alt_days' => 30, 'alt_requests' => false]], $this->settings->page()['listed']);
    }

    /** A page left open during the update still posts every corporation. */
    public function test_a_form_from_before_the_update_sets_up_only_what_it_changed(): void
    {
        $all = [self::OURS, self::HOSTED, self::ALSO_HOSTED];
        $this->settings->save([self::OURS => 'all'] + array_fill_keys($all, 'fights'), array_fill_keys($all, '30'), array_fill_keys($all, '1'));

        $this->assertSame([self::OURS], $this->listed());
    }

    public function test_only_corporations_hr_looks_after_can_be_added(): void
    {
        $this->settings->save([self::STRANGER => 'all', 'x' => 'all'], [], [], [self::STRANGER, 'x', ['5'], '-1', '1.5']);

        $this->assertSame([], Rows::all('hr_manager_settings'));
    }

    /** SeAT loses a member list with the last director's key. */
    public function test_one_hr_no_longer_looks_after_can_still_be_changed_and_taken_off(): void
    {
        $this->settings->save([self::HOSTED => 'all'], [], [], [self::HOSTED]);
        $this->looksAfter(self::OURS);
        $this->assertSame([self::HOSTED], $this->listed());

        $this->settings->save([self::HOSTED => 'none'], [], []);
        $this->assertSame('none', $this->settings->choices(self::HOSTED)['level']);

        $this->settings->save([], [], [], [], [self::HOSTED]);
        $this->assertSame([], $this->listed());
    }

    public function test_whatever_is_not_one_of_the_choices_is_left_as_it_was(): void
    {
        $this->settings->save([self::OURS => 'all'], [self::OURS => '90'], [self::OURS => '0'], [self::OURS]);
        foreach (['-1', '2.5', '366', 'many', '', ['5'], null] as $wrong) {
            $this->settings->save([self::OURS => 'surprise'], [self::OURS => $wrong], [self::OURS => ['1']]);
            $this->settings->save([self::OURS => ['all']], [self::OURS => $wrong], []);
            $this->assertSame(['level' => 'all', 'alt_days' => 90, 'alt_requests' => false], $this->settings->choices(self::OURS));
        }

        $this->settings->save([], [self::OURS => (string) VoteValueService::ALT_DAYS_TO], []);
        $this->assertSame(365, $this->settings->choices(self::OURS)['alt_days']);
    }

    public function test_every_field_of_a_new_row_has_the_defaults(): void
    {
        $this->assertSame(self::DEFAULTS, ['level' => CorpFiguresService::DEFAULT, 'alt_days' => VoteValueService::ALT_DAYS, 'alt_requests' => AltJoinService::expected(self::OURS)]);
    }
}
