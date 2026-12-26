<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\SurveyService;
use HrManager\Services\TimelineService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\Fake\Schema;
use HrManager\Tests\TestCase;

/**
 * Answers from people who leave before a survey closes.
 *
 * Anonymous ones are deleted at closing, together with the link that made that
 * possible. Named ones stay readable but are counted nowhere.
 */
class SurveyLeaversTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000002;
    private const ANN = 1;
    private const BOB = 2;
    private const CAT = 3;

    private SurveyService $service;
    private object $sent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 12:00:00');

        foreach (['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses',
            'hr_manager_survey_participants', 'hr_manager_timeline', 'character_infos', 'universe_names'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('users', [
            ['id' => self::ANN, 'main_character_id' => 101],
            ['id' => self::BOB, 'main_character_id' => 201],
            ['id' => self::CAT, 'main_character_id' => 301],
        ]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::ANN, 'character_id' => 101],
            ['user_id' => self::BOB, 'character_id' => 201],
            ['user_id' => self::BOB, 'character_id' => 202],
            ['user_id' => self::CAT, 'character_id' => 301],
        ]);
        $this->corps([101 => self::CORP, 201 => self::CORP, 202 => self::CORP, 301 => self::CORP]);

        $this->sent = new class {
            public array $closed = [];

            public function notifySurveyClosed(Survey $survey, int $responses, int $roster): void
            {
                $this->closed[] = $responses;
            }
        };
        Container::bind(TimelineService::class, new TimelineService());
        Container::bind(NotificationService::class, $this->sent);
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(MemberAreaService::class, new class {
            public function corporationsFor(int $userId): array
            {
                return [98000001 => 'Corp'];
            }
        });
        // rosterSize() is a join, which these fakes do not run.
        $this->service = new class extends SurveyService {
            public function rosterSize(int $corporationId): int
            {
                return 3;
            }
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Where every character is now, by id. */
    private function corps(array $corps): void
    {
        $rows = [];
        foreach ($corps as $character => $corp) {
            $rows[] = ['character_id' => $character, 'corporation_id' => $corp];
        }
        Rows::table('character_affiliations', $rows);
    }

    /** An open survey that Ann, Bob and Cat have all answered. */
    private function answered(bool $anonymous): Survey
    {
        $survey = Survey::create([
            'corporation_id' => self::CORP, 'title' => 'Review', 'status' => Survey::STATUS_OPEN,
            'anonymous' => $anonymous, 'opens_at' => null, 'closes_at' => null, 'show_numbers' => false,
        ]);
        $question = SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 0, 'type' => 'long', 'prompt' => 'Well?']);
        $score = SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 1, 'type' => 'rating', 'prompt' => 'How much?']);
        foreach ([self::ANN => 'from ann', self::BOB => 'from bob', self::CAT => 'from cat'] as $user => $text) {
            $this->assertSame([], $this->service->submit($survey, $user, [$question->id => $text, $score->id => (string) ($user + 1)]));
        }

        return $survey;
    }

    private function bobLeaves(): void
    {
        $this->corps([101 => self::CORP, 201 => self::ELSEWHERE, 202 => self::ELSEWHERE, 301 => self::CORP]);
    }

    private function texts(Survey $survey): array
    {
        $texts = array_column(array_values($this->service->results($survey)['tally'])[0]['texts'], 'text');
        sort($texts);

        return $texts;
    }

    public function test_an_anonymous_answer_goes_when_its_author_left(): void
    {
        $survey = $this->answered(true);
        $this->bobLeaves();
        $this->service->close($survey, null);

        $results = $this->service->results($survey);
        $this->assertSame(['from ann', 'from cat'], $this->texts($survey));
        $this->assertSame(2, $results['respondents']);
        $this->assertSame(1, $results['dropped']);
        $this->assertSame([], $results['left']);
        $this->assertCount(2, Rows::all('hr_manager_survey_responses'));
        $this->assertStringNotContainsString('from bob', json_encode(Rows::all('hr_manager_survey_responses')));
        $this->assertSame([2], $this->sent->closed);
    }

    public function test_closing_erases_every_link_to_an_anonymous_answer(): void
    {
        $survey = $this->answered(true);
        $keys = array_column(Rows::all('hr_manager_survey_responses'), 'member_key');
        $this->assertCount(3, array_unique(array_filter($keys)));

        $this->service->close($survey, null);

        foreach (Rows::all('hr_manager_survey_responses') as $row) {
            $this->assertNull($row['member_key']);
            $this->assertArrayNotHasKey('user_id', $row);
            $this->assertArrayNotHasKey('submitted_at', $row);
        }
    }

    public function test_an_open_anonymous_survey_shows_counts_and_no_words(): void
    {
        $survey = $this->answered(true);
        $this->bobLeaves();

        $results = $this->service->results($survey);
        [$text, $score] = array_values($results['tally']);
        $this->assertTrue($results['counts_only']);
        // Bob is in the turnout for as long as his answers are in the counts.
        $this->assertSame(3, $results['respondents']);
        $this->assertSame(3, $score['answered']);
        $this->assertSame(3.0, (float) $score['average']);
        $this->assertSame(3, $text['answered']);
        $this->assertSame([], $text['texts']);
        $this->assertStringNotContainsString('from ', json_encode($results['tally']));
        $this->assertTrue($results['responses']->isEmpty());

        $this->service->close($survey, null);
        $results = $this->service->results($survey);
        $this->assertFalse($results['counts_only']);
        $this->assertSame(['from ann', 'from cat'], $this->texts($survey));
        $this->assertSame(2, $results['respondents']);
    }

    public function test_an_open_named_survey_shows_everything(): void
    {
        $survey = $this->answered(false);

        $this->assertFalse($this->service->results($survey)['counts_only']);
        $this->assertCount(3, $this->texts($survey));
    }

    public function test_a_named_answer_is_kept_but_not_counted(): void
    {
        $survey = $this->answered(false);
        $this->bobLeaves();

        foreach (['open', 'closed'] as $phase) {
            $results = $this->service->results($survey);
            $this->assertSame(['from ann', 'from cat'], $this->texts($survey), $phase);
            $this->assertSame(2, $results['respondents'], $phase);
            $this->assertCount(1, $results['left'], $phase);
            $this->assertSame(self::BOB, $results['left'][0]['response']->user_id, $phase);
            $this->service->close($survey, null);
        }

        $rows = $this->service->csvRows($survey);
        $this->assertSame(['Character', 'Counted', 'New member', 'Well?', 'How much?'], $rows[0]);
        $this->assertSame(['yes', 'yes', 'no, left the corporation'], array_column(array_slice($rows, 1), 1));
        $this->assertSame('from bob', $rows[3][3]);
    }

    public function test_leaving_after_it_closed_changes_nothing(): void
    {
        foreach ([true, false] as $anonymous) {
            $this->corps([101 => self::CORP, 201 => self::CORP, 202 => self::CORP, 301 => self::CORP]);
            $survey = $this->answered($anonymous);
            $this->service->close($survey, null);
            $this->bobLeaves();

            $results = $this->service->results($survey);
            $this->assertSame(3, $results['respondents']);
            $this->assertSame([], $results['left']);
            $this->assertSame(3, $results['roster']);
            $this->assertCount(3, $this->texts($survey));
        }
    }

    public function test_coming_back_before_it_closes_counts_again(): void
    {
        $survey = $this->answered(false);
        $this->bobLeaves();
        $this->assertSame(2, $this->service->participantCount($survey));

        $this->corps([101 => self::CORP, 201 => self::ELSEWHERE, 202 => self::CORP, 301 => self::CORP]);
        $this->service->close($survey, null);
        $this->assertSame(3, $this->service->participantCount($survey));
    }

    public function test_one_alt_still_in_is_still_in(): void
    {
        $this->corps([101 => self::CORP, 201 => self::ELSEWHERE, 202 => self::CORP, 301 => self::CORP]);

        $this->assertSame([], $this->service->whoLeft(self::CORP, [self::ANN, self::BOB, self::CAT]));
    }

    /** A deleted answer cannot be brought back, so a gap in SeAT's data never deletes one. */
    public function test_missing_data_is_not_a_departure(): void
    {
        $this->corps([101 => self::CORP, 201 => self::ELSEWHERE, 301 => self::CORP]);
        $this->assertSame([], $this->service->whoLeft(self::CORP, [self::BOB]));

        $this->corps([]);
        $this->assertSame([], $this->service->whoLeft(self::CORP, [self::ANN, self::BOB, self::CAT]));
    }

    public function test_an_anonymous_answer_from_before_links_existed_stays(): void
    {
        $survey = $this->answered(true);
        Rows::table('hr_manager_survey_responses', array_map(
            fn (array $row) => array_merge($row, ['member_key' => null]),
            Rows::all('hr_manager_survey_responses')
        ));
        $this->bobLeaves();
        $this->service->close($survey, null);

        $this->assertCount(3, $this->texts($survey));
        $this->assertSame(3, $this->service->results($survey)['respondents']);
        $this->assertSame(0, $this->service->results($survey)['dropped']);
    }

    public function test_nobody_gets_an_answer_in_after_it_closed(): void
    {
        $survey = $this->answered(true);
        $stale = Survey::where('id', $survey->id)->first();
        Rows::table('hr_manager_survey_participants', []);
        $this->service->close($survey, null);

        // The page was loaded while it was open; the row says otherwise now.
        $this->assertTrue($stale->isAnswerable());
        $question = Rows::all('hr_manager_survey_questions')[0]['id'];
        $this->assertArrayHasKey('survey', $this->service->submit($stale, self::ANN, [$question => 'late']));
        $this->assertCount(3, Rows::all('hr_manager_survey_responses'));
    }

    public function test_it_still_works_before_the_migration_has_run(): void
    {
        Schema::$missingColumns['hr_manager_survey_responses.member_key'] = true;

        $survey = $this->answered(true);
        $this->assertArrayNotHasKey('member_key', Rows::all('hr_manager_survey_responses')[0]);
        $this->bobLeaves();
        $this->service->close($survey, null);
        $this->assertCount(3, $this->texts($survey));
    }
}
