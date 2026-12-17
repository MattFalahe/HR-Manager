<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Survey;
use HrManager\Models\SurveyQuestion;
use HrManager\Services\MemberAreaService;
use HrManager\Services\MembershipChangeService;
use HrManager\Services\SurveyService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Surveys, from the directors' side: making them, opening and closing them,
 * and reading the results. Also the message on the members' page, which is
 * the other thing directors say to members through HR.
 */
class SurveyController extends Controller
{
    use ScopesCorporationAccess;

    public function index(SurveyService $service, MemberAreaService $area)
    {
        abort_unless($service->available(), 503, 'The survey tables are missing: restart SeAT to run the pending migration.');

        $surveys = $this->scopeToAllowedCorps(Survey::query())->orderByDesc('id')->get();
        $corporations = $this->corporations($area);

        $counts = [];
        $rosters = [];
        foreach ($surveys as $survey) {
            $counts[$survey->id] = $service->participantCount($survey);
            $rosters[$survey->corporation_id] ??= $service->rosterSize($survey->corporation_id);
        }

        $reviewYear = SurveyService::reviewYear();
        $defaultCorporation = $this->defaultCorporationId($this->getAllowedCorpIds());

        return view('hr-manager::surveys.index', compact(
            'surveys', 'corporations', 'counts', 'rosters', 'reviewYear', 'defaultCorporation'
        ));
    }

    public function store(Request $request, SurveyService $service, MemberAreaService $area)
    {
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($this->corporations($area)[$corporationId]), 403, 'You cannot run surveys for that corporation.');

        if ($request->input('kind') === 'review') {
            $year = (int) $request->input('year', SurveyService::reviewYear());
            $year = ($year >= 2003 && $year <= 2100) ? $year : SurveyService::reviewYear();
            $survey = $service->createFromTemplate($corporationId, $year, (int) auth()->id());
        } else {
            $survey = $service->createBlank($corporationId, (int) auth()->id());
        }

        return redirect()->route('hr-manager.surveys.edit', $survey->id)
            ->with('success', trans('hr-manager::surveys.created'));
    }

    public function edit(int $id, SurveyService $service, MemberAreaService $area)
    {
        $survey = $this->survey($id);
        $locked = $service->hasResponses($survey);
        $questions = $survey->questions()->get();
        $corporations = $this->corporations($area);

        return view('hr-manager::surveys.edit', compact('survey', 'locked', 'questions', 'corporations'));
    }

    public function update(Request $request, int $id, SurveyService $service, MemberAreaService $area)
    {
        $survey = $this->survey($id);

        $fields = $request->only(['title', 'intro', 'opens_at', 'closes_at', 'show_numbers', 'numbers_year', 'share_results', 'anonymous', 'corporation_id']);
        if (!empty($fields['corporation_id']) && !isset($this->corporations($area)[(int) $fields['corporation_id']])) {
            abort(403, 'You cannot run surveys for that corporation.');
        }

        // The editor marks when it sent the question list, so a form that
        // leaves the questions out (a survey already answered shows them
        // read-only) is never taken for one that removed them all.
        $questions = $request->boolean('questions_sent') ? (array) $request->input('questions', []) : null;

        $errors = $service->save($survey, $fields, $questions);
        if (!empty($errors)) {
            return redirect()->route('hr-manager.surveys.edit', $survey->id)
                ->withInput()
                ->with('error', implode(' ', $errors));
        }

        return redirect()->route('hr-manager.surveys.edit', $survey->id)->with('success', trans('hr-manager::surveys.saved'));
    }

    public function open(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        $problem = $service->publish($survey);

        return redirect()->route('hr-manager.surveys.edit', $survey->id)
            ->with($problem ? 'error' : 'success', $problem ?: trans('hr-manager::surveys.opened'));
    }

    public function close(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        abort_if($survey->isDraft(), 422, 'A draft has not been opened, so there is nothing to close.');
        $service->close($survey, (int) auth()->id());

        return redirect()->route('hr-manager.surveys.results', $survey->id)->with('success', trans('hr-manager::surveys.closed'));
    }

    public function destroy(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        if (!$survey->isDraft() || $service->hasResponses($survey)) {
            return redirect()->route('hr-manager.surveys.index')->with('error', trans('hr-manager::surveys.delete_only_drafts'));
        }

        DB::transaction(function () use ($survey) {
            SurveyQuestion::where('survey_id', $survey->id)->delete();
            $survey->delete();
        });

        return redirect()->route('hr-manager.surveys.index')->with('success', trans('hr-manager::surveys.deleted'));
    }

    public function results(int $id, SurveyService $service, MemberAreaService $area)
    {
        $survey = $this->survey($id);
        $results = $service->results($survey);
        $corporationName = $area->corporationNames([$survey->corporation_id])[$survey->corporation_id] ?? ('#' . $survey->corporation_id);

        return view('hr-manager::surveys.results', compact('survey', 'results', 'corporationName'));
    }

    public function export(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        $rows = $service->csvRows($survey);
        $filename = 'survey-' . $survey->id . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($survey->title)) . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            // Lets Excel read the file as UTF-8 rather than guessing.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map([SurveyService::class, 'csvCell'], $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }


    public function saveMessage(Request $request, MemberAreaService $area)
    {
        $corporationId = (int) $request->input('corporation_id');
        $this->assertCanAccessCorp($corporationId);

        $text = trim((string) $request->input('message', ''));
        if (mb_strlen($text) > 4000) {
            return redirect()->route('hr-manager.my-corp.index', ['corp' => $corporationId])
                ->with('error', trans('hr-manager::my-corp.message_too_long'));
        }

        $area->setMessage($corporationId, $text);

        return redirect()->route('hr-manager.my-corp.index', ['corp' => $corporationId])
            ->with('success', trans('hr-manager::my-corp.message_saved'));
    }

    private function survey(int $id): Survey
    {
        $survey = Survey::find($id);
        abort_if($survey === null, 404);
        $this->assertCanAccessCorp($survey->corporation_id);

        return $survey;
    }

    /**
     * Corporations this director may run surveys for: ones HR looks after,
     * narrowed to the ones they can see.
     *
     * @return array<int, string>
     */
    private function corporations(MemberAreaService $area): array
    {
        $ids = app(MembershipChangeService::class)->monitoredCorporations();
        $allowed = $this->getAllowedCorpIds();
        if ($allowed !== null) {
            $ids = array_values(array_intersect($ids, array_map('intval', $allowed)));
        }

        $names = $area->corporationNames($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = $names[$id] ?? ('#' . $id);
        }
        asort($out);

        return $out;
    }
}
