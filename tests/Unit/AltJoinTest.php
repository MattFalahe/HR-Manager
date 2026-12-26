<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\AltRequest;
use HrManager\Models\MembershipEvent;
use HrManager\Services\AltJoinService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Whose decision it was that an alt is in the corporation. */
class AltJoinTest extends TestCase
{
    private const CORP = 98000001;
    private const ALT = 141;
    private const MEMBER = 14;
    private const HR = 2;

    private AltJoinService $joins;
    private \ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 12:00:00');

        $this->sent = new \ArrayObject();
        foreach (['hr_manager_settings', 'hr_manager_alt_requests', 'hr_manager_applications', 'hr_manager_membership_events'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('users', [['id' => self::MEMBER, 'main_character_id' => 140], ['id' => self::HR, 'main_character_id' => 20]]);
        Rows::table('character_infos', [['character_id' => 140, 'name' => 'Test Main'], ['character_id' => self::ALT, 'name' => 'Test Alt'], ['character_id' => 20, 'name' => 'Test Recruiter']]);
        Rows::table('hr_manager_webhook_configurations', [['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_member_joined' => 1]]);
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
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new NotificationService($webhooks));
        $this->joins = new AltJoinService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function request(string $status, array $extra = []): void
    {
        Rows::table('hr_manager_alt_requests', [$extra + [
            'id' => 5, 'corporation_id' => self::CORP, 'user_id' => self::MEMBER, 'character_id' => self::ALT, 'status' => $status,
            'handled_by_user_id' => self::HR, 'handled_by_character_id' => 20, 'handled_at' => '2026-12-20 10:00:00',
            'created_at' => '2026-12-19 10:00:00', 'updated_at' => '2026-12-20 10:00:00',
        ]]);
    }

    private function how(): string
    {
        return $this->joins->onRecord(self::CORP, self::ALT)['how'];
    }

    private function joined(array $extra = []): MembershipEvent
    {
        Rows::table('hr_manager_membership_events', [$extra + [
            'id' => 8, 'corporation_id' => self::CORP, 'character_id' => self::ALT, 'change_type' => 'joined',
            'classification' => MembershipEvent::CLASS_ALT_NO_REQUEST, 'reviewed_at' => null, 'reviewed_by' => null, 'review_note' => null,
        ]]);

        return MembershipEvent::where('id', 8)->first();
    }

    public function test_what_is_on_record(): void
    {
        $this->assertSame('nothing', $this->how());
        foreach (['new' => 'asked', 'invited' => 'invited', 'joined' => 'invited', 'declined' => 'declined', 'withdrawn' => 'withdrawn'] as $status => $how) {
            $this->request($status);
            $this->assertSame($how, $this->how(), $status);
        }
        $this->request('joined', ['handled_by_user_id' => null, 'handled_by_character_id' => null, 'handled_at' => null]);
        $this->assertSame('asked', $this->how(), 'closed by itself, with nobody having sent anything');
    }

    public function test_an_application_somebody_accepted_is_a_name_too(): void
    {
        Rows::table('hr_manager_applications', [['id' => 1, 'corporation_id' => self::CORP, 'character_id' => self::ALT, 'status' => 'accepted', 'decided_at' => '2026-12-20 10:00:00', 'decided_by' => self::HR]]);
        $this->assertSame(['accepted', self::HR], [$this->how(), $this->joins->onRecord(self::CORP, self::ALT)['by_user_id']]);

        Rows::table('hr_manager_applications', [['id' => 1, 'corporation_id' => self::CORP, 'character_id' => self::ALT, 'status' => 'rejected', 'decided_at' => '2026-12-20 10:00:00', 'decided_by' => self::HR]]);
        $this->assertSame('nothing', $this->how());
    }

    public function test_the_invite_of_an_earlier_time_does_not_count_for_this_one(): void
    {
        $this->request('joined');
        Rows::table('hr_manager_membership_events', [['id' => 7, 'corporation_id' => self::CORP, 'character_id' => self::ALT, 'change_type' => 'left', 'created_at' => '2026-12-22 10:00:00']]);
        $this->assertSame('nothing', $this->how());

        $this->request('invited', ['handled_at' => '2026-12-24 10:00:00', 'updated_at' => '2026-12-24 10:00:00']);
        $this->assertSame('invited', $this->how());
    }

    public function test_putting_it_on_record(): void
    {
        $event = $this->joined();
        $this->assertSame(1, $this->joins->waiting([self::CORP]));
        $this->assertSame(0, $this->joins->waiting([98000009]), 'not for a corporation somebody has nothing to do with');
        $this->assertSame('say_who', $this->joins->explain($event, self::HR, false, "  \r\n "));
        $this->assertSame('say_who', $this->joins->explain($event, self::HR, false, ['x']));
        $this->assertSame('too_long', $this->joins->explain($event, self::HR, true, str_repeat('x', 401)));
        $this->assertSame(1, $this->joins->waiting(null));

        $this->assertNull($this->joins->explain($event, self::HR, false, ' Cat let it in '));
        $this->assertSame('already_said', $this->joins->explain($event, 99, true, null), 'the first answer is kept');
        $row = Rows::all('hr_manager_membership_events')[0];
        $this->assertSame(['Cat let it in', self::HR, '2026-12-26 12:00:00'], [$row['review_note'], $row['reviewed_by'], $row['reviewed_at']]);
        $this->assertSame(0, $this->joins->waiting(null));
    }

    public function test_marking_the_invite_as_sent_afterwards_answers_it(): void
    {
        $this->request('invited');
        $this->joined();
        $this->joins->invited(AltRequest::where('id', 5)->first());
        $row = Rows::all('hr_manager_membership_events')[0];
        $this->assertSame(['I invited it.', self::HR], [$row['review_note'], $row['reviewed_by']]);
    }

    public function test_each_corporation_decides_whether_it_wants_this(): void
    {
        $this->assertTrue(AltJoinService::expected(self::CORP));
        AltJoinService::saveExpected([self::CORP => '0', 98000009 => '0'], [self::CORP]);
        $this->assertFalse(AltJoinService::expected(self::CORP));
        $this->assertTrue(AltJoinService::expected(98000009), 'not one the page did not show');
        AltJoinService::saveExpected([], [self::CORP]);
        $this->assertFalse(AltJoinService::expected(self::CORP), 'a form without it changes nothing');
    }

    private function message(string $type, ?array $invite): array
    {
        $this->sent->exchangeArray([]);
        app(NotificationService::class)->notifyMemberJoined(self::CORP, self::ALT, $type, 140, $invite);
        $this->assertCount(1, $this->sent);

        return $this->sent[0] + ['invite' => array_column($this->sent[0]['fields'], 'value', 'name')['Invite'] ?? null];
    }

    public function test_the_message_says_who_sent_the_invite_or_that_nobody_knows(): void
    {
        $this->request('invited');
        $sent = $this->message('known_alt', $this->joins->onRecord(self::CORP, self::ALT));
        $this->assertSame('Member joined', $sent['title']);
        $this->assertSame('Sent by Test Recruiter on 20 Dec 2026 10:00 EVE', $sent['invite']);

        Rows::table('hr_manager_alt_requests', []);
        $sent = $this->message('alt_no_request', $this->joins->onRecord(self::CORP, self::ALT));
        $this->assertSame('Alt joined without a request', $sent['title']);
        $this->assertStringContainsString('[ALT WITHOUT A REQUEST] **Test Alt**', $sent['description']);
        $this->assertStringContainsString('**Test Main**', $sent['description']);
        $this->assertSame('No alt request for this character', $sent['invite']);

        $this->assertNull($this->message('known_alt', null)['invite'], 'where nobody asks for requests nothing is said about one');
    }
}
