<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Services\CorpStintService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\SurveyService;
use HrManager\Services\TimelineService;
use HrManager\Services\VoteValueService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\Fake\Schema;
use HrManager\Tests\TestCase;

/**
 * Nobody should be able to bring alts in for a louder voice, and nobody should
 * lose theirs for being new.
 */
class SurveyTimeInCorpTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000002;
    private const ANN = 1;
    private const BOB = 2;

    private object $votes;
    private SurveyService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 12:00:00');

        foreach (['hr_manager_settings', 'hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses',
            'hr_manager_survey_participants', 'hr_manager_timeline', 'character_infos', 'universe_names', 'corporation_member_trackings'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('users', [['id' => self::ANN, 'main_character_id' => 101], ['id' => self::BOB, 'main_character_id' => 201]]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::ANN, 'character_id' => 101], ['user_id' => self::ANN, 'character_id' => 102],
            ['user_id' => self::ANN, 'character_id' => 103], ['user_id' => self::BOB, 'character_id' => 201],
        ]);
        // Ann with an alt from the spring and one from last week. Bob is new.
        $this->history([[101, '2024-01-01'], [102, '2026-04-01'], [103, '2026-12-19'], [201, '2026-12-20']]);
        $this->where([101, 102, 103, 201]);

        Container::bind(TimelineService::class, new TimelineService());
        Container::bind(CorpStintService::class, new CorpStintService());
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new class {
            public function __call(string $method, array $arguments): void
            {
            }
        });
        Container::bind(MemberAreaService::class, new class {
            public function corporationsFor(int $userId): array
            {
                return [98000001 => 'Corp'];
            }
        });
        // Everything but the joins, which the test database cannot do.
        $this->votes = new class extends VoteValueService {
            /** @var array<int, int> account by character in the corp */
            public array $in = [];

            protected function accounts(int $corporationId): array
            {
                $out = [];
                foreach ($this->in as $character => $user) {
                    $out[$user][] = $character;
                }

                return $out;
            }

            public function current(int $corporationId, string $kind, ?int $max = null, ?int $altDays = null, ?Carbon $opened = null): array
            {
                return $this->forCorporation($corporationId, $kind, $max, $altDays, $opened);
            }
        };
        $this->votes->in = [101 => self::ANN, 102 => self::ANN, 103 => self::ANN, 201 => self::BOB];
        Container::bind(VoteValueService::class, $this->votes);
        $this->service = new class extends SurveyService {
            public function rosterSize(int $corporationId): int
            {
                return 2;
            }
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function where(array $characters): void
    {
        Rows::table('character_affiliations', array_map(fn ($id) => ['character_id' => $id, 'corporation_id' => self::CORP], $characters));
    }

    private function history(array $joins): void
    {
        Rows::table('character_corporation_histories', array_map(fn ($join, $id) => [
            'character_id' => $join[0], 'start_date' => $join[1] . ' 08:00:00', 'corporation_id' => $join[2] ?? self::CORP, 'record_id' => $id + 1,
        ], $joins, array_keys($joins)));
    }

    /** Opened now, and answered by both. */
    private function survey(string $kind, bool $anonymous = false): Survey
    {
        $survey = Survey::create([
            'corporation_id' => self::CORP, 'title' => 'Vote', 'status' => Survey::STATUS_DRAFT, 'anonymous' => $anonymous,
            'vote_kind' => $kind, 'opens_at' => null, 'closes_at' => null, 'show_numbers' => false,
        ]);
        $question = SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 0, 'type' => 'single', 'prompt' => 'Move?', 'options' => ['Yes', 'No']]);
        $this->assertNull($this->service->publish($survey, 9));
        $survey = $this->stored($survey);
        $this->assertSame([], $this->service->submit($survey, self::ANN, [$question->id => 'No']));
        $this->assertSame([], $this->service->submit($survey, self::BOB, [$question->id => 'Yes']));

        return $survey;
    }

    private function stored(Survey $survey): Survey
    {
        return Survey::where('id', $survey->id)->first();
    }

    private function values(Survey $survey): array
    {
        return array_column(Rows::all('hr_manager_survey_responses'), 'vote_value', 'user_id');
    }

    public function test_a_main_always_counts_and_an_alt_once_it_was_there_in_time(): void
    {
        $by = Carbon::parse('2026-11-26');
        $joined = [101 => Carbon::parse('2026-12-25'), 102 => Carbon::parse('2026-11-26'), 103 => Carbon::parse('2026-11-27')];

        $this->assertSame([1 => [101, 102]], VoteValueService::counted([1 => [101, 102, 103]], [1 => 101], $joined, $by));
        $this->assertSame([1 => []], VoteValueService::counted([1 => [103, 104]], [1 => 999], $joined, $by), 'one nobody has a date for joined just now');
    }

    public function test_an_alt_brought_in_for_the_survey_adds_nothing(): void
    {
        $survey = $this->survey('characters');
        $this->assertSame(30, $survey->alt_days);
        $this->assertSame([1 => 2.0, 2 => 1.0], $this->votes->current(self::CORP, 'characters', null, 30, $survey->openedAt())['values']);
        $this->assertSame([1, 0], [$this->service->altsTooNew($survey, self::ANN), $this->service->altsTooNew($survey, self::BOB)]);

        // Open for months: she still does not grow into it.
        Carbon::setTestNow('2027-03-01 12:00:00');
        $this->service->close($survey, 9);
        $this->assertEquals([1 => 2.0, 2 => 1.0], $this->values($survey));
    }

    public function test_an_alt_that_leaves_before_it_closes_stops_counting(): void
    {
        $survey = $this->survey('characters');
        unset($this->votes->in[102]);
        $this->where([101, 103, 201]);
        $this->service->close($survey, 9);

        $this->assertEquals([1 => 1.0, 2 => 1.0], $this->values($survey), 'and nobody goes below their own voice');
    }

    /** Six weeks away and back is not six weeks in it. */
    public function test_an_alt_that_left_and_came_back_counts_from_coming_back(): void
    {
        $this->history([[101, '2024-01-01'], [102, '2025-01-01'], [102, '2026-11-01', self::ELSEWHERE], [102, '2026-12-10'], [201, '2024-01-01']]);
        $this->assertSame(1.0, $this->votes->forCorporation(self::CORP, 'characters', null, 30)['values'][self::ANN]);
    }

    public function test_a_survey_keeps_the_days_it_opened_with(): void
    {
        $survey = $this->survey('characters');
        VoteValueService::saveAltDays([self::CORP => '0'], [self::CORP]);
        $this->assertSame(0, VoteValueService::altDays(self::CORP));
        $this->assertSame(30, $this->service->altDays($this->stored($survey)));
        $this->assertSame(0, $this->survey('characters')->alt_days, 'the next one takes the new number');
        $this->assertNull($this->survey('equal')->alt_days);
    }

    public function test_only_a_whole_number_of_days_up_to_a_year_is_kept(): void
    {
        foreach (['-1', '2.5', '366', 'many', '', ['5'], null] as $wrong) {
            VoteValueService::saveAltDays([self::CORP => $wrong], [self::CORP]);
            $this->assertSame(30, VoteValueService::altDays(self::CORP));
        }
        VoteValueService::saveAltDays([self::CORP => '90', self::ELSEWHERE => '90'], [self::CORP]);
        $this->assertSame([90, 30], [VoteValueService::altDays(self::CORP), VoteValueService::altDays(self::ELSEWHERE)]);
    }

    /** One that was open during the update was announced without any such rule. */
    public function test_a_survey_from_before_there_was_a_rule_has_none(): void
    {
        $survey = $this->survey('characters');
        $survey->alt_days = null;
        $survey->save();
        $this->assertNull($this->service->altDays($this->stored($survey)));

        Schema::$missingColumns = ['hr_manager_surveys.alt_days', 'alt_days'];
        $this->assertNull($this->service->altDays($this->stored($survey)));
    }

    public function test_new_is_under_three_months_when_the_survey_opened(): void
    {
        $opened = Carbon::parse('2026-12-26 18:00:00');
        $this->assertTrue(VoteValueService::isNew(Carbon::parse('2026-09-27'), $opened));
        $this->assertFalse(VoteValueService::isNew(Carbon::parse('2026-09-26 23:59:00'), $opened));
        $this->assertSame([2], VoteValueService::newTo([1 => Carbon::parse('2024-01-01'), 2 => Carbon::parse('2026-12-20')], $opened));
    }

    /** With no months behind them they would all sit at the bottom. */
    public function test_being_new_does_not_make_a_voice_smaller(): void
    {
        $accounts = [1 => [101], 2 => [201], 3 => [301]];
        $figures = ['ratting' => [1 => 200, 3 => 1]];

        $this->assertSame([1 => 3.0, 2 => 0.5, 3 => 0.5], VoteValueService::byContribution($accounts, $figures, 3)['values']);
        $this->assertSame([1 => 3.0, 2 => 1.0, 3 => 0.5], VoteValueService::byContribution($accounts, $figures, 3, [2])['values']);
        $this->assertSame(3.0, VoteValueService::byContribution($accounts, $figures, 3, [1])['values'][1], 'and one who already brings in more keeps it');
    }

    public function test_named_results_say_who_is_new_and_keep_saying_it(): void
    {
        $survey = $this->survey('equal');
        $new = fn () => array_values($this->service->results($this->stored($survey))['newcomers']);
        $this->assertSame([false, true], $new());

        $this->service->close($survey, 9);
        $this->assertSame(['2024-01-01', '2026-12-20'], array_map(fn ($date) => substr((string) $date, 0, 10), array_column(Rows::all('hr_manager_survey_responses'), 'member_since')));
        Carbon::setTestNow('2028-01-01 12:00:00');
        $this->history([[101, '2024-01-01'], [201, '2024-01-01']]);
        $this->assertSame([false, true], $new());
        $this->assertSame(['New member', 'no', 'yes'], array_column($this->service->csvRows($this->stored($survey)), 2));
    }

    /** Somebody who once was in it knows the corporation. */
    public function test_coming_back_is_not_being_new(): void
    {
        $this->history([[101, '2024-01-01'], [201, '2023-01-01'], [201, '2025-01-01', self::ELSEWHERE], [201, '2026-12-20']]);
        $this->assertSame([false, false], array_values($this->service->results($this->survey('equal'))['newcomers']));
    }

    /** A join date beside an answer is as good as a name. */
    public function test_an_anonymous_answer_never_gets_a_join_date(): void
    {
        $survey = $this->survey('characters', true);
        $this->assertSame([], $this->service->results($survey)['newcomers']);
        $this->service->close($survey, 9);

        $this->assertSame([], $this->service->results($this->stored($survey))['newcomers']);
        $this->assertNotContains('New member', $this->service->csvRows($this->stored($survey))[0]);
        foreach (Rows::all('hr_manager_survey_responses') as $row) {
            $this->assertNull($row['member_since'] ?? null);
        }
    }
}
