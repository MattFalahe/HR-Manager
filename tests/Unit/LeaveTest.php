<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Leave;
use HrManager\Models\PlayerStatus;
use HrManager\Services\ClassifierService;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\HistoryEventService;
use HrManager\Services\LeaveService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/** Leave of absence, from asking for it to being back. Today is 8 November 2026. */
class LeaveTest extends TestCase
{
    private const CORP = 98000001;
    private const MEMBER = 14;
    private const HR = 2;

    private \ArrayObject $sent;

    /** Accounts HR has seen leave the corp. */
    private \ArrayObject $gone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = new \ArrayObject();
        $this->gone = new \ArrayObject();
        foreach (['settings', 'leaves', 'player_status', 'member_history_events'] as $table) {
            Rows::table('hr_manager_' . $table, []);
        }
        Rows::table('users', [['id' => self::MEMBER, 'main_character_id' => 140], ['id' => self::HR, 'main_character_id' => 20]]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::MEMBER, 'character_id' => 140, 'deleted_at' => null],
            ['user_id' => self::HR, 'character_id' => 20, 'deleted_at' => null],
        ]);
        Rows::table('character_affiliations', [['character_id' => 140, 'corporation_id' => self::CORP], ['character_id' => 20, 'corporation_id' => self::CORP]]);
        Rows::table('character_infos', [['character_id' => 140, 'name' => 'Test Main'], ['character_id' => 20, 'name' => 'Test Officer']]);
        $this->webhook(['notify_leave_requested']);

        $webhooks = new class($this->sent) extends WebhookService {
            public function __construct(private \ArrayObject $sent)
            {
            }

            public function sendDiscordWebhook($webhook, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->sent[] = ['to' => $webhook->id, 'pings' => !$suppressRole, 'embed' => $embed];

                return true;
            }
        };
        Container::bind(WebhookService::class, $webhooks);
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new NotificationService($webhooks));
        Container::bind(HistoryEventService::class, new class extends HistoryEventService {
            public function record(string $eventType, array $payload, array $context = []): ?\HrManager\Models\MemberHistoryEvent
            {
                Rows::table('test_history', array_merge(Rows::all('test_history'), [['id' => 0, 'type' => $eventType, 'reason' => $payload['reason'], 'actor' => $context['actor_user_id']]]));

                return null;
            }
        });
        Rows::table('test_history', []);
        Container::bind(CorpPresenceService::class, new class($this->gone) extends CorpPresenceService {
            public function __construct(private \ArrayObject $gone)
            {
            }

            public function hasLeft(int $userId, int $corporationId): bool
            {
                return in_array($userId, (array) $this->gone, true);
            }

            public function isInCorp(int $userId, int $corporationId): bool
            {
                return !$this->hasLeft($userId, $corporationId);
            }
        });
    }

    /** One webhook for each list of boxes that are ticked. */
    private function webhook(array ...$ticked): void
    {
        Rows::table('hr_manager_webhook_configurations', array_map(
            fn (int $i, array $boxes) => ['id' => $i + 1, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP] + array_fill_keys($boxes, 1),
            array_keys($ticked),
            $ticked
        ));
    }

    private function service(): LeaveService
    {
        return new LeaveService();
    }

    private function ask(string $from = '2026-11-20', string $to = '2026-12-04', string $reason = 'Moving house'): ?string
    {
        return $this->service()->ask(self::MEMBER, self::CORP, $from, $to, $reason);
    }

    private function leave(int $id = 1): Leave
    {
        return Leave::where('id', $id)->first();
    }

    private function player(): ?PlayerStatus
    {
        return PlayerStatus::where('user_id', self::MEMBER)->first();
    }

    private function on(string $day): array
    {
        Carbon::setTestNow(Carbon::parse($day . ' 00:04:00'));

        return $this->service()->tick();
    }

    /** @return array<int, string> what was said since the last look */
    private function said(): array
    {
        $said = array_map(function ($m) {
            array_walk_recursive($m['embed'], function ($value, $key) use (&$text) {
                $text ??= $key === 'description' ? strtok($value, "\n") : null;
            });

            return $m['to'] . ($m['pings'] ? '! ' : ': ') . $text;
        }, (array) $this->sent);
        $this->sent->exchangeArray([]);

        return array_values($said);
    }

    public function test_asking_tells_hr_the_days_and_never_why(): void
    {
        $this->assertNull($this->ask());
        $this->assertStringNotContainsString('Moving house', json_encode((array) $this->sent));
        $this->assertSame(['1! **Test Main** asks for leave from **20 Nov 2026** to **4 Dec 2026**, 15 days.'], $this->said());

        $leave = $this->leave();
        $this->assertSame(['new', 'Moving house', 140, false], [$leave->status, $leave->reason, $leave->main_character_id, $leave->by_hr]);
        $this->assertNull($this->player(), 'nothing changes before HR has answered');
    }

    public function test_dates_that_make_no_sense_are_refused(): void
    {
        foreach ([
            ['', '2026-12-04', 'need_dates'], ['2026-11-20', '31.12.2026', 'need_dates'], ['2026-02-30', '2026-12-04', 'need_dates'],
            ['2026-11-07', '2026-12-04', 'from_past'], ['2026-11-20', '2026-11-19', 'to_before_from'],
            ['2027-11-09', '2027-11-10', 'too_far'], ['2026-11-08', '2027-11-08', 'too_many_days'],
        ] as [$from, $to, $problem]) {
            $this->assertSame($problem, $this->ask($from, $to), "$from to $to");
        }
        $this->assertSame('need_dates', $this->service()->ask(self::MEMBER, self::CORP, ['x'], null, ['y']));
        $this->assertSame('too_long', $this->ask(reason: str_repeat('x', LeaveService::MAX_TEXT + 1)));
        $this->assertSame([], Rows::all('hr_manager_leaves'));

        $this->assertNull($this->ask('2026-11-08', '2027-11-07'), 'today, for a whole year');
        $this->assertSame(365, $this->leave()->days());
    }

    public function test_two_never_share_a_day(): void
    {
        $this->ask();
        $this->assertSame('overlaps', $this->ask('2026-12-04', '2026-12-10'));
        $this->assertSame('overlaps', $this->ask('2026-11-10', '2026-12-30'));
        $this->assertNull($this->ask('2026-12-05', '2026-12-10'), 'the day after');

        $this->service()->end($this->leave());
        $this->assertNull($this->ask(), 'one that was taken back is not in the way');
    }

    public function test_a_day_has_a_limit(): void
    {
        for ($i = 1; $i <= LeaveService::A_DAY; $i++) {
            $this->assertNull($this->ask());
            $this->service()->end($this->leave($i));
        }
        $this->assertSame('too_many', $this->ask());
    }

    public function test_it_begins_and_ends_by_itself(): void
    {
        $this->ask();
        $this->said();
        $this->assertNull($this->service()->approve($this->leave(), self::HR, 'Enjoy'));
        $this->assertSame(['1: **Test Officer** approved leave for **Test Main** from **20 Nov 2026** to **4 Dec 2026**.'], $this->said());
        $this->assertTrue($this->leave()->member_unread);
        $this->assertSame('Enjoy', $this->leave()->answer);

        $this->assertSame(['started' => 0, 'over' => 0, 'lapsed' => 0], $this->on('2026-11-19'));
        $this->assertNull($this->player());

        $this->assertSame(1, $this->on('2026-11-20')['started']);
        $this->assertSame(['loa', '2026-12-04', self::HR], [$this->player()->status, $this->player()->loa_until->toDateString(), $this->player()->status_set_by]);
        $this->assertStringNotContainsString('Moving', (string) $this->player()->reason, 'directors see that page and did not get to read it');
        $this->assertSame(['1: **Test Main** is on leave until **4 Dec 2026**. Being away does not count against them until then.'], $this->said());

        $this->assertSame(0, array_sum($this->on('2026-12-04')), 'the last day still counts');
        $this->assertTrue($this->player()->isLoaActive());
        $this->assertSame(1, $this->on('2026-12-05')['over']);
        $this->assertSame('active', $this->player()->status);
        $this->assertNull($this->player()->loa_until);
        $this->assertSame(['over', '2026-12-05', false], [$this->leave()->status, $this->leave()->back_on->toDateString(), $this->leave()->member_unread]);
        $this->assertSame(['1: The leave of **Test Main** ended on **4 Dec 2026**. Inactivity counts again from today.'], $this->said());
        $this->assertSame(['hr.player.loa_marked', 'hr.player.loa_ended'], array_column(Rows::all('test_history'), 'type'));
        $this->assertSame([self::HR, null], array_column(Rows::all('test_history'), 'actor'), 'who approved it, and nobody for the end');
        $this->assertSame(0, array_sum($this->on('2026-12-06')));
        $this->assertSame([], $this->said());
    }

    public function test_leave_from_today_begins_at_once(): void
    {
        $this->webhook(['notify_leave_requested'], ['notify_loa_marked'], ['notify_leave_requested', 'notify_loa_marked', 'notify_status_cleared'], ['notify_status_cleared']);
        $this->ask('2026-11-08', '2026-11-10');
        $this->said();
        $this->service()->approve($this->leave(), self::HR, '');
        $this->assertSame('loa', $this->player()->status);
        $said = $this->said();
        $this->assertCount(3, $said, implode("\n", $said));
        $this->assertStringStartsWith('1: **Test Officer** approved', $said[0]);
        $this->assertStringStartsWith('3: **Test Officer** approved', $said[1]);
        $this->assertStringStartsWith('2! **Test Main** is on leave until', $said[2], 'who only hears of leave, not of requests');

        $this->on('2026-11-11');
        $this->assertSame(['1:', '3:', '4!'], array_map(fn ($s) => substr($s, 0, 2), $this->said()), 'each of them once');
    }

    public function test_a_late_answer_begins_it_now_and_a_very_late_one_is_no_use(): void
    {
        $this->ask();
        Carbon::setTestNow('2026-11-25 18:00:00');
        $this->assertNull($this->service()->approve($this->leave(), self::HR, null));
        $this->assertSame('running', $this->leave()->status);

        $this->ask('2027-01-01', '2027-01-02');
        $this->said();
        $this->assertSame(['started' => 0, 'over' => 1, 'lapsed' => 1], $this->on('2027-01-03'));
        $this->assertSame(['lapsed', true], [$this->leave(2)->status, $this->leave(2)->member_unread]);
        $this->assertStringContainsString('Nobody answered **Test Main**, who asked for leave from **1 Jan 2027** to **2 Jan 2027**.', implode('', $this->said()));
        $this->assertSame('already_closed', $this->service()->approve($this->leave(2), self::HR, null));
    }

    public function test_who_may_say_yes_and_when_it_is_no_use(): void
    {
        $this->ask();
        $this->assertSame('own', $this->service()->approve($this->leave(), self::MEMBER, ''));
        $this->assertSame('own', $this->service()->decline($this->leave(), self::MEMBER, ''));
        $this->assertSame('too_long', $this->service()->decline($this->leave(), self::HR, str_repeat('x', LeaveService::MAX_TEXT + 1)));
        $this->assertSame('already_closed', $this->service()->stop($this->leave(), self::HR, ''), 'a request is declined, not ended');

        Rows::table('hr_manager_player_status', [['id' => 1, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'marked_for_purge']]);
        $this->assertSame('purge_open', $this->service()->approve($this->leave(), self::HR, ''));
        Rows::table('hr_manager_player_status', []);

        Rows::table('character_affiliations', [['character_id' => 140, 'corporation_id' => 98000009]]);
        $this->assertSame('left_corp', $this->service()->approve($this->leave(), self::HR, ''));
        $this->assertSame('new', $this->leave()->status);
    }

    public function test_a_no_can_become_a_yes(): void
    {
        $this->ask();
        $stale = $this->leave();
        $this->said();
        $this->assertNull($this->service()->decline($this->leave(), self::HR, 'We need you that week'));
        $this->assertSame(['1: **Test Officer** declined leave for **Test Main** from **20 Nov 2026** to **4 Dec 2026**.'], $this->said());
        $this->assertSame('already_closed', $this->service()->decline($this->leave(), self::HR, ''));
        $this->assertSame('already_closed', $this->service()->approve($stale, self::HR, ''), 'a page that was open since before');

        $this->ask('2026-12-01', '2026-12-02');
        $this->assertSame('overlaps_other', $this->service()->approve($this->leave(1), self::HR, ''));
        $this->service()->end($this->leave(2));
        $this->assertNull($this->service()->approve($this->leave(1), self::HR, ''));
        $this->assertSame('approved', $this->leave(1)->status);
    }

    public function test_the_member_can_take_it_back_or_be_back_early(): void
    {
        $this->ask();
        $this->service()->approve($this->leave(), self::HR, '');
        $this->said();
        $this->assertNull($this->service()->end($this->leave()));
        $this->assertSame(['withdrawn', null], [$this->leave()->status, $this->leave()->back_on]);
        $this->assertSame(['1: **Test Main** no longer wants leave from **20 Nov 2026** to **4 Dec 2026**.'], $this->said());
        $this->assertNull($this->player());
        $this->assertSame('already_closed', $this->service()->end($this->leave()));

        $this->ask();
        $this->service()->approve($this->leave(2), self::HR, '');
        $this->on('2026-11-20');
        $this->said();
        Carbon::setTestNow('2026-11-25 20:00:00');
        $this->assertNull($this->service()->end($this->leave(2)));
        $this->assertSame(['over', '2026-11-25'], [$this->leave(2)->status, $this->leave(2)->back_on->toDateString()]);
        $this->assertSame('active', $this->player()->status);
        $this->assertSame(['1: **Test Main** is back from leave. It would have run until **4 Dec 2026**.'], $this->said());
        $this->assertSame(self::MEMBER, array_column(Rows::all('test_history'), 'actor')[1]);
    }

    public function test_hr_can_end_it(): void
    {
        $this->ask();
        $this->service()->approve($this->leave(), self::HR, '');
        $this->said();
        $this->assertNull($this->service()->stop($this->leave(), self::HR, ''));
        $this->assertSame(['stopped', null, true], [$this->leave()->status, $this->leave()->back_on, $this->leave()->member_unread]);
        $this->assertSame(['1: **Test Officer** took back the leave of **Test Main** from **20 Nov 2026** to **4 Dec 2026**.'], $this->said());

        $this->ask('2026-11-08', '2026-11-10');
        $this->service()->approve($this->leave(2), self::HR, '');
        $this->said();
        $this->service()->stop($this->leave(2), self::HR, 'Come back please');
        $this->assertSame(['stopped', '2026-11-08', 'active'], [$this->leave(2)->status, $this->leave(2)->back_on->toDateString(), $this->player()->status]);
        $this->assertSame(['1: **Test Officer** ended the leave of **Test Main**. It would have run until **10 Nov 2026**.'], $this->said());
    }

    /** Set on the player page: no request, but it ends by itself like one. */
    public function test_leave_a_director_sets_ends_by_itself(): void
    {
        $status = PlayerStatus::create(['user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'loa', 'loa_until' => '2026-11-15', 'reason' => 'Told me on voice']);
        $this->service()->setByDirector($status, self::HR);
        $leave = $this->leave();
        $this->assertSame(['running', true, '2026-11-08', '2026-11-15', null], [$leave->status, $leave->by_hr, $leave->starts_on->toDateString(), $leave->ends_on->toDateString(), $leave->reason]);
        $this->assertSame([], $this->said(), 'the player page has said it already');

        $status->update(['loa_until' => '2026-11-18']);
        $this->service()->setByDirector($status, self::HR);
        $this->assertCount(1, Rows::all('hr_manager_leaves'));

        $this->on('2026-11-16');
        $this->assertSame('loa', $this->player()->status);
        $this->on('2026-11-19');
        $this->assertSame(['over', 'active'], [$this->leave()->status, $this->player()->status]);
    }

    public function test_a_director_can_leave_the_end_open_and_clear_it(): void
    {
        $this->webhook(['notify_leave_requested'], ['notify_leave_requested', 'notify_status_cleared']);
        $status = PlayerStatus::create(['user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'loa', 'loa_until' => null]);
        $this->service()->setByDirector($status, self::HR);
        $this->on('2027-11-08');
        $this->assertSame(['running', null, null], [$this->leave()->status, $this->leave()->ends_on, $this->leave()->days()]);
        $this->assertSame('overlaps', $this->ask('2027-12-01', '2027-12-02'));

        $this->said();
        $this->service()->clearedByDirector(self::MEMBER, self::CORP, self::HR);
        $this->assertSame('stopped', $this->leave()->status);
        $this->assertSame(['1: **Test Officer** ended the leave of **Test Main**. It would have run without an end date.'], $this->said(), 'the other has heard that the status was cleared');
    }

    public function test_a_directors_dates_replace_what_was_approved(): void
    {
        $this->ask();
        $this->service()->approve($this->leave(), self::HR, '');
        $status = PlayerStatus::create(['user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'loa', 'loa_until' => '2026-11-20']);
        $this->service()->setByDirector($status, self::HR);
        $this->assertSame(['stopped', 'running'], [$this->leave(1)->status, $this->leave(2)->status]);
    }

    public function test_leave_from_before_the_update_is_left_alone(): void
    {
        Rows::table('hr_manager_player_status', [['id' => 1, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'loa', 'loa_until' => '2026-10-01', 'reason' => 'Old']]);
        $before = Rows::all('hr_manager_player_status');
        $this->on('2026-11-09');
        $this->service()->clearedByDirector(self::MEMBER, self::CORP, self::HR);
        $this->assertSame($before, Rows::all('hr_manager_player_status'));
        $this->assertNull($this->service()->backSince(self::MEMBER, self::CORP));
    }

    public function test_a_purge_wins_and_the_leave_carries_on_when_it_is_cancelled(): void
    {
        $this->ask();
        $this->service()->approve($this->leave(), self::HR, '');
        $purge = PlayerStatus::create(['user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'marked_for_purge']);
        $this->said();
        $this->assertSame(0, $this->on('2026-11-20')['started']);
        $this->assertSame(['approved', 'marked_for_purge'], [$this->leave()->status, $this->player()->status]);

        $purge->update(['status' => 'active']);
        $this->assertSame(1, $this->on('2026-11-21')['started']);
        $this->assertSame('loa', $this->player()->status);

        $this->player()->update(['status' => 'marked_for_purge', 'loa_until' => null]);
        $this->on('2026-11-22');
        $this->assertSame('marked_for_purge', $this->player()->status);
        $this->player()->update(['status' => 'active']);
        $this->said();
        $this->service()->carryOnAfterPurge(self::MEMBER, self::CORP);
        $this->assertSame(['loa', '2026-12-04'], [$this->player()->status, $this->player()->loa_until->toDateString()]);
        $this->assertSame([], $this->said());

        $this->player()->update(['status' => 'marked_for_purge', 'loa_until' => null]);
        $this->on('2026-12-05');
        $this->assertSame(['over', 'marked_for_purge'], [$this->leave()->status, $this->player()->status], 'ending the leave does not cancel a purge');
    }

    public function test_one_after_the_other_is_one_absence(): void
    {
        $this->ask('2026-11-08', '2026-11-10');
        $this->ask('2026-11-11', '2026-11-12');
        $this->service()->approve($this->leave(1), self::HR, '');
        $this->service()->approve($this->leave(2), self::HR, '');
        $this->said();
        $this->on('2026-11-11');
        $this->assertSame(['over', 'running'], [$this->leave(1)->status, $this->leave(2)->status]);
        $this->assertSame('2026-11-12', $this->player()->loa_until->toDateString());
        $this->assertSame(['1: **Test Main** is on leave until **12 Nov 2026**. Being away does not count against them until then.'], $this->said());
    }

    public function test_somebody_who_left_the_corp_is_not_on_leave(): void
    {
        $this->ask('2026-11-08', '2026-11-20');
        $this->service()->approve($this->leave(), self::HR, '');
        $this->said();
        $this->gone[] = self::MEMBER;
        $this->on('2026-11-09');
        $this->assertSame(['over', 'active'], [$this->leave()->status, $this->player()->status]);
        $this->assertSame([], $this->said(), 'that they left is a message of its own');
    }

    public function test_inactivity_counts_from_the_day_they_are_back(): void
    {
        $this->assertNull($this->service()->backSince(self::MEMBER, self::CORP));
        Rows::table('hr_manager_leaves', [
            ['id' => 1, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'over', 'back_on' => '2026-11-05'],
            ['id' => 2, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'over', 'back_on' => '2026-08-01'],
            ['id' => 3, 'user_id' => self::MEMBER, 'corporation_id' => self::CORP, 'status' => 'new', 'back_on' => null],
            ['id' => 4, 'user_id' => 99, 'corporation_id' => self::CORP, 'status' => 'over', 'back_on' => '2026-11-07'],
        ]);
        $back = $this->service()->backSince(self::MEMBER, self::CORP);
        $this->assertSame('2026-11-05', $back->toDateString());

        $idle = new \ReflectionMethod(ClassifierService::class, 'daysInactive');
        $idle->setAccessible(true);
        $this->assertSame(3, $idle->invoke(null, Carbon::parse('2026-08-01'), $back));
        $this->assertSame(1, $idle->invoke(null, Carbon::parse('2026-11-07 10:00:00'), $back), 'seen since');
        $this->assertSame(3, $idle->invoke(null, null, $back));
        $this->assertSame(9999, $idle->invoke(null, null, null));
        $this->assertSame(99, $idle->invoke(null, Carbon::parse('2026-08-01'), null));
    }

    public function test_what_waits_leaves_out_your_own_and_other_corps(): void
    {
        $this->ask();
        $user = fn (int $id, string ...$has) => new class($id, $has) {
            public function __construct(public int $id, private array $has)
            {
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->has, true);
            }
        };
        $this->assertSame(1, $this->service()->toDecide($user(self::HR, 'hr-manager.leave'), [self::CORP]));
        $this->assertSame(1, $this->service()->toDecide($user(self::HR, 'hr-manager.admin'), null));
        $this->assertSame(0, $this->service()->toDecide($user(self::HR, 'hr-manager.leave'), [98000009]));
        $this->assertSame(0, $this->service()->toDecide($user(self::MEMBER, 'hr-manager.leave'), [self::CORP]));
        $this->assertSame(0, $this->service()->toDecide($user(self::HR, 'hr-manager.director', 'hr-manager.recruiter'), null), 'no other permission brings it');
        $this->assertFalse(LeaveService::mayHandle(null));
    }

    public function test_a_type_that_is_switched_off_stays_quiet(): void
    {
        $this->webhook(['notify_leave_requested', 'notify_loa_marked']);
        Rows::table('hr_manager_settings', [['id' => 1, 'key' => 'notif_enabled_leave_requested', 'value' => '0', 'type' => 'boolean']]);
        $this->ask('2026-11-08', '2026-11-10');
        $this->service()->approve($this->leave(), self::HR, '');
        $said = $this->said();
        $this->assertCount(1, $said, implode("\n", $said));
        $this->assertStringStartsWith('1! **Test Main** is on leave', $said[0]);
    }
}
