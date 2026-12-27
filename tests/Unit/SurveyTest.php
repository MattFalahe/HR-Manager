<?php

namespace HrManager\Tests\Unit;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Services\SurveyService;
use HrManager\Tests\TestCase;

/**
 * Surveys: what the editor accepts, what a member's answers are allowed to
 * be, and how they are counted.
 */
class SurveyTest extends TestCase
{
    private function question(int $id, string $type, array $extra = []): object
    {
        return (object) array_merge(['id' => $id, 'type' => $type, 'options' => null, 'required' => false], $extra);
    }

    public function test_the_year_in_review_template_passes_the_editors_own_checks(): void
    {
        $template = SurveyService::yearInReview(2026);
        [$questions, $errors] = SurveyService::cleanQuestions($template['questions']);

        $this->assertSame([], $errors);
        $this->assertCount(count($template['questions']), $questions);
        $this->assertSame('2026 Year in Review', $template['title']);
        $this->assertStringContainsString('2027', $template['intro']);
        $this->assertCount(11, $questions[0]['options']);
    }

    public function test_a_review_looks_back_on_this_year_from_october_and_last_year_before(): void
    {
        $this->assertSame(2026, SurveyService::reviewYear(Carbon::parse('2026-12-17')));
        $this->assertSame(2026, SurveyService::reviewYear(Carbon::parse('2027-01-10')));
        $this->assertSame(2026, SurveyService::reviewYear(Carbon::parse('2026-10-01')));
        $this->assertSame(2025, SurveyService::reviewYear(Carbon::parse('2026-09-30')));
    }

    public function test_choices_are_one_per_line_with_blanks_and_repeats_dropped(): void
    {
        [$questions, $errors] = SurveyService::cleanQuestions([
            ['type' => 'single', 'prompt' => 'Pick', 'options' => "Yes\n\n  No \r\nYes\n"],
        ]);

        $this->assertSame([], $errors);
        $this->assertSame(['Yes', 'No'], $questions[0]['options']);
    }

    public function test_a_choice_question_needs_two_choices(): void
    {
        [$questions, $errors] = SurveyService::cleanQuestions([['type' => 'multi', 'prompt' => 'Pick', 'options' => 'Only one']]);

        $this->assertSame([], $questions);
        $this->assertCount(1, $errors);
    }

    public function test_an_empty_row_is_dropped_and_a_heading_never_needs_an_answer(): void
    {
        [$questions, $errors] = SurveyService::cleanQuestions([
            ['type' => 'long', 'prompt' => '   '],
            ['type' => 'section', 'prompt' => 'Your goals', 'required' => '1'],
            ['type' => 'nonsense', 'prompt' => 'x'],
        ]);

        $this->assertCount(1, $questions);
        $this->assertFalse($questions[0]['required']);
        $this->assertCount(1, $errors);
    }

    public function test_a_tampered_choice_is_dropped_not_stored(): void
    {
        $questions = [
            $this->question(1, 'multi', ['options' => ['PvP', 'Mining']]),
            $this->question(2, 'single', ['options' => ['Yes', 'No']]),
        ];

        [$answers, $errors] = SurveyService::cleanAnswers($questions, [
            '1' => ['PvP', '<script>', 'Mining'],
            '2' => 'Maybe',
        ]);

        $this->assertSame(['1' => ['PvP', 'Mining']], $answers);
        $this->assertSame([], $errors);
    }

    public function test_required_questions_and_limits(): void
    {
        $questions = [
            $this->question(1, 'rating', ['required' => true]),
            $this->question(2, 'short'),
            $this->question(3, 'long'),
            $this->question(4, 'section'),
        ];

        [$answers, $errors] = SurveyService::cleanAnswers($questions, [
            '1' => '9',
            '2' => str_repeat('x', 301),
            '3' => "  a memorable fight\n",
            '4' => 'ignored',
        ]);

        $this->assertSame(['3' => 'a memorable fight'], $answers);
        $this->assertArrayHasKey('1', $errors);
        $this->assertArrayHasKey('2', $errors);
    }

    public function test_answers_are_counted_per_question(): void
    {
        $questions = [
            $this->question(1, 'multi', ['options' => ['PvP', 'Mining', 'Wormholes']]),
            $this->question(2, 'rating'),
            $this->question(3, 'long'),
            $this->question(4, 'section'),
        ];

        $tally = SurveyService::tally($questions, [
            ['1' => ['PvP', 'Mining'], '2' => 5, '3' => 'More fleets'],
            ['1' => ['PvP'], '2' => 3],
            ['3' => 'Less drama', '99' => 'a question since removed'],
        ], ['Alpha', 'Bravo', 'Charlie']);

        $this->assertSame(['PvP' => 2, 'Mining' => 1, 'Wormholes' => 0], $tally['1']['counts']);
        $this->assertSame(2, $tally['1']['answered']);
        $this->assertSame(4.0, $tally['2']['average']);
        $this->assertSame([['text' => 'More fleets', 'author' => 'Alpha'], ['text' => 'Less drama', 'author' => 'Charlie']], $tally['3']['texts']);
        $this->assertArrayNotHasKey('4', $tally);
        $this->assertArrayNotHasKey('99', $tally);
    }

    public function test_a_survey_says_where_it_stands(): void
    {
        $survey = new Survey(['status' => 'open', 'opens_at' => '2026-11-10 00:00:00', 'closes_at' => '2026-11-20 00:00:00']);
        $this->assertSame('scheduled', $survey->phase());
        $this->assertFalse($survey->isAnswerable());

        $survey = new Survey(['status' => 'open', 'opens_at' => null, 'closes_at' => '2026-11-20 00:00:00']);
        $this->assertSame('open', $survey->phase());
        $this->assertTrue($survey->isAnswerable());

        $survey = new Survey(['status' => 'open', 'opens_at' => null, 'closes_at' => '2026-11-01 00:00:00']);
        $this->assertSame('closing', $survey->phase());
        $this->assertFalse($survey->isAnswerable());

        $this->assertSame('draft', (new Survey(['status' => 'draft']))->phase());
        $this->assertSame('closed', (new Survey(['status' => 'closed']))->phase());
    }

    public function test_an_exported_cell_never_runs_as_a_formula(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", SurveyService::csvCell('=HYPERLINK("x")'));
        $this->assertSame("'+1", SurveyService::csvCell('+1'));
        $this->assertSame("'@SUM(A1)", SurveyService::csvCell('@SUM(A1)'));
        $this->assertSame('PvP; Mining', SurveyService::csvCell('PvP; Mining'));
    }
}
