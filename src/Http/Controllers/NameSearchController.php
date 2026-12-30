<?php

namespace HrManager\Http\Controllers;

use HrManager\Models\StandingEntry;
use HrManager\Services\NameSearchService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/** Answers the search on fields that take names. See partials._find_name. */
class NameSearchController extends Controller
{
    /** Lookups in EVE one person can ask for in a minute. */
    private const EVE_PER_MINUTE = 20;

    public function index(Request $request, NameSearchService $search)
    {
        abort_unless(NameSearchService::mayUse($request->user()), 403);

        $request->validate([
            'q'     => 'required|string|min:' . NameSearchService::MIN_LENGTH . '|max:' . NameSearchService::MAX_LENGTH,
            'types' => 'required|string|max:100',
            'eve'   => 'nullable|boolean',
        ]);

        $typed = trim((string) $request->input('q'));
        $types = array_values(array_intersect(StandingEntry::TYPES, explode(',', (string) $request->input('types'))));
        abort_if($types === [], 422);

        if (!$request->boolean('eve')) {
            return response()->json(['results' => $search->search($typed, $types)]);
        }

        $results = null;
        $asked = RateLimiter::attempt(
            'hr-find-name:' . $request->user()->id,
            self::EVE_PER_MINUTE,
            function () use ($search, $typed, $types, &$results) {
                $results = $search->inEve($typed, $types);
            }
        );

        return match (true) {
            !$asked            => response()->json(['results' => [], 'problem' => trans('hr-manager::find.too_many')]),
            $results === null  => response()->json(['results' => [], 'problem' => trans('hr-manager::find.eve_down')]),
            default            => response()->json(['results' => $results]),
        };
    }
}
