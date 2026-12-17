<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Models\SurveyResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Surveys for a corporation's members.
 *
 * The anonymous promise is kept by what is stored, not by what pages choose to
 * show: an anonymous response carries no user, no character, no time and a
 * random key, and who answered is kept in a separate table that cannot be
 * lined up with it. That is also why an anonymous answer cannot be changed:
 * nothing links it back to its author to find it again.
 */
class SurveyService
{
    public const MAX_QUESTIONS = 60;
    public const MAX_OPTIONS = 30;
    public const PROMPT_MAX = 500;
    public const OPTION_MAX = 200;
    public const TEXT_MAX = [SurveyQuestion::TYPE_SHORT => 300, SurveyQuestion::TYPE_LONG => 4000];

    public function available(): bool
    {
        foreach (['hr_manager_surveys', 'hr_manager_survey_questions', 'hr_manager_survey_responses', 'hr_manager_survey_participants'] as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------
    // The Year in Review template
    // ------------------------------------------------------------------

    /**
     * The year a review made today looks back on: this one from October,
     * last year before that.
     */
    public static function reviewYear(?Carbon $now = null): int
    {
        $now = $now ?: Carbon::now();

        return (int) $now->format('n') >= 10 ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
    }

    /**
     * The questions a member of one of the corps using HR put together for
     * their own end-of-year review, as a starting point. A copy is made each
     * time, so editing one survey never changes the template.
     */
    public static function yearInReview(int $year): array
    {
        $next = $year + 1;

        return [
            'title'     => "{$year} Year in Review",
            'intro'     => "Help us plan a better {$next}. All written answers are optional. Answer as much or as little as you want.",
            'questions' => [
                ['type' => SurveyQuestion::TYPE_MULTI, 'prompt' => 'What did you enjoy doing most this year?', 'help' => 'Tick all that apply.', 'options' => [
                    'PvP / roams',
                    'Alliance fleet ops / structure fights',
                    'Ratting / PvE',
                    'Corp fleets',
                    'Mining / industry',
                    'Exploration',
                    'Wormholes',
                    'Trading / hauling',
                    'Faction Warfare',
                    'Abyssals',
                    'Mostly spinning ships in station',
                ]],
                ['type' => SurveyQuestion::TYPE_SECTION, 'prompt' => 'How did the corp do this year?'],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => 'What we should keep doing'],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => "What didn't work for you, or what should we change?"],
                ['type' => SurveyQuestion::TYPE_SECTION, 'prompt' => 'Your goals'],
                ['type' => SurveyQuestion::TYPE_SINGLE, 'prompt' => 'Did you hit your EVE goals this year?', 'options' => ['Yes', 'Partly', 'No', "Didn't set any"]],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => "What are your goals for {$next}, and how can the corp help?"],
                ['type' => SurveyQuestion::TYPE_SECTION, 'prompt' => "What's one thing the corp isn't doing now that you'd like us to start?", 'help' => "Is there a project you'd like to lead or run yourself?"],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => 'Something we should start'],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => "A project I'd lead or run"],
                ['type' => SurveyQuestion::TYPE_SECTION, 'prompt' => "As we plan for {$next}, what would you like the corp to focus on?"],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => 'In the next few months'],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => 'Longer term'],
                ['type' => SurveyQuestion::TYPE_LONG, 'prompt' => "What was your most memorable moment of {$year}?", 'help' => 'A fight, an op, a big kill, a dumb loss, anything.'],
            ],
        ];
    }

    public function createFromTemplate(int $corporationId, int $year, ?int $userId): Survey
    {
        $template = self::yearInReview($year);

        return DB::transaction(function () use ($template, $corporationId, $year, $userId) {
            $survey = Survey::create([
                'corporation_id' => $corporationId,
                'title'          => $template['title'],
                'intro'          => $template['intro'],
                'anonymous'      => true,
                'status'         => Survey::STATUS_DRAFT,
                'closes_at'      => Carbon::now()->addDays(14)->endOfDay(),
                'show_numbers'   => true,
                'numbers_year'   => $year,
                'share_results'  => false,
                'created_by'     => $userId,
            ]);
            $this->writeQuestions($survey, $template['questions']);

            return $survey;
        });
    }

    public function createBlank(int $corporationId, ?int $userId): Survey
    {
        return Survey::create([
            'corporation_id' => $corporationId,
            'title'          => 'New survey',
            'anonymous'      => true,
            'status'         => Survey::STATUS_DRAFT,
            'closes_at'      => Carbon::now()->addDays(14)->endOfDay(),
            'show_numbers'   => false,
            'share_results'  => false,
            'created_by'     => $userId,
        ]);
    }

    // ------------------------------------------------------------------
    // Editing
    // ------------------------------------------------------------------

    /**
     * Check and tidy the questions as the editor sent them. Pure.
     *
     * Options come one per line. Duplicates and blank lines are dropped
     * rather than refused, since they are never what anybody meant.
     *
     * @return array{0: array<int, array>, 1: array<int, string>} questions, errors
     */
    public static function cleanQuestions(array $input): array
    {
        $questions = [];
        $errors = [];

        foreach (array_values($input) as $i => $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $n = $i + 1;
            $type = (string) ($raw['type'] ?? '');
            $prompt = trim((string) ($raw['prompt'] ?? ''));
            $help = trim((string) ($raw['help'] ?? ''));

            if (!in_array($type, SurveyQuestion::TYPES, true)) {
                $errors[] = "Question {$n} has no type.";
                continue;
            }
            if ($prompt === '') {
                // An empty row is a row somebody added and did not use.
                continue;
            }
            if (mb_strlen($prompt) > self::PROMPT_MAX) {
                $errors[] = "Question {$n} is longer than " . self::PROMPT_MAX . ' characters.';
                continue;
            }
            if (mb_strlen($help) > self::PROMPT_MAX) {
                $errors[] = "The note under question {$n} is longer than " . self::PROMPT_MAX . ' characters.';
                continue;
            }

            $options = null;
            if (in_array($type, SurveyQuestion::CHOICE_TYPES, true)) {
                $lines = is_array($raw['options'] ?? null) ? $raw['options'] : preg_split('/\r\n|\r|\n/', (string) ($raw['options'] ?? ''));
                $options = [];
                foreach ($lines as $line) {
                    $line = trim((string) $line);
                    if ($line !== '' && !in_array($line, $options, true)) {
                        $options[] = $line;
                    }
                }
                if (count($options) < 2) {
                    $errors[] = "Question {$n} needs at least two choices, one per line.";
                    continue;
                }
                if (count($options) > self::MAX_OPTIONS) {
                    $errors[] = "Question {$n} has more than " . self::MAX_OPTIONS . ' choices.';
                    continue;
                }
                foreach ($options as $option) {
                    if (mb_strlen($option) > self::OPTION_MAX) {
                        $errors[] = "A choice in question {$n} is longer than " . self::OPTION_MAX . ' characters.';
                        continue 2;
                    }
                }
            }

            $questions[] = [
                'type'     => $type,
                'prompt'   => $prompt,
                'help'     => $help === '' ? null : $help,
                'options'  => $options,
                'required' => $type !== SurveyQuestion::TYPE_SECTION && !empty($raw['required']),
            ];
        }

        if (count($questions) > self::MAX_QUESTIONS) {
            $errors[] = 'A survey can have at most ' . self::MAX_QUESTIONS . ' questions.';
        }

        return [$questions, $errors];
    }

    public function hasResponses(Survey $survey): bool
    {
        return DB::table('hr_manager_survey_participants')->where('survey_id', $survey->id)->exists();
    }

    /**
     * Save the editor. The questions and the anonymity setting are left alone
     * once anybody has answered: the answers were given to those questions,
     * on that promise.
     *
     * @return array<int, string> errors, empty on success
     */
    public function save(Survey $survey, array $fields, ?array $questionsInput): array
    {
        $locked = $this->hasResponses($survey);
        $errors = [];

        $title = trim((string) ($fields['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $errors[] = 'The title must be between 1 and 150 characters.';
        }

        $opens = $this->parseDate($fields['opens_at'] ?? null);
        $closes = $this->parseDate($fields['closes_at'] ?? null);
        if ($opens && $closes && $closes->lte($opens)) {
            $errors[] = 'The survey must close after it opens.';
        }

        $questions = null;
        if (!$locked && $questionsInput !== null) {
            [$questions, $questionErrors] = self::cleanQuestions($questionsInput);
            $errors = array_merge($errors, $questionErrors);
        }

        if (!empty($errors)) {
            return $errors;
        }

        DB::transaction(function () use ($survey, $fields, $title, $opens, $closes, $questions, $locked) {
            $survey->title = $title;
            $survey->intro = trim((string) ($fields['intro'] ?? '')) ?: null;
            $survey->opens_at = $opens;
            $survey->closes_at = $closes;
            $survey->show_numbers = !empty($fields['show_numbers']);
            $year = (int) ($fields['numbers_year'] ?? 0);
            $survey->numbers_year = $year >= 2003 && $year <= 2100 ? $year : null;
            $survey->share_results = !empty($fields['share_results']);
            if (!$locked) {
                $survey->anonymous = !empty($fields['anonymous']);
            }
            if ($survey->isDraft() && !empty($fields['corporation_id'])) {
                $survey->corporation_id = (int) $fields['corporation_id'];
            }
            $survey->save();

            if ($questions !== null) {
                $this->writeQuestions($survey, $questions);
            }
        });

        return [];
    }

    private function writeQuestions(Survey $survey, array $questions): void
    {
        SurveyQuestion::where('survey_id', $survey->id)->delete();
        foreach (array_values($questions) as $position => $q) {
            SurveyQuestion::create([
                'survey_id' => $survey->id,
                'position'  => $position,
                'type'      => $q['type'],
                'prompt'    => $q['prompt'],
                'help'      => $q['help'] ?? null,
                'options'   => $q['options'] ?? null,
                'required'  => !empty($q['required']),
            ]);
        }
    }

    private function parseDate($value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d\TH:i', $value, 'UTC');
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------
    // Opening and closing
    // ------------------------------------------------------------------

    /** @return string|null why it cannot open, or null once it has */
    public function publish(Survey $survey): ?string
    {
        if (!$survey->isDraft()) {
            return 'Only a draft can be opened.';
        }
        if (!$survey->questions()->get()->contains(fn ($q) => $q->takesAnswer())) {
            return 'Add at least one question before opening the survey.';
        }
        if ($survey->closes_at !== null && $survey->closes_at->lte(Carbon::now())) {
            return 'The close date has already passed.';
        }

        $survey->status = Survey::STATUS_OPEN;
        $survey->save();

        $this->announceIfStarted($survey);

        return null;
    }

    public function close(Survey $survey, ?int $userId): void
    {
        if ($survey->isClosed()) {
            return;
        }

        $survey->status = Survey::STATUS_CLOSED;
        $survey->closed_at = Carbon::now();
        $survey->closed_by = $userId;
        if ($survey->show_numbers && $survey->numbers_year) {
            $survey->numbers_snapshot = app(MemberAreaService::class)->corpYear($survey->corporation_id, $survey->numbers_year);
        }
        $survey->save();

        if ($survey->closed_notified_at === null) {
            $survey->closed_notified_at = Carbon::now();
            $survey->save();
            try {
                app(NotificationService::class)->notifySurveyClosed(
                    $survey,
                    $this->participantCount($survey),
                    $this->rosterSize($survey->corporation_id)
                );
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] survey closed notification failed: ' . $e->getMessage());
            }
        }
    }

    /** Tell members a survey is open, once, as soon as it has started. */
    public function announceIfStarted(Survey $survey): void
    {
        if ($survey->opened_notified_at !== null || !$survey->isAnswerable()) {
            return;
        }

        $survey->opened_notified_at = Carbon::now();
        $survey->save();

        try {
            app(NotificationService::class)->notifySurveyOpened($survey);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] survey opened notification failed: ' . $e->getMessage());
        }
    }

    /**
     * The scheduled pass: announce surveys whose open date has come and close
     * the ones whose close date has passed.
     *
     * @return array{announced:int, closed:int}
     */
    public function tick(): array
    {
        $result = ['announced' => 0, 'closed' => 0];
        if (!$this->available()) {
            return $result;
        }

        foreach (Survey::where('status', Survey::STATUS_OPEN)->get() as $survey) {
            if ($survey->closes_at !== null && $survey->closes_at->lte(Carbon::now())) {
                $this->close($survey, null);
                $result['closed']++;
                continue;
            }
            if ($survey->opened_notified_at === null && $survey->isAnswerable()) {
                $this->announceIfStarted($survey);
                $result['announced']++;
            }
        }

        return $result;
    }

    // ------------------------------------------------------------------
    // Answering
    // ------------------------------------------------------------------

    /** Corporations HR looks after that the account has a character in now. */
    public function memberCorporations(int $userId): array
    {
        return array_keys(app(MemberAreaService::class)->corporationsFor($userId));
    }

    public function canAnswer(Survey $survey, int $userId): bool
    {
        return $survey->isAnswerable() && in_array($survey->corporation_id, $this->memberCorporations($userId), true);
    }

    public function hasAnswered(Survey $survey, int $userId): bool
    {
        return DB::table('hr_manager_survey_participants')
            ->where('survey_id', $survey->id)->where('user_id', $userId)->exists();
    }

    /** The member's own answers, on a named survey only. */
    public function ownAnswers(Survey $survey, int $userId): ?array
    {
        if ($survey->anonymous) {
            return null;
        }
        $response = SurveyResponse::where('survey_id', $survey->id)->where('user_id', $userId)->first();

        return $response ? (array) $response->answers : null;
    }

    /**
     * Check a member's answers against the questions. Pure.
     *
     * Anything that is not one of a question's choices is dropped rather than
     * stored, so a tampered form cannot put words in the results.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} answers and errors, both keyed by question id
     */
    public static function cleanAnswers(iterable $questions, array $input): array
    {
        $answers = [];
        $errors = [];

        foreach ($questions as $question) {
            if ($question->type === SurveyQuestion::TYPE_SECTION) {
                continue;
            }
            $id = (string) $question->id;
            $raw = $input[$id] ?? null;
            $value = null;

            switch ($question->type) {
                case SurveyQuestion::TYPE_MULTI:
                    $picked = is_array($raw) ? array_map('strval', $raw) : [];
                    $value = array_values(array_filter((array) $question->options, fn ($o) => in_array($o, $picked, true)));
                    $value = empty($value) ? null : $value;
                    break;
                case SurveyQuestion::TYPE_SINGLE:
                    $value = (is_string($raw) && in_array($raw, (array) $question->options, true)) ? $raw : null;
                    break;
                case SurveyQuestion::TYPE_RATING:
                    $n = is_scalar($raw) && ctype_digit((string) $raw) ? (int) $raw : 0;
                    $value = ($n >= 1 && $n <= 5) ? $n : null;
                    break;
                case SurveyQuestion::TYPE_SHORT:
                case SurveyQuestion::TYPE_LONG:
                    $text = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
                    $max = self::TEXT_MAX[$question->type];
                    if (mb_strlen($text) > $max) {
                        $errors[$id] = "Keep this answer under {$max} characters.";
                        continue 2;
                    }
                    $value = $text === '' ? null : $text;
                    break;
            }

            if ($value === null) {
                if ($question->required) {
                    $errors[$id] = 'This one needs an answer.';
                }
                continue;
            }
            $answers[$id] = $value;
        }

        return [$answers, $errors];
    }

    /**
     * Store a member's answers.
     *
     * @return array<string, string> errors keyed by question id, or 'survey' for the survey as a whole
     */
    public function submit(Survey $survey, int $userId, array $input): array
    {
        if (!$this->canAnswer($survey, $userId)) {
            return ['survey' => 'This survey is not open to you.'];
        }

        $questions = $survey->questions()->get();
        [$answers, $errors] = self::cleanAnswers($questions, $input);
        if (!empty($errors)) {
            return $errors;
        }
        if (empty($answers)) {
            return ['survey' => 'Answer at least one question before sending.'];
        }

        if ($survey->anonymous) {
            try {
                DB::transaction(function () use ($survey, $userId, $answers) {
                    // The participant row goes first: if this member has
                    // already answered, the duplicate key stops the second
                    // answer before it is stored.
                    DB::table('hr_manager_survey_participants')->insert(['survey_id' => $survey->id, 'user_id' => $userId]);
                    DB::table('hr_manager_survey_responses')->insert([
                        'id'        => (string) Str::uuid(),
                        'survey_id' => $survey->id,
                        'answers'   => json_encode($answers),
                    ]);
                });
            } catch (\Illuminate\Database\QueryException $e) {
                return ['survey' => 'You have already answered this survey.'];
            }

            return [];
        }

        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);
        DB::transaction(function () use ($survey, $userId, $answers, $main) {
            $existing = SurveyResponse::where('survey_id', $survey->id)->where('user_id', $userId)->first();
            if ($existing) {
                $existing->answers = $answers;
                $existing->changed_at = Carbon::now();
                $existing->save();
            } else {
                SurveyResponse::create([
                    'id'           => (string) Str::uuid(),
                    'survey_id'    => $survey->id,
                    'user_id'      => $userId,
                    'character_id' => $main ?: null,
                    'answers'      => $answers,
                    'submitted_at' => Carbon::now(),
                ]);
            }
            DB::table('hr_manager_survey_participants')->insertOrIgnore(['survey_id' => $survey->id, 'user_id' => $userId]);
        });

        return [];
    }

    // ------------------------------------------------------------------
    // Results
    // ------------------------------------------------------------------

    public function participantCount(Survey $survey): int
    {
        return DB::table('hr_manager_survey_participants')->where('survey_id', $survey->id)->count();
    }

    /** Accounts with a character in the corporation now: who could have answered. */
    public function rosterSize(int $corporationId): int
    {
        if (!Schema::hasTable('character_affiliations')) {
            return 0;
        }

        return DB::table('refresh_tokens as rt')
            ->join('character_affiliations as ca', 'ca.character_id', '=', 'rt.character_id')
            ->where('ca.corporation_id', $corporationId)
            ->distinct()
            ->count('rt.user_id');
    }

    /**
     * Count the answers to every question. Pure.
     *
     * @param iterable<array> $answerSets each response's answers, keyed by question id
     * @param array<int, string|null> $authors optional author per response, same order, for named surveys
     */
    public static function tally(iterable $questions, iterable $answerSets, array $authors = []): array
    {
        $out = [];
        foreach ($questions as $question) {
            if ($question->type === SurveyQuestion::TYPE_SECTION) {
                continue;
            }
            $entry = ['answered' => 0];
            if (in_array($question->type, SurveyQuestion::CHOICE_TYPES, true)) {
                $entry['counts'] = array_fill_keys((array) $question->options, 0);
            }
            if ($question->type === SurveyQuestion::TYPE_RATING) {
                $entry['distribution'] = array_fill_keys([1, 2, 3, 4, 5], 0);
                $entry['average'] = null;
            }
            if (in_array($question->type, [SurveyQuestion::TYPE_SHORT, SurveyQuestion::TYPE_LONG], true)) {
                $entry['texts'] = [];
            }
            $out[(string) $question->id] = $entry;
        }

        $i = 0;
        foreach ($answerSets as $answers) {
            $author = $authors[$i++] ?? null;
            foreach ((array) $answers as $questionId => $value) {
                $id = (string) $questionId;
                if (!isset($out[$id])) {
                    continue;
                }
                $out[$id]['answered']++;
                if (isset($out[$id]['counts'])) {
                    foreach ((array) $value as $option) {
                        if (array_key_exists($option, $out[$id]['counts'])) {
                            $out[$id]['counts'][$option]++;
                        }
                    }
                } elseif (isset($out[$id]['distribution'])) {
                    $n = (int) $value;
                    if (isset($out[$id]['distribution'][$n])) {
                        $out[$id]['distribution'][$n]++;
                    }
                } elseif (isset($out[$id]['texts'])) {
                    $out[$id]['texts'][] = ['text' => (string) $value, 'author' => $author];
                }
            }
        }

        foreach ($out as &$entry) {
            if (isset($entry['distribution'])) {
                $votes = array_sum($entry['distribution']);
                $sum = 0;
                foreach ($entry['distribution'] as $score => $count) {
                    $sum += $score * $count;
                }
                $entry['average'] = $votes > 0 ? round($sum / $votes, 2) : null;
            }
        }

        return $out;
    }

    public function results(Survey $survey): array
    {
        $questions = $survey->questions()->get();
        // An anonymous survey's responses go by their random key, which says
        // nothing about who answered first.
        $responses = SurveyResponse::where('survey_id', $survey->id)
            ->orderBy($survey->anonymous ? 'id' : 'submitted_at')
            ->get();

        $authors = [];
        if (!$survey->anonymous) {
            $names = app(NameResolutionService::class)->getCharacterNames(
                $responses->pluck('character_id')->filter()->map(fn ($c) => (int) $c)->all()
            );
            foreach ($responses as $response) {
                $authors[] = $names[(int) $response->character_id] ?? ('User #' . $response->user_id);
            }
        }

        $numbers = null;
        if ($survey->show_numbers && $survey->numbers_year) {
            $numbers = $survey->numbers_snapshot
                ?: app(MemberAreaService::class)->corpYear($survey->corporation_id, $survey->numbers_year);
        }

        return [
            'questions'    => $questions,
            'tally'        => self::tally($questions, $responses->pluck('answers')->all(), $authors),
            'respondents'  => $this->participantCount($survey),
            'roster'       => $this->rosterSize($survey->corporation_id),
            'numbers'      => $numbers,
            'authors'      => $authors,
            'responses'    => $responses,
        ];
    }

    /**
     * A spreadsheet runs a cell that starts with = + - or @ as a formula, and
     * these cells are whatever members typed.
     */
    public static function csvCell($value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
    /**
     * Results as CSV rows: one per response, one column per question. An
     * anonymous survey's rows come in the order of their random keys, which is
     * no order at all.
     */
    public function csvRows(Survey $survey): array
    {
        $questions = $survey->questions()->get()->filter(fn ($q) => $q->takesAnswer())->values();
        $results = $this->results($survey);

        $header = $survey->anonymous ? [] : ['Character'];
        foreach ($questions as $question) {
            $header[] = $question->prompt;
        }

        $rows = [$header];
        foreach ($results['responses']->values() as $i => $response) {
            $row = $survey->anonymous ? [] : [$results['authors'][$i] ?? ''];
            foreach ($questions as $question) {
                $value = $response->answers[(string) $question->id] ?? '';
                $row[] = is_array($value) ? implode('; ', $value) : (string) $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
