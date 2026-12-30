<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\BoardPost;
use HrManager\Services\BoardService;
use HrManager\Services\NotificationService;
use HrManager\Services\WebhookService;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\Fake\Schema;
use HrManager\Tests\TestCase;

/** The info board: who may write, what is stored, and what is new to whom. */
class BoardTest extends TestCase
{
    private const CORP = 98000001;
    private const OTHER = 98000002;
    private const WRITER = 7;
    private const MEMBER = 14;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-28 14:00:00');
        Rows::table('hr_manager_board_posts', []);
        Rows::table('hr_manager_board_reads', []);
        Rows::table('users', [['id' => self::WRITER, 'main_character_id' => 70], ['id' => self::MEMBER, 'main_character_id' => 140]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function board(): BoardService
    {
        return new BoardService();
    }

    private function write(array $typed = [], int $corporation = self::CORP): ?string
    {
        return $this->board()->post(self::WRITER, $corporation, $typed + ['title' => 'Move op', 'body' => 'Sunday 19:00']);
    }

    private function stored(int $id = 1): BoardPost
    {
        return BoardPost::where('id', $id)->first();
    }

    /** @return int[] ids of what is new to them, newest first */
    private function newTo(int $user = self::MEMBER, int $corporation = self::CORP): array
    {
        return $this->board()->unread($user, $corporation)->pluck('id')->all();
    }

    private function somebodyWith(string ...$permissions): object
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

    public function test_who_may_write(): void
    {
        foreach (['hr-manager.board', 'hr-manager.director', 'hr-manager.admin'] as $enough) {
            $this->assertTrue(BoardService::mayWrite($this->somebodyWith($enough)), $enough);
        }
        $this->assertFalse(BoardService::mayWrite($this->somebodyWith('hr-manager.view', 'hr-manager.member', 'hr-manager.recruiter', 'hr-manager.personnel', 'hr-manager.surveys', 'hr-manager.leave')));
        $this->assertFalse(BoardService::mayWrite(null));

        foreach (['hr-manager.recruiter_board', 'hr-manager.director', 'hr-manager.admin'] as $enough) {
            $this->assertTrue(BoardService::mayWrite($this->somebodyWith($enough), BoardService::RECRUITERS), $enough);
        }
        $this->assertFalse(BoardService::mayWrite($this->somebodyWith('hr-manager.recruiter_board')), 'not for members');
        $this->assertFalse(BoardService::mayWrite($this->somebodyWith('hr-manager.board', 'hr-manager.recruiter'), BoardService::RECRUITERS), 'reading is not writing');
    }

    /** The one mistake this board must never make. */
    public function test_a_post_for_recruiters_never_reaches_members(): void
    {
        $made = null;
        $typed = ['title' => 'Watch for spies', 'body' => 'Ask about their old corp', 'pinned' => '1', 'featured' => '1'];
        $this->assertNull($this->board()->post(self::WRITER, self::CORP, $typed, $made, BoardService::RECRUITERS));
        $this->assertSame([BoardService::RECRUITERS, false], [$made->audience, $this->stored()->featured], 'there is no Overview for them');

        $this->assertFalse($this->board()->hasAny(self::CORP));
        $this->assertSame([], $this->board()->featured(self::CORP)->all());
        $this->assertSame([], $this->newTo());

        // Changing it keeps it where it is, whatever the form sends.
        $this->assertNull($this->board()->change($this->stored(), self::WRITER, ['audience' => 'members', 'body' => 'Changed'] + $typed));
        $this->assertSame([BoardService::RECRUITERS, false, 'Changed'], [$this->stored()->audience, $this->stored()->featured, $this->stored()->body]);
        $this->assertFalse($this->board()->hasAny(self::CORP));

        // The same words for the members are another post, not a double click.
        $this->assertNull($this->write(['body' => 'Changed'] + $typed));
        $this->assertSame([2], $this->newTo());
    }

    public function test_recruiters_read_theirs_for_the_corporations_they_belong_to(): void
    {
        $post = fn (string $title, int $corporation, array $more = []) => $this->board()
            ->post(self::WRITER, $corporation, $more + ['title' => $title, 'body' => 'x'], $made, BoardService::RECRUITERS);
        $post('Old', self::CORP, ['pinned' => '1']);
        $post('New', self::CORP);
        $post('Elsewhere', self::OTHER);
        $post('Today only', self::CORP, ['shows_until' => '2026-12-28']);
        $this->write(['title' => 'For members']);
        $titles = fn (?array $corporations) => $this->board()->forRecruiters($corporations)->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Old', 'Today only', 'New'], $titles([self::CORP]));
        $this->assertEqualsCanonicalizing(['Old', 'Today only', 'Elsewhere', 'New'], $titles(null));
        $this->assertSame([], $titles([]));

        Carbon::setTestNow('2026-12-29 00:00:00');
        $this->assertEqualsCanonicalizing(['Old', 'New'], $titles([self::CORP]));
    }

    public function test_a_post_is_stored_with_its_writer(): void
    {
        $this->assertNull($this->write(['title' => "  Move \n op ", 'body' => "Sunday\r\n19:00 ", 'pinned' => '1', 'shows_until' => '2026-12-31']));

        $post = $this->stored();
        $this->assertSame(['Move op', "Sunday\n19:00", true, '2026-12-31'], [$post->title, $post->body, $post->pinned, $post->shows_until->toDateString()]);
        $this->assertSame([self::CORP, self::WRITER, 70], [$post->corporation_id, $post->created_by_user_id, $post->created_by_character_id]);
        $this->assertNull($post->edited_at);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function refused(): array
    {
        return [
            'no title'        => [['title' => '   '], 'need_title'],
            'a title too long' => [['title' => str_repeat('é', BoardService::MAX_TITLE + 1)], 'title_too_long'],
            'no text'         => [['body' => "\n "], 'need_text'],
            'a text too long' => [['body' => str_repeat('é', BoardService::MAX_TEXT + 1)], 'text_too_long'],
            'not a text'      => [['body' => ['x']], 'need_text'],
            'no such day'     => [['shows_until' => '2026-02-30'], 'bad_day'],
            'words for a day' => [['shows_until' => 'tomorrow'], 'bad_day'],
            'a day gone by'   => [['shows_until' => '2026-12-27'], 'day_passed'],
        ];
    }

    /** @dataProvider refused */
    public function test_what_is_refused(array $typed, string $why): void
    {
        $this->assertSame($why, $this->write($typed));
        $this->assertSame([], Rows::all('hr_manager_board_posts'));
    }

    /** Four bytes a character is the most UTF-8 takes, and MySQL's text holds 65,535. */
    public function test_the_longest_text_fits_its_column(): void
    {
        $this->assertLessThanOrEqual(65535, BoardService::MAX_TEXT * 4);
        $this->assertNull($this->write(['title' => str_repeat('é', BoardService::MAX_TITLE), 'body' => str_repeat('é', BoardService::MAX_TEXT)]));
    }

    public function test_a_second_click_posts_nothing(): void
    {
        $this->write();
        $this->assertSame('already_there', $this->write());
        $this->assertCount(1, Rows::all('hr_manager_board_posts'));

        $this->assertNull($this->write([], self::OTHER), 'the same news for another corporation');
        Carbon::setTestNow('2026-12-28 14:06:00');
        $this->assertNull($this->write(), 'the same words again later are meant');
    }

    public function test_a_change_is_dated_when_the_words_change(): void
    {
        $this->write();
        Carbon::setTestNow('2026-12-29 10:00:00');

        $this->assertNull($this->board()->change($this->stored(), self::MEMBER, ['title' => 'Move op', 'body' => 'Sunday 19:00', 'pinned' => '1']));
        $this->assertTrue($this->stored()->pinned);
        $this->assertNull($this->stored()->edited_at);

        $this->assertNull($this->board()->change($this->stored(), self::MEMBER, ['title' => 'Move op', 'body' => 'Sunday 20:00']));
        $this->assertFalse($this->stored()->pinned);
        $this->assertSame(['2026-12-29', 140, 70], [$this->stored()->edited_at->toDateString(), $this->stored()->edited_by_character_id, $this->stored()->created_by_character_id]);
    }

    public function test_a_last_day_that_has_passed_can_stay_but_not_be_picked(): void
    {
        $this->write(['shows_until' => '2026-12-28']);
        Carbon::setTestNow('2027-01-02 10:00:00');
        $change = fn (string $until) => $this->board()->change($this->stored(), self::WRITER, ['title' => 'Move op', 'body' => 'Done', 'shows_until' => $until]);

        $this->assertNull($change('2026-12-28'));
        $this->assertSame('day_passed', $change('2027-01-01'));
        $this->assertNull($change('2027-01-02'));
    }

    public function test_members_see_a_post_up_to_the_end_of_its_last_day(): void
    {
        $this->assertFalse($this->board()->hasAny(self::CORP));
        $this->write(['shows_until' => '2026-12-31', 'featured' => '1']);

        Carbon::setTestNow('2026-12-31 23:59:59');
        $this->assertTrue($this->board()->hasAny(self::CORP));
        $this->assertSame(['Move op'], $this->board()->featured(self::CORP)->pluck('title')->all());
        $this->assertFalse($this->stored()->isOver());
        $this->assertFalse($this->board()->hasAny(self::OTHER));

        Carbon::setTestNow('2027-01-01 00:00:00');
        $this->assertFalse($this->board()->hasAny(self::CORP));
        $this->assertSame([], $this->board()->featured(self::CORP)->all());
        $this->assertSame([], $this->newTo());
        $this->assertTrue($this->stored()->isOver());
    }

    public function test_a_post_stays_on_the_board_unless_it_is_marked_for_overview(): void
    {
        $this->write();
        $this->write(['title' => 'Rules', 'pinned' => '1']);
        $this->write(['title' => 'Fleet doctrine', 'featured' => '1']);
        $this->write(['title' => 'Elsewhere', 'featured' => '1'], self::OTHER);
        $this->assertSame(['Fleet doctrine'], $this->board()->featured(self::CORP)->pluck('title')->all());

        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->assertNull($this->board()->change($this->stored(2), self::WRITER, ['title' => 'Rules', 'body' => 'Sunday 19:00', 'pinned' => '1', 'featured' => '1']));
        $this->assertNull($this->stored(2)->edited_at, 'it says the same as before');
        $this->assertNull($this->board()->change($this->stored(3), self::WRITER, ['title' => 'Fleet doctrine', 'body' => 'Sunday 19:00']));
        $this->assertSame(['Rules'], $this->board()->featured(self::CORP)->pluck('title')->all());
    }

    public function test_a_post_is_new_until_the_board_was_open(): void
    {
        $this->write();
        $this->write(['title' => 'Second']);
        $this->write(['title' => 'Elsewhere'], self::OTHER);
        $this->assertSame([2, 1], $this->newTo());
        $this->assertSame([], $this->newTo(self::WRITER), 'nobody has to read what they wrote');

        $this->board()->markRead(self::MEMBER, self::CORP, 2);
        $this->assertSame([], $this->newTo());
        $this->assertSame([3], $this->newTo(self::MEMBER, self::OTHER));

        // An older tab that was still open, answered last.
        $this->board()->markRead(self::MEMBER, self::CORP, 1);
        $this->assertSame([], $this->newTo());

        $this->write(['title' => 'Third']);
        $this->assertSame([4], $this->newTo());
        $this->board()->markRead(self::MEMBER, self::CORP, 4);
        $this->assertSame([[self::MEMBER, 4]], array_map(fn ($r) => [$r['user_id'], $r['last_post_id']], Rows::all('hr_manager_board_reads')));
    }

    /** Somebody who joins should find the rules, not a year of old news. */
    public function test_old_news_is_not_new_unless_it_is_pinned(): void
    {
        $this->write();
        $this->write(['title' => 'Rules', 'pinned' => '1']);

        Carbon::setTestNow('2027-01-27 13:59:00');
        $this->assertSame([2, 1], $this->newTo());
        Carbon::setTestNow('2027-01-28 14:00:00');
        $this->assertSame([2], $this->newTo());
    }

    public function test_nothing_breaks_before_the_migration_ran(): void
    {
        Rows::reset();

        $this->assertFalse($this->board()->hasAny(self::CORP));
        $this->assertSame([], $this->newTo());
        $this->assertSame([], $this->board()->featured(self::CORP)->all());
    }

    public function test_the_board_waits_for_the_columns_of_the_last_migration(): void
    {
        $this->write();
        Schema::$missingColumns['hr_manager_board_posts.audience'] = true;

        try {
            $this->assertFalse($this->board()->available());
            $this->assertFalse($this->board()->hasAny(self::CORP));
            $this->assertSame([], $this->board()->featured(self::CORP)->all());
        } finally {
            unset(Schema::$missingColumns['hr_manager_board_posts.audience']);
        }
    }

    private function saying(string $html, string $audience = BoardService::MEMBERS): BoardPost
    {
        return new class($html, $audience) extends BoardPost {
            public function __construct(private string $said, string $audience)
            {
                parent::__construct(['corporation_id' => 98000001, 'audience' => $audience, 'title' => 'Move *op*']);
            }

            public function html(): string
            {
                return $this->said;
            }
        };
    }

    public function test_the_start_of_a_post_is_plain_text(): void
    {
        $post = $this->saying("<p><strong>Bring</strong> a &quot;ship&quot;<br>\nand fuel</p>\n<ul>\n<li>\n<p>Rorqual</p>\n</li>\n<li>Fax &amp; co</li>\n</ul>\n");

        $this->assertSame("Bring a \"ship\"\nand fuel\n\n• Rorqual\n\n• Fax & co", $post->excerpt(400));
        $this->assertSame('Bring a …', $post->excerpt(12));

        $table = $this->saying("<table>\n<thead>\n<tr>\n<th>Ship</th>\n<th align=\"right\">How many</th>\n</tr>\n</thead>\n<tbody>\n<tr>\n<td>Fax</td>\n<td align=\"right\">3</td>\n</tr>\n</tbody>\n</table>\n");
        $this->assertSame("Ship | How many\n\nFax | 3", $table->excerpt(400));
    }

    public function test_discord_gets_the_start_and_working_addresses(): void
    {
        Rows::table('hr_manager_settings', []);
        Rows::table('hr_manager_webhook_configurations', [
            ['id' => 1, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_board_post' => 1],
            ['id' => 2, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_survey_opened' => 1, 'notify_board_post' => 0],
            ['id' => 3, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::OTHER, 'notify_board_post' => 0],
            ['id' => 4, 'type' => 'discord', 'is_enabled' => 1, 'corporation_id' => self::CORP, 'notify_board_post' => 0, 'notify_recruiter_post' => 1],
        ]);
        $hooks = new class extends WebhookService {
            public array $sent = [];

            public function __construct()
            {
            }

            public function sendDiscordWebhook(\HrManager\Models\WebhookConfiguration $webhook, array $embed, ?string $mentionUserId = null, bool $suppressRole = false): bool
            {
                $this->sent[] = [$webhook->id, $embed, $suppressRole];

                return true;
            }
        };
        $notifications = new NotificationService($hooks);

        $this->assertTrue($notifications->boardPostsHeard(self::CORP));
        $this->assertFalse($notifications->boardPostsHeard(self::OTHER));

        $this->assertTrue($notifications->notifyBoardPost($this->saying('<p>@everyone read https://example.com/a_b_c *now*</p>'), 'Ann_Example'));
        $this->assertCount(1, $hooks->sent);
        [$to, $embed, $quiet] = $hooks->sent[0];
        $this->assertSame([1, false, 'New on the info board'], [$to, $quiet, $embed['title']]);
        $this->assertStringContainsString('**Move \*op\***', $embed['description']);
        $this->assertStringContainsString('https://example.com/a_b_c \*now\*', $embed['description']);
        $this->assertStringNotContainsString('@everyone', $embed['description']);
        $this->assertSame('Ann\_Example', $embed['fields'][0]['value']);

        $this->assertTrue($notifications->boardPostsHeard(self::CORP, BoardService::RECRUITERS));
        $this->assertFalse($notifications->boardPostsHeard(self::OTHER, BoardService::RECRUITERS));
        $this->assertTrue($notifications->notifyBoardPost($this->saying('<p>Ask about their old corp</p>', BoardService::RECRUITERS), null));
        $this->assertCount(2, $hooks->sent, 'only the channel recruiters read');
        $this->assertSame([4, 'New for recruiters'], [$hooks->sent[1][0], $hooks->sent[1][1]['title']]);
    }
}
