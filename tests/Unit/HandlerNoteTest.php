<?php

namespace HrManager\Tests\Unit;

use HrManager\Models\Application;
use HrManager\Models\Note;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\SeatConnectorService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\TestCase;

/**
 * Who is pinged about a note on an application, and about a change of status.
 *
 * The only handler was never told about a note by somebody who was not one.
 */
class HandlerNoteTest extends TestCase
{
    private const CORP = 98000001;
    private const HANDLER = 172;
    private const DIRECTOR = 2;
    private const THIRD = 152;

    private \ArrayObject $posted;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posted = new \ArrayObject(['accepts' => true, 'content' => null]);

        Rows::table('hr_manager_settings', []);
        Rows::table('hr_manager_webhook_configurations', [[
            'id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => null, 'notify_handler_note' => 1, 'notify_handler_status' => 1,
        ]]);
        Rows::table('users', array_map(
            fn (int $id) => ['id' => $id, 'main_character_id' => $id * 10],
            [self::HANDLER, self::DIRECTOR, self::THIRD]
        ));
        Rows::table('character_infos', [
            ['character_id' => self::HANDLER * 10, 'name' => 'Handler'],
            ['character_id' => self::DIRECTOR * 10, 'name' => 'Director'],
            ['character_id' => self::THIRD * 10, 'name' => 'Third'],
            ['character_id' => 3001, 'name' => 'Applicant'],
        ]);

        Container::bind(WebhookService::class, new class($this->posted) {
            public function __construct(private \ArrayObject $posted)
            {
            }

            public function sendSlackWebhook($webhook, array $data): bool
            {
                $this->posted['slack'] = $data['text'];

                return $this->posted['accepts'];
            }

            public function sendDiscordContent($webhook, string $content, ?array $onlyPing = null): bool
            {
                $this->posted['content'] = $content;
                $this->posted['only'] = $onlyPing;

                return $this->posted['accepts'];
            }
        });
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(SeatConnectorService::class, new class {
            public function isAvailable(): bool
            {
                return true;
            }

            public function getIdentityForUser(int $userId): array
            {
                return ['available' => true, 'connector_id' => 'd' . $userId];
            }
        });
    }

    private function note(array $handlers, int $author, ?int $askedBy = null): array
    {
        Rows::table('hr_manager_application_handlers', array_map(
            fn (int $id) => ['application_id' => 44, 'user_id' => $id],
            $handlers
        ));
        $application = new Application(['id' => 44, 'corporation_id' => self::CORP, 'character_id' => 3001]);

        return (new \ReflectionClass(NotificationService::class))->newInstanceWithoutConstructor()
            ->notifyHandlerNote($application, new Note(['author_id' => $author, 'content' => 'Looks fine']), $askedBy);
    }

    private function moved(array $handlers, ?int $by, ?string $comment = null, bool $undone = false): array
    {
        $this->note($handlers, 0);
        $this->posted['content'] = null;
        $application = new Application(['id' => 44, 'corporation_id' => self::CORP, 'character_id' => 3001]);

        return (new \ReflectionClass(NotificationService::class))->newInstanceWithoutConstructor()
            ->notifyHandlerStatus($application, 'under_review', 'interview', $by, $comment, $undone);
    }

    public function testAStatusChangePingsTheOtherHandlersOnly(): void
    {
        self::assertSame(['result' => 'sent', 'pinged' => 2], $this->moved([self::HANDLER, self::DIRECTOR, self::THIRD], self::DIRECTOR, 'Ready to talk'));
        self::assertSame([self::HANDLER, self::THIRD], $this->pinged());
        self::assertStringContainsString("**Director** moved the application for **Applicant** from **Under review** to **Interview**.\n> Ready to talk", $this->posted['content']);

        self::assertSame('nobody', $this->moved([self::DIRECTOR], self::DIRECTOR)['result']);
        self::assertNull($this->posted['content']);
    }

    public function testAnUndoneChangeAndTheApplicantsOwnReachEveryHandler(): void
    {
        $this->moved([self::HANDLER], self::DIRECTOR, 'Wrong button', true);
        self::assertStringContainsString('**Director** undid a status change on the application for **Applicant**: **Under review** is back to **Interview**.', $this->posted['content']);

        self::assertSame(2, $this->moved([self::HANDLER, self::DIRECTOR], null)['pinged']);
        self::assertStringContainsString('The application for **Applicant** went from', $this->posted['content']);
    }

    public function testStatusPingsHaveTheirOwnSwitchAndCategory(): void
    {
        Rows::table('hr_manager_settings', [
            ['key' => 'notif_enabled_handler_note', 'value' => '0', 'type' => 'boolean'],
        ]);
        self::assertSame('sent', $this->moved([self::HANDLER], self::DIRECTOR)['result']);

        Rows::table('hr_manager_settings', [
            ['key' => 'notif_enabled_handler_status', 'value' => '0', 'type' => 'boolean'],
        ]);
        self::assertSame('off', $this->moved([self::HANDLER], self::DIRECTOR)['result']);

        Rows::table('hr_manager_settings', []);
        Rows::table('hr_manager_webhook_configurations', [['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => null, 'notify_handler_note' => 1]]);
        self::assertSame('no_webhook', $this->moved([self::HANDLER], self::DIRECTOR)['result']);
    }

    public function testWhatSomebodyTypedPingsNobodyElse(): void
    {
        $this->moved([self::HANDLER], null, 'Bye @everyone <@&99> [see](https://example.com)');
        self::assertSame(['d' . self::HANDLER], $this->posted['only']);
        self::assertStringNotContainsString('@everyone', $this->posted['content']);
        self::assertStringContainsString('\\[see\\](', $this->posted['content']);

        // A note keeps its text, and Discord is told whom it may ping.
        $this->note([self::HANDLER, self::THIRD], self::DIRECTOR);
        self::assertSame(['d' . self::HANDLER, 'd' . self::THIRD], $this->posted['only']);
    }

    private function pinged(): array
    {
        preg_match_all('/<@d(\d+)>/', (string) $this->posted['content'], $ids);

        return array_map('intval', $ids[1]);
    }

    public function testTheOnlyHandlerHearsAboutANoteBySomebodyWhoIsNotOne(): void
    {
        self::assertSame(['result' => 'sent', 'pinged' => 1], $this->note([self::HANDLER], self::DIRECTOR));
        self::assertSame([self::HANDLER], $this->pinged());
    }

    public function testTheAuthorIsNeverPinged(): void
    {
        self::assertSame(1, $this->note([self::HANDLER, self::DIRECTOR], self::DIRECTOR)['pinged']);
        self::assertSame([self::HANDLER], $this->pinged());

        $this->posted['content'] = null;
        self::assertSame('nobody', $this->note([self::DIRECTOR], self::DIRECTOR)['result']);
        self::assertNull($this->posted['content']);
    }

    public function testAskingForThePingLeavesOutWhoeverAskedAndTheAuthor(): void
    {
        self::assertSame(1, $this->note([self::HANDLER, self::DIRECTOR, self::THIRD], self::DIRECTOR, self::THIRD)['pinged']);
        self::assertSame([self::HANDLER], $this->pinged());
    }

    public function testSwitchedOffItPingsOnlyWhenAsked(): void
    {
        Rows::table('hr_manager_settings', [
            ['key' => 'notif_enabled_handler_note', 'value' => '0', 'type' => 'boolean'],
        ]);

        self::assertSame('off', $this->note([self::HANDLER], self::DIRECTOR)['result']);
        self::assertSame('sent', $this->note([self::HANDLER], self::DIRECTOR, self::DIRECTOR)['result']);
    }

    /** Pings do not pass the place where every other message checks the switch. */
    public function testEnableWebhooksOffStopsThemToo(): void
    {
        Rows::table('hr_manager_settings', [['key' => 'enable_webhooks', 'value' => '0', 'type' => 'boolean']]);

        self::assertSame('off', $this->moved([self::HANDLER], self::DIRECTOR)['result']);
        self::assertSame('off', $this->note([self::HANDLER], self::DIRECTOR)['result']);
        self::assertNull($this->posted['content']);
        self::assertSame('sent', $this->note([self::HANDLER], self::DIRECTOR, self::DIRECTOR)['result'], 'asked for by hand');
    }

    /** A linked Discord is no help on Slack, where the mention was all there was. */
    public function testOnSlackTheHandlersAreNamed(): void
    {
        Rows::table('hr_manager_webhook_configurations', [[
            'id' => 5, 'type' => 'slack', 'is_enabled' => 1, 'corporation_id' => null, 'notify_handler_note' => 1, 'notify_handler_status' => 1,
        ]]);

        self::assertSame('sent', $this->moved([self::HANDLER, self::THIRD], self::DIRECTOR, 'See <!everyone> *now*')['result']);
        self::assertStringStartsWith("*Handler* *Third*\n*Director* moved the application for *Applicant* from *Under review* to *Interview*.", $this->posted['slack']);
        self::assertStringNotContainsString('<!everyone>', $this->posted['slack']);
        self::assertStringNotContainsString('<@', $this->posted['slack']);
        self::assertStringNotContainsString('\\', $this->posted['slack']);
    }

    public function testAPingThatDidNotArriveIsNotCalledSent(): void
    {
        $this->posted['accepts'] = false;
        self::assertSame(['result' => 'failed', 'pinged' => 0], $this->note([self::HANDLER], self::DIRECTOR));

        Rows::table('hr_manager_webhook_configurations', []);
        self::assertSame('no_webhook', $this->note([self::HANDLER], self::DIRECTOR)['result']);
    }
}
