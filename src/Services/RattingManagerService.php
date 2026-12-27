<?php

namespace HrManager\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * HR's ratting figures: Ratting Manager's, read through Manager Core, and the
 * wallet's for whoever it does not cover. Every panel takes them from paidToCorp
 * and received, so a member has one figure for each.
 *
 * Ratting Manager counts what HR's own journal sums miss: ESS payouts, and a
 * member SeAT holds no wallet token for, worked out from the corporation's
 * cut. It also knows what each member paid the corporation. It answers only
 * for the corporations it tracks, and only once its first import is done, so
 * every method here leaves out what it cannot answer for and the caller keeps
 * its own sum for that.
 *
 * Corp Wallet Manager knows what reached the corp and not what the member was
 * left with, so for received the other source is the member's own wallet.
 *
 * Ratting Manager's Help looks for this class to tell whether HR reads its
 * figures, so keep the name.
 */
class RattingManagerService
{
    /** Ratting Manager answers for at most this many characters a call. */
    private const CHUNK = 1000;

    /** As many calendar months as it keeps. */
    private const MONTHS_KEPT = 25;

    /** What a pilot's own wallet calls bounties and ESS payouts. */
    public const WALLET_TYPES = ['bounty_prizes', 'bounty_prize', 'ess_escrow_transfer'];

    private const WALLET_MISSION_TYPES = ['agent_mission_reward', 'agent_mission_time_bonus_reward'];

    public function __construct(private CrossPluginDataService $cross) {}

    /**
     * What the corp took of each character's ratting and missions: Ratting
     * Manager's figure for the ratting where it covers them, Corp Wallet
     * Manager's for the rest. Missions are not Ratting Manager's to count.
     *
     * @param int[] $characterIds
     * @return array<int, array{ratting: float, missions: float, total: float, last: ?string}>
     */
    public function paidToCorp(array $characterIds, int $corporationId, int $months = 6): array
    {
        $rm = $this->characters($characterIds, $corporationId, $months);
        $wallet = $this->cross->getCorpRattingPaid($corporationId);
        $window = array_flip(CrossPluginDataService::lastMonths($months));

        $paid = [];
        foreach ($characterIds as $id) {
            $id = (int) $id;
            $inWindow = array_intersect_key($wallet[$id]['months'] ?? [], $window);
            $missions = (float) array_sum(array_column($inWindow, 'mission'));
            $ratting = (float) (isset($rm[$id])
                ? $rm[$id]['corp_tax'] ?? 0
                : array_sum(array_column($inWindow, 'bounty')) + array_sum(array_column($inWindow, 'ess')));

            $paid[$id] = [
                'ratting'  => $ratting,
                'missions' => $missions,
                'total'    => $ratting + $missions,
                'last'     => max($rm[$id]['last_tick'] ?? null, $inWindow !== [] ? $wallet[$id]['last_activity'] : null),
            ];
        }

        return $paid;
    }

    /**
     * What each character got from ratting and missions, after the corp's cut.
     * ratting is null for somebody the corp took a cut from whose own wallet
     * SeAT cannot read and Ratting Manager does not cover: they earned
     * something, and nothing here says how much.
     *
     * A wallet does not say which corp the pilot was in, so somebody who joined
     * inside the window brings along what they made before. $sinceJoining
     * leaves that out, for figures held against what they paid this corp.
     *
     * @param int[] $characterIds
     * @return array<int, array{ratting: ?float, bounty: float, ess: float, missions: float, from_rm: bool}>
     */
    public function received(array $characterIds, int $corporationId, int $months = 6, bool $sinceJoining = false): array
    {
        $rm = $this->characters($characterIds, $corporationId, $months);
        $paid = $this->paidToCorp($characterIds, $corporationId, $months);

        $from = now()->subMonthsNoOverflow($months)->startOfDay();
        $wallet = $this->ownWallets($characterIds, $from);
        if ($sinceJoining && $wallet !== []) {
            foreach ($this->joinedAfter(array_keys($wallet), $corporationId, $from) as $id => $joined) {
                $wallet[$id] = $this->ownWallets([$id], $joined)[$id] ?? [];
            }
        }

        $received = [];
        foreach ($characterIds as $id) {
            $id = (int) $id;
            $own = ($wallet[$id] ?? []) + ['bounty' => 0.0, 'ess' => 0.0, 'missions' => 0.0];
            $from = $rm[$id] ?? $own;
            $ratting = isset($rm[$id]) ? (float) ($rm[$id]['received'] ?? 0) : $own['bounty'] + $own['ess'];

            $received[$id] = [
                'ratting'  => $ratting <= 0 && $paid[$id]['ratting'] > 0 ? null : $ratting,
                'bounty'   => (float) ($from['bounty'] ?? 0),
                'ess'      => (float) ($from['ess'] ?? 0),
                'missions' => $own['missions'],
                'from_rm'  => isset($rm[$id]),
            ];
        }

        return $received;
    }

    /**
     * What each character's own wallet took in, by stream. Whoever has nothing
     * is left out.
     *
     * @param int[] $characterIds
     * @return array<int, array<string, float>>
     */
    private function ownWallets(array $characterIds, $since): array
    {
        $rows = DB::table('character_wallet_journals')
            ->whereIn('character_id', $characterIds)
            ->whereIn('ref_type', array_merge(self::WALLET_TYPES, self::WALLET_MISSION_TYPES))
            ->where('date', '>=', $since)
            ->where('amount', '>', 0)
            ->groupBy('character_id', 'ref_type')
            ->selectRaw('character_id, ref_type, SUM(amount) AS total')
            ->get();

        $wallet = [];
        foreach ($rows as $row) {
            $stream = match (true) {
                $row->ref_type === 'ess_escrow_transfer'                       => 'ess',
                in_array($row->ref_type, self::WALLET_MISSION_TYPES, true) => 'missions',
                default                                                        => 'bounty',
            };
            $wallet[(int) $row->character_id][$stream] = ($wallet[(int) $row->character_id][$stream] ?? 0.0) + (float) $row->total;
        }

        return $wallet;
    }

    /**
     * When each of these joined the corp, for those who did so after $from.
     *
     * @param int[] $characterIds
     * @return array<int, string>
     */
    private function joinedAfter(array $characterIds, int $corporationId, $from): array
    {
        if (!Schema::hasTable('corporation_member_trackings')) {
            return [];
        }

        return DB::table('corporation_member_trackings')
            ->where('corporation_id', $corporationId)
            ->whereIn('character_id', $characterIds)
            ->where('start_date', '>', $from)
            ->pluck('start_date', 'character_id')
            ->all();
    }

    /**
     * Each covered character's own figures, by character id: received,
     * corp_tax, ratted, ticks, last_tick and the rest Ratting Manager sends. A
     * character it does not cover is left out, and so is everything when
     * Manager Core or Ratting Manager is missing.
     *
     * @param int[] $characterIds
     * @return array<int, array>
     */
    public function characters(array $characterIds, ?int $corporationId, int $months = 6): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds), fn (int $id) => $id > 0)));
        sort($ids);

        $covered = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $answer = $this->answer($this->cross->getRattingManagerCharacters($chunk, $corporationId, $months));
            if ($answer === null) {
                return [];
            }
            foreach ($answer['characters'] ?? [] as $id => $row) {
                if (is_array($row) && !empty($row['covered'])) {
                    $covered[(int) $id] = $row;
                }
            }
        }

        return $covered;
    }

    /**
     * Each character's ratting for the corporation in every calendar month
     * Ratting Manager keeps, by character id and YYYY-MM: received, corp_tax,
     * systems and the rest it sends. Empty without a Ratting Manager that hands
     * out months, and a month it has nothing for is not there.
     *
     * @param int[] $characterIds
     * @return array<int, array<string, array>>
     */
    public function months(array $characterIds, int $corporationId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds), fn (int $id) => $id > 0)));
        sort($ids);

        $months = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $answer = $this->answer($this->cross->getRattingManagerMonths($chunk, $corporationId, self::MONTHS_KEPT));
            if ($answer === null) {
                return [];
            }
            foreach ($answer['characters'] ?? [] as $id => $row) {
                if (is_array($row['months'] ?? null) && $row['months'] !== []) {
                    $months[(int) $id] = $row['months'];
                }
            }
        }

        return $months;
    }

    /**
     * Everyone who ratted for the corporation in the window, by character id,
     * or null when Ratting Manager does not track it.
     *
     * @return array<int, array>|null
     */
    public function corpRatters(int $corporationId, int $months = 6): ?array
    {
        $answer = $this->answer($this->cross->getRattingManagerCorpRatters($corporationId, $months));
        if ($answer === null || empty($answer['tracked'])) {
            return null;
        }

        $ratters = [];
        foreach ($answer['characters'] ?? [] as $id => $row) {
            if (is_array($row)) {
                $ratters[(int) $id] = $row;
            }
        }

        return $ratters;
    }

    /**
     * ratting.gone_quiet: a player who ratted regularly has stopped. Goes on
     * the player's timeline, under their main.
     */
    public function recordGoneQuiet(string $eventName, string $publisher, array $payload): void
    {
        $mainId = (int) ($payload['main_id'] ?? 0);
        if ($mainId <= 0) {
            return;
        }

        $this->record($eventName, $publisher, $payload, $mainId, now());
    }

    /**
     * ratting.departed: a character who ratted for a tracked corporation has
     * left it. HR notices members leaving on its own; this one says a ratter
     * went, and reaches characters SeAT holds no token for.
     */
    public function recordDeparted(string $eventName, string $publisher, array $payload): void
    {
        $characterId = (int) ($payload['character_id'] ?? 0);
        if ($characterId <= 0) {
            return;
        }

        $this->record($eventName, $publisher, $payload, $characterId, $payload['left_at'] ?? now());
    }

    private function record(string $eventName, string $publisher, array $payload, int $characterId, $occurredAt): void
    {
        try {
            app(HistoryEventService::class)->record($eventName, $payload, [
                'character_id'    => $characterId,
                'corporation_id'  => isset($payload['corporation_id']) ? (int) $payload['corporation_id'] : null,
                'occurred_at'     => $occurredAt,
                'source_plugin'   => $publisher,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
                'actor_user_id'   => null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Ratting event not recorded: ' . $eventName . ': ' . $e->getMessage());
        }
    }

    /** The capability's answer, or null when it is missing or not ready yet. */
    private function answer(array $result): ?array
    {
        $data = $result['data'] ?? null;
        if (!($result['available'] ?? false) || !is_array($data) || empty($data['ready'])) {
            return null;
        }

        return $data;
    }
}
