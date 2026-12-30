<?php

namespace HrManager\Http\Controllers;

use HrManager\Services\BoardService;

/**
 * News for recruiters, read at the top of the HR Dashboard. The same page as
 * the members' info board, with a permission and words of its own.
 */
class RecruiterBoardController extends BoardController
{
    protected const AUDIENCE = BoardService::RECRUITERS;
    protected const PAGE = 'recruiter-board';

    protected function tabs(?int $corporationId = null): array
    {
        return $this->recruitmentTabs('recruiters');
    }
}
