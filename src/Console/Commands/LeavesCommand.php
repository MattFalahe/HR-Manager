<?php

namespace HrManager\Console\Commands;

use HrManager\Services\LeaveService;
use Illuminate\Console\Command;

/**
 * Begins the leave whose first day has come and ends the one whose last day has
 * passed, so nobody in HR has to watch the dates.
 */
class LeavesCommand extends Command
{
    protected $signature = 'hr-manager:leaves';

    protected $description = 'Begin and end leave of absence on its dates, and close requests nobody answered in time';

    public function handle(LeaveService $leaves): int
    {
        if (!$leaves->available()) {
            $this->warn('The leave table is missing: a migration is pending. Restart SeAT to apply it, then run this again.');
            return 0;
        }

        $r = $leaves->tick();
        $this->info(sprintf('%d leave(s) begun, %d ended, %d request(s) closed without an answer.', $r['started'], $r['over'], $r['lapsed']));

        return 0;
    }
}
