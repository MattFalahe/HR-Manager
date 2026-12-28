<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Report;
use HrManager\Models\ReportMessage;
use HrManager\Services\AuditService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\ReportService;
use HrManager\Services\TimelineService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Reports from members. An incident is for the few people allowed to handle one,
 * so most of this is about where one, or a note on one, must never turn up.
 */
class ReportTest extends TestCase
{
    private const CORP = 98000001;
    private const MEMBER = 14;
    private const HR = 2;
    private const OTHER_HR = 3;

    private \ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = new \ArrayObject();
        Rows::table('hr_manager_settings', []);
        Rows::table('hr_manager_reports', []);
        Rows::table('hr_manager_report_messages', []);
        Rows::table('hr_manager_timeline', []);
        Container::bind(TimelineService::class, new TimelineService());
        Rows::table('users', [['id' => self::MEMBER, 'main_character_id' => 140], ['id' => self::HR, 'main_character_id' => 20]]);
        Rows::table('character_infos', [['character_id' => 140, 'name' => 'Test Member'], ['character_id' => 20, 'name' => 'Test Director']]);
        $this->bindWebhook(['notify_issue_reported' => 1, 'notify_incident_reported' => 1]);

        $webhooks = new class($this->sent) extends WebhookService {
            public bool $down = false;

            public function __construct(private \ArrayObject $sent)
            {
            }

            public function sendDiscordWebhook($webhook, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                if ($this->down) {
                    throw new \RuntimeException('unreachable');
                }
                $this->sent[] = $embed;

                return true;
            }
        };
        Container::bind(WebhookService::class, $webhooks);
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new NotificationService($webhooks));
    }

    private function bindWebhook(array $categories): void
    {
        Rows::table('hr_manager_webhook_configurations', [
            ['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP] + $categories,
        ]);
    }

    private function send(string $kind, array $in = []): Report
    {
        $sent = (new ReportService())->send(self::MEMBER, self::CORP, $in + [
            'kind' => $kind, 'subject' => 'Moon drill off again', 'about' => 'Some Pilot', 'body' => 'Second time this week.',
        ]);
        $this->assertSame([], $sent['errors']);

        return $sent['report'];
    }

    private function fresh(Report $report): Report
    {
        return Report::where('id', $report->id)->first();
    }

    private function holding(string ...$permissions): object
    {
        return new class($permissions) {
            public function __construct(private array $permissions)
            {
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };
    }

    /** An incident can be about anybody, so no other permission brings it along. */
    public function test_each_kind_needs_its_own_permission(): void
    {
        $this->assertSame(Report::KINDS, ReportService::kindsFor($this->holding('hr-manager.admin')));
        $this->assertSame(Report::KINDS, ReportService::kindsFor($this->holding('hr-manager.issues', 'hr-manager.technical', 'hr-manager.incidents')));
        $this->assertSame([Report::KIND_ISSUE], ReportService::kindsFor($this->holding('hr-manager.issues')));
        $this->assertSame([Report::KIND_TECHNICAL], ReportService::kindsFor($this->holding('hr-manager.technical')));
        $this->assertSame([Report::KIND_INCIDENT], ReportService::kindsFor($this->holding('hr-manager.incidents')));
        $this->assertSame([], ReportService::kindsFor($this->holding(
            'hr-manager.view', 'hr-manager.member', 'hr-manager.recruiter', 'hr-manager.personnel', 'hr-manager.surveys', 'hr-manager.director'
        )));
        $this->assertSame([], ReportService::kindsFor(null));
    }

    public function test_the_message_about_an_incident_gives_nothing_away(): void
    {
        $report = $this->send(Report::KIND_INCIDENT);
        (new ReportService())->addFromMember($report, 'It happened once more.');

        $this->assertCount(2, $this->sent);
        foreach ($this->sent as $embed) {
            $said = json_encode($embed);
            foreach (['Test Member', 'Moon drill', 'Some Pilot', 'Second time', 'once more', '140'] as $secret) {
                $this->assertStringNotContainsString($secret, $said);
            }
            $this->assertStringContainsString('hr-manager.reports.show', $said);
        }
    }

    /** For the others who handle them, so two people do not work on one. */
    public function test_the_channel_hears_who_answered_and_who_closed_it(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        $service->write($report, self::HR, 'Try it again now.', ReportMessage::PUBLIC);
        $service->write($report, self::HR, 'He never reads the manual.', ReportMessage::TEAM);
        $service->write($report, self::HR, 'Ask him tomorrow.', ReportMessage::OWN);
        $service->setStatus($this->fresh($report), self::HR, Report::STATUS_CLOSED, 'Works for him.');
        $service->setStatus($this->fresh($report), self::HR, Report::STATUS_WORKING, 'It does not.');

        $this->assertSame(['Issue report', 'Report answered', 'Report closed', 'Report reopened'], array_column((array) $this->sent, 'title'));
        $this->assertStringContainsString('**Test Director** answered the issue **Test Member** reported: Moon drill off again', $this->sent[1]['description']);
        $said = json_encode($this->sent);
        foreach (['again now', 'manual', 'tomorrow', 'Works for', 'does not'] as $private) {
            $this->assertStringNotContainsString($private, $said);
        }
    }

    public function test_an_incident_names_nobody_when_it_is_answered_either(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_INCIDENT);
        $service->write($report, self::HR, 'We are on it.', ReportMessage::PUBLIC);
        $service->setStatus($this->fresh($report), self::HR, Report::STATUS_CLOSED, 'Talked to both.');

        $this->assertCount(3, $this->sent);
        foreach (['Test Director', 'Test Member', 'Moon drill', 'Some Pilot', 'on it', 'both.'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($this->sent));
        }
        $this->assertStringContainsString('An HR incident report was closed.', $this->sent[2]['description']);
    }

    public function test_the_message_about_an_issue_names_it(): void
    {
        $this->send(Report::KIND_ISSUE);
        $this->assertStringContainsString('Test Member', $this->sent[0]['description']);
        $this->assertStringContainsString('Moon drill off again', $this->sent[0]['description']);
        $this->assertStringNotContainsString('Second time', json_encode($this->sent[0]));
    }

    /** Whoever does the tech support need not see the corp's other issues. */
    public function test_a_technical_issue_goes_to_its_own_channel(): void
    {
        $this->bindWebhook(['notify_issue_reported' => 1, 'notify_technical_reported' => 0, 'notify_incident_reported' => 1]);
        $this->send(Report::KIND_TECHNICAL);
        $this->assertCount(0, $this->sent);

        $this->bindWebhook(['notify_issue_reported' => 0, 'notify_technical_reported' => 1, 'notify_incident_reported' => 0]);
        $report = $this->send(Report::KIND_TECHNICAL, ['subject' => 'Mumble will not connect']);
        (new ReportService())->addFromMember($report, 'Reinstalled it, same thing.');
        $this->send(Report::KIND_ISSUE);
        $this->assertCount(2, $this->sent);
        $this->assertStringContainsString('reported a technical issue: Mumble will not connect', $this->sent[0]['description']);
        $this->assertStringContainsString('added to their technical issue', $this->sent[1]['description']);
        $this->assertStringNotContainsString('Reinstalled', json_encode($this->sent));
        $this->assertNull($this->fresh($report)->about, 'only an incident is about somebody');
    }

    /** The channel is for the people who handle them, so never the page of the member. */
    public function test_every_message_links_the_page_hr_reads_it_on(): void
    {
        $this->bindWebhook(['notify_issue_reported' => 1, 'notify_technical_reported' => 1, 'notify_incident_reported' => 1]);
        foreach (Report::KINDS as $kind) {
            $report = $this->send($kind);
            $said = json_encode($this->sent[count($this->sent) - 1], JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString(route('hr-manager.reports.show', $report->id), $said);
            $this->assertStringNotContainsString('my-corp', $said);
        }
    }

    public function test_a_subject_can_neither_ping_nor_pose_as_a_link(): void
    {
        $this->send(Report::KIND_ISSUE, ['subject' => '@everyone <@&123> [free isk](https://bad.example)']);
        $said = $this->sent[0]['description'];
        $this->assertStringNotContainsString('@everyone', $said);
        $this->assertStringNotContainsString('<@&123>', $said);
        $this->assertStringNotContainsString('[free isk](', $said);
    }

    public function test_nobody_is_told_unless_a_webhook_is_bound_to_that_kind(): void
    {
        $this->bindWebhook(['notify_issue_reported' => 1, 'notify_incident_reported' => 0]);
        $this->send(Report::KIND_INCIDENT);
        $this->assertCount(0, $this->sent);
        $this->send(Report::KIND_ISSUE);
        $this->assertCount(1, $this->sent);
    }

    public function test_a_dead_webhook_does_not_lose_the_report(): void
    {
        Container::bind(NotificationService::class, new class {
            public function notifyReport(...$arguments): void
            {
                throw new \RuntimeException('unreachable');
            }
        });
        $this->send(Report::KIND_ISSUE);
        $this->assertCount(1, Rows::all('hr_manager_reports'));
    }

    public function test_an_answer_puts_it_in_the_members_hands_and_their_reply_puts_it_back(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        $this->assertTrue($report->awaiting_hr);
        $this->assertSame('Test Member', $service->names([$report])[140]);
        $this->assertSame(1, $service->waiting(Report::KINDS, [self::CORP]));

        $this->assertNull($service->write($report, self::HR, 'Looking into it.', ReportMessage::PUBLIC));
        $report = $this->fresh($report);
        $this->assertSame(Report::STATUS_WORKING, $report->status);
        $this->assertFalse($report->awaiting_hr);
        $this->assertTrue($report->member_unread);
        $this->assertSame(0, $service->waiting(Report::KINDS, [self::CORP]));

        $service->markRead($report);
        $this->assertFalse($this->fresh($report)->member_unread);

        $this->assertNull($service->addFromMember($this->fresh($report), 'Still off.'));
        $this->assertTrue($this->fresh($report)->awaiting_hr);
        $this->assertSame([true, false], array_map(fn ($m) => $m->from_hr, $service->messagesForMember($report)->all()));
    }

    public function test_closing_and_opening_again(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);

        $this->assertNull($service->setStatus($report, self::HR, Report::STATUS_CLOSED, 'Fixed on Tuesday.'));
        $report = $this->fresh($report);
        $this->assertNotNull($report->closed_at);
        $this->assertFalse($report->awaiting_hr);
        $this->assertSame('closed_no_more', $service->addFromMember($report, 'One more thing.'));

        $this->assertNull($service->setStatus($report, self::HR, Report::STATUS_WORKING, 'It broke again.'));
        $this->assertNull($this->fresh($report)->closed_at);
        $this->assertNull($service->addFromMember($this->fresh($report), 'One more thing.'));
    }

    /** A status moved on without a word still leaves the member waiting for one. */
    public function test_a_new_status_alone_is_not_an_answer(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        $this->assertSame('same_status', $service->setStatus($report, self::HR, Report::STATUS_NEW, 'x'));
        $this->assertSame('same_status', $service->setStatus($report, self::HR, 'nonsense', 'x'));
        $this->assertNull($service->setStatus($report, self::HR, Report::STATUS_WORKING, 'Mine.'));
        $this->assertTrue($this->fresh($report)->awaiting_hr);
        $this->assertTrue($this->fresh($report)->member_unread);
    }

    public function test_a_status_never_changes_without_a_reason(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        foreach (['', "  \n ", null, ['x']] as $nothing) {
            $this->assertSame('need_reason', $service->setStatus($report, self::HR, Report::STATUS_CLOSED, $nothing));
        }
        $this->assertSame('reason_too_long', $service->setStatus($report, self::HR, Report::STATUS_CLOSED, str_repeat('x', ReportService::MAX_REASON + 1)));
        $this->assertSame(Report::STATUS_NEW, $this->fresh($report)->status);
        $this->assertSame([], Rows::all('hr_manager_timeline'));

        // Back is no different from forward.
        $this->assertNull($service->setStatus($report, self::HR, Report::STATUS_WORKING, 'Mine.'));
        $this->assertSame('need_reason', $service->setStatus($this->fresh($report), self::HR, Report::STATUS_NEW, ''));
        $this->assertNull($service->setStatus($this->fresh($report), self::HR, Report::STATUS_NEW, 'Not mine after all.'));
        $this->assertSame(Report::STATUS_NEW, $this->fresh($report)->status);
    }

    public function test_who_reads_what(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_INCIDENT);
        $this->assertNull($service->write($report, self::HR, 'to the member', ReportMessage::PUBLIC));
        $this->assertNull($service->write($report, self::HR, 'to the team', ReportMessage::TEAM));
        $this->assertNull($service->write($report, self::HR, 'to myself', ReportMessage::OWN));
        // Something neither side knows is not shown to anybody.
        $service->write($report, self::HR, 'odd', ReportMessage::TEAM);
        $rows = Rows::all('hr_manager_report_messages');
        $rows[3]['visibility'] = 'later';
        Rows::table('hr_manager_report_messages', $rows);

        $said = fn ($messages) => array_map(fn ($m) => $m->body, $messages->all());
        $this->assertSame(['to the member'], $said($service->messagesForMember($report)));
        $this->assertSame(['to the member', 'to the team', 'to myself'], $said($service->messagesForHandler($report, self::HR)));
        $this->assertSame(['to the member', 'to the team'], $said($service->messagesForHandler($report, self::OTHER_HR)));
    }

    /** The member sees when a report last changed, so a note must leave no trace there. */
    public function test_a_note_does_not_give_itself_away(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        $before = Rows::all('hr_manager_reports');

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->assertNull($service->write($report, self::HR, 'Known troublemaker.', ReportMessage::TEAM));
        $this->assertNull($service->write($report, self::HR, 'Ask Bob.', ReportMessage::OWN));
        $this->assertSame($before, Rows::all('hr_manager_reports'));
        $this->assertCount(1, $this->sent, 'only the report itself was announced');
    }

    public function test_it_never_guesses_who_a_note_is_for(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        foreach ([null, '', 'everyone', ['team']] as $unclear) {
            $this->assertSame('need_visibility', $service->write($report, self::HR, 'x', $unclear));
        }
        $this->assertSame([], Rows::all('hr_manager_report_messages'));
    }

    public function test_the_history_says_who_did_what_and_why(): void
    {
        $service = new ReportService();
        $report = $this->send(Report::KIND_ISSUE);
        $service->write($report, self::HR, 'On it.', ReportMessage::PUBLIC);
        $service->write($report, self::HR, 'Ask Bob.', ReportMessage::OWN);
        $service->write($report, self::HR, 'Bob knows.', ReportMessage::TEAM);
        $service->setStatus($this->fresh($report), self::HR, Report::STATUS_CLOSED, 'Fixed on Tuesday.');

        $history = $service->history($this->fresh($report));
        $this->assertSame(['sent', 'answered', 'status', 'noted', 'status'], array_column($history, 'event'));
        $this->assertSame([self::MEMBER, self::HR, self::HR, self::HR, self::HR], array_column($history, 'user_id'));
        $last = end($history);
        $this->assertSame([Report::STATUS_WORKING, Report::STATUS_CLOSED, 'Fixed on Tuesday.'], [$last['old'], $last['new'], $last['reason']]);
        // What was written stays on the report itself.
        $this->assertStringNotContainsString('Bob', json_encode(Rows::all('hr_manager_timeline')));
    }

    public function test_what_a_form_may_not_leave_out(): void
    {
        $send = fn (array $in) => (new ReportService())->send(self::MEMBER, self::CORP, $in)['errors'];
        $this->assertSame(['kind' => 'need_kind', 'subject' => 'need_subject', 'body' => 'need_body'], $send([]));
        $this->assertSame(['kind' => 'need_kind', 'subject' => 'need_subject', 'body' => 'need_body'], $send(['kind' => ['issue'], 'subject' => ['x'], 'body' => ['x']]));
        $this->assertSame(['subject' => 'too_long', 'body' => 'too_long'], $send([
            'kind' => 'issue', 'subject' => str_repeat('x', 151), 'body' => str_repeat('x', 5001),
        ]));
        $this->assertCount(0, Rows::all('hr_manager_reports'));
    }

    public function test_one_member_cannot_flood_the_channel(): void
    {
        for ($i = 0; $i < ReportService::REPORTS_A_DAY; $i++) {
            $this->send(Report::KIND_ISSUE);
        }
        $again = ['kind' => 'issue', 'subject' => 'x', 'body' => 'x'];
        $this->assertSame(['report' => 'too_many'], (new ReportService())->send(self::MEMBER, self::CORP, $again)['errors']);
        $this->assertSame([], (new ReportService())->send(self::HR, self::CORP, $again)['errors']);

        Carbon::setTestNow(Carbon::now()->addDay()->addMinute());
        $this->assertSame([], (new ReportService())->send(self::MEMBER, self::CORP, $again)['errors']);
    }

    /** HR writes many answers a day, and those must not use up the member's own limit. */
    public function test_answers_from_hr_do_not_count_towards_the_limit(): void
    {
        $service = new ReportService();
        Rows::table('hr_manager_report_messages', array_map(fn (int $i) => [
            'id' => $i, 'report_id' => 99, 'user_id' => self::MEMBER, 'from_hr' => true, 'body' => 'x', 'created_at' => self::NOW,
        ], range(1, ReportService::MESSAGES_A_DAY)));
        $report = $this->send(Report::KIND_ISSUE);
        $this->assertNull($service->addFromMember($report, 'x'));

        for ($i = 1; $i < ReportService::MESSAGES_A_DAY; $i++) {
            $this->assertNull($service->addFromMember($report, 'x'));
        }
        $this->assertSame('too_many', $service->addFromMember($report, 'x'));
    }

    public function test_what_waits_is_counted_by_kind_and_corporation(): void
    {
        $service = new ReportService();
        $this->send(Report::KIND_ISSUE);
        $this->send(Report::KIND_INCIDENT);
        $this->assertSame(2, $service->waiting(Report::KINDS, null));
        $this->assertSame(1, $service->waiting([Report::KIND_ISSUE], null));
        $this->assertSame(0, $service->waiting(Report::KINDS, [98000002]));
        $this->assertSame(0, $service->waiting([], null));
        // Their own are for somebody else to answer.
        $this->assertSame(0, $service->waiting(Report::KINDS, null, self::MEMBER));
        $this->assertSame(2, $service->waiting(Report::KINDS, null, self::HR));
    }

    public function test_deleting_takes_what_was_said_with_it(): void
    {
        $service = new ReportService();
        $gone = $this->send(Report::KIND_ISSUE);
        $kept = $this->send(Report::KIND_ISSUE);
        $service->addFromMember($gone, 'x');
        $service->addFromMember($kept, 'x');
        $service->delete($gone);
        $this->assertSame([$kept->id], array_column(Rows::all('hr_manager_reports'), 'id'));
        $this->assertSame([$kept->id], array_column(Rows::all('hr_manager_report_messages'), 'report_id'));
        $this->assertSame([$kept->id], array_column(Rows::all('hr_manager_timeline'), 'subject_id'));
    }

    /** The log is read by people who may see it and not the report, so it never copies one. */
    public function test_the_activity_log_never_copies_what_was_written(): void
    {
        $copied = (new \ReflectionClass(AuditService::class))->getConstant('SAFE_INPUT_KEYS');
        $this->assertSame([], array_values(array_intersect($copied, ['subject', 'about', 'body', 'kind', 'why'])));
        $this->assertArrayHasKey('hr-manager.reports.write', AuditService::WRITE_ACTIONS);
        $this->assertArrayHasKey('hr-manager.reports.status', AuditService::WRITE_ACTIONS);
        $this->assertArrayHasKey('hr-manager.reports.destroy', AuditService::WRITE_ACTIONS);
    }

    public function test_the_tab_waits_for_the_tables(): void
    {
        $this->assertSame('reports', MemberAreaService::tab('reports', false, false, true));
        $this->assertSame('overview', MemberAreaService::tab('reports', false, false, false));
    }

    /** SeAT hides the whole menu from anybody without one of the heading's permissions. */
    public function test_everybody_with_a_menu_entry_can_open_the_menu(): void
    {
        $menu = (require dirname(__DIR__, 2) . '/src/Config/Menu/package.sidebar.php')['hr-manager'];
        foreach ($menu['entries'] as $entry) {
            foreach ((array) $entry['permission'] as $permission) {
                // SeAT admins pass every permission, so theirs is never needed.
                if (!in_array($permission, ['hr-manager.view', 'global.superuser'], true)) {
                    $this->assertContains($permission, $menu['permission'], $entry['name']);
                }
            }
        }
    }
}
