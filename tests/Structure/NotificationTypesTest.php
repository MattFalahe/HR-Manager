<?php

namespace HrManager\Tests\Structure;

use HrManager\Models\WebhookConfiguration;
use HrManager\Services\NotificationCatalog;
use HrManager\Tests\TestCase;

/**
 * A type of message is spread over a dozen places, and one that is missing from
 * any of them looks fine until somebody waits for a message that never comes.
 */
class NotificationTypesTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src/';

    /** Sent to webhooks that take a wider category, so they have no box of their own. */
    private const WITHOUT_BOX = ['watchlist_detection', 'intel_match'];

    /** @return string[] */
    private static function withBox(): array
    {
        return array_values(array_diff(NotificationCatalog::keys(), self::WITHOUT_BOX));
    }

    private static function read(string $path): string
    {
        return (string) file_get_contents(self::SRC . $path);
    }

    private static function webhook(string $property): array
    {
        return (new \ReflectionClass(WebhookConfiguration::class))->getDefaultProperties()[$property];
    }

    public function test_every_type_is_in_one_group_and_every_group_has_types_that_exist(): void
    {
        $grouped = array_merge(...array_values(NotificationCatalog::groups()));
        $keys = NotificationCatalog::keys();
        sort($grouped);
        sort($keys);
        $this->assertSame($keys, $grouped);
    }

    public function test_every_group_has_a_heading_and_an_icon(): void
    {
        $words = require self::SRC . 'Resources/lang/en/settings.php';
        $page = self::read('Resources/views/settings/index.blade.php');
        foreach (array_keys(NotificationCatalog::groups()) as $group) {
            $this->assertArrayHasKey("notif_group_{$group}", $words);
            $this->assertMatchesRegularExpression("/'{$group}'\s+=> 'fa-/", $page, $group);
        }
    }

    public function test_every_type_has_a_column_the_model_can_write(): void
    {
        $migrations = implode('', array_map('file_get_contents', glob(self::SRC . 'Database/migrations/*.php')));
        foreach (self::withBox() as $key) {
            $this->assertStringContainsString("'notify_{$key}'", $migrations, $key);
            $this->assertContains("notify_{$key}", self::webhook('fillable'), $key);
            $this->assertSame('boolean', self::webhook('casts')["notify_{$key}"] ?? null, $key);
        }
    }

    public function test_every_type_can_be_ticked_saved_and_found_in_settings(): void
    {
        $controller = self::read('Http/Controllers/SettingsController.php');
        $form = self::read('Resources/views/settings/partials/_webhook_form_fields.blade.php');
        foreach (self::withBox() as $key) {
            // Checked and saved, both when a webhook is added and when it is edited.
            $this->assertSame(2, preg_match_all("/'notify_{$key}'\s*=> 'nullable\|boolean'/", $controller), "{$key} is checked");
            $this->assertSame(2, preg_match_all("/'notify_{$key}'\s*=> \(bool\) \\\$request->input\('notify_{$key}'/", $controller), "{$key} is saved");
            $this->assertStringContainsString("['key' => 'notify_{$key}'", $controller, "{$key} is on the routing map");
            $this->assertGreaterThanOrEqual(2, substr_count($form, "'notify_{$key}'"), "{$key} is in the form");
        }
    }

    /** One without a colour passes for a lifecycle message. */
    public function test_every_type_has_a_colour_in_the_list_of_webhooks(): void
    {
        $page = self::read('Resources/views/settings/index.blade.php');
        foreach (self::withBox() as $key) {
            $this->assertSame(1, preg_match("/'notify_{$key}' => '(\w+)'/", $page, $m), $key);
            $this->assertStringContainsString("trans('hr-manager::settings.wh_class_{$m[1]}')", $page, $key);
        }
    }

    public function test_every_type_has_its_words(): void
    {
        $words = require self::SRC . 'Resources/lang/en/settings.php';
        foreach (NotificationCatalog::types() as $key => $type) {
            $this->assertNotEmpty($words[$type['label']] ?? '', "{$key} has a name");
            $this->assertNotEmpty($words[$type['desc']] ?? '', "{$key} says when it is sent");
        }
    }

    /** Every one the leave service sends, read from its code. @return string[] */
    private static function leaveEvents(): array
    {
        preg_match_all("/'(leave_[a-z]+)'/", self::read('Services/LeaveService.php'), $m);
        $events = array_values(array_diff(array_unique($m[1]), ['leave_requested', 'leave_id']));
        self::assertCount(10, $events, implode(', ', $events));

        return $events;
    }

    /** Without one the title is the event's own name, "Issue reported" at best. */
    public function test_every_event_that_is_sent_has_a_title_and_a_colour(): void
    {
        $service = self::read('Services/NotificationService.php');
        $webhooks = self::read('Services/WebhookService.php');
        preg_match_all("/(?:->send\(\\\$webhook, |sendAltInvite\(\\\$request, |\\\$accepted \? 'ship_accepted' : )'([a-z_]+)'/", $service, $m);
        $events = array_unique(array_merge($m[1], [
            'issue_reported', 'technical_reported', 'incident_reported', 'report_answered', 'report_closed', 'report_reopened', 'ship_accepted',
            'proposal_made', 'proposal_approved', 'proposal_declined', 'proposal_withdrawn',
        ], self::leaveEvents()));
        $this->assertContains('survey_opened', $events);
        $this->assertContains('alt_invited', $events);
        $this->assertContains('ship_contract', $events);
        $this->assertContains('survey_closing', $events);
        $this->assertContains('alt_declined', $events);
        $this->assertContains('alt_withdrawn', $events);
        $this->assertContains('alt_unrequested', $events);

        foreach (array_intersect($events, [
            'survey_opened', 'survey_closed', 'issue_reported', 'technical_reported', 'incident_reported',
            'alt_requested', 'alt_invited', 'alt_unrequested', 'hostile_transfer', 'ship_contract', 'survey_closing', 'alt_declined', 'alt_withdrawn',
            'report_answered', 'report_closed', 'report_reopened', 'ship_accepted',
            'proposal_made', 'proposal_approved', 'proposal_declined', 'proposal_withdrawn', ...self::leaveEvents(),
        ]) as $event) {
            $this->assertSame(2, preg_match_all("/^\s+'{$event}'\s*=> (?:0x[0-9a-f]{6}|'.+'),$/m", str_replace("\r", '', $webhooks)), $event);
        }
    }
}
