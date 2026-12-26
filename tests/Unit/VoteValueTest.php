<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Services\MemberAreaService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Services\SurveyService;
use HrManager\Services\TimelineService;
use HrManager\Services\VoteValueService;
use HrManager\Tests\Fake\Container;
use HrManager\Tests\Fake\Rows;
use HrManager\Tests\Fake\Schema;
use HrManager\Tests\TestCase;

/** How much one person's answer to a survey counts for. */
class VoteValueTest extends TestCase
{
    private const CORP = 98000001;
    private const ELSEWHERE = 98000002;
    private const ANN = 1;
    private const BOB = 2;
    private const CAT = 3;

    private SurveyService $service;
    private object $votes;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 12:00:00');

        foreach (['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses',
            'hr_manager_survey_participants', 'hr_manager_timeline', 'character_infos', 'universe_names'] as $table) {
            Rows::table($table, []);
        }
        Rows::table('users', [
            ['id' => self::ANN, 'main_character_id' => 101], ['id' => self::BOB, 'main_character_id' => 201], ['id' => self::CAT, 'main_character_id' => 301],
        ]);
        Rows::table('refresh_tokens', [
            ['user_id' => self::ANN, 'character_id' => 101], ['user_id' => self::BOB, 'character_id' => 201], ['user_id' => self::CAT, 'character_id' => 301],
        ]);
        $this->where([101 => self::CORP, 201 => self::CORP, 301 => self::CORP]);

        Container::bind(TimelineService::class, new TimelineService());
        Container::bind(NameResolutionService::class, new NameResolutionService());
        Container::bind(NotificationService::class, new class {
            public function notifySurveyClosed(): void
            {
            }
        });
        Container::bind(MemberAreaService::class, new class {
            public function corporationsFor(int $userId): array
            {
                return [98000001 => 'Corp'];
            }
        });
        $this->votes = new class extends VoteValueService {
            public array $has = ['mining-manager' => true];
            public ?array $now = ['values' => [1 => 7.0, 2 => 1.0, 3 => 1.0], 'areas' => []];

            protected function installed(): array
            {
                return $this->has;
            }

            public function forCorporation(int $corporationId, string $kind, ?int $max = null, ?int $altDays = null, ?Carbon $opened = null): array
            {
                return $this->now ?? throw new \RuntimeException('no answer');
            }
        };
        Container::bind(VoteValueService::class, $this->votes);
        $this->service = new class extends SurveyService {
            public function rosterSize(int $corporationId): int
            {
                return 3;
            }
        };
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function where(array $corps): void
    {
        Rows::table('character_affiliations', array_map(
            fn ($id, $corp) => ['character_id' => $id, 'corporation_id' => $corp], array_keys($corps), $corps
        ));
    }

    // ---- What one person is worth

    public function test_by_characters_it_is_how_many_they_have_up_to_the_most(): void
    {
        $accounts = [self::ANN => [101, 102, 103, 104, 105, 106, 107], self::BOB => [201, 202], self::CAT => [301]];

        $this->assertSame([1 => 7.0, 2 => 2.0, 3 => 1.0], VoteValueService::byCharacters($accounts, null));
        $this->assertSame([1 => 3.0, 2 => 2.0, 3 => 1.0], VoteValueService::byCharacters($accounts, 3));
    }

    public function test_contribution_is_held_against_the_average_per_character(): void
    {
        // Four characters brought in 400, so a character's average is 100.
        $accounts = [self::ANN => [101], self::BOB => [201, 202], self::CAT => [301]];
        $votes = VoteValueService::byContribution($accounts, ['ratting' => [self::ANN => 140, self::BOB => 200, self::CAT => 60]], 3);

        $this->assertSame([1 => 1.4, 2 => 1.0, 3 => 0.6], $votes['values'], 'Bob brought in the most, over two characters');
        $this->assertSame(['ratting'], $votes['areas']);
    }

    public function test_an_idle_alt_lowers_it(): void
    {
        $figures = ['ratting' => [self::ANN => 100, self::BOB => 100]];
        $one = VoteValueService::byContribution([self::ANN => [101], self::BOB => [201]], $figures, 3)['values'];
        $two = VoteValueService::byContribution([self::ANN => [101, 102], self::BOB => [201]], $figures, 3)['values'];

        $this->assertSame([1.0, 1.0], array_values($one));
        $this->assertSame([0.8, 1.5], array_values($two));
    }

    /** Billions of ISK and a handful of ops: neither may drown the other. */
    public function test_every_area_counts_the_same_whatever_its_unit(): void
    {
        $accounts = [self::ANN => [101], self::BOB => [201]];
        $votes = VoteValueService::byContribution($accounts, [
            'ratting'    => [self::ANN => 9e9, self::BOB => 3e9],
            'mining_ops' => [self::ANN => 1, self::BOB => 3],
        ], 3);

        $this->assertSame([1 => 1.0, 2 => 1.0], $votes['values']);
    }

    public function test_nobody_counts_for_nothing_and_nobody_for_more_than_the_most(): void
    {
        $accounts = array_combine(range(1, 20), array_map(fn ($n) => [$n], range(1, 20)));
        $votes = VoteValueService::byContribution($accounts, ['ratting' => [self::ANN => 5e9]], 3)['values'];

        $this->assertSame(3.0, $votes[self::ANN]);
        $this->assertSame(0.5, $votes[self::BOB]);
        $this->assertSame(10.0, VoteValueService::byContribution($accounts, ['ratting' => [self::ANN => 5e9]], 10)['values'][self::ANN]);
    }

    /** A corporation without a mining tax would otherwise halve everybody. */
    public function test_an_area_nobody_has_anything_in_is_left_out(): void
    {
        $accounts = [self::ANN => [101], self::BOB => [201]];
        $votes = VoteValueService::byContribution($accounts, ['ratting' => [self::ANN => 10, self::BOB => 10], 'mining_tax' => [], 'fleets' => [99 => 4]], 3);
        $this->assertSame([1 => 1.0, 2 => 1.0], $votes['values']);
        $this->assertSame(['ratting'], $votes['areas']);

        $nothing = VoteValueService::byContribution($accounts, ['mining_tax' => []], 3);
        $this->assertSame([[1 => 1.0, 2 => 1.0], []], [$nothing['values'], $nothing['areas']]);
    }

    public function test_contribution_needs_a_plugin_that_measures_it(): void
    {
        $areas = function (array $has): array {
            $this->votes->has = array_fill_keys($has, true);

            return $this->votes->areas();
        };

        $this->assertSame([], $areas([]));
        $this->assertSame(['mining_tax', 'mining_ops'], $areas(['mining-manager']));
        $this->assertSame([], $areas(['ratting-manager-figures', 'seat-broadcast-events']), 'both only speak through Manager Core');
        $this->assertSame(['ratting', 'fleets'], $areas(['manager-core', 'ratting-manager-figures', 'seat-broadcast-events']));
        $this->assertSame([], $areas(['manager-core']));
    }

    public function test_it_reads_without_an_empty_decimal(): void
    {
        $this->assertSame(['7', '1.4', '0.5', '10'], array_map([VoteValueService::class, 'say'], [7.0, 1.4, 0.5, 10.0]));
    }

    // ---- Setting it

    private function survey(array $extra = []): Survey
    {
        $survey = Survey::create($extra + [
            'corporation_id' => self::CORP, 'title' => 'Vote', 'status' => Survey::STATUS_DRAFT, 'anonymous' => false,
            'opens_at' => null, 'closes_at' => null, 'show_numbers' => false,
        ]);
        SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 0, 'type' => 'single', 'prompt' => 'Move?', 'options' => ['Yes', 'No']]);
        SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 1, 'type' => 'rating', 'prompt' => 'How sure?']);
        SurveyQuestion::create(['survey_id' => $survey->id, 'position' => 2, 'type' => 'long', 'prompt' => 'Why?']);

        return $survey;
    }

    /** As the next request reads it. */
    private function stored(Survey $survey): Survey
    {
        return Survey::where('id', $survey->id)->first();
    }

    private function save(Survey $survey, array $fields): array
    {
        return $this->service->save($survey, $fields + ['title' => 'Vote'], null, 9);
    }

    public function test_everybody_counts_the_same_unless_somebody_says_otherwise(): void
    {
        $survey = $this->survey();
        $this->assertSame('equal', $survey->voteKind());
        $this->assertFalse($survey->isWeighted());

        $this->assertSame([], $this->save($survey, ['vote_kind' => 'characters', 'vote_max' => '4']));
        $this->assertSame(['characters', 4], [$this->stored($survey)->voteKind(), $this->stored($survey)->vote_max]);
        $this->assertSame([], $this->save($survey, ['vote_kind' => 'characters', 'vote_max' => '']));
        $this->assertNull($this->stored($survey)->vote_max);
        $this->assertSame([], $this->save($survey, ['vote_kind' => 'equal', 'vote_max' => '4']));
        $this->assertNull($this->stored($survey)->vote_max, 'a limit on equal votes means nothing');
    }

    public function test_what_it_refuses(): void
    {
        $survey = $this->survey();
        foreach (['1', '0', '101', '2.5', '-3', 'many'] as $max) {
            $this->assertCount(1, $this->save($survey, ['vote_kind' => 'characters', 'vote_max' => $max]), $max);
        }
        $this->assertCount(1, $this->save($survey, ['vote_kind' => 'wealth']));
        $this->votes->has = [];
        $this->assertStringContainsString('need Mining Manager', $this->save($survey, ['vote_kind' => 'contribution'])[0]);
        $this->assertSame('equal', $this->stored($survey)->voteKind());
    }

    /** Uninstalled between saving and opening: members would be told of a count nobody makes. */
    public function test_it_does_not_open_when_nothing_measures_contribution_any_more(): void
    {
        $survey = $this->survey(['vote_kind' => 'contribution']);
        $this->votes->has = [];
        $this->assertStringContainsString('need Mining Manager', (string) $this->service->publish($survey, 9));
        $this->votes->has = ['mining-manager' => true];
        $this->assertNull($this->service->publish($survey, 9));
    }

    public function test_it_cannot_change_once_it_is_open_and_a_copy_keeps_it(): void
    {
        $survey = $this->survey(['status' => Survey::STATUS_OPEN, 'vote_kind' => 'characters', 'vote_max' => 4]);
        $this->save($survey, ['vote_kind' => 'equal', 'share_results' => '1']);
        $this->assertSame('characters', $this->stored($survey)->voteKind());

        $copy = $this->service->copy($survey, 9);
        $this->assertSame(['characters', 4], [$copy->voteKind(), $copy->vote_max]);
    }

    // ---- Counting it

    /** Ann alone says no, and counts for seven. */
    private function answered(bool $anonymous, string $kind = 'characters'): Survey
    {
        $survey = $this->survey(['status' => Survey::STATUS_OPEN, 'anonymous' => $anonymous, 'vote_kind' => $kind]);
        [$move, $sure, $why] = $survey->questions()->get()->pluck('id')->all();
        foreach ([self::ANN => ['No', 5], self::BOB => ['Yes', 1], self::CAT => ['Yes', 3]] as $user => [$answer, $score]) {
            $this->assertSame([], $this->service->submit($survey, $user, [$move => $answer, $sure => (string) $score, $why => 'words of ' . $user]));
        }

        return $survey;
    }

    /** @return array{0: array, 1: array} what the choice and the rating came to */
    private function outcome(Survey $survey): array
    {
        $tally = array_values($this->service->results($this->stored($survey))['tally']);

        return [$tally[0], $tally[1]];
    }

    public function test_a_named_survey_counts_votes_beside_people(): void
    {
        $survey = $this->answered(false);
        [$move, $sure] = $this->outcome($survey);
        $this->assertSame(['Yes' => 2, 'No' => 1], $move['counts']);
        $this->assertSame(['Yes' => 22, 'No' => 78], $move['weighted']['shares']);
        $this->assertSame([3.0, 4.3], [$sure['average'], $sure['weighted']['average']]);
        $this->assertFalse($this->service->results($survey)['votes']['settled']);

        // What Ann had when it closed is what counts, not what she has later.
        $this->service->close($survey, 9);
        $this->votes->now = ['values' => [1 => 1.0, 2 => 1.0, 3 => 1.0], 'areas' => []];
        $this->assertSame(['Yes' => 22, 'No' => 78], $this->outcome($survey)[0]['weighted']['shares']);
        $results = $this->service->results($this->stored($survey));
        $this->assertTrue($results['votes']['settled']);
        $this->assertSame([7.0, 1.0, 1.0], $results['votes']['values']);

        $rows = $this->service->csvRows($this->stored($survey));
        $this->assertSame(['Character', 'Counted', 'New member', 'Vote value', 'Move?', 'How sure?', 'Why?'], $rows[0]);
        $this->assertSame(['yes', '', '7', 'No'], array_slice($rows[1], 1, 4));
    }

    /** Seven beside an answer would be a name beside it. */
    public function test_an_anonymous_survey_never_says_what_an_answer_was_worth(): void
    {
        $survey = $this->answered(true);
        $results = $this->service->results($survey);
        $this->assertSame([[], []], [$results['votes']['values'], $results['votes']['questions']], 'one answer at a time would show each value');
        $this->assertArrayNotHasKey('weighted', $this->outcome($survey)[0]);

        $this->service->close($survey, 9);
        [$move, $sure] = $this->outcome($survey);
        $this->assertSame(['Yes' => 22, 'No' => 78], $move['weighted']['shares']);
        $this->assertSame(4.3, $sure['weighted']['average']);

        foreach (Rows::all('hr_manager_survey_responses') as $row) {
            $this->assertNull($row['vote_value'] ?? null);
            $this->assertNull($row['member_key'], 'the key goes after the votes are counted');
        }
        $results = $this->service->results($this->stored($survey));
        $this->assertSame([], $results['votes']['values']);
        $this->assertSame(['Move?', 'How sure?', 'Why?'], $this->service->csvRows($this->stored($survey))[0]);
        $kept = json_encode($this->stored($survey)->vote_result);
        $this->assertStringNotContainsString('7.0', $kept);
        $this->assertStringNotContainsString('words of', $kept);
    }

    public function test_somebody_who_left_takes_their_votes_along(): void
    {
        foreach ([true, false] as $anonymous) {
            $survey = $this->answered($anonymous);
            $this->where([101 => self::ELSEWHERE, 201 => self::CORP, 301 => self::CORP]);
            $this->service->close($survey, 9);
            $this->assertSame(['Yes' => 100, 'No' => 0], $this->outcome($survey)[0]['weighted']['shares']);
            $this->where([101 => self::CORP, 201 => self::CORP, 301 => self::CORP]);
        }
    }

    public function test_it_closes_when_nothing_answers_and_says_so(): void
    {
        $survey = $this->answered(false, 'contribution');
        $this->votes->now = null;
        $this->service->close($survey, 9);

        $votes = $this->service->results($this->stored($survey))['votes'];
        $this->assertFalse($votes['measured']);
        $this->assertSame([1.0, 1.0, 1.0], $votes['values']);
        $this->assertNull($this->service->voteValueOf($survey, self::ANN), 'a member is not told a number nobody worked out');
    }

    public function test_a_survey_from_before_counts_as_it_did(): void
    {
        $survey = $this->answered(false, 'equal');
        $this->service->close($survey, 9);
        $results = $this->service->results($this->stored($survey));
        $this->assertNull($results['votes']);
        $this->assertArrayNotHasKey('weighted', $this->outcome($survey)[0]);
        $this->assertSame(['Character', 'Counted', 'New member', 'Move?', 'How sure?', 'Why?'], $this->service->csvRows($survey)[0]);
        $this->assertNull($this->service->voteValueOf($survey, self::ANN));
    }

    public function test_it_all_works_before_the_migration_has_run(): void
    {
        Schema::$missingColumns = ['hr_manager_surveys.vote_kind' => true, 'hr_manager_survey_responses.vote_value' => true];
        $survey = $this->survey();
        $this->assertSame([], $this->save($survey, ['vote_kind' => 'characters', 'vote_max' => '4']));
        $this->service->copy($survey, 9);
        foreach (Rows::all('hr_manager_surveys') as $row) {
            $this->assertArrayNotHasKey('vote_kind', $row);
        }
    }
}
