<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Services\MemberAreaService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * A corporation's own year, and how it compares with another one.
 *
 * Only what the corporation did as a whole: nobody is named here, the Players
 * pages are for that.
 */
class CorpYearController extends Controller
{
    use ScopesCorporationAccess;

    public function index(Request $request, MemberAreaService $area)
    {
        $corporations = $this->managedCorporations();
        $corporationId = $this->pickedCorporation($request, $corporations);
        if ($corporationId === null) {
            return view('hr-manager::corp-year.index', ['corporations' => [], 'corporationId' => null]);
        }

        $years = $area->corporationYears($corporationId);
        $year = (int) $request->input('year');
        if (!in_array($year, $years, true)) {
            $year = MemberAreaService::openingYear($years);
        }
        $other = MemberAreaService::otherYear($years, $year, $request->input('against'));

        return view('hr-manager::corp-year.index', [
            'corporations'  => $corporations,
            'corporationId' => $corporationId,
            'years'         => $years,
            'year'          => $year,
            'other'         => $other,
            'numbers'       => $area->corpYear($corporationId, $year),
            'byMonth'       => $area->corporationByMonth($corporationId, $year, $other),
        ]);
    }
}
