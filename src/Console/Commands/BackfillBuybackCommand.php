<?php

namespace HrManager\Console\Commands;

use HrManager\Models\BuybackActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time seed of historical Buyback Manager activity into HR's buyback
 * activity table. Live data flows via the EventBus going forward; this command
 * fills in offers + completed contracts that predate the subscription so the
 * profile / Corp Health panels have history immediately.
 *
 * Reads Buyback Manager's buyback_manager_contracts only, guarded with
 * hasTable / hasColumn so it degrades cleanly when BB is absent. Never the old
 * `buyback_contracts` name: no released Buyback Manager used it, and on a
 * server that ran seat-buyback that table is seat-buyback's.
 *
 * Insert-only: a row the live events already recorded is left exactly as it
 * is, so re-running is safe and never re-values anything.
 */
class BackfillBuybackCommand extends Command
{
    protected $signature = 'hr-manager:backfill-buyback {--dry-run : Count what would be seeded without writing}';

    protected $description = 'Seed historical Buyback Manager offers + completed contracts into HR buyback activity';

    private const CONTRACTS = 'buyback_manager_contracts';

    /** Buyback Manager's own completed states (BuybackContract::COMPLETED_STATES). */
    private const COMPLETED_STATES = ['finished', 'finished_issuer', 'finished_contractor'];

    public function handle(): int
    {
        if (!Schema::hasTable('hr_manager_buyback_activity')) {
            $this->warn('hr_manager_buyback_activity missing — migration pending. Skipping.');
            return 0;
        }

        if (!Schema::hasTable(self::CONTRACTS)) {
            $this->warn(self::CONTRACTS . ' absent — Buyback Manager 1.0.0 or newer is not installed. Nothing to seed.');
            return 0;
        }

        foreach (['contract_id', 'corporation_id', 'issuer_id', 'appraisal_id', 'appraisal_public_id', 'status'] as $column) {
            if (!Schema::hasColumn(self::CONTRACTS, $column)) {
                $this->warn(self::CONTRACTS . " has no {$column} column (incompatible Buyback Manager version). Nothing to seed.");
                return 0;
            }
        }

        $dry = (bool) $this->option('dry-run');

        $offers    = $this->backfillOffers($dry);
        $completed = $this->backfillCompletions($dry);

        $verb = $dry ? 'would seed' : 'seeded';
        $this->info("Done. {$verb} {$offers} offer(s) + {$completed} completed contract(s).");

        return 0;
    }

    /**
     * A contract that found its quote is the offer, one per quote, the same
     * rule the live buyback.contract.matched / .flagged handler keeps. Oldest
     * first, so a key reused on a later contract stays with its first seller.
     */
    private function backfillOffers(bool $dry): int
    {
        $count = 0;
        // A dry run writes nothing, so a reused key has to be remembered here
        // or it would be counted once per contract.
        $seen = [];
        DB::table(self::CONTRACTS)
            ->whereNotNull('appraisal_id')
            ->whereNotNull('appraisal_public_id')
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$count, &$seen, $dry) {
                foreach ($rows as $c) {
                    if (isset($seen[$c->appraisal_public_id])) {
                        continue;
                    }
                    $seen[$c->appraisal_public_id] = true;

                    $exists = BuybackActivity::where('stage', BuybackActivity::STAGE_OFFER)
                        ->where('offer_public_id', $c->appraisal_public_id)
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    $count++;
                    if ($dry) {
                        continue;
                    }

                    BuybackActivity::create([
                        'stage'                 => BuybackActivity::STAGE_OFFER,
                        'character_id'          => (int) $c->issuer_id,
                        'corporation_id'        => (int) $c->corporation_id,
                        'target_type'           => $c->target_type ?? null,
                        'target_corporation_id' => $c->target_corporation_id ?? null,
                        'target_character_id'   => $c->target_character_id ?? null,
                        'offer_public_id'       => $c->appraisal_public_id,
                        'total_value'           => (float) ($c->total_value ?? 0),
                        'items_count'           => 0,
                        'occurred_at'           => $c->issued_date ?? $c->created_at ?? now(),
                    ]);
                }
            });

        return $count;
    }

    /**
     * A contract whose key matched no quote is left out, as Buyback Manager
     * leaves it out of its own totals: there was nothing agreed to buy.
     */
    private function backfillCompletions(bool $dry): int
    {
        $count = 0;
        DB::table(self::CONTRACTS)
            ->whereIn('status', self::COMPLETED_STATES)
            ->whereNotNull('appraisal_id')
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$count, $dry) {
                foreach ($rows as $c) {
                    if (BuybackActivity::where('contract_id', (int) $c->contract_id)->exists()) {
                        continue;
                    }

                    $count++;
                    if ($dry) {
                        continue;
                    }

                    $offerRow = BuybackActivity::where('stage', BuybackActivity::STAGE_OFFER)
                        ->where('offer_public_id', $c->appraisal_public_id)->first();

                    BuybackActivity::create([
                        'contract_id'           => (int) $c->contract_id,
                        'stage'                 => BuybackActivity::STAGE_COMPLETED,
                        'character_id'          => (int) $c->issuer_id,
                        'corporation_id'        => (int) $c->corporation_id,
                        'target_type'           => $offerRow->target_type ?? $c->target_type ?? null,
                        'target_corporation_id' => $offerRow->target_corporation_id ?? $c->target_corporation_id ?? null,
                        'target_character_id'   => $offerRow->target_character_id ?? $c->target_character_id ?? null,
                        'offer_public_id'       => $c->appraisal_public_id,
                        'total_value'           => (float) ($c->total_value ?? 0),
                        'items_count'           => (int) ($c->items_count ?? 0),
                        'occurred_at'           => $c->completed_date ?? now(),
                    ]);
                }
            });

        return $count;
    }
}
