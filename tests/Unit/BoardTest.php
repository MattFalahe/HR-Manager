<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\BoardPost;
use HrManager\Services\BoardService;
use HrManager\Services\BoardSquadService;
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
        Rows::table('hr_manager_board_post_squads', []);
        Rows::table('squad_member', []);
        Rows::table('squads', []);
        Rows::table('users', [['id' => self::WRITER, 'main_character_id' => 70], ['id' => self::MEMBER, 'main_character_id' => 140]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function board(): BoardService
    {
        return new BoardService($this->squads());
    }

    /** SeAT's own list, without the hidden ones. */
    private function squads(): BoardSquadService
    {
        return new class extends BoardSquadService {
            protected function shownToWriter(): array
            {
                return array_column(array_filter(Rows::all('squads'), fn ($squad) => $squad['type'] !== 'hidden'), 'name', 'id');
            }
        };
    }

    private const DIRECTORS = 3;
    private const MINERS = 4;
    private const SPIES = 5;

    /** @param array<int, array<int>> $members user ids by squad */
    private function withSquads(array $members = []): void
    {
        Rows::table('squads', [
            ['id' => self::DIRECTORS, 'name' => 'Directors', 'type' => 'manual'],
            ['id' => self::MINERS, 'name' => 'Moon miners', 'type' => 'auto'],
            ['id' => self::SPIES, 'name' => 'Counter intel', 'type' => 'hidden'],
        ]);
        $rows = [];
        foreach ($members as $squad => $users) {
            foreach ($users as $user) {
                $rows[] = ['squad_id' => $squad, 'user_id' => $user];
            }
        }
        Rows::table('squad_member', $rows);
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

        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));
        $this->assertSame([], $this->board()->featured(self::MEMBER, self::CORP)->all());
        $this->assertSame([], $this->newTo());

        // Changing it keeps it where it is, whatever the form sends.
        $this->assertNull($this->board()->change($this->stored(), self::WRITER, ['audience' => 'members', 'body' => 'Changed'] + $typed));
        $this->assertSame([BoardService::RECRUITERS, false, 'Changed'], [$this->stored()->audience, $this->stored()->featured, $this->stored()->body]);
        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));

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
        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));
        $this->write(['shows_until' => '2026-12-31', 'featured' => '1']);

        Carbon::setTestNow('2026-12-31 23:59:59');
        $this->assertTrue($this->board()->hasAny(self::MEMBER, self::CORP));
        $this->assertSame(['Move op'], $this->board()->featured(self::MEMBER, self::CORP)->pluck('title')->all());
        $this->assertFalse($this->stored()->isOver());
        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::OTHER));

        Carbon::setTestNow('2027-01-01 00:00:00');
        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));
        $this->assertSame([], $this->board()->featured(self::MEMBER, self::CORP)->all());
        $this->assertSame([], $this->newTo());
        $this->assertTrue($this->stored()->isOver());
    }

    public function test_a_post_stays_on_the_board_unless_it_is_marked_for_overview(): void
    {
        $this->write();
        $this->write(['title' => 'Rules', 'pinned' => '1']);
        $this->write(['title' => 'Fleet doctrine', 'featured' => '1']);
        $this->write(['title' => 'Elsewhere', 'featured' => '1'], self::OTHER);
        $this->assertSame(['Fleet doctrine'], $this->board()->featured(self::MEMBER, self::CORP)->pluck('title')->all());

        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->assertNull($this->board()->change($this->stored(2), self::WRITER, ['title' => 'Rules', 'body' => 'Sunday 19:00', 'pinned' => '1', 'featured' => '1']));
        $this->assertNull($this->stored(2)->edited_at, 'it says the same as before');
        $this->assertNull($this->board()->change($this->stored(3), self::WRITER, ['title' => 'Fleet doctrine', 'body' => 'Sunday 19:00']));
        $this->assertSame(['Rules'], $this->board()->featured(self::MEMBER, self::CORP)->pluck('title')->all());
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

        $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));
        $this->assertSame([], $this->newTo());
        $this->assertSame([], $this->board()->featured(self::MEMBER, self::CORP)->all());
    }

    public function test_the_board_waits_for_the_columns_of_the_last_migration(): void
    {
        $this->write();
        Schema::$missingColumns['hr_manager_board_posts.audience'] = true;

        try {
            $this->assertFalse($this->board()->available());
            $this->assertFalse($this->board()->hasAny(self::MEMBER, self::CORP));
            $this->assertSame([], $this->board()->featured(self::MEMBER, self::CORP)->all());
        } finally {
            unset(Schema::$missingColumns['hr_manager_board_posts.audience']);
        }
    }

    /** @return array<int, string> titles of everything My Corp would show them */
    private function sees(int $user, int $corporation = self::CORP): array
    {
        $new = $this->board()->unread($user, $corporation)->pluck('title')->all();
        $top = $this->board()->featured($user, $corporation)->pluck('title')->all();
        $this->assertSame($new, $top, 'the count and Overview agree');
        $this->assertSame($new !== [], $this->board()->hasAny($user, $corporation), 'and so does the tab');

        return $new;
    }

    public function test_a_post_for_a_squad_is_read_by_its_members_only(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER], self::MINERS => [21, 22]]);
        $this->assertNull($this->write(['title' => 'Vote on Friday', 'featured' => '1', 'squads' => [(string) self::DIRECTORS]]));
        $this->assertSame(['Vote on Friday'], $this->sees(self::MEMBER));
        $this->assertSame([], $this->sees(21), 'in another squad');
        $this->assertSame([], $this->sees(30), 'in none');

        $this->write(['title' => 'Both', 'featured' => '1', 'squads' => [self::MINERS, self::DIRECTORS]]);
        $this->write(['title' => 'Everybody', 'featured' => '1']);
        $this->assertSame(['Everybody', 'Both', 'Vote on Friday'], $this->sees(self::MEMBER));
        $this->assertSame(['Everybody', 'Both'], $this->sees(21));
        $this->assertSame(['Everybody'], $this->sees(30));
    }

    /** SeAT's squads reach across corporations. The board does not. */
    public function test_the_same_squad_in_another_corporation_reads_nothing(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER, 21]]);
        $this->write(['title' => 'Ours', 'featured' => '1', 'squads' => [self::DIRECTORS]]);
        $this->write(['title' => 'Theirs', 'featured' => '1', 'squads' => [self::DIRECTORS]], self::OTHER);

        $this->assertSame(['Ours'], $this->sees(self::MEMBER, self::CORP));
        $this->assertSame(['Theirs'], $this->sees(21, self::OTHER));
    }

    public function test_leaving_the_squad_or_losing_it_closes_the_post(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER]]);
        $this->write(['featured' => '1', 'squads' => [self::DIRECTORS]]);
        $this->assertSame(0, $this->squads()->unreadable());

        Rows::table('squad_member', []);
        $this->assertSame([], $this->sees(self::MEMBER));

        // Deleted in SeAT, which takes its members along but knows nothing of ours.
        Rows::table('squads', []);
        $this->assertSame([], $this->sees(self::MEMBER));
        $this->assertSame(1, $this->squads()->unreadable());
        $this->assertTrue($this->squads()->badgesForWriter([$this->stored()])[1]['nobody']);

        // Even without a trace of which squads they were.
        Rows::table('hr_manager_board_post_squads', []);
        $this->assertSame([], $this->sees(self::MEMBER));
        $this->assertSame(1, $this->squads()->unreadable());
        $this->assertTrue($this->squads()->badgesForWriter([$this->stored()])[1]['nobody']);
    }

    /** @return array<string, array{0: mixed}> */
    public static function badSquads(): array
    {
        return ['no such squad' => [['99']], 'one of them is gone' => [['3', '99']], 'hidden from the writer' => [['5']], 'words' => [['x']], 'a list in a list' => [[['3']]], 'not a list' => ['3']];
    }

    /** Leaving the bad one out would show the post to more people than was meant.
     *  @dataProvider badSquads */
    public function test_a_squad_that_cannot_be_picked_stops_the_post($squads): void
    {
        $this->withSquads();
        $this->assertSame('bad_squad', $this->write(['squads' => $squads]));
        $this->assertSame([], Rows::all('hr_manager_board_posts'));
    }

    public function test_changing_who_reads_it_is_no_change_to_the_words(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER]]);
        $this->write();
        $change = fn (array $more) => $this->board()->change($this->stored(), self::WRITER, $more + ['title' => 'Move op', 'body' => 'Sunday 19:00', 'featured' => '1']);
        Carbon::setTestNow('2026-12-29 10:00:00');

        $this->assertNull($change(['squads' => [self::MINERS], 'squads_were' => '']));
        $this->assertSame([], $this->sees(self::MEMBER));
        $this->assertNull($change(['squads' => [self::MINERS, self::DIRECTORS], 'squads_were' => '4']));
        $this->assertSame(['Move op'], $this->sees(self::MEMBER));
        $this->assertNull($this->stored()->edited_at);

        $this->assertNull($change(['squads_were' => '3,4']));
        $this->assertSame(['Move op'], $this->sees(30));
        $this->assertSame([], Rows::all('hr_manager_board_post_squads'));
    }

    public function test_a_form_opened_before_the_squads_changed_does_not_undo_them(): void
    {
        $this->withSquads();
        $this->write(['featured' => '1', 'squads' => [self::DIRECTORS]]);
        $old = ['title' => 'Move op', 'body' => 'Sunday 20:00'];

        $this->assertSame('squads_changed', $this->board()->change($this->stored(), self::WRITER, $old));
        $this->assertSame('squads_changed', $this->board()->change($this->stored(), self::WRITER, $old + ['squads' => [self::MINERS], 'squads_were' => '4']));
        $this->assertSame('squads_changed', $this->board()->change($this->stored(), self::WRITER, ['title' => ''] + $old), 'before anything else, or the form comes back with the old ticks');
        $this->assertSame(['Sunday 19:00', true], [$this->stored()->body, $this->stored()->squads_only]);
        $this->assertSame([], $this->sees(self::MEMBER));
    }

    /** Somebody who can't see a squad must not drop it by correcting a typo. */
    public function test_a_squad_the_writer_cannot_see_stays_on_the_post(): void
    {
        $this->withSquads([self::SPIES => [self::MEMBER]]);
        $this->write(['featured' => '1', 'squads' => [self::DIRECTORS]]);
        $this->squads()->set(1, [self::DIRECTORS, self::SPIES, 99]);

        $choices = $this->squads()->choices([self::DIRECTORS, self::SPIES, 99]);
        $this->assertSame([self::DIRECTORS, self::MINERS, self::SPIES, 99], array_keys($choices));
        $this->assertStringNotContainsString('Counter intel', implode(' ', $choices));

        $this->assertNull($this->board()->change($this->stored(), self::WRITER, [
            'title' => 'Move op', 'body' => 'Sunday 20:00', 'featured' => '1', 'squads' => ['3', '5', '99'], 'squads_were' => '3,5,99',
        ]));
        $this->assertSame([1 => [3, 5, 99]], $this->squads()->of([1]));
        $this->assertSame(['Move op'], $this->sees(self::MEMBER));
    }

    public function test_the_badge_names_a_hidden_squad_to_its_members_only(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER, 21], self::SPIES => [21]]);
        $this->write(['squads' => [self::DIRECTORS]]);
        $this->write(['title' => 'Everybody']);
        $this->squads()->set(1, [self::DIRECTORS, self::SPIES]);
        $posts = [$this->stored(), $this->stored(2)];

        $this->assertSame([1 => ['Directors']], $this->squads()->badgesFor($posts, self::MEMBER));
        $this->assertEqualsCanonicalizing(['Directors', 'Counter intel'], $this->squads()->badgesFor($posts, 21)[1]);
        $writer = $this->squads()->badgesForWriter($posts);
        $this->assertSame([1], array_keys($writer));
        $this->assertFalse($writer[1]['nobody']);
        $this->assertNotContains('Counter intel', $writer[1]['names']);
        $this->assertCount(2, $writer[1]['names'], 'they are told that there is another');
    }

    /** SeAT hides these from the people in them as well. */
    public function test_the_badge_names_a_hidden_automatic_squad_to_no_reader(): void
    {
        $this->withSquads([self::DIRECTORS => [self::MEMBER], self::SPIES => [self::MEMBER]]);
        Rows::table('squads', array_map(
            fn ($squad) => $squad['id'] === self::SPIES ? ['type' => 'hidden-auto'] + $squad : $squad,
            Rows::all('squads')
        ));
        $this->write(['squads' => [self::DIRECTORS]]);
        $this->squads()->set(1, [self::DIRECTORS, self::SPIES]);
        $this->squads()->set(2, [self::SPIES]);

        $this->assertSame([1 => ['Directors']], $this->squads()->badgesFor([$this->stored()], self::MEMBER));
        $this->assertContains(2, $this->squads()->postsFor(self::MEMBER), 'they still read what is for them');
    }

    public function test_the_same_words_for_another_squad_are_another_post(): void
    {
        $this->withSquads();
        $this->assertNull($this->write(['squads' => [self::DIRECTORS]]));
        $this->assertSame('already_there', $this->write(['squads' => [self::DIRECTORS]]));
        $this->assertNull($this->write(['squads' => [self::MINERS]]));
        $this->assertNull($this->write());
        $this->assertSame('already_there', $this->write());
        $this->assertCount(3, Rows::all('hr_manager_board_posts'));
    }

    public function test_deleting_a_post_takes_its_squads_along(): void
    {
        $this->withSquads();
        $this->write(['squads' => [self::DIRECTORS, self::MINERS]]);
        $this->write(['title' => 'Other', 'squads' => [self::DIRECTORS]]);
        $this->board()->delete($this->stored());

        $this->assertSame([2 => [self::DIRECTORS]], $this->squads()->of([1, 2]));
    }

    public function test_recruiters_posts_have_no_squads(): void
    {
        $this->withSquads();
        $typed = ['title' => 'Watch for spies', 'body' => 'x', 'squads' => [self::DIRECTORS]];
        $this->assertNull($this->board()->post(self::WRITER, self::CORP, $typed, $made, BoardService::RECRUITERS));
        $this->assertNull($this->board()->change($this->stored(), self::WRITER, $typed));

        $this->assertFalse($this->stored()->squads_only);
        $this->assertSame([], Rows::all('hr_manager_board_post_squads'));
        $this->assertCount(1, $this->board()->forRecruiters([self::CORP]));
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
