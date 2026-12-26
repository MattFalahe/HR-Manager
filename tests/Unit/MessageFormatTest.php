<?php

namespace HrManager\Tests\Unit;

use HrManager\Services\WebhookService;
use HrManager\Tests\TestCase;

/** What a message looks like once it is on Discord or Slack. */
class MessageFormatTest extends TestCase
{
    private const LINK = 'https://seat.example/hr-manager/surveys/4';

    /** Slack got the text alone: a survey without its closing date, a report without its title. */
    public function test_slack_gets_everything_discord_does(): void
    {
        $text = (new WebhookService())->buildSlackText('survey_opened', [
            'link' => self::LINK, 'link_label' => 'Answer the survey', 'description' => '**Review** is open.',
            'fields' => [['name' => 'Closes', 'value' => '31 Dec 2026 20:00 EVE', 'inline' => true]],
        ]);

        $this->assertSame("*New survey*\n*Review* is open.\n*Closes:* 31 Dec 2026 20:00 EVE\n<" . self::LINK . '|Answer the survey>', $text);
    }

    public function test_discord_markup_becomes_slacks(): void
    {
        $this->assertSame('*Test Member* reported an issue: 2∗3 & _more_', html_entity_decode(
            WebhookService::forSlack('**Test Member** reported an issue: 2\*3 & \_more\_')
        ));
        $this->assertSame('&lt;!everyone&gt; hi', WebhookService::forSlack('<!everyone> hi'));
    }

    /** Discord refuses it, and a message that is tried until it arrives would be refused for good. */
    public function test_a_long_message_still_fits_with_its_link(): void
    {
        $embed = (new WebhookService())->buildApplicationEmbed('ship_contract', [
            'link' => self::LINK, 'description' => str_repeat('Avatar 🚀 ', 900),
            'fields' => array_fill(0, 40, ['name' => 'Ship', 'value' => str_repeat('x', 3000)]),
        ]);

        $this->assertLessThanOrEqual(4096, strlen(mb_convert_encoding($embed['description'], 'UTF-16LE', 'UTF-8')) / 2);
        $this->assertStringEndsWith('](' . self::LINK . ')', $embed['description']);
        $this->assertCount(25, $embed['fields']);
        $this->assertLessThanOrEqual(1024, mb_strlen($embed['fields'][0]['value']));
    }
}
