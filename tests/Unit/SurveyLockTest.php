<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Services\NotificationService;
use HrManager\Services\SurveyService;
use HrManager\Services\TimelineService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Once a survey is open nobody may change what members are reading, and what
 * happened to it is written down. Who answered never is.
 */
class SurveyLockTest extends TestCase
{
    private const DIRECTOR = 2;
    private const OTHER = 3;

    private const QUESTION = ['type' => 'long', 'prompt' => 'What should we change?'];

    private SurveyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses', 'hr_manager_survey_participants', 'hr_manager_timeline'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('users', [['id' => self::DIRECTOR, 'main_character_id' => 20], ['id' => self::OTHER, 'main_character_id' => 30]]);
        Container::bind(TimelineService::class, new TimelineService());
        Container::bind(NotificationService::class, new class {
            public function notifySurveyOpened(Survey $survey): void
            {
            }

            public function notifySurveyClosed(...$arguments): void
            {
            }
        });
        $this->service = new SurveyService();
    }

    private function fields(array $extra = []): array
    {
        return $extra + ['title' => 'Review', 'intro' => 'Hello', 'opens_at' => '', 'closes_at' => '2026-11-20T12:00', 'anonymous' => '1'];
    }

    private function draft(): Survey
    {
        $survey = $this->service->createBlank(98000001, self::DIRECTOR);
        $this->assertSame([], $this->service->save($survey, $this->fields(), [self::QUESTION], self::DIRECTOR));

        return $this->stored($survey);
    }

    private function opened(): Survey
    {
        $survey = $this->draft();
        $this->assertNull($this->service->publish($survey, self::DIRECTOR));

        return $this->stored($survey);
    }

    private function stored(Survey $survey): Survey
    {
        return Survey::where('id', $survey->id)->first();
    }

    /** @return array<string> */
    private function events(Survey $survey): array
    {
        return array_column((new TimelineService())->entries(TimelineService::SURVEY, $survey->id), 'event');
    }

    public function test_an_open_survey_only_lets_its_end_and_its_sharing_change(): void
    {
        $survey = $this->opened();
        $this->assertTrue($this->service->isLocked($survey));

        $this->assertSame([], $this->service->save($survey, $this->fields([
            'title' => 'Something else', 'intro' => 'Bye', 'anonymous' => '', 'corporation_id' => 5,
            'closes_at' => '2026-11-25T12:00', 'share_results' => '1',
        ]), null, self::OTHER));

        $now = $this->stored($survey);
        $this->assertSame(['Review', 'Hello', true, 98000001], [$now->title, $now->intro, $now->anonymous, $now->corporation_id]);
        $this->assertSame('2026-11-25 12:00', $now->closes_at->format('Y-m-d H:i'));
        $this->assertTrue($now->share_results);
        $this->assertSame(['closes_moved', 'shared'], array_slice($this->events($survey), -2));
    }

    /** The editor can still be on somebody's screen when the open date comes. */
    public function test_questions_sent_after_it_opened_are_refused_and_nothing_is_saved(): void
    {
        $survey = $this->opened();
        $before = Rows::all('hr_manager_surveys');
        $errors = $this->service->save($survey, $this->fields(['closes_at' => '2026-12-01T12:00']), [['type' => 'long', 'prompt' => 'Changed']], self::DIRECTOR);

        $this->assertCount(1, $errors);
        $this->assertSame($before, Rows::all('hr_manager_surveys'));
        $this->assertSame([self::QUESTION['prompt']], array_column(Rows::all('hr_manager_survey_questions'), 'prompt'));
    }

    public function test_it_locks_when_its_date_comes_and_not_only_once_it_is_announced(): void
    {
        $survey = $this->draft();
        $this->service->save($survey, $this->fields(['opens_at' => '2026-11-08T12:30']), null, self::DIRECTOR);
        $this->assertFalse($this->service->isLocked($this->stored($survey)));

        Carbon::setTestNow('2026-11-08 12:31:00');
        $this->assertTrue($this->service->isLocked($this->stored($survey)));
    }

    public function test_the_end_cannot_move_into_the_past(): void
    {
        $survey = $this->opened();
        $this->assertCount(1, $this->service->save($survey, $this->fields(['closes_at' => '2026-11-01T12:00']), null, self::DIRECTOR));
        $this->assertSame('2026-11-20 12:00', $this->stored($survey)->closes_at->format('Y-m-d H:i'));
    }

    public function test_an_open_survey_is_closed_before_it_can_be_deleted(): void
    {
        $survey = $this->opened();
        $other = $this->draft();
        Rows::table('hr_manager_survey_participants', [['survey_id' => $survey->id, 'user_id' => 9], ['survey_id' => $other->id, 'user_id' => 9]]);
        Rows::table('hr_manager_survey_responses', [['survey_id' => $survey->id, 'answers' => '[]'], ['survey_id' => $other->id, 'answers' => '[]']]);

        $this->assertFalse($this->service->delete($survey));
        $this->assertCount(2, Rows::all('hr_manager_surveys'));

        // Settling who left is tested with the leavers; here it only has to be closed.
        Survey::where('id', $survey->id)->update(['status' => Survey::STATUS_CLOSED]);
        $this->assertTrue($this->service->delete($this->stored($survey)));
        foreach (['hr_manager_surveys' => 'id', 'hr_manager_survey_questions' => 'survey_id', 'hr_manager_survey_responses' => 'survey_id', 'hr_manager_survey_participants' => 'survey_id'] as $table => $key) {
            $this->assertSame([$other->id], array_values(array_unique(array_column(Rows::all($table), $key))), $table);
        }
        $this->assertSame([], $this->events($survey));
    }

    /** Otherwise a survey only a leaver answered would say that nobody did. */
    public function test_an_answer_that_does_not_count_is_still_an_answer_to_lose(): void
    {
        $survey = $this->opened();
        $this->assertSame(0, $this->service->storedAnswers($survey));
        Rows::table('hr_manager_survey_responses', [
            ['survey_id' => $survey->id, 'answers' => '[]', 'left_before_close' => true],
            ['survey_id' => $survey->id + 1, 'answers' => '[]', 'left_before_close' => false],
        ]);
        $this->assertSame(1, $this->service->storedAnswers($survey));
    }

    public function test_a_copy_is_a_draft_of_its_own(): void
    {
        $survey = $this->opened();
        $copy = $this->stored($this->service->copy($survey, self::OTHER));

        $this->assertNotSame($survey->id, $copy->id);
        $this->assertTrue($copy->isDraft());
        $this->assertNull($copy->opens_at);
        $this->assertNull($copy->opened_notified_at);
        $this->assertFalse($this->service->isLocked($copy));
        $this->assertSame(['Review', 'Hello', true], [$copy->title, $copy->intro, $copy->anonymous]);
        $this->assertCount(2, Rows::all('hr_manager_survey_questions'));
        $this->assertSame(['copied'], array_column((new TimelineService())->forSurvey($copy), 'event'));

        $this->assertSame([], $this->service->save($copy, $this->fields(['title' => 'Fixed']), [self::QUESTION], self::OTHER));
        $this->assertSame('Review', $this->stored($survey)->title);
    }

    public function test_the_timeline_names_what_changed_and_who_did_it(): void
    {
        $survey = $this->draft();
        // Saving what is already there is not a change.
        $count = count($this->events($survey));
        $this->service->save($survey, $this->fields(), [self::QUESTION], self::OTHER);
        $this->assertCount($count, $this->events($survey));

        $this->service->save($survey, $this->fields(['title' => 'New', 'opens_at' => '2026-11-09T12:00']), [self::QUESTION], self::OTHER);
        $this->service->save($this->stored($survey), $this->fields(['title' => 'New']), [self::QUESTION], self::DIRECTOR);
        $entries = array_slice((new TimelineService())->entries(TimelineService::SURVEY, $survey->id), $count);
        $this->assertSame(['edited', 'scheduled', 'edited', 'unscheduled'], array_column($entries, 'event'));
        $this->assertSame('title,dates', $entries[0]['new']);
        $this->assertSame([self::OTHER, self::OTHER, self::DIRECTOR, self::DIRECTOR], array_column($entries, 'user_id'));
        $this->assertSame([30, 30, 20, 20], array_column($entries, 'character_id'));
    }

    /** All of it together has to fit the column the names are kept in. */
    public function test_changing_everything_at_once_still_fits(): void
    {
        $survey = $this->draft();
        $this->service->save($survey, [
            'title' => 'x', 'intro' => 'y', 'opens_at' => '2026-11-10T12:00', 'closes_at' => '2026-11-12T12:00', 'show_numbers' => '1',
            'numbers_year' => 2026, 'share_results' => '1', 'anonymous' => '', 'corporation_id' => 5,
        ], [['type' => 'long', 'prompt' => 'z']], self::DIRECTOR);
        $edited = array_values(array_filter((new TimelineService())->entries(TimelineService::SURVEY, $survey->id), fn ($e) => $e['event'] === 'edited'));
        $everything = end($edited)['new'];
        $this->assertCount(8, explode(',', $everything));
        $this->assertLessThanOrEqual(64, strlen($everything));
    }

    public function test_opening_by_itself_has_nobody_behind_it(): void
    {
        $survey = $this->draft();
        $this->service->save($survey, $this->fields(['opens_at' => '2026-11-08T12:30']), null, self::DIRECTOR);
        Carbon::setTestNow('2026-11-08 12:31:00');
        $this->service->announceIfStarted($this->stored($survey));

        $entries = (new TimelineService())->entries(TimelineService::SURVEY, $survey->id);
        $this->assertSame(['opened', null], [end($entries)['event'], end($entries)['user_id']]);
    }

    /** Surveys from before the timeline still have a few facts on their own row. */
    public function test_a_survey_older_than_the_timeline_shows_what_it_knows(): void
    {
        $survey = Survey::create([
            'corporation_id' => 98000001, 'title' => 'Old', 'status' => Survey::STATUS_CLOSED, 'anonymous' => 1,
            'created_at' => '2026-10-01 10:00:00', 'created_by' => self::DIRECTOR, 'opened_notified_at' => '2026-10-02 10:00:00',
            'closed_at' => '2026-10-09 10:00:00', 'closed_by' => null,
        ]);
        $entries = (new TimelineService())->forSurvey($survey);
        $this->assertSame(['created', 'opened_unknown', 'closed'], array_column($entries, 'event'));
        $this->assertSame([self::DIRECTOR, null, null], array_column($entries, 'user_id'));
    }

    public function test_it_all_works_before_the_table_is_there(): void
    {
        $rows = ['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses', 'hr_manager_survey_participants', 'users'];
        $keep = array_combine($rows, array_map([Rows::class, 'all'], $rows));
        Rows::reset();
        foreach ($keep as $table => $have) {
            Rows::table($table, $have);
        }
        $this->assertSame([], $this->events($this->opened()));
        $this->assertFalse(Rows::has('hr_manager_timeline'));
    }
}
