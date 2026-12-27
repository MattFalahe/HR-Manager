<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Services\CorpPresenceService;
use HrManager\Services\HistoryEventService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\OnboardingService;
use HrManager\Services\PublicCorpLookupService;
use HrManager\Services\SeatConnectorService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Cache;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Who gets the welcome message, and what counts as having had it.
 *
 * A new member was never welcomed because SeAT still named their old corp when
 * the delay ran out, and the welcome was marked as sent with nothing posted.
 */
class OnboardingWelcomeTest extends TestCase
{
    private const CORP = 98000001;
    private const OLD_CORP = 1000072;
    private const PILOT = 2001;
    private const PLAYER = 600;
    private const RECRUITER = 7;

    /** What the webhook was asked to post. @var \ArrayObject<int, string> */
    private \ArrayObject $posted;

    /** Whether Discord takes it. */
    private \ArrayObject $discord;

    private \ArrayObject $linked;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posted  = new \ArrayObject();
        $this->discord = new \ArrayObject(['accepts' => true]);
        $this->linked  = new \ArrayObject(['discord' => '555']);

        Rows::table('hr_manager_settings', [
            ['key' => 'onboarding_welcome_enabled', 'value' => '1', 'type' => 'boolean'],
            ['key' => 'onboarding_welcome_delay_minutes', 'value' => '30', 'type' => 'integer'],
        ]);
        Rows::table('hr_manager_onboarding_templates', [[
            'corporation_id' => self::CORP, 'is_enabled' => 1, 'body' => 'Welcome to {corp}, {member}!', 'mention_role_ids' => '[]',
        ]]);
        Rows::table('hr_manager_webhook_configurations', [[
            'id' => 1, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_onboarding_welcome' => 1,
        ]]);
        Rows::table('corporation_infos', [['corporation_id' => self::CORP, 'name' => 'Test Corp']]);
        Rows::table('hr_manager_onboarding_welcomes', []);
        Rows::table('hr_manager_member_history_events', []);
        Rows::table('hr_manager_membership_events', [$this->event(1, 'joined', '2026-11-08 11:10:00')]);
        Rows::table('refresh_tokens', [['character_id' => self::PILOT, 'user_id' => self::PLAYER, 'deleted_at' => null]]);
        $this->memberList(true);
        $this->seatSays(self::OLD_CORP);

        $posted = $this->posted;
        $discord = $this->discord;
        $linked = $this->linked;
        Container::bind(CorpPresenceService::class, new CorpPresenceService(new PublicCorpLookupService()));
        Container::bind(WebhookService::class, new class($posted, $discord) {
            public function __construct(private \ArrayObject $posted, private \ArrayObject $discord)
            {
            }

            public function sendDiscordContent($webhook, string $content): bool
            {
                $this->posted->append($content);

                return $this->discord['accepts'];
            }
        });
        Container::bind(SeatConnectorService::class, new class($linked) {
            public function __construct(private \ArrayObject $linked)
            {
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function bustCache(int $userId): void
            {
            }

            public function getIdentityForUser(int $userId): array
            {
                return ['available' => $this->linked['discord'] !== null, 'connector_id' => $this->linked['discord']];
            }
        });
        Container::bind(NameResolutionService::class, new class {
            public function getCharacterName(int $characterId): ?string
            {
                return 'New Pilot';
            }
        });
        Container::bind(HistoryEventService::class, new class {
            public function record(string $type, array $payload, array $context = []): void
            {
                $rows = Rows::all('hr_manager_member_history_events');
                $rows[] = $context + ['id' => count($rows) + 1, 'event_type' => $type, 'occurred_at' => Carbon::now()->toDateTimeString()];
                Rows::table('hr_manager_member_history_events', $rows);
            }
        });
    }

    private function event(int $id, string $type, string $at): array
    {
        return [
            'id' => $id, 'corporation_id' => self::CORP, 'character_id' => self::PILOT,
            'change_type' => $type, 'created_at' => $at,
        ];
    }

    /** Is the pilot on the corp's member list, and on HR's copy of it? */
    private function memberList(bool $listed, string $firstSeen = '2026-11-08 11:10:00'): void
    {
        $row = ['corporation_id' => self::CORP, 'character_id' => self::PILOT, 'first_seen_at' => $firstSeen];
        $other = ['corporation_id' => self::CORP, 'character_id' => 9999, 'first_seen_at' => '2026-01-01 00:00:00'];
        Rows::table('corporation_members', $listed ? [$other, $row] : [$other]);
        Rows::table('hr_manager_corp_members', $listed ? [$other, $row] : [$other]);
    }

    private function seatSays(int $corporationId): void
    {
        Rows::table('character_affiliations', [['character_id' => self::PILOT, 'corporation_id' => $corporationId]]);
    }

    private function queue(string $sendAfter = '2026-11-08 11:40:00', ?string $sentAt = null): void
    {
        Rows::table('hr_manager_onboarding_welcomes', [[
            'id' => 1, 'corporation_id' => self::CORP, 'user_id' => self::PLAYER, 'character_id' => self::PILOT,
            'send_after' => $sendAfter, 'sent_at' => $sentAt, 'created_at' => '2026-11-08 11:10:00',
        ]]);
    }

    private function queued(): array
    {
        return Rows::all('hr_manager_onboarding_welcomes');
    }

    private function sweep(): array
    {
        return array_filter((new OnboardingService())->dispatchDue());
    }

    // -----------------------------------------------------------------

    public function testAWelcomeWaitsWhileSeatStillNamesTheOldCorp(): void
    {
        $this->queue();

        self::assertSame(['deferred' => 1], $this->sweep());
        self::assertNull($this->queued()[0]['sent_at'], 'Nobody was welcomed, so it must still be on the queue.');

        $this->seatSays(self::CORP);

        self::assertSame(['sent' => 1], $this->sweep());
        self::assertSame(['Welcome to Test Corp, <@555>!'], $this->posted->getArrayCopy());
        self::assertSame(self::NOW, $this->queued()[0]['sent_at']);
        self::assertSame([], $this->sweep(), 'Once is enough.');
    }

    public function testAMemberListThatSkipsSomebodyOnceDoesNotCostThemTheirWelcome(): void
    {
        $this->queue();
        $this->memberList(false);
        Rows::table('hr_manager_membership_events', [
            $this->event(1, 'joined', '2026-11-08 11:10:00'),
            $this->event(2, 'left', '2026-11-08 11:40:00'),
        ]);

        self::assertSame(['deferred' => 1], $this->sweep());

        // The next refresh names them again, and SeAT has caught up.
        $this->memberList(true, '2026-11-08 12:10:00');
        $this->seatSays(self::CORP);

        self::assertSame(['sent' => 1], $this->sweep());
    }

    public function testSomebodyWhoDidLeaveIsTakenOffTheQueue(): void
    {
        $this->queue();
        $this->memberList(false);
        Rows::table('hr_manager_membership_events', [
            $this->event(1, 'joined', '2026-11-08 06:10:00'),
            $this->event(2, 'left', '2026-11-08 08:40:00'),
        ]);

        self::assertSame(['dropped' => 1], $this->sweep());
        self::assertSame([], $this->queued(), 'Left on the queue as sent, it would read as a welcome they had.');
        self::assertCount(0, $this->posted);
    }

    public function testAWelcomeTheWebhookRefusesIsTriedAgain(): void
    {
        $this->queue();
        $this->seatSays(self::CORP);
        $this->discord['accepts'] = false;

        self::assertSame(['deferred' => 1], $this->sweep());
        self::assertSame([], Rows::all('hr_manager_member_history_events'));

        $this->discord['accepts'] = true;

        self::assertSame(['sent' => 1], $this->sweep());
        self::assertCount(1, Rows::all('hr_manager_member_history_events'));
    }

    public function testOneNobodyCouldReachForAWeekIsGivenUpOn(): void
    {
        $this->queue('2026-10-31 11:40:00');
        $this->seatSays(self::CORP);
        $this->linked['discord'] = null;

        self::assertSame(['expired' => 1], $this->sweep());
        self::assertSame([], $this->queued());
    }

    public function testNothingGoesOutByItselfOnceSwitchedOff(): void
    {
        $this->queue();
        $this->seatSays(self::CORP);
        Rows::table('hr_manager_settings', []);

        self::assertSame(['deferred' => 1], $this->sweep());
        self::assertCount(0, $this->posted);
    }

    /** Enable Webhooks is for all of them; it waits, so nobody goes without over an evening. */
    public function testItWaitsWhileWebhooksAreSwitchedOff(): void
    {
        $this->queue();
        $this->seatSays(self::CORP);
        $settings = Rows::all('hr_manager_settings');
        Rows::table('hr_manager_settings', [...$settings, ['key' => 'enable_webhooks', 'value' => '0', 'type' => 'boolean']]);

        self::assertSame(['deferred' => 1], $this->sweep());
        self::assertCount(0, $this->posted);

        Rows::table('hr_manager_settings', $settings);

        self::assertSame(['sent' => 1], $this->sweep());
    }

    public function testTheSweepSkipsSomebodyWelcomedByHand(): void
    {
        $this->queue();

        self::assertSame('sent', (new OnboardingService())->sendNow(self::CORP, self::PILOT, self::RECRUITER));
        $this->seatSays(self::CORP);

        self::assertSame([], $this->sweep());
        self::assertCount(1, $this->posted);

        $status = (new OnboardingService())->statusFor(self::CORP, self::PILOT);
        self::assertSame(['sent', self::RECRUITER], [$status['state'], $status['actor_user_id']]);
    }

    public function testSomebodyWelcomedByHandBeforeTheyJoinedIsNotQueuedHoweverLongItTook(): void
    {
        (new OnboardingService())->sendNow(self::CORP, self::PILOT, self::RECRUITER);

        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(45));
        (new OnboardingService())->enqueue(self::CORP, self::PLAYER, self::PILOT);

        self::assertCount(1, $this->queued());
    }

    public function testSomebodyWhoLeftAndCameBackLaterIsWelcomedAgain(): void
    {
        $this->queue('2026-09-01 11:40:00', '2026-09-01 11:41:00');
        Rows::table('hr_manager_membership_events', [
            $this->event(1, 'joined', '2026-09-01 11:10:00'),
            $this->event(2, 'left', '2026-09-20 08:40:00'),
            $this->event(3, 'joined', '2026-11-08 11:10:00'),
        ]);

        (new OnboardingService())->enqueue(self::CORP, self::PLAYER, self::PILOT);

        self::assertCount(2, $this->queued());
    }

    public function testTheButtonWorksWithTheAutomaticWelcomeOff(): void
    {
        Rows::table('hr_manager_settings', []);

        self::assertSame('sent', (new OnboardingService())->sendNow(self::CORP, self::PILOT, self::RECRUITER));
        self::assertCount(1, $this->posted);
    }

    public function testTheButtonSaysWhyNothingWentOut(): void
    {
        $service = new OnboardingService();

        self::assertSame('no_account', $service->sendNow(self::CORP, 4040, self::RECRUITER));

        $this->discord['accepts'] = false;
        self::assertSame('failed', $service->sendNow(self::CORP, self::PILOT, self::RECRUITER));
        self::assertSame([], $this->queued(), 'A refused welcome must not read as sent.');

        Cache::add('hr-onboarding-welcome-' . self::CORP . '-' . self::PLAYER, 1);
        self::assertSame('busy', $service->sendNow(self::CORP, self::PILOT, self::RECRUITER));

        Rows::table('hr_manager_webhook_configurations', []);
        self::assertSame('no_webhook', $service->sendNow(self::CORP, self::PILOT, self::RECRUITER));
    }

    public function testAWelcomeMarkedByAnOlderVersionIsNotShownAsSent(): void
    {
        $this->queue('2026-11-08 11:40:00', '2026-11-08 11:40:00');

        self::assertSame('unconfirmed', (new OnboardingService())->statusFor(self::CORP, self::PILOT)['state']);
    }
}
