<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Services\MemberAreaService;
use HrManager\Services\MemberSquadService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * What directors put on My Corp: the message from HR and the squads to join.
 *
 * Kept apart from My Corp itself, where a director sees exactly what everybody
 * else in the corporation does.
 */
class MemberPageController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    public const MAX_MESSAGE = 4000;

    public function index(Request $request, MemberAreaService $area, MemberSquadService $squads)
    {
        $corporations = $this->managedCorporations();
        $corporationId = $this->pickedCorporation($request, $corporations);
        $takesSquads = $corporationId !== null && $squads->available();

        return view('hr-manager::member-page.index', [
            'corporations'  => $corporations,
            'corporationId' => $corporationId,
            'message'       => $corporationId === null ? '' : $area->message($corporationId),
            'takesSquads'   => $takesSquads,
            'squadChoices'  => $takesSquads ? $squads->choices($corporationId) : [],
            'pageTabs'      => $this->contentTabs('message', $corporationId),
        ]);
    }

    public function saveMessage(Request $request, MemberAreaService $area)
    {
        $corporationId = $this->askedCorporation($request);
        $text = trim((string) $request->input('message', ''));
        if (mb_strlen($text) > self::MAX_MESSAGE) {
            return $this->back($corporationId)->withInput()
                ->with('error', trans('hr-manager::member-page.message_too_long', ['n' => number_format(self::MAX_MESSAGE)]));
        }

        $area->setMessage($corporationId, $text);

        return $this->back($corporationId)->with('success', trans('hr-manager::member-page.message_saved'));
    }

    public function saveSquads(Request $request, MemberSquadService $squads)
    {
        abort_unless($squads->available(), 404);

        $corporationId = $this->askedCorporation($request);
        $problem = $squads->save($corporationId, (array) $request->input('squads', []));

        return $problem === null
            ? $this->back($corporationId)->with('success', trans('hr-manager::member-page.squads_saved'))
            : $this->back($corporationId)->withInput()->with('error', trans('hr-manager::member-page.' . $problem, ['n' => MemberSquadService::MAX_NOTE]));
    }

    private function askedCorporation(Request $request): int
    {
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($this->managedCorporations()[$corporationId]), 403, 'You cannot change My Corp for that corporation.');

        return $corporationId;
    }

    private function back(int $corporationId)
    {
        return redirect()->route('hr-manager.member-page.index', ['corporation_id' => $corporationId]);
    }
}
