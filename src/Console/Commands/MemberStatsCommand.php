<?php

namespace HrManager\Console\Commands;

use HrManager\Services\MemberStatsService;
use Illuminate\Console\Command;

/**
 * Builds the figures behind the members' page and the numbers above a survey.
 *
 * Scheduled every hour, but each account is rebuilt only once a day, so most
 * runs find little to do. A run stops when its time budget is spent and the
 * next one carries on from the accounts it did not reach, which is what lets
 * the first full build on a large corporation spread itself over a few runs.
 */
class MemberStatsCommand extends Command
{
    protected $signature = 'hr-manager:member-stats
                            {--full : look at finished months again too, and add what SeAT has found since}
                            {--user= : only this SeAT user id, whether or not it is due}
                            {--minutes=5 : stop starting new accounts after this many minutes}
                            {--force : also do accounts done in the last day}';

    protected $description = 'Build the members\' page figures: kills, losses, PvE ISK and mining per member and corporation, by month';

    public function handle(MemberStatsService $service): int
    {
        $user = $this->option('user') !== null ? (int) $this->option('user') : null;
        $minutes = max(1, (int) $this->option('minutes'));

        $r = $service->run((bool) $this->option('full'), $user, $minutes * 60, (bool) $this->option('force'));

        if (!$r['available']) {
            $this->warn('The member stats tables are missing: a migration is pending. Restart SeAT to apply it, then run this again.');
            return 0;
        }
        if ($r['corporations'] === 0) {
            $this->info('HR is not looking after any corporation yet, so there is nobody to build figures for.');
            return 0;
        }

        $this->info(sprintf(
            '%d account(s) in %d corporation(s): %d built (%d for the first time), %d already up to date, %d corporation month(s) written.',
            $r['accounts'],
            $r['corporations'],
            $r['built'],
            $r['full'],
            $r['skipped'],
            $r['corp_months']
        ));

        if ($r['stopped']) {
            $this->warn('Stopped at the time limit. The next run carries on with the accounts this one did not reach.');
        }
        if ($r['failed'] > 0) {
            $this->warn($r['failed'] . ' account(s) or corporation(s) failed. The reason is in the SeAT log.');
        }

        return 0;
    }
}
