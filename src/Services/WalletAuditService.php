<?php

namespace HrManager\Services;

use HrManager\Models\PlayerClassification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Aggregates CWM + MM data into a director-tier "wallet audit" view
 * for the member profile. Surfaces fraud-relevant signals:
 *
 *   Income profile
 *     - What they made in six months: ratting, missions and mining
 *     - What of it reached the corp: its cut of the ratting and missions,
 *       and everything they ever paid in
 *     - Breakdown of what they paid in (mining tax / donations / etc.)
 *
 *   Expense profile
 *     - Total withdrawn (lifetime + last 90 days)
 *     - Net position (contributed - withdrawn)
 *     - Recent large withdrawals (latest 5 entries with sign filter)
 *
 *   Audit signals (the actual fraud detection)
 *     - Tax compliance %
 *     - Income-to-tax ratio (low ratio = potential tax fraud)
 *     - Net negative flag (taking more than giving)
 *     - Suspicious wallet flags (CWM signals: stalled, negative,
 *       compliance dropped, drop detected, silent wallet director)
 *     - Watchlist match (the person on our own list)
 *     - Unusual recipient detection count (from CWM events HR
 *       already subscribes to)
 *
 * Pure consumer of existing CWM/MM bridge calls. Adds no new ESI
 * traffic. Returns ['available' => false] when neither CWM nor MM
 * is installed so the partial can render a graceful empty state.
 */
class WalletAuditService
{
    public function __construct(
        private CrossPluginDataService $cross,
        private RattingManagerService $ratting
    ) {}

    /**
     * Build the audit snapshot for one character in one corp.
     *
     * @return array Structured snapshot with income / expense /
     *               signals subsections. See class docblock for the
     *               shape contract.
     */
    public function snapshot(int $characterId, int $corporationId): array
    {
        try {
            $lifetime    = $this->cross->getCharacterLifetimeSummary($characterId, $corporationId);
            $netPosition = $this->cross->getCharacterNetPosition($characterId, $corporationId, 6);
            $breakdown   = $this->cross->getCharacterCategoryBreakdown($characterId, $corporationId, 6);
            $withdrawals = $this->cross->getCharacterRecentEntries($characterId, $corporationId, 5, true);
            $received    = $this->ratting->received([$characterId], $corporationId, 6)[$characterId];
            $cut         = $this->ratting->paidToCorp([$characterId], $corporationId, 6)[$characterId];
            $miningHist  = $this->cross->getMiningHistory($characterId, 6);
            $taxHist     = $this->cross->getTaxHistory($characterId, 6);

            $anyAvailable = ($lifetime['available'] ?? false)
                || ($netPosition['available'] ?? false)
                || ($miningHist['available'] ?? false)
                || $cut['total'] > 0
                || $received['ratting'] > 0
                || $received['missions'] > 0;

            if (!$anyAvailable) {
                return [
                    'available' => false,
                    'reason'    => 'no_data_sources',
                ];
            }

            $income = $this->buildIncomeProfile($lifetime, $breakdown, $received, $cut, $miningHist);
            $expense = $this->buildExpenseProfile($lifetime, $netPosition, $withdrawals);
            $signals = $this->buildAuditSignals(
                $income,
                $expense,
                $taxHist,
                $this->accountFlags($characterId, $corporationId)
            );

            return [
                'available'       => true,
                'income_profile'  => $income,
                'expense_profile' => $expense,
                'audit_signals'   => $signals,
                'ratting_detail'  => $this->buildRattingDetail($characterId, $corporationId, $received),
            ];
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] WalletAuditService failed: ' . $e->getMessage());
            return [
                'available' => false,
                'reason'    => 'exception',
            ];
        }
    }

    // -----------------------------------------------------------------

    /**
     * combined_income is what they made in the six months. What reached the
     * corp stays out of it: the cut never got to them, and what they paid in
     * came out of this same income. Null when what they ratted is not known.
     */
    private function buildIncomeProfile(array $lifetime, array $breakdown, array $received, array $cut, array $miningHist): array
    {
        $mined = (float) ($miningHist['total_value'] ?? 0);

        return [
            'ratting_received_6mo' => $received['ratting'],
            'missions_6mo'         => $received['missions'],
            'mining_value_6mo'     => $mined,
            'mining_available'     => (bool) ($miningHist['available'] ?? false),
            'combined_income'      => $received['ratting'] === null ? null : $received['ratting'] + $received['missions'] + $mined,
            'corp_cut_6mo'         => $cut['total'],
            'lifetime_contributed' => $this->fieldValue($lifetime['data'] ?? null, 'lifetime_total_contributed'),
            'categories'           => $breakdown['data']['categories'] ?? [],
        ];
    }

    private function buildExpenseProfile(array $lifetime, array $netPosition, array $withdrawals): array
    {
        $lifetimeData = $lifetime['data'] ?? null;
        $netData      = $netPosition['data'] ?? null;

        $withdrawnLifetime = $this->fieldValue($lifetimeData, 'lifetime_total_withdrawn');
        $netAmount         = $this->fieldValue($netData, 'net_position');

        return [
            'lifetime_withdrawn'  => $withdrawnLifetime,
            'net_position_6mo'    => $netAmount,
            'is_net_positive'     => $netAmount === null ? null : $netAmount >= 0,
            'recent_withdrawals'  => $withdrawals['data']['entries'] ?? [],
        ];
    }

    /**
     * The flags the last classifier pass left on the player this character
     * belongs to. They are the account's, so every character of it shows the
     * same ones. Empty for somebody who is not registered.
     *
     * @return array<string>
     */
    private function accountFlags(int $characterId, int $corporationId): array
    {
        $userId = DB::table('refresh_tokens')->where('character_id', $characterId)->value('user_id');
        if (!$userId) {
            return [];
        }

        $player = PlayerClassification::where('user_id', $userId)
            ->where('corporation_id', $corporationId)
            ->first();

        return array_values((array) ($player->wallet_flags ?? []));
    }

    private function buildAuditSignals(array $income, array $expense, array $taxHist, array $walletFlags): array
    {
        $compliancePct = $taxHist['compliance_pct'] ?? null;

        // Mining tax against what it is charged on, over the same six months.
        // Set against everything the member ever paid in, a ratter who does not
        // mine read 0% and a generous donor read lower for every donation.
        $mined = (float) ($income['mining_value_6mo'] ?? 0);
        $taxRatio = ($taxHist['available'] ?? false) && $mined > 0
            ? round(((float) $taxHist['total_paid'] / $mined) * 100, 2)
            : null;

        // Severity from compliance % — same buckets the classifier uses.
        $complianceSeverity = $compliancePct === null
            ? 'unknown'
            : ($compliancePct >= 80 ? 'good'
                : ($compliancePct >= 50 ? 'warning'
                    : 'critical'));

        return [
            // No bill has come due, and no bills to read, both leave the percentage empty.
            'tax_known'           => (bool) ($taxHist['available'] ?? false),
            'compliance_pct'      => $compliancePct,
            'compliance_severity' => $complianceSeverity,
            // The two sides of compliance_pct, so the ISK under the percentage
            // is what it was worked out from.
            'tax_owed'            => $taxHist['owed'] ?? null,
            'tax_paid'            => $taxHist['paid'] ?? null,
            'tax_not_due'         => $taxHist['not_due'] ?? null,
            'income_to_tax_ratio' => $taxRatio,
            'is_net_negative'     => isset($expense['is_net_positive']) ? !$expense['is_net_positive'] : null,
            'wallet_flags'        => $walletFlags,
        ];
    }

    // -----------------------------------------------------------------

    /**
     * What they got from bounties, ESS and missions, and the corp's cut of it
     * by month. Not site type: the wallet does not say what was shot.
     */
    private function buildRattingDetail(int $characterId, int $corporationId, array $received): array
    {
        $sources = [];
        foreach (['bounty' => 'bounties', 'ess' => 'ess', 'missions' => 'missions'] as $figure => $key) {
            if ($received[$figure] > 0) {
                $sources[] = ['key' => $key, 'amount' => $received[$figure]];
            }
        }
        usort($sources, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        $total = array_sum(array_column($sources, 'amount'));
        foreach ($sources as $i => $source) {
            $sources[$i]['pct'] = $source['amount'] / $total * 100;
        }

        $paid = $this->cross->getCorpRattingPaid($corporationId)[$characterId]['months'] ?? [];
        $series = $paid === [] ? [] : array_map(
            fn ($month) => ['month' => $month, 'amount' => array_sum($paid[$month] ?? [])],
            array_reverse(CrossPluginDataService::lastMonths(6))
        );

        return ['sources' => $sources, 'series' => $series];
    }

    private function fieldValue($data, string $key): mixed
    {
        if ($data === null) return null;
        if (is_array($data)) return $data[$key] ?? null;
        if (is_object($data)) return $data->{$key} ?? null;
        return null;
    }
}
