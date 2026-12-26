<?php

namespace HrManager\Console\Commands;

use HrManager\Services\SurveyService;
use Illuminate\Console\Command;

/**
 * Announces surveys whose open date has come and closes the ones whose close
 * date has passed. A director can do either by hand; this is what makes the
 * dates on a survey mean something without anybody watching the clock.
 */
class SurveysCommand extends Command
{
    protected $signature = 'hr-manager:surveys';

    protected $description = 'Announce surveys that have opened, remind members before one closes and close the ones past their close date';

    public function handle(SurveyService $surveys): int
    {
        if (!$surveys->available()) {
            $this->warn('The survey tables are missing: a migration is pending. Restart SeAT to apply it, then run this again.');
            return 0;
        }

        $r = $surveys->tick();
        $this->info(sprintf('%d survey(s) announced, %d reminded of, %d closed.', $r['announced'], $r['reminded'], $r['closed']));

        return 0;
    }
}
