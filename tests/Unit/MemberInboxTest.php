<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\AltRequestService;
use HrManager\Services\BoardService;
use HrManager\Services\BoardSquadService;
use HrManager\Services\LeaveService;
use HrManager\Services\MemberInboxService;
use HrManager\Services\ReportService;
use HrManager\Services\SurveyService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** What My Corp says is waiting, in the corporation on screen and in the others. */
class MemberInboxTest extends TestCase
{
    private const HERE = 98000001;
    private const THERE = 98000002;
    private const MEMBER = 14;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['surveys', 'survey_questions', 'survey_responses', 'survey_participants', 'reports', 'report_messages', 'alt_requests', 'leaves', 'board_posts', 'board_reads'] as $table) {
            Rows::table('hr_manager_' . $table, []);
        }
    }

    private function inbox(): MemberInboxService
    {
        return new MemberInboxService(new SurveyService(), new ReportService(), new AltRequestService(), new LeaveService(), new BoardService(new BoardSquadService()));
    }

    /** Main in one corporation, an alt in the other. */
    private function characters(): array
    {
        return [
            ['character_id' => 140, 'corporation_id' => self::HERE],
            ['character_id' => 141, 'corporation_id' => self::THERE],
        ];
    }

    private function waiting(array $corporations = [self::THERE]): array
    {
        return $this->inbox()->waitingIn(self::MEMBER, $corporations, $this->characters());
    }

    private function survey(int $id, array $extra = []): array
    {
        return $extra + ['id' => $id, 'corporation_id' => self::THERE, 'title' => 'Test', 'status' => 'open', 'opens_at' => null, 'closes_at' => null, 'share_results' => 1];
    }

    private function altRequest(int $character, string $status, int $unread, int $corporation = self::THERE): void
    {
        Rows::table('hr_manager_alt_requests', [[
            'id' => 1, 'user_id' => self::MEMBER, 'corporation_id' => $corporation, 'character_id' => $character,
            'status' => $status, 'member_unread' => $unread,
        ]]);
    }

    public function test_a_corporation_where_nothing_waits_is_left_out(): void
    {
        $this->assertSame([], $this->waiting([self::HERE, self::THERE]));
        $this->assertSame([], $this->waiting([]));
    }

    public function test_an_unanswered_survey_waits_until_it_is_answered(): void
    {
        Rows::table('hr_manager_surveys', [
            $this->survey(1),
            $this->survey(2, ['status' => 'draft']),
            $this->survey(3, ['status' => 'closed']),
            $this->survey(4, ['opens_at' => '2099-01-01 00:00:00']),
        ]);
        $this->assertSame([self::THERE => ['posts' => 0, 'surveys' => 1, 'reports' => 0, 'alts' => 0, 'leave' => 0]], $this->waiting());

        Rows::table('hr_manager_survey_participants', [['survey_id' => 1, 'user_id' => self::MEMBER]]);
        $this->assertSame([], $this->waiting());
    }

    public function test_an_answer_to_a_report_waits_until_it_is_read(): void
    {
        $report = ['corporation_id' => self::THERE, 'kind' => 'issue', 'subject' => 'Test', 'status' => 'new'];
        Rows::table('hr_manager_reports', [
            $report + ['id' => 1, 'user_id' => self::MEMBER, 'member_unread' => 1],
            $report + ['id' => 2, 'user_id' => self::MEMBER, 'member_unread' => 0],
            $report + ['id' => 3, 'user_id' => 99, 'member_unread' => 1],
        ]);
        $this->assertSame([self::THERE => ['posts' => 0, 'surveys' => 0, 'reports' => 1, 'alts' => 0, 'leave' => 0]], $this->waiting());
    }

    /** The one this is for: the main asks to join the corporation its alt is in. */
    public function test_an_answer_about_an_invite_shows_from_the_other_corporation(): void
    {
        $this->altRequest(140, 'invited', 1);
        $this->assertSame([self::THERE => ['posts' => 0, 'surveys' => 0, 'reports' => 0, 'alts' => 1, 'leave' => 0]], $this->waiting([self::HERE, self::THERE]));

        $this->altRequest(140, 'invited', 0);
        $this->assertSame([], $this->waiting());
    }

    public function test_an_answer_about_leave_waits_unless_the_leave_is_running(): void
    {
        $leave = ['user_id' => self::MEMBER, 'corporation_id' => self::THERE, 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-21'];
        Rows::table('hr_manager_leaves', [
            $leave + ['id' => 1, 'status' => 'declined', 'member_unread' => 1],
            $leave + ['id' => 2, 'status' => 'approved', 'member_unread' => 0],
            $leave + ['id' => 3, 'status' => 'running', 'member_unread' => 1],
        ]);
        $this->assertSame([self::THERE => ['posts' => 0, 'surveys' => 0, 'reports' => 0, 'alts' => 0, 'leave' => 1]], $this->waiting());
        $this->assertSame(3, $this->inbox()->in(self::MEMBER, self::THERE, $this->characters())['leaveNow']->id);
    }

    public function test_a_post_on_the_board_waits_until_it_was_on_screen(): void
    {
        Rows::table('hr_manager_board_posts', [[
            'id' => 5, 'corporation_id' => self::THERE, 'audience' => 'members', 'squads_only' => 0, 'title' => 'Move op', 'pinned' => 0, 'shows_until' => null,
            'created_by_user_id' => 1, 'created_at' => date('Y-m-d H:i:s'),
        ]]);
        $this->assertSame([self::THERE => ['posts' => 1, 'surveys' => 0, 'reports' => 0, 'alts' => 0, 'leave' => 0]], $this->waiting());
        $this->assertCount(0, $this->inbox()->in(self::MEMBER, self::HERE, $this->characters())['postsNew']);

        Rows::table('hr_manager_board_reads', [['user_id' => self::MEMBER, 'corporation_id' => self::THERE, 'last_post_id' => 5]]);
        $this->assertSame([], $this->waiting());
    }

    public function test_an_invite_nobody_needs_telling_about(): void
    {
        // Already in, and a character that is no longer on the account.
        foreach ([141, 999] as $character) {
            $this->altRequest($character, 'declined', 1);
            $this->assertSame([], $this->waiting(), (string) $character);
        }
    }

    public function test_the_corporation_on_screen_goes_by_the_same_rules(): void
    {
        Rows::table('hr_manager_surveys', [$this->survey(1), $this->survey(2, ['status' => 'closed'])]);
        $this->altRequest(140, 'declined', 1);

        $inbox = $this->inbox()->in(self::MEMBER, self::THERE, $this->characters());
        $this->assertCount(2, $inbox['surveyList']);
        $this->assertCount(1, $inbox['surveysWaiting']);
        $this->assertSame([140], array_column($inbox['altsAnswered'], 'character_id'));
        $this->assertSame([], $this->inbox()->in(self::MEMBER, self::HERE, $this->characters())['surveyList']);
    }
}
