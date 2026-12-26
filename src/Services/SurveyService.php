<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Models\SurveyResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;
use Illuminate\Support\Str;

/**
 * Surveys for a corporation's members.
 *
 * An anonymous response carries no user, no character and no time, and who
 * answered is kept in a separate table. One thing ties the two together while a
 * survey is open: a keyed hash, there only so that the answers of somebody who
 * leaves before it closes can be deleted. Closing deletes those answers and
 * erases every hash, and after that nothing leads back to anybody.
 *
 * Until then an anonymous survey shows counts and nothing anybody wrote. Counts
 * can still be compared before and after one person answers, which the notice
 * members read allows for; a sentence of theirs could not be unread once they
 * had left and it was deleted.
 */
class SurveyService
{
    public const MAX_QUESTIONS = 60;
    public const MAX_OPTIONS = 30;
    public const PROMPT_MAX = 500;
    public const OPTION_MAX = 200;
    public const TEXT_MAX = [SurveyQuestion::TYPE_SHORT => 300, SurveyQuestion::TYPE_LONG => 4000];

    private const NOTHING_TO_MEASURE = 'Votes by contribution need Mining Manager, or Manager Core with Ratting Manager or SeAT Broadcast. Choose another vote value.';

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
            $this->note($survey, 'created', $userId);

            return $survey;
        });
    }

    public function createBlank(int $corporationId, ?int $userId): Survey
    {
        $survey = Survey::create([
            'corporation_id' => $corporationId,
            'title'          => 'New survey',
            'anonymous'      => true,
            'status'         => Survey::STATUS_DRAFT,
            'closes_at'      => Carbon::now()->addDays(14)->endOfDay(),
            'show_numbers'   => false,
            'share_results'  => false,
            'created_by'     => $userId,
        ]);
        $this->note($survey, 'created', $userId);

        return $survey;
    }

    /**
     * A new draft with the same questions. An opened survey cannot be changed,
     * so this is how a mistake in one is put right without typing it again.
     */
    public function copy(Survey $from, ?int $userId): Survey
    {
        return DB::transaction(function () use ($from, $userId) {
            $survey = Survey::create([
                'corporation_id' => $from->corporation_id,
                'title'          => $from->title,
                'intro'          => $from->intro,
                'anonymous'      => $from->anonymous,
                'status'         => Survey::STATUS_DRAFT,
                'closes_at'      => Carbon::now()->addDays(14)->endOfDay(),
                'show_numbers'   => $from->show_numbers,
                'numbers_year'   => $from->numbers_year,
                'share_results'  => $from->share_results,
                'created_by'     => $userId,
            ] + ($this->weighsVotes() ? ['vote_kind' => $from->voteKind(), 'vote_max' => $from->vote_max] : []));
            $this->writeQuestions($survey, $from->questions()->get()->map(fn ($q) => [
                'type'     => $q->type,
                'prompt'   => $q->prompt,
                'help'     => $q->help,
                'options'  => $q->options,
                'required' => $q->required,
            ])->all());
            $this->note($survey, 'copied', $userId, ['old' => mb_substr((string) $from->title, 0, 64)]);

            return $survey;
        });
    }

    /** One line on the survey's own timeline. */
    private function note(Survey $survey, string $event, ?int $userId, array $more = []): void
    {
        app(TimelineService::class)->record(TimelineService::SURVEY, $survey->id, $event, $userId, $more);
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

    /** Every answer kept, also those that do not count because the person left. */
    public function storedAnswers(Survey $survey): int
    {
        return DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->count();
    }

    /**
     * Whether the survey can no longer be changed. From the moment it opens,
     * not from the first answer: somebody may be reading it already, and
     * nobody should have to wonder which version a member saw.
     */
    public function isLocked(Survey $survey): bool
    {
        return !$survey->isWaiting() || $this->hasResponses($survey);
    }

    /**
     * Save the editor of a survey that has not opened. Its open date schedules
     * it, and without one it goes back to being a draft.
     *
     * @return array<int, string> errors, empty on success
     */
    public function save(Survey $survey, array $fields, ?array $questionsInput, ?int $userId = null): array
    {
        if ($this->isLocked($survey)) {
            // The editor was open while the survey opened by itself.
            return $questionsInput !== null
                ? ['This survey has opened in the meantime, so nothing was saved.']
                : $this->saveOpened($survey, $fields, $userId);
        }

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

        [$voteKind, $voteMax, $voteErrors] = $this->voteFields($survey, $fields);
        $errors = array_merge($errors, $voteErrors);

        $questions = null;
        if ($questionsInput !== null) {
            [$questions, $questionErrors] = self::cleanQuestions($questionsInput);
            $errors = array_merge($errors, $questionErrors);
        }

        if (!empty($errors)) {
            return $errors;
        }

        DB::transaction(function () use ($survey, $fields, $title, $opens, $closes, $questions, $userId, $voteKind, $voteMax) {
            $before = $this->changeable($survey);
            $wasScheduled = $survey->isDraft() ? null : $this->stamp($survey->opens_at);

            $survey->title = $title;
            $survey->intro = trim((string) ($fields['intro'] ?? '')) ?: null;
            $survey->opens_at = $opens;
            $survey->closes_at = $closes;
            $survey->show_numbers = !empty($fields['show_numbers']);
            $year = (int) ($fields['numbers_year'] ?? 0);
            $survey->numbers_year = $year >= 2003 && $year <= 2100 ? $year : null;
            $survey->share_results = !empty($fields['share_results']);
            $survey->anonymous = !empty($fields['anonymous']);
            if ($this->weighsVotes()) {
                $survey->vote_kind = $voteKind;
                $survey->vote_max = $voteMax;
            }
            if (!empty($fields['corporation_id'])) {
                $survey->corporation_id = (int) $fields['corporation_id'];
            }
            $survey->save();

            if ($questions !== null) {
                $this->writeQuestions($survey, $questions);
            }

            // Only a date still to come opens it. One already past would open
            // it, and announce it, the moment somebody saved a typo.
            $scheduled = $opens !== null && $opens->isFuture() && $this->cannotOpen($survey) === null;
            $survey->status = $scheduled ? Survey::STATUS_OPEN : Survey::STATUS_DRAFT;
            $survey->save();

            $changed = array_keys(array_diff_assoc($this->changeable($survey), $before));
            if (!empty($changed)) {
                $this->note($survey, 'edited', $userId, ['new' => implode(',', $changed)]);
            }
            $isScheduled = $scheduled ? $this->stamp($survey->opens_at) : null;
            if ($isScheduled !== $wasScheduled) {
                $this->note($survey, $scheduled ? 'scheduled' : 'unscheduled', $userId, ['old' => $wasScheduled, 'new' => $isScheduled]);
            }
        });

        return [];
    }

    /**
     * How answers count, as the editor sent it. A form without the choice
     * leaves it as it is.
     *
     * @return array{0: string, 1: ?int, 2: array<int, string>} kind, highest, errors
     */
    private function voteFields(Survey $survey, array $fields): array
    {
        if (!array_key_exists('vote_kind', $fields) || !$this->weighsVotes()) {
            return [$survey->voteKind(), $survey->vote_max, []];
        }

        $kind = (string) $fields['vote_kind'];
        if (!in_array($kind, VoteValueService::KINDS, true)) {
            return [$survey->voteKind(), $survey->vote_max, ['Choose how the answers count.']];
        }
        if ($kind === VoteValueService::EQUAL) {
            return [$kind, null, []];
        }

        $errors = $kind === VoteValueService::CONTRIBUTION && !app(VoteValueService::class)->canMeasure()
            ? [self::NOTHING_TO_MEASURE]
            : [];
        $max = trim((string) ($fields['vote_max'] ?? ''));
        if ($max !== '' && (!ctype_digit($max) || (int) $max < VoteValueService::HIGHEST_FROM || (int) $max > VoteValueService::HIGHEST_TO)) {
            $errors[] = 'The most one answer can count for must be a whole number from ' . VoteValueService::HIGHEST_FROM . ' to ' . VoteValueService::HIGHEST_TO . '.';
        }

        return [$kind, $max === '' ? null : (int) $max, $errors];
    }

    /**
     * What can still change once a survey has opened: when it closes, and
     * whether members see how it came out.
     *
     * @return array<int, string> errors, empty on success
     */
    private function saveOpened(Survey $survey, array $fields, ?int $userId): array
    {
        $closes = $survey->isClosed() ? $survey->closes_at : $this->parseDate($fields['closes_at'] ?? null);
        $moved = $this->stamp($closes) !== $this->stamp($survey->closes_at);
        if ($moved && $closes !== null && !$closes->isFuture()) {
            return ['The close date has already passed. To end the survey now, use Close now.'];
        }
        $share = !empty($fields['share_results']);

        DB::transaction(function () use ($survey, $closes, $moved, $share, $userId) {
            if ($moved) {
                $this->note($survey, 'closes_moved', $userId, ['old' => $this->stamp($survey->closes_at), 'new' => $this->stamp($closes)]);
                $survey->closes_at = $closes;
            }
            if ($share !== $survey->share_results) {
                $this->note($survey, $share ? 'shared' : 'unshared', $userId);
                $survey->share_results = $share;
            }
            $survey->save();
        });

        return [];
    }

    /**
     * Everything the editor can change, in a form two versions compare by. The
     * keys are what the timeline names, and all of them together have to fit
     * its 64 characters.
     *
     * @return array<string, string>
     */
    private function changeable(Survey $survey): array
    {
        return [
            'title'     => (string) $survey->title,
            'intro'     => (string) $survey->intro,
            'dates'     => $this->stamp($survey->opens_at) . '|' . $this->stamp($survey->closes_at),
            'numbers'   => $survey->show_numbers ? (string) $survey->numbers_year : '',
            'sharing'   => $survey->share_results ? '1' : '',
            'anonymous' => $survey->anonymous ? '1' : '',
            'corp'      => (string) $survey->corporation_id,
            'votes'     => $survey->voteKind() . '|' . $survey->vote_max,
            'questions' => (string) json_encode($survey->questions()->get()->map(fn ($q) => [
                $q->type, $q->prompt, (string) $q->help, (array) $q->options, (bool) $q->required,
            ])->all()),
        ];
    }

    private function stamp(?Carbon $at): ?string
    {
        return $at?->format('Y-m-d H:i');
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

    /** Why a survey cannot open as it stands, or null when it can. */
    private function cannotOpen(Survey $survey): ?string
    {
        if (!$survey->questions()->get()->contains(fn ($q) => $q->takesAnswer())) {
            return 'Add at least one question before opening the survey.';
        }
        if ($survey->closes_at !== null && $survey->closes_at->lte(Carbon::now())) {
            return 'The close date has already passed.';
        }
        // Everybody would silently count the same, and members would have been
        // told otherwise.
        if ($survey->voteKind() === VoteValueService::CONTRIBUTION && !app(VoteValueService::class)->canMeasure()) {
            return self::NOTHING_TO_MEASURE;
        }

        return null;
    }

    /**
     * What a director needs to know about a survey that has not opened: whether
     * it will open by itself, and if not, why.
     *
     * @return array{state: string, reason: string|null}|null null once it has opened
     */
    public function waitingState(Survey $survey): ?array
    {
        if (!$survey->isWaiting()) {
            return null;
        }

        $reason = null;
        if (!$survey->isDraft()) {
            $state = 'scheduled';
        } elseif ($survey->opens_at === null) {
            $state = 'no_date';
        } elseif (!$survey->opens_at->isFuture()) {
            $state = 'date_passed';
        } else {
            $reason = $this->cannotOpen($survey);
            $state = $reason === null ? 'unsaved' : 'blocked';
        }

        return ['state' => $state, 'reason' => $reason];
    }

    /**
     * Open it now, whatever its open date says.
     *
     * @return string|null why it cannot open, or null once it has
     */
    public function publish(Survey $survey, ?int $userId = null): ?string
    {
        if (!$survey->isWaiting()) {
            return 'This survey has already been opened.';
        }
        $problem = $this->cannotOpen($survey);
        if ($problem !== null) {
            return $problem;
        }

        // Also over a date that went by while it was a draft, and over none:
        // time in the corporation is measured up to this moment.
        $survey->opens_at = Carbon::now();
        $survey->status = Survey::STATUS_OPEN;
        $survey->save();

        $this->announceIfStarted($survey, $userId);

        return null;
    }

    public function close(Survey $survey, ?int $userId): void
    {
        if ($survey->isClosed()) {
            return;
        }

        $snapshot = $survey->show_numbers && $survey->numbers_year
            ? app(MemberAreaService::class)->corpYear($survey->corporation_id, $survey->numbers_year)
            : null;
        // Asks other plugins, so it is done before anything is locked.
        $altDays = $this->altDays($survey);
        $votes = $this->votesAtClose($survey);
        $since = $survey->anonymous ? [] : $this->memberSince($survey, $this->participants($survey));

        $closed = DB::transaction(function () use ($survey, $userId, $snapshot, $votes, $altDays, $since) {
            // The row is held so that an answer cannot slip in after the
            // leavers are settled, and so that the timer and a director
            // pressing Close at the same moment settle them once.
            if ($this->lockedStatus($survey) === Survey::STATUS_CLOSED) {
                return false;
            }

            $this->settleLeavers($survey);
            $this->settleVotes($survey, $votes);
            $this->settleSince($survey, $since);
            if ($altDays !== null) {
                $survey->alt_days = $altDays;
            }
            $this->eraseMemberKeys($survey);
            $survey->status = Survey::STATUS_CLOSED;
            $survey->closed_at = Carbon::now();
            $survey->closed_by = $userId;
            if ($snapshot !== null) {
                $survey->numbers_snapshot = $snapshot;
            }
            $survey->save();
            $this->note($survey, 'closed', $userId);

            return true;
        });
        if (!$closed) {
            return;
        }

        if ($survey->closed_notified_at === null) {
            $survey->closed_notified_at = Carbon::now();
            $survey->save();
            try {
                app(NotificationService::class)->notifySurveyClosed(
                    $survey,
                    $this->participantCount($survey),
                    $this->roster($survey)
                );
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] survey closed notification failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Delete a survey and every answer to it. Never one that is open: it is
     * closed first, so that nobody is answering something that is about to go.
     *
     * @return bool false when it is open
     */
    public function delete(Survey $survey): bool
    {
        return DB::transaction(function () use ($survey) {
            $status = $this->lockedStatus($survey);
            if ($status !== Survey::STATUS_CLOSED && $this->isLocked($survey)) {
                return false;
            }

            foreach (['hr_manager_survey_responses', 'hr_manager_survey_participants', 'hr_manager_survey_questions'] as $table) {
                DB::table($table)->where('survey_id', $survey->id)->delete();
            }
            app(TimelineService::class)->forget(TimelineService::SURVEY, $survey->id);
            DB::table('hr_manager_surveys')->where('id', $survey->id)->delete();

            return true;
        });
    }

    private function lockedStatus(Survey $survey): ?string
    {
        return DB::table('hr_manager_surveys')->where('id', $survey->id)->lockForUpdate()->value('status');
    }

    // ------------------------------------------------------------------
    // People who leave before a survey closes
    // ------------------------------------------------------------------

    /** False between an update and the restart that migrates it. */
    private function tracksLeavers(): bool
    {
        return Schema::hasColumn('hr_manager_survey_responses', 'member_key')
            && Schema::hasColumn('hr_manager_surveys', 'roster_at_close');
    }

    /**
     * What an anonymous answer is found by if its author leaves. Keyed with the
     * application key, so a copy of the database alone cannot be matched.
     */
    private static function memberKey(Survey $survey, int $userId): string
    {
        return hash_hmac('sha256', 'hr-survey:' . $survey->id . ':' . $userId, (string) config('app.key'));
    }

    /**
     * Which of these accounts have no character in the corporation any more.
     *
     * Deleting an anonymous answer cannot be undone, so an account is only gone
     * when SeAT knows where all its characters are. A corporation nobody at all
     * seems to be in means the data is missing, not that everybody left.
     *
     * @param array<int> $userIds
     * @return array<int>
     */
    public function whoLeft(int $corporationId, array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (empty($userIds) || !Schema::hasTable('character_affiliations')
            || !DB::table('character_affiliations')->where('corporation_id', $corporationId)->exists()) {
            return [];
        }

        $characters = [];
        foreach (DB::table('refresh_tokens')->whereIn('user_id', $userIds)->get(['user_id', 'character_id']) as $token) {
            $characters[(int) $token->user_id][] = (int) $token->character_id;
        }
        $corps = empty($characters) ? [] : DB::table('character_affiliations')
            ->whereIn('character_id', array_merge(...array_values($characters)))
            ->pluck('corporation_id', 'character_id')->all();

        return array_values(array_filter($userIds, function (int $userId) use ($characters, $corps, $corporationId) {
            foreach ($characters[$userId] ?? [] as $characterId) {
                if (!isset($corps[$characterId]) || (int) $corps[$characterId] === $corporationId) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * As a survey closes: delete the anonymous answers of people who left, and
     * mark the named ones.
     */
    private function settleLeavers(Survey $survey): void
    {
        if (!$this->tracksLeavers()) {
            return;
        }

        $left = $this->whoLeft($survey->corporation_id, $this->participants($survey));

        if ($survey->anonymous) {
            $dropped = 0;
            foreach ($left as $userId) {
                $gone = DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)
                    ->where('member_key', self::memberKey($survey, $userId))->delete();
                // An answer given before keys existed cannot be found, so it
                // stays, and so does its place in the turnout.
                if ($gone > 0) {
                    DB::table('hr_manager_survey_participants')
                        ->where('survey_id', $survey->id)->where('user_id', $userId)->delete();
                    $dropped += $gone;
                }
            }
            $survey->answers_dropped = $dropped;
        } elseif (!empty($left)) {
            DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)
                ->whereIn('user_id', $left)->update(['left_before_close' => true]);
        }

        $survey->roster_at_close = $this->rosterSize($survey->corporation_id);
    }

    /** What tied an anonymous answer to anybody is gone the moment the survey is. */
    private function eraseMemberKeys(Survey $survey): void
    {
        if ($survey->anonymous && $this->tracksLeavers()) {
            DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->update(['member_key' => null]);
        }
    }

    // ------------------------------------------------------------------
    // Vote value
    // ------------------------------------------------------------------

    /** False between an update and the restart that migrates it. */
    private function weighsVotes(): bool
    {
        return Schema::hasColumn('hr_manager_surveys', 'vote_kind') && Schema::hasColumn('hr_manager_survey_responses', 'vote_value');
    }

    /** False between an update and the restart that migrates it. */
    private function tracksTime(): bool
    {
        return Schema::hasColumn('hr_manager_surveys', 'alt_days') && Schema::hasColumn('hr_manager_survey_responses', 'member_since');
    }

    /**
     * Days an alt had to be in the corporation when this survey opened to add
     * to a vote: what it opened with, or for one that has not opened what is
     * set now. Null when there is no such rule, as on a survey that opened
     * before there was one.
     */
    public function altDays(Survey $survey): ?int
    {
        if (!$survey->isWeighted() || !$this->tracksTime()) {
            return null;
        }

        return $survey->alt_days ?? ($survey->opened_notified_at === null && !$survey->isClosed()
            ? VoteValueService::altDays($survey->corporation_id)
            : null);
    }

    /** @return array{values: array<int, float>, areas: array<int, string>, too_new: array<int, int>} a few minutes old at most */
    private function votesNow(Survey $survey): array
    {
        return app(VoteValueService::class)->current(
            $survey->corporation_id,
            $survey->voteKind(),
            $survey->vote_max,
            $this->altDays($survey),
            $survey->openedAt()
        );
    }

    /**
     * When the people behind some named answers first joined the corporation.
     *
     * @return array<int, Carbon> by account
     */
    private function memberSince(Survey $survey, array $userIds): array
    {
        if ($userIds === [] || !$this->tracksTime()) {
            return [];
        }

        try {
            return app(CorpStintService::class)->firstJoined($userIds, $survey->corporation_id);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] join dates for survey ' . $survey->id . ' failed: ' . $e->getMessage());

            return [];
        }
    }

    /** Keep the join dates with the named answers, so that who was new stays right later. */
    private function settleSince(Survey $survey, array $since): void
    {
        foreach ($since as $userId => $date) {
            DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->where('user_id', $userId)
                ->update(['member_since' => $date->toDateString()]);
        }
    }

    /** @return array{values: array<int, float>, areas: array<int, string>}|null null when everybody counts the same */
    private function votesAtClose(Survey $survey): ?array
    {
        if (!$survey->isWeighted()) {
            return null;
        }

        try {
            return app(VoteValueService::class)->forCorporation(
                $survey->corporation_id,
                $survey->voteKind(),
                $survey->vote_max,
                $this->altDays($survey),
                $survey->openedAt()
            );
        } catch (\Throwable $e) {
            // Closing matters more. The results say that nothing was measured.
            Log::warning('[HR Manager] vote values of survey ' . $survey->id . ' failed: ' . $e->getMessage());

            return ['values' => [], 'areas' => []];
        }
    }

    /**
     * Fix what each answer was worth, once the leavers are out and before the
     * anonymous answers lose the key they are found by.
     *
     * An anonymous answer never gets its value written next to it: the only
     * person with seven characters would be named by it. The shares of the
     * whole survey are kept instead, in whole percent.
     */
    private function settleVotes(Survey $survey, ?array $votes): void
    {
        if ($votes === null) {
            return;
        }

        $result = ['areas' => $votes['areas'], 'measured' => $votes['values'] !== []];
        if (!$survey->anonymous) {
            foreach (SurveyResponse::where('survey_id', $survey->id)->get() as $response) {
                if ($response->left_before_close) {
                    continue;
                }
                DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->where('user_id', $response->user_id)
                    ->update(['vote_value' => $votes['values'][$response->user_id] ?? 1.0]);
            }
        } else {
            $byKey = [];
            foreach ($this->tracksLeavers() ? $this->participants($survey) : [] as $userId) {
                $byKey[self::memberKey($survey, $userId)] = $votes['values'][$userId] ?? 1.0;
            }
            $responses = DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->get(['answers', 'member_key']);
            $result['questions'] = self::weigh(
                $survey->questions()->get(),
                $responses->map(fn ($row) => (array) json_decode((string) $row->answers, true))->all(),
                $responses->map(fn ($row) => $byKey[(string) $row->member_key] ?? 1.0)->all()
            );
        }
        $survey->vote_result = $result;
    }

    /** @return array<int> accounts that have answered */
    private function participants(Survey $survey): array
    {
        return DB::table('hr_manager_survey_participants')->where('survey_id', $survey->id)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Tell members a survey is open, once, as soon as it has started.
     *
     * @param ?int $userId who opened it, or null when its open date came
     */
    public function announceIfStarted(Survey $survey, ?int $userId = null): void
    {
        if ($survey->opened_notified_at !== null || !$survey->isAnswerable()) {
            return;
        }

        // The timer and somebody pressing Open can get here at the same moment.
        // Only the one that sets the mark tells the members.
        $now = Carbon::now();
        $altDays = $this->altDays($survey);
        $first = DB::table('hr_manager_surveys')->where('id', $survey->id)->whereNull('opened_notified_at')
            ->update(['opened_notified_at' => $now->format('Y-m-d H:i:s')]) > 0;
        $survey->opened_notified_at = $now;
        if (!$first) {
            return;
        }
        // Changing the setting from here on no longer touches this survey.
        if ($altDays !== null) {
            $survey->alt_days = $altDays;
        }
        $survey->save();
        $this->note($survey, 'opened', $userId);

        try {
            app(NotificationService::class)->notifySurveyOpened($survey);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] survey opened notification failed: ' . $e->getMessage());
        }
    }

    /**
     * When members are reminded that a survey closes: a day before. On one that
     * is open for less than four days, once three quarters of that are over, so
     * the reminder does not come right behind the message that it opened.
     */
    public function remindAt(Survey $survey): ?Carbon
    {
        $from = $survey->opened_notified_at ?? $survey->opens_at;
        if ($from === null || $survey->closes_at === null) {
            return null;
        }
        $open = $survey->closes_at->getTimestamp() - $from->getTimestamp();

        return $open > 0 ? $survey->closes_at->copy()->subSeconds(min(86400, intdiv($open, 4))) : null;
    }

    /**
     * Remind members of a survey that closes soon, once for each close date: one
     * that was moved is news. Its history remembers which date they were told,
     * and only once a webhook took the message, so one that is down gets it on
     * a later pass.
     */
    private function remindIfClosing(Survey $survey): bool
    {
        $at = $this->remindAt($survey);
        $timeline = app(TimelineService::class);
        if ($at === null || $at->isFuture() || !$survey->isAnswerable() || !$timeline->available()) {
            return false;
        }

        $closes = $this->stamp($survey->closes_at);
        foreach ($timeline->entries(TimelineService::SURVEY, $survey->id) as $entry) {
            if ($entry['event'] === 'reminded' && $entry['new'] === $closes) {
                return false;
            }
        }
        if (!app(NotificationService::class)->notifySurveyClosing($survey)) {
            return false;
        }
        $this->note($survey, 'reminded', null, ['new' => $closes]);

        return true;
    }

    /**
     * The scheduled pass: announce surveys whose open date has come, remind
     * members of the ones about to close and close those past their date.
     *
     * @return array{announced:int, reminded:int, closed:int}
     */
    public function tick(): array
    {
        $result = ['announced' => 0, 'reminded' => 0, 'closed' => 0];
        if (!$this->available()) {
            return $result;
        }

        foreach (Survey::where('status', Survey::STATUS_OPEN)->get() as $survey) {
            // One that cannot be opened or closed must not hold up the rest.
            try {
                if ($survey->closes_at !== null && $survey->closes_at->lte(Carbon::now())) {
                    $this->close($survey, null);
                    $result['closed']++;
                } elseif ($survey->opened_notified_at === null && $survey->isAnswerable()) {
                    $this->announceIfStarted($survey);
                    $result['announced']++;
                } elseif ($this->remindIfClosing($survey)) {
                    $result['reminded']++;
                }
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] survey ' . $survey->id . ' could not be opened, reminded of or closed on time: ' . $e->getMessage());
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

    /**
     * A member sees a survey once it has opened, if they have a character in
     * its corporation. One waiting for its date can still change or be deleted,
     * and its title alone can give away something nobody has announced.
     */
    public function canSee(Survey $survey, int $userId): bool
    {
        return !$survey->isWaiting() && in_array($survey->corporation_id, $this->memberCorporations($userId), true);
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
                $stored = DB::transaction(function () use ($survey, $userId, $answers) {
                    if ($this->lockedStatus($survey) !== Survey::STATUS_OPEN) {
                        return false;
                    }
                    // The participant row goes first: if this member has
                    // already answered, the duplicate key stops the second
                    // answer before it is stored.
                    DB::table('hr_manager_survey_participants')->insert(['survey_id' => $survey->id, 'user_id' => $userId]);
                    DB::table('hr_manager_survey_responses')->insert([
                        'id'        => (string) Str::uuid(),
                        'survey_id' => $survey->id,
                        'answers'   => json_encode($answers),
                    ] + ($this->tracksLeavers() ? ['member_key' => self::memberKey($survey, $userId)] : []));

                    return true;
                });
            } catch (\Illuminate\Database\QueryException $e) {
                return ['survey' => 'You have already answered this survey.'];
            }

            return $stored ? [] : ['survey' => 'This survey has just closed.'];
        }

        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);
        $stored = DB::transaction(function () use ($survey, $userId, $answers, $main) {
            if ($this->lockedStatus($survey) !== Survey::STATUS_OPEN) {
                return false;
            }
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

            return true;
        });

        return $stored ? [] : ['survey' => 'This survey has just closed.'];
    }

    // ------------------------------------------------------------------
    // Results
    // ------------------------------------------------------------------

    /**
     * How many answers count: those of people in the corporation now, or, once
     * the survey has closed, of people who were in it then. An open anonymous
     * survey counts everybody who answered, because its results do too until
     * closing takes the leavers out.
     */
    public function participantCount(Survey $survey): int
    {
        $participants = $this->participants($survey);
        if (self::countsOnly($survey)) {
            return count($participants);
        }
        if (!$survey->isClosed()) {
            return count($participants) - count($this->whoLeft($survey->corporation_id, $participants));
        }

        $marked = !$survey->anonymous && $this->tracksLeavers()
            ? DB::table('hr_manager_survey_responses')->where('survey_id', $survey->id)->where('left_before_close', true)->count()
            : 0;

        return count($participants) - $marked;
    }

    /** Everybody who could have answered: now, or when the survey closed. */
    public function roster(Survey $survey): int
    {
        return $survey->isClosed() && $survey->roster_at_close !== null
            ? $survey->roster_at_close
            : $this->rosterSize($survey->corporation_id);
    }

    /** The Surveys permission is an add-on; Director and Admin sit above it. */
    public static function mayRun($user): bool
    {
        return $user !== null
            && ($user->can('hr-manager.surveys') || $user->can('hr-manager.director') || $user->can('hr-manager.admin'));
    }

    /**
     * Whoever runs surveys may delete one nobody answered. The answers go with
     * a survey for good, so one that has them takes a director.
     */
    public static function mayDeleteAnswers($user): bool
    {
        return $user !== null && ($user->can('hr-manager.director') || $user->can('hr-manager.admin'));
    }

    /** An open anonymous survey shows its counts and none of its texts. */
    public static function countsOnly(Survey $survey): bool
    {
        return $survey->anonymous && !$survey->isClosed();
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
        $countsOnly = self::countsOnly($survey);
        $responses = SurveyResponse::where('survey_id', $survey->id)
            ->orderBy($survey->anonymous ? 'id' : 'submitted_at')
            ->get();

        $authors = [];
        $newcomers = [];
        $left = [];
        if (!$survey->anonymous) {
            $since = $survey->isClosed() ? [] : $this->memberSince($survey, $responses->pluck('user_id')->all());
            $names = app(NameResolutionService::class)->getCharacterNames(
                $responses->pluck('character_id')->filter()->map(fn ($c) => (int) $c)->all()
            );
            $goneNow = $survey->isClosed() ? [] : $this->whoLeft($survey->corporation_id, $responses->pluck('user_id')->all());
            $counted = [];
            foreach ($responses as $response) {
                $author = $names[(int) $response->character_id] ?? ('User #' . $response->user_id);
                $joined = $survey->isClosed() ? $response->member_since : ($since[$response->user_id] ?? null);
                if ($joined !== null) {
                    $newcomers[$author] = VoteValueService::isNew($joined, $survey->openedAt());
                }
                if ($survey->isClosed() ? $response->left_before_close : in_array($response->user_id, $goneNow, true)) {
                    $left[] = ['author' => $author, 'response' => $response];
                    continue;
                }
                $counted[] = $response;
                $authors[] = $author;
            }
            $responses = collect($counted);
        }

        $numbers = null;
        if ($survey->show_numbers && $survey->numbers_year) {
            $numbers = $survey->numbers_snapshot
                ?: app(MemberAreaService::class)->corpYear($survey->corporation_id, $survey->numbers_year);
        }

        $tally = self::tally($questions, $responses->pluck('answers')->all(), $authors);
        $votes = $this->voteResults($survey, $questions, $responses);
        foreach ($votes['questions'] ?? [] as $id => $weighted) {
            if (isset($tally[$id])) {
                $tally[$id]['weighted'] = $weighted;
            }
        }
        if ($countsOnly) {
            // Taken out here rather than in the view, so no caller can print
            // them, nor one person's set of ticks.
            $tally = array_map(fn (array $entry) => isset($entry['texts']) ? ['texts' => []] + $entry : $entry, $tally);
            $responses = collect();
        }

        return [
            'questions'    => $questions,
            'tally'        => $tally,
            'counts_only'  => $countsOnly,
            'respondents'  => $this->participantCount($survey),
            'roster'       => $this->roster($survey),
            'left'         => $left,
            'dropped'      => (int) $survey->answers_dropped,
            'numbers'      => $numbers,
            'authors'      => $authors,
            // By name: true for new to the corporation, false for not, and
            // nobody in it whose join date is not known.
            'newcomers'    => $newcomers,
            'responses'    => $responses,
            'votes'        => $votes,
        ];
    }

    /**
     * How the answers come out by vote value, or null when everybody counts
     * the same.
     *
     * settled is whether the values are final. An open named survey goes by
     * what everybody counts for now. An open anonymous one has nothing to show:
     * its counts change one answer at a time, so a weighted share beside them
     * would give away each person's value as they answer.
     *
     * @param iterable<SurveyResponse> $responses the ones that count, in the order of the results
     * @return array{kind: string, highest: ?int, alt_days: ?int, areas: array, measured: bool, settled: bool, values: array<int, float>, questions: array}|null
     */
    private function voteResults(Survey $survey, iterable $questions, iterable $responses): ?array
    {
        if (!$survey->isWeighted()) {
            return null;
        }

        $votes = [
            'kind'      => $survey->voteKind(),
            'highest'   => VoteValueService::highest($survey->voteKind(), $survey->vote_max),
            'alt_days'  => $this->altDays($survey),
            'areas'     => $survey->vote_result['areas'] ?? [],
            'measured'  => $survey->vote_result['measured'] ?? true,
            'settled'   => $survey->isClosed(),
            'values'    => [],
            'questions' => $survey->vote_result['questions'] ?? [],
        ];
        if ($survey->anonymous) {
            return $votes;
        }

        $now = $votes['settled'] ? null : $this->votesNow($survey);
        $votes['areas'] = $now['areas'] ?? $votes['areas'];
        $answers = [];
        foreach ($responses as $response) {
            $answers[] = $response->answers;
            $votes['values'][] = (float) ($now === null ? $response->vote_value ?? 1.0 : $now['values'][$response->user_id] ?? 1.0);
        }
        $votes['questions'] = self::weigh($questions, $answers, $votes['values']);

        return $votes;
    }

    /**
     * The answers by what each counts for: every option's share of all the
     * votes cast in the survey, in whole percent, and the average of a rating.
     * Pure.
     *
     * @param array<int, array> $answerSets
     * @param array<int, float> $values one per answer set, in the same order
     * @return array<string, array{shares?: array<string, int>, average?: ?float}> by question
     */
    public static function weigh(iterable $questions, array $answerSets, array $values): array
    {
        $total = array_sum($values);
        $out = [];
        foreach ($questions as $question) {
            $id = (string) $question->id;
            if (in_array($question->type, SurveyQuestion::CHOICE_TYPES, true)) {
                $votes = array_fill_keys((array) $question->options, 0.0);
                foreach ($answerSets as $i => $answers) {
                    foreach ((array) ($answers[$id] ?? []) as $option) {
                        if (array_key_exists($option, $votes)) {
                            $votes[$option] += $values[$i];
                        }
                    }
                }
                $out[$id] = ['shares' => array_map(fn (float $v) => $total > 0 ? (int) round($v / $total * 100) : 0, $votes)];
            } elseif ($question->type === SurveyQuestion::TYPE_RATING) {
                [$sum, $weight] = [0.0, 0.0];
                foreach ($answerSets as $i => $answers) {
                    if (isset($answers[$id])) {
                        $sum += (int) $answers[$id] * $values[$i];
                        $weight += $values[$i];
                    }
                }
                $out[$id] = ['average' => $weight > 0 ? round($sum / $weight, 1) : null];
            }
        }

        return $out;
    }

    /**
     * What this member's answer counts for as things stand, or null when
     * everybody counts the same or HR cannot say.
     */
    public function voteValueOf(Survey $survey, int $userId): ?float
    {
        if (!$survey->isWeighted()) {
            return null;
        }

        try {
            return $this->votesNow($survey)['values'][$userId] ?? null;
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] vote value of a member failed: ' . $e->getMessage());

            return null;
        }
    }

    /** How many of this member's alts are in the corporation and too new to count on this survey. */
    public function altsTooNew(Survey $survey, int $userId): int
    {
        try {
            return $survey->isWeighted() ? ($this->votesNow($survey)['too_new'][$userId] ?? 0) : 0;
        } catch (\Throwable $e) {
            return 0;
        }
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
     * no order at all. On a named survey the answers of people who left come
     * last and say that they do not count. What an answer was worth is only in
     * there with a name on it: on an anonymous survey it would be one.
     */
    public function csvRows(Survey $survey): array
    {
        $questions = $survey->questions()->get()->filter(fn ($q) => $q->takesAnswer())->values();
        $results = $this->results($survey);

        $weighted = !$survey->anonymous && $results['votes'] !== null;
        $header = $survey->anonymous ? [] : ['Character', 'Counted', 'New member'];
        $new = fn (string $author) => match ($results['newcomers'][$author] ?? null) {
            true    => 'yes',
            false   => 'no',
            default => '',
        };
        if ($weighted) {
            $header[] = 'Vote value';
        }
        foreach ($questions as $question) {
            $header[] = $question->prompt;
        }

        $rows = [$header];
        $lines = [];
        foreach ($results['responses']->values() as $i => $response) {
            $lines[] = [array_merge(
                $survey->anonymous ? [] : [$results['authors'][$i] ?? '', 'yes', $new($results['authors'][$i] ?? '')],
                $weighted ? [(string) ($results['votes']['values'][$i] ?? '')] : []
            ), $response];
        }
        foreach ($results['left'] as $gone) {
            $lines[] = [array_merge([$gone['author'], 'no, left the corporation', $new($gone['author'])], $weighted ? [''] : []), $gone['response']];
        }
        foreach ($lines as [$row, $response]) {
            foreach ($questions as $question) {
                $value = $response->answers[(string) $question->id] ?? '';
                $row[] = is_array($value) ? implode('; ', $value) : (string) $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
