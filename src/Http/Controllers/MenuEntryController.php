<?php

namespace HrManager\Http\Controllers;

use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use Seat\Web\Http\Controllers\Controller;

/** Menu entries with several pages behind them: on to the first the viewer may open. */
class MenuEntryController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    public function content()
    {
        return self::open($this->contentTabs()['tabs']);
    }

    public function recruitment()
    {
        return self::open($this->recruitmentTabs()['tabs']);
    }

    /** Where something waits, if anything does. */
    public function requests()
    {
        $tabs = $this->requestTabs()['tabs'];

        return self::open(array_filter($tabs, fn (array $tab) => $tab['waiting'] > 0) ?: $tabs);
    }

    private static function open(array $tabs)
    {
        abort_if($tabs === [], 403);

        return redirect()->to(reset($tabs)['url']);
    }
}
