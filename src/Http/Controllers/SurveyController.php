<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Models\Survey;
use HrManager\Services\AuditService;
use HrManager\Services\CorpFiguresService;
use HrManager\Services\MemberAreaService;
use HrManager\Services\SurveyService;
use HrManager\Services\TimelineService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * Surveys, from the side of whoever runs them: making them, opening and closing
 * them, and reading the results.
 */
class SurveyController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(SurveyService::mayRun($request->user()), 403);

            return $next($request);
        });
    }

    public function index(SurveyService $service, MemberAreaService $area)
    {
        abort_unless($service->available(), 503, 'The survey tables are missing: restart SeAT to run the pending migration.');

        $surveys = $this->scopeToAllowedCorps(Survey::query())->orderByDesc('id')->get();
        $corporations = $this->managedCorporations();

        $counts = [];
        $rosters = [];
        $stored = [];
        $deletable = [];
        $downloadable = [];
        $mayDeleteAnswers = SurveyService::mayDeleteAnswers(auth()->user());
        foreach ($surveys as $survey) {
            $counts[$survey->id] = $service->participantCount($survey);
            $rosters[$survey->id] = $service->roster($survey);
            $stored[$survey->id] = $service->storedAnswers($survey);
            $downloadable[$survey->id] = $stored[$survey->id] > 0 && !SurveyService::countsOnly($survey);
            $deletable[$survey->id] = $survey->isClosed()
                ? ($mayDeleteAnswers || $stored[$survey->id] === 0)
                : ($survey->isWaiting() && $counts[$survey->id] === 0);
        }

        $reviewYear = SurveyService::reviewYear();
        $defaultCorporation = $this->defaultCorporationId($this->getAllowedCorpIds());
        $pageTabs = $this->contentTabs('surveys');

        return view('hr-manager::surveys.index', compact(
            'surveys', 'corporations', 'counts', 'rosters', 'stored', 'deletable', 'downloadable', 'reviewYear', 'defaultCorporation', 'pageTabs'
        ));
    }

    public function store(Request $request, SurveyService $service, MemberAreaService $area)
    {
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($this->managedCorporations()[$corporationId]), 403, 'You cannot run surveys for that corporation.');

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

    /** The same questions in a new draft, for when an opened survey needs a change. */
    public function copy(int $id, SurveyService $service)
    {
        $copy = $service->copy($this->survey($id), (int) auth()->id());

        return redirect()->route('hr-manager.surveys.edit', $copy->id)->with('success', trans('hr-manager::surveys.copied'));
    }

    public function edit(int $id, SurveyService $service, MemberAreaService $area, TimelineService $history)
    {
        $survey = $this->survey($id);
        $locked = $service->isLocked($survey);
        $questions = $survey->questions()->get();
        $corporations = $this->managedCorporations();
        $waiting = $locked ? null : $service->waitingState($survey);

        $timeline = $history->forSurvey($survey);
        $timelineNames = $history->names($timeline);

        return view('hr-manager::surveys.edit', compact('survey', 'locked', 'questions', 'corporations', 'waiting', 'timeline', 'timelineNames'));
    }

    public function update(Request $request, int $id, SurveyService $service, MemberAreaService $area)
    {
        $survey = $this->survey($id);

        $fields = $request->only(['title', 'intro', 'opens_at', 'closes_at', 'show_numbers', 'numbers_year', 'share_results', 'anonymous', 'corporation_id', 'vote_kind', 'vote_max']);
        if (!empty($fields['corporation_id']) && !isset($this->managedCorporations()[(int) $fields['corporation_id']])) {
            abort(403, 'You cannot run surveys for that corporation.');
        }

        // The editor marks when it sent the question list, so a form that
        // leaves the questions out (an opened survey shows them read-only) is
        // never taken for one that removed them all.
        $questions = $request->boolean('questions_sent') ? (array) $request->input('questions', []) : null;

        $errors = $service->save($survey, $fields, $questions, (int) auth()->id());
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
        $problem = $service->publish($survey, (int) auth()->id());

        return redirect()->route('hr-manager.surveys.edit', $survey->id)
            ->with($problem ? 'error' : 'success', $problem ?: trans('hr-manager::surveys.opened'));
    }

    public function close(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        abort_if($survey->isWaiting() && !$service->hasResponses($survey), 422, 'This survey has not opened, so there is nothing to close.');
        $service->close($survey, (int) auth()->id());

        return redirect()->route('hr-manager.surveys.results', $survey->id)->with('success', trans('hr-manager::surveys.closed'));
    }

    public function destroy(int $id, SurveyService $service)
    {
        $survey = $this->survey($id);
        $answers = $service->storedAnswers($survey);
        if ($survey->isClosed() && $answers > 0 && !SurveyService::mayDeleteAnswers(auth()->user())) {
            return redirect()->route('hr-manager.surveys.index')->with('error', trans('hr-manager::surveys.delete_needs_director'));
        }
        if (!$service->delete($survey)) {
            return redirect()->route('hr-manager.surveys.index')->with('error', trans('hr-manager::surveys.delete_close_first'));
        }

        // The survey takes its timeline with it, so who deleted what is kept here.
        app(AuditService::class)->action('surveys.destroy', AuditService::CAT_DECISION, [
            'target_type'    => 'survey',
            'target_id'      => $survey->id,
            'target_label'   => $survey->title,
            'corporation_id' => $survey->corporation_id,
            'summary'        => 'Deleted the survey "' . $survey->title . '"',
            'context'        => ['status' => $survey->status, 'answers' => $answers],
        ]);

        return redirect()->route('hr-manager.surveys.index')->with('success', trans('hr-manager::surveys.deleted'));
    }

    public function results(int $id, SurveyService $service, MemberAreaService $area, TimelineService $history)
    {
        $survey = $this->survey($id);
        $results = $service->results($survey);
        // Whoever runs surveys without being a director sees of the
        // corporation what its members do.
        $figures = app(CorpFiguresService::class);
        $results['numbers'] = $figures->shownTo(auth()->user(), $survey->corporation_id, $results['numbers']);
        $membersSee = CorpFiguresService::seesAll(auth()->user()) ? $figures->level($survey->corporation_id) : null;
        $corporationName = $area->corporationNames([$survey->corporation_id])[$survey->corporation_id] ?? ('#' . $survey->corporation_id);

        // Whoever left has a Former Members record once HR has noticed, which
        // only directors can open.
        $records = empty($results['left']) || !auth()->user()->can('hr-manager.director') || !Schema::hasTable('hr_manager_member_archives') ? [] : DB::table('hr_manager_member_archives')
            ->where('corporation_id', $survey->corporation_id)
            ->whereIn('user_id', array_map(fn ($gone) => $gone['response']->user_id, $results['left']))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $timeline = $history->forSurvey($survey);
        $timelineNames = $history->names($timeline);

        return view('hr-manager::surveys.results', compact('survey', 'results', 'membersSee', 'corporationName', 'records', 'timeline', 'timelineNames'));
    }

    public function export(int $id, SurveyService $service, TimelineService $history)
    {
        $survey = $this->survey($id);
        if (SurveyService::countsOnly($survey)) {
            return redirect()->route('hr-manager.surveys.results', $survey->id)->with('error', trans('hr-manager::surveys.export_waits'));
        }
        $rows = $service->csvRows($survey);
        $history->record(TimelineService::SURVEY, $survey->id, 'exported', (int) auth()->id());
        $filename = 'survey-' . $survey->id . '-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($survey->title)) . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            // Lets Excel read the file as UTF-8 rather than guessing.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map([SurveyService::class, 'csvCell'], $row), escape: '\\');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function survey(int $id): Survey
    {
        $survey = Survey::find($id);
        abort_if($survey === null, 404);
        $this->assertCanAccessCorp($survey->corporation_id);

        return $survey;
    }
}
