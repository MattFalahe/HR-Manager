<?php

namespace HrManager\Console\Commands;

use HrManager\Services\ShipContractService;
use Illuminate\Console\Command;

/**
 * Looks for forbidden ships on members' contracts and announces new ones.
 *
 * Every fifteen minutes, as often as SeAT asks ESI for contracts, so that a
 * listing can be caught while it is still up.
 */
class ScanContractsCommand extends Command
{
    protected $signature = 'hr-manager:scan-contracts';

    protected $description = 'Flag forbidden ships members put on contract, and announce new ones';

    public function handle(ShipContractService $service): int
    {
        $r = $service->scan();

        if (!$r['available']) {
            $this->warn('HR\'s ship flag table, SeAT\'s contract tables or its static data are missing. Restart SeAT to run the migrations, then try again.');
            return 0;
        }
        if (!$r['enabled']) {
            $this->info('Forbidden ship contracts are off. Turn them on in Settings → Standings.');
            return 0;
        }
        if (!$r['configured']) {
            $this->warn('No ship is ticked in Settings → Standings, or SeAT\'s static data does not have them.');
            return 0;
        }

        $this->info(sprintf(
            'Looked at %d unflagged contract(s) with one of these ships: %d flagged, %d waiting for ESI to say who they are for.',
            $r['contracts'],
            $r['flagged'],
            $r['waiting']
        ));

        $announced = $service->announce();
        if ($announced > 0) {
            $this->info('Announced ' . $announced . ' of them.');
        }

        return 0;
    }
}
