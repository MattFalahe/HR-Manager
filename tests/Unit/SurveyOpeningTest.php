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
 * A survey opens by itself at the open date it was saved with.
 *
 * The date on a draft used to do nothing until somebody also pressed Open, so a
 * survey with a date sat there past it and nobody was told why.
 */
class SurveyOpeningTest extends TestCase
{
    private SurveyService $service;

    /** @var object what went out, by title */
    private object $sent;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses', 'hr_manager_survey_participants', 'hr_manager_timeline'] as $table) {
            Rows::table($table, []);
        }
        $this->sent = new class {
            public array $opened = [];
            public array $closing = [];
            public bool $listens = true;

            public function notifySurveyClosing(Survey $survey): bool
            {
                if ($this->listens) {
                    $this->closing[] = $survey->closes_at->format('j M H:i');
                }

                return $this->listens;
            }

            public function notifySurveyOpened(Survey $survey): void
            {
                $this->opened[] = $survey->title;
            }
        };
        Container::bind(TimelineService::class, new TimelineService());
        Container::bind(NotificationService::class, $this->sent);
        $this->service = new SurveyService();
    }

    private function draft(array $extra = [], bool $question = true): Survey
    {
        $survey = Survey::create(array_merge([
            'corporation_id' => 98000001, 'title' => 'Review', 'status' => Survey::STATUS_DRAFT,
            'anonymous' => 1, 'opens_at' => null, 'closes_at' => null,
        ], $extra));
        SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 0, 'type' => $question ? 'long' : 'section', 'prompt' => 'Well?']);

        return $survey;
    }

    /** What the editor sends, with the questions left as they are. */
    private function save(Survey $survey, ?string $opens, ?string $closes = null, array $extra = []): void
    {
        $this->assertSame([], $this->service->save($survey, array_merge([
            'title' => 'Review', 'opens_at' => $opens, 'closes_at' => $closes, 'anonymous' => '1',
        ], $extra), null));
    }

    private function stored(Survey $survey): Survey
    {
        return Survey::where('id', $survey->id)->first();
    }

    public function test_a_saved_date_opens_it_on_time_and_announces_it_once(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-08T12:35', '2026-11-08T13:00');

        $this->assertSame('scheduled', $this->stored($survey)->phase());
        $this->assertSame(['state' => 'scheduled', 'reason' => null], $this->service->waitingState($survey));
        $this->assertFalse($this->stored($survey)->isAnswerable());
        $this->assertSame(0, $this->service->tick()['announced']);

        Carbon::setTestNow('2026-11-08 12:35:00');
        // Open to the minute; only the announcement waits for the next pass.
        $this->assertTrue($this->stored($survey)->isAnswerable());
        $this->assertNull($this->service->waitingState($this->stored($survey)));
        $this->assertSame(1, $this->service->tick()['announced']);
        $this->assertSame(0, $this->service->tick()['announced']);
        $this->assertSame(['Review'], $this->sent->opened);
    }

    /** The timer and somebody pressing Open, each with the survey in hand. */
    public function test_two_at_once_tell_the_members_once(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-08T12:35', '2026-11-08T13:00');
        Carbon::setTestNow('2026-11-08 12:36:00');
        $timer = $this->stored($survey);
        $director = $this->stored($survey);

        $this->service->announceIfStarted($timer);
        $this->service->announceIfStarted($director, 9);

        $this->assertSame(['Review'], $this->sent->opened);
        $this->assertNotNull($director->opened_notified_at);
    }

    public function test_members_cannot_see_it_before_it_opens(): void
    {
        $service = new class extends SurveyService {
            public function memberCorporations(int $userId): array
            {
                return $userId === 7 ? [98000001] : [98000002];
            }
        };
        $survey = $this->draft();
        $this->assertFalse($service->canSee($survey, 7), 'a draft');

        $this->save($survey, '2026-11-08T12:35', '2026-11-08T13:00');
        $this->assertFalse($service->canSee($this->stored($survey), 7), 'waiting for its date');

        Carbon::setTestNow('2026-11-08 12:36:00');
        $this->assertTrue($service->canSee($this->stored($survey), 7), 'open, before the timer has announced it');
        $this->assertFalse($service->canSee($this->stored($survey), 8), 'somebody from another corporation');

        $this->service->tick();
        Carbon::setTestNow('2026-11-08 13:01:00');
        $this->service->tick();
        $this->assertTrue($service->canSee($this->stored($survey), 7), 'closed ones stay readable');
    }

    public function test_one_closed_by_hand_ended_when_it_was_closed(): void
    {
        $planned = Carbon::parse('2026-12-30 12:00:00');
        $early = Carbon::parse('2026-12-24 15:02:00');
        $ends = static function (array $is): ?string {
            $survey = new Survey();
            foreach ($is + ['closes_at' => null, 'closed_at' => null] as $field => $value) {
                $survey->{$field} = $value;
            }

            return $survey->endsAt()?->format('Y-m-d H:i');
        };

        $this->assertSame('2026-12-30 12:00', $ends(['status' => Survey::STATUS_OPEN, 'closes_at' => $planned]));
        $this->assertNull($ends(['status' => Survey::STATUS_OPEN]));
        $this->assertSame('2026-12-24 15:02', $ends(['status' => Survey::STATUS_CLOSED, 'closes_at' => $planned, 'closed_at' => $early]));
        $this->assertSame('2026-12-24 15:02', $ends(['status' => Survey::STATUS_CLOSED, 'closed_at' => $early]));
        // The timer runs every ten minutes, and nobody could answer in between.
        $this->assertSame('2026-12-30 12:00', $ends(['status' => Survey::STATUS_CLOSED, 'closes_at' => $planned, 'closed_at' => $planned->copy()->addMinutes(6)]));
    }

    public function test_a_date_already_past_never_opens_it_on_a_save(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-08T11:55');

        $this->assertSame('draft', $this->stored($survey)->phase());
        $this->assertSame('date_passed', $this->service->waitingState($survey)['state']);
        $this->service->tick();
        $this->assertSame([], $this->sent->opened);
    }

    public function test_members_are_reminded_once_before_it_closes(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-08T12:35', '2026-11-18T12:00');
        $reminded = function (string $at): int {
            Carbon::setTestNow($at);

            return $this->service->tick()['reminded'];
        };

        $this->assertSame(0, $reminded('2026-11-08 12:36:00'), 'it has only just opened');
        $this->assertSame(0, $reminded('2026-11-17 11:59:00'));
        $this->assertSame(1, $reminded('2026-11-17 12:03:00'));
        $this->assertSame(0, $reminded('2026-11-17 12:13:00'));

        // A new date is news, and nobody listening is not the same as told.
        $moved = $this->stored($survey);
        $moved->closes_at = Carbon::parse('2026-11-20 12:00:00');
        $moved->save();
        $this->assertSame(0, $reminded('2026-11-17 12:23:00'));
        $this->sent->listens = false;
        $this->assertSame(0, $reminded('2026-11-19 12:03:00'));
        $this->sent->listens = true;
        $this->assertSame(1, $reminded('2026-11-19 12:13:00'));
        $this->assertSame(['18 Nov 12:00', '20 Nov 12:00'], $this->sent->closing);
        $this->assertContains('reminded', array_column((new TimelineService())->forSurvey($this->stored($survey)), 'event'));

        $this->assertSame(0, $reminded('2026-11-20 12:00:00'));
        $this->assertTrue($this->stored($survey)->isClosed());
    }

    /** A reminder a day ahead would arrive before the survey opens. */
    public function test_a_short_survey_is_reminded_of_near_its_end(): void
    {
        $at = fn (string $opens, ?string $closes) => $this->service->remindAt($this->draft(['opens_at' => $opens, 'closes_at' => $closes]))?->format('j M H:i');

        $this->assertSame('9 Nov 06:00', $at('2026-11-08 12:00:00', '2026-11-09 12:00:00'));
        $this->assertSame('8 Nov 12:45', $at('2026-11-08 12:00:00', '2026-11-08 13:00:00'));
        $this->assertSame('11 Nov 12:00', $at('2026-11-08 12:00:00', '2026-11-12 12:00:00'));
        $this->assertNull($at('2026-11-08 12:00:00', null), 'nobody knows when that one closes');
    }

    /** Saved before dates did anything: left alone until somebody saves it again. */
    public function test_an_old_draft_with_a_date_stays_a_draft(): void
    {
        $past   = $this->draft(['opens_at' => '2026-11-08 11:30:00']);
        $coming = $this->draft(['opens_at' => '2026-11-08 12:30:00']);
        $this->assertSame('unsaved', $this->service->waitingState($coming)['state']);

        Carbon::setTestNow('2026-11-08 12:40:00');
        $this->assertSame(['announced' => 0, 'reminded' => 0, 'closed' => 0], $this->service->tick());
        $this->assertSame('draft', $this->stored($past)->phase());
        $this->assertSame('draft', $this->stored($coming)->phase());
    }

    public function test_without_a_question_it_is_not_scheduled_and_says_why(): void
    {
        $survey = $this->draft([], false);
        $this->save($survey, '2026-11-09T12:00');

        $this->assertSame('draft', $this->stored($survey)->phase());
        $waiting = $this->service->waitingState($survey);
        $this->assertSame('blocked', $waiting['state']);
        $this->assertStringContainsString('question', $waiting['reason']);
    }

    public function test_the_date_can_move_or_be_taken_off_until_it_opens(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-09T12:00');
        $this->save($survey, '2026-11-10T12:00', null, ['corporation_id' => 98000002]);
        $this->assertSame('scheduled', $this->stored($survey)->phase());
        $this->assertSame('2026-11-10 12:00:00', $this->stored($survey)->opens_at->toDateTimeString());
        $this->assertSame(98000002, $this->stored($survey)->corporation_id);

        $this->save($survey, null);
        $this->assertSame('draft', $this->stored($survey)->phase());
        $this->assertSame('no_date', $this->service->waitingState($survey)['state']);
    }

    public function test_open_now_does_not_wait_for_the_date(): void
    {
        $survey = $this->draft();
        $this->save($survey, '2026-11-09T12:00');

        $this->assertNull($this->service->publish($survey));
        $this->assertTrue($this->stored($survey)->isAnswerable());
        $this->assertSame(['Review'], $this->sent->opened);
        $this->assertNotNull($this->service->publish($survey));
    }

    public function test_saving_an_open_survey_never_turns_it_back_into_a_draft(): void
    {
        $survey = $this->draft();
        $this->service->publish($survey);
        $this->save($survey, null, '2026-11-20T12:00');
        $this->assertSame('open', $this->stored($survey)->phase());

        // Open and answered, but not announced yet: the promise already counts.
        $answered = $this->draft(['status' => Survey::STATUS_OPEN, 'opens_at' => '2026-11-08 11:59:00']);
        Rows::table('hr_manager_survey_participants', [['survey_id' => $answered->id, 'user_id' => 4]]);
        $this->save($answered, null, null, ['anonymous' => '']);
        $this->assertSame('open', $this->stored($answered)->phase());
        $this->assertTrue($this->stored($answered)->anonymous);
    }
}
