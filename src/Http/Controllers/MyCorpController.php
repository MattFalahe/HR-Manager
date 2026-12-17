<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Survey;
use HrManager\Services\MemberAreaService;
use HrManager\Services\SurveyService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * My Corp: a member's own page.
 *
 * Everything on it is about the signed-in account and nobody else's. It never
 * reads what HR keeps about people (notes, flags, categories, intel), so a
 * member with this permission and no other learns nothing about anybody.
 */
class MyCorpController extends Controller
{
    use ScopesCorporationAccess;

    public function index(Request $request, MemberAreaService $area, SurveyService $surveys)
    {
        $userId = (int) auth()->id();
        $corporations = $area->corporationsFor($userId);

        if (empty($corporations)) {
            return view('hr-manager::my-corp.index', ['corporations' => [], 'corporationId' => null]);
        }

        $corporationId = (int) $request->input('corp', array_key_first($corporations));
        if (!isset($corporations[$corporationId])) {
            $corporationId = (int) array_key_first($corporations);
        }

        $years = $area->years($userId, $corporationId);
        $year = (int) $request->input('year', $years[0]);
        if (!in_array($year, $years, true)) {
            $year = $years[0];
        }

        $card = $area->yearCard($userId, $corporationId, $year);
        $allTime = $area->allTime($userId, $corporationId);
        $allTimeNames = $area->names($allTime);
        $timeline = $area->timeline($userId, $corporationId, $allTime);
        $characters = $area->characters($userId, $corporationId);
        $message = $area->message($corporationId);

        $surveyList = [];
        if ($surveys->available()) {
            foreach (Survey::where('corporation_id', $corporationId)
                ->whereIn('status', [Survey::STATUS_OPEN, Survey::STATUS_CLOSED])
                ->orderByDesc('id')->limit(10)->get() as $survey) {
                $phase = $survey->phase();
                if ($phase === 'scheduled' || ($phase === 'closed' && !$survey->share_results)) {
                    continue;
                }
                $surveyList[] = ['survey' => $survey, 'phase' => $phase, 'answered' => $surveys->hasAnswered($survey, $userId)];
            }
        }

        $allowed = $this->getAllowedCorpIds();
        $canEditMessage = auth()->user()->can('hr-manager.director')
            && ($allowed === null || in_array($corporationId, array_map('intval', $allowed), true));

        return view('hr-manager::my-corp.index', compact(
            'corporations', 'corporationId', 'years', 'year', 'card', 'allTime', 'allTimeNames',
            'timeline', 'characters', 'message', 'surveyList', 'canEditMessage'
        ));
    }

    public function survey(int $id, MemberAreaService $area, SurveyService $surveys)
    {
        $userId = (int) auth()->id();
        $survey = $this->visibleSurvey($id, $userId, $surveys);

        $phase = $survey->phase();
        $answered = $surveys->hasAnswered($survey, $userId);
        $ownAnswers = $surveys->ownAnswers($survey, $userId);
        $questions = $survey->questions()->get();

        $numbers = null;
        $personal = null;
        if ($survey->show_numbers && $survey->numbers_year) {
            $numbers = $survey->isClosed() && $survey->numbers_snapshot
                ? $survey->numbers_snapshot
                : $area->corpYear($survey->corporation_id, $survey->numbers_year);
            $personal = $area->yearCard($userId, $survey->corporation_id, $survey->numbers_year);
        }

        // Members see how a closed survey came out only when the directors
        // chose to share it, and only the tick-box questions: written answers
        // can name people and were given to the directors.
        $shared = null;
        if ($phase === 'closed' && $survey->share_results) {
            $results = $surveys->results($survey);
            $shared = [
                'tally'       => $results['tally'],
                'respondents' => $results['respondents'],
            ];
        }

        $corporationName = $area->corporationNames([$survey->corporation_id])[$survey->corporation_id] ?? '';

        return view('hr-manager::my-corp.survey', compact(
            'survey', 'phase', 'answered', 'ownAnswers', 'questions', 'numbers', 'personal', 'shared', 'corporationName'
        ));
    }

    public function submitSurvey(Request $request, int $id, SurveyService $surveys)
    {
        $userId = (int) auth()->id();
        $survey = $this->visibleSurvey($id, $userId, $surveys);

        $errors = $surveys->submit($survey, $userId, (array) $request->input('answers', []));

        if (isset($errors['survey'])) {
            return redirect()->route('hr-manager.my-corp.survey', $survey->id)->with('error', $errors['survey']);
        }
        if (!empty($errors)) {
            return redirect()->route('hr-manager.my-corp.survey', $survey->id)
                ->withInput()
                ->with('survey_errors', $errors)
                ->with('error', trans('hr-manager::my-corp.answers_need_look'));
        }

        return redirect()->route('hr-manager.my-corp.survey', $survey->id)
            ->with('success', trans($survey->anonymous ? 'hr-manager::my-corp.thanks_anonymous' : 'hr-manager::my-corp.thanks_named'));
    }

    /**
     * A survey the member may see: one for a corporation they have a character
     * in, and not a draft. Anything else is a 404, so a member cannot tell a
     * draft or another corporation's survey from one that does not exist.
     */
    private function visibleSurvey(int $id, int $userId, SurveyService $surveys): Survey
    {
        abort_unless($surveys->available(), 404);

        $survey = Survey::find($id);
        abort_if(
            $survey === null
            || $survey->isDraft()
            || !in_array($survey->corporation_id, $surveys->memberCorporations($userId), true),
            404
        );

        return $survey;
    }
}
