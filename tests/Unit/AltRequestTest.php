<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\AltRequest;
use HrManager\Services\AltRequestService;
use HrManager\Services\AuditService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Members asking for their own alts to be invited, and what becomes of it. */
class AltRequestTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000009;
    private const MEMBER = 14;
    private const HR = 2;

    private \ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = new \ArrayObject();
        Rows::table('hr_manager_settings', []);
        Rows::table('hr_manager_alt_requests', []);
        Rows::table('users', [['id' => self::MEMBER, 'main_character_id' => 140], ['id' => self::HR, 'main_character_id' => 20]]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::MEMBER, 'character_id' => 140, 'deleted_at' => null],
            ['user_id' => self::MEMBER, 'character_id' => 141, 'deleted_at' => null],
            ['user_id' => self::MEMBER, 'character_id' => 142, 'deleted_at' => null],
            ['user_id' => self::MEMBER, 'character_id' => 143, 'deleted_at' => '2026-10-01 00:00:00'],
            ['user_id' => self::HR, 'character_id' => 20, 'deleted_at' => null],
        ]);
        $this->corps([140 => self::CORP, 141 => self::ELSEWHERE, 143 => self::ELSEWHERE, 20 => self::CORP]);
        Rows::table('character_infos', [['character_id' => 140, 'name' => 'Test Main'], ['character_id' => 141, 'name' => 'Test Alt'], ['character_id' => 142, 'name' => 'Test Alt Two'], ['character_id' => 20, 'name' => 'Test Recruiter']]);
        $this->bindWebhook(1);

        $webhooks = new class($this->sent) extends WebhookService {
            public function __construct(private \ArrayObject $sent)
            {
            }

            public function sendDiscordWebhook($webhook, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->sent[] = $embed;

                return true;
            }
        };
        Container::bind(WebhookService::class, $webhooks);
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new NotificationService($webhooks));
    }

    private function corps(array $corps): void
    {
        Rows::table('character_affiliations', array_map(
            fn (int $character, int $corp) => ['character_id' => $character, 'corporation_id' => $corp],
            array_keys($corps),
            $corps
        ));
    }

    private function bindWebhook(int $on): void
    {
        Rows::table('hr_manager_webhook_configurations', [
            ['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_alt_requested' => $on],
        ]);
    }

    private function ask(int $character = 141, string $note = ''): ?string
    {
        return (new AltRequestService())->ask(self::MEMBER, self::CORP, $character, $note);
    }

    private function newest(): AltRequest
    {
        return AltRequest::where('user_id', self::MEMBER)->orderByDesc('id')->get()->first();
    }

    public function test_who_may_handle_them(): void
    {
        $holding = fn (string ...$permissions) => new class($permissions) {
            public function __construct(private array $permissions)
            {
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };
        foreach (['recruiter', 'personnel', 'director', 'admin'] as $enough) {
            $this->assertTrue(AltRequestService::mayHandle($holding("hr-manager.{$enough}")), $enough);
        }
        $this->assertFalse(AltRequestService::mayHandle($holding('hr-manager.view', 'hr-manager.member', 'hr-manager.surveys')));
        $this->assertFalse(AltRequestService::mayHandle(null));
    }

    public function test_asking_tells_hr_who_wants_which_alt(): void
    {
        $this->assertNull($this->ask(141, 'Mining alt'));
        $ask = $this->newest();
        $this->assertSame([AltRequest::STATUS_NEW, 140, 'Mining alt'], [$ask->status, $ask->main_character_id, $ask->note]);
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('Test Main', $this->sent[0]['description']);
        $this->assertStringContainsString('Test Alt', $this->sent[0]['description']);
        $this->assertStringContainsString('hr-manager.alt-requests.index', $this->sent[0]['description']);
        $this->assertSame(1, (new AltRequestService())->waiting([self::CORP]));
        $this->assertSame(0, (new AltRequestService())->waiting([self::ELSEWHERE]));
    }

    public function test_nobody_is_told_unless_a_webhook_is_bound(): void
    {
        $this->bindWebhook(0);
        $this->assertNull($this->ask());
        $this->assertCount(0, $this->sent);
    }

    /** SeAT has not looked up a character that was only just linked. */
    public function test_an_alt_seat_knows_no_corporation_for_can_be_asked_for(): void
    {
        $this->assertNull($this->ask(142));
        $facts = (new AltRequestService())->facts([$this->newest()]);
        $this->assertNull($facts[1]['corporation_id']);
    }

    public function test_what_cannot_be_asked_for(): void
    {
        $this->assertSame('not_yours', $this->ask(20));
        $this->assertSame('not_yours', $this->ask(143));
        $this->assertSame('not_yours', $this->ask(0));
        $this->assertSame('already_in', $this->ask(140));
        $this->assertSame('too_long', $this->ask(141, str_repeat('x', 501)));
        $this->assertNull($this->ask());
        $this->assertSame('already_asked', $this->ask());
        $this->assertCount(1, Rows::all('hr_manager_alt_requests'));
        $this->assertCount(1, $this->sent);
    }

    public function test_one_member_cannot_flood_the_channel(): void
    {
        $service = new AltRequestService();
        for ($i = 0; $i < AltRequestService::A_DAY; $i++) {
            $this->assertNull($this->ask());
            $service->withdraw($this->newest());
        }
        $this->assertSame('too_many', $this->ask());
        Carbon::setTestNow(Carbon::now()->addDay()->addMinute());
        $this->assertNull($this->ask());
    }

    public function test_the_member_hears_what_hr_did(): void
    {
        $service = new AltRequestService();
        $this->ask();
        $this->assertNull($service->answer($this->newest(), self::HR, AltRequest::STATUS_DECLINED, 'Not this month.'));
        $ask = $service->mine(self::MEMBER, self::CORP)[141];
        $this->assertSame([AltRequest::STATUS_DECLINED, 'Not this month.', 20], [$ask->status, $ask->answer, $ask->handled_by_character_id]);
        $this->assertTrue($ask->member_unread);

        $service->markRead(self::MEMBER, self::CORP);
        $this->assertFalse($service->mine(self::MEMBER, self::CORP)[141]->member_unread);

        // Somebody changed their mind.
        $this->assertNull($service->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, ''));
        $this->assertNull($this->newest()->answer);
        $this->assertTrue($this->newest()->member_unread);
        $this->assertSame(0, $service->waiting(null));
    }

    public function test_hr_can_only_say_invited_or_declined(): void
    {
        $service = new AltRequestService();
        $this->ask();
        foreach (['joined', 'withdrawn', 'new', '', null, ['invited']] as $status) {
            $this->assertSame('need_status', $service->answer($this->newest(), self::HR, $status, ''));
        }
        $service->withdraw($this->newest());
        $this->assertSame('already_closed', $service->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, ''));
        $this->assertSame('already_closed', $service->withdraw($this->newest()));
    }

    public function test_the_channel_hears_what_became_of_it(): void
    {
        $service = new AltRequestService();
        $this->ask();
        $service->answer($this->newest(), self::HR, AltRequest::STATUS_DECLINED, 'Not this month.');
        $this->assertCount(2, $this->sent);
        $this->assertSame('Alt invite declined', $this->sent[1]['title']);
        $this->assertStringContainsString('**Test Recruiter** declined a corp invite for **Test Alt**, an alt of **Test Main**.', $this->sent[1]['description']);
        $this->assertStringNotContainsString('Not this month.', $this->sent[1]['description'], 'the reason is between HR and the member');
        $service->answer($this->newest(), self::HR, AltRequest::STATUS_DECLINED, 'Next month.');
        $this->assertCount(2, $this->sent, 'only the reason changed');

        $this->assertNull($service->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, 'Fine then.'));
        $this->assertCount(3, $this->sent);
        $this->assertSame('Alt invite sent', $this->sent[2]['title']);
        $this->assertStringContainsString('**Test Recruiter** sent the corp invite for **Test Alt**, an alt of **Test Main**.', $this->sent[2]['description']);
        $this->assertStringNotContainsString('Fine then.', $this->sent[2]['description']);

        $twice = [$this->newest(), $this->newest()];
        $this->assertNull($service->withdraw($twice[0]));
        $this->assertSame('already_closed', $service->withdraw($twice[1]));
        $this->assertCount(4, $this->sent);
        $this->assertStringContainsString('**Test Main** no longer asks for a corp invite for their alt **Test Alt**.', $this->sent[3]['description']);
    }

    public function test_nobody_hears_of_an_invite_unless_a_webhook_is_bound(): void
    {
        $this->bindWebhook(0);
        $this->ask();
        $this->assertNull((new AltRequestService())->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, ''));
        $this->assertCount(0, $this->sent);
    }

    public function test_an_answer_is_kept_when_the_message_about_it_fails(): void
    {
        $this->ask();
        Container::bind(NotificationService::class, new class {
            public function notifyAltInvited(): void
            {
                throw new \RuntimeException('Discord is down');
            }
        });
        $this->assertNull((new AltRequestService())->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, ''));
        $this->assertSame(AltRequest::STATUS_INVITED, $this->newest()->status);
    }

    /** The invite is out in EVE, so saying no here would only confuse the member. */
    public function test_an_invite_that_was_sent_is_not_answered_again(): void
    {
        $service = new AltRequestService();
        $this->ask();
        $this->assertTrue($this->newest()->canBeAnswered());
        $onAnotherScreen = $this->newest();
        $service->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, 'Check your mail.');
        $this->assertFalse($this->newest()->canBeAnswered());

        // The second recruiter's page still says it is new.
        $this->assertSame(AltRequest::STATUS_NEW, $onAnotherScreen->status);
        foreach ([AltRequest::STATUS_DECLINED, AltRequest::STATUS_INVITED] as $status) {
            $this->assertSame('already_invited', $service->answer($onAnotherScreen, self::MEMBER, $status, 'No.'));
        }
        $ask = $this->newest();
        $this->assertSame([AltRequest::STATUS_INVITED, 'Check your mail.', self::HR], [$ask->status, $ask->answer, $ask->handled_by_user_id]);
        $this->assertCount(2, $this->sent, 'asked for, and sent once');

        // The member still can.
        $this->assertNull($service->withdraw($ask));
        $this->assertFalse($this->newest()->canBeAnswered());
    }

    /** @return array{0: string, 1: bool} */
    private function joined(array $history, array $listed = []): array
    {
        Rows::table('hr_manager_alt_requests', [[
            'id' => 9, 'corporation_id' => self::CORP, 'user_id' => self::MEMBER, 'character_id' => 141, 'status' => AltRequest::STATUS_JOINED,
            'created_at' => '2026-12-24 19:00:00', 'updated_at' => '2026-12-25 08:30:00',
        ]]);
        $rows = [];
        foreach ($history as $i => [$corp, $start]) {
            $rows[] = ['character_id' => 141, 'corporation_id' => $corp, 'start_date' => $start, 'record_id' => $i + 1];
        }
        Rows::table('character_corporation_histories', $rows);
        Rows::table('corporation_member_trackings', array_map(
            fn (array $r) => ['character_id' => 141, 'corporation_id' => $r[0], 'start_date' => $r[1]],
            $listed
        ));
        $joined = (new AltRequestService())->joinedAt([$this->newest()])[9];

        return [$joined['at']->format('Y-m-d H:i'), $joined['exact']];
    }

    public function test_when_the_alt_joined_is_the_time_eve_has(): void
    {
        $before = [self::ELSEWHERE, '2026-03-30 06:26:00'];
        $this->assertSame(['2026-12-24 21:10', true], $this->joined([$before, [self::CORP, '2026-12-24 21:10:00']]));
        // Asked for within the hour or so SeAT needs to notice a join.
        $this->assertSame(['2026-12-24 18:40', true], $this->joined([$before, [self::CORP, '2026-12-24 18:40:00']]));
        // In once before, long ago, and out and in again after the request closed.
        $this->assertSame(['2026-12-24 21:10', true], $this->joined([
            [self::CORP, '2024-01-01 10:00:00'], $before, [self::CORP, '2026-12-24 21:10:00'], [self::ELSEWHERE, '2027-01-02 09:00:00'], [self::CORP, '2027-02-02 09:00:00'],
        ]));
        // The character's own history is a day behind, the member list is not.
        $this->assertSame(['2026-12-24 21:10', true], $this->joined([$before], [[self::CORP, '2026-12-24 21:10:00']]));
    }

    public function test_when_the_alt_joined_is_not_guessed(): void
    {
        $closed = ['2026-12-25 08:30', false];
        $this->assertSame($closed, $this->joined([]));
        $this->assertSame($closed, $this->joined([[self::ELSEWHERE, '2026-03-30 06:26:00']]));
        $this->assertSame($closed, $this->joined([[self::CORP, '2024-01-01 10:00:00']]), 'an earlier time in the corp');
        $this->assertSame($closed, $this->joined([], [[self::CORP, '2027-02-02 09:00:00']]), 'joined again since');
        $this->assertSame($closed, $this->joined([], [[self::ELSEWHERE, '2026-12-24 21:10:00']]), 'another corp');

        $this->ask(142);
        $this->assertSame([], (new AltRequestService())->joinedAt([AltRequest::where('character_id', 142)->first()]), 'not in yet');
        $this->assertSame([], (new AltRequestService())->joinedAt([]));
    }

    /** Two open requests for one character would both need ticking off. */
    public function test_an_old_no_stays_a_no_once_the_member_asked_again(): void
    {
        $service = new AltRequestService();
        $this->ask();
        $first = $this->newest();
        $service->answer($first, self::HR, AltRequest::STATUS_DECLINED, '');
        $this->assertNull($this->ask());

        $this->assertSame('asked_again', $service->answer($first, self::HR, AltRequest::STATUS_INVITED, ''));
        $this->assertSame(AltRequest::STATUS_DECLINED, AltRequest::where('id', $first->id)->first()->status);
        $this->assertNull($service->answer($this->newest(), self::HR, AltRequest::STATUS_INVITED, ''));
    }

    public function test_it_closes_itself_when_the_alt_is_in(): void
    {
        $service = new AltRequestService();
        $this->ask(141);
        $this->ask(142);
        $service->answer(AltRequest::where('character_id', 141)->first(), self::HR, AltRequest::STATUS_INVITED, '');
        $this->assertSame(0, $service->settleJoined());

        $this->corps([140 => self::CORP, 141 => self::CORP, 142 => self::ELSEWHERE]);
        $this->assertSame(1, $service->settleJoined());
        $mine = $service->mine(self::MEMBER, self::CORP);
        $this->assertSame(AltRequest::STATUS_JOINED, $mine[141]->status);
        $this->assertFalse($mine[141]->member_unread);
        $this->assertSame(AltRequest::STATUS_NEW, $mine[142]->status);

        // It left again: the old request does not stand in the way of a new one.
        $this->corps([140 => self::CORP, 141 => self::ELSEWHERE]);
        $this->assertNull($this->ask(141));
        $this->assertSame(AltRequest::STATUS_NEW, $service->mine(self::MEMBER, self::CORP)[141]->status);
    }

    /** Whoever sends the invite should know when the member behind it has gone. */
    public function test_what_hr_is_told_about_the_account(): void
    {
        $service = new AltRequestService();
        $this->ask();
        $this->assertSame(['corporation_id' => self::ELSEWHERE, 'key_ok' => true, 'asker_in_corp' => true], $service->facts([$this->newest()])[1]);

        $this->corps([140 => self::ELSEWHERE, 141 => self::ELSEWHERE, 20 => self::CORP]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::MEMBER, 'character_id' => 140, 'deleted_at' => null],
            ['user_id' => self::MEMBER, 'character_id' => 141, 'deleted_at' => self::NOW],
        ]);
        $this->assertSame(['corporation_id' => self::ELSEWHERE, 'key_ok' => false, 'asker_in_corp' => false], $service->facts([$this->newest()])[1]);
        $this->assertSame([], $service->facts([]));
    }

    public function test_the_activity_log_has_words_for_it(): void
    {
        $this->assertArrayHasKey('hr-manager.alt-requests.update', AuditService::WRITE_ACTIONS);
    }
}
