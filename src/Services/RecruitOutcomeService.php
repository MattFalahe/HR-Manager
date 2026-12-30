<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\MembershipEvent;
use HrManager\Support\Schema;
use Illuminate\Support\Facades\DB;

/**
 * What became of the people a recruiter got into a corp: still here, left
 * again, or never joined.
 *
 * It counts people. Somebody accepted twice is there once, by the last time,
 * and is still here as long as any character of theirs is.
 */
class RecruitOutcomeService
{
    public const MONTHS = 12;

    public const HERE    = 'here';
    public const LEFT    = 'left';
    public const WAITING = 'waiting';

    /** In the order they stack in the chart. */
    public const STATES = [self::HERE, self::LEFT, self::WAITING];

    private const CHUNK = 1000;

    public function __construct(private HandlerService $handlers, private CorpPresenceService $presence)
    {
    }

    /**
     * Once for the applications they are the main handler of, and once for all
     * they are on.
     *
     * @param  array<int>|null  $corporationIds  the ones they may see, null for all
     * @return array{main: array, all: array}  each with here, left, waiting and months
     */
    public function forHandler(int $userId, ?array $corporationIds): array
    {
        $applications = $this->handlers->handledBy($userId, $corporationIds)
            ->where('status', 'accepted')->orderBy('id')
            ->get(['id', 'character_id', 'corporation_id', 'submitted_at', 'decided_at', 'updated_at', 'joined_corp_at'])
            ->all();

        $main   = $this->handlers->mainHandlers(array_map(fn ($application) => (int) $application->id, $applications));
        $people = $this->withStates($applications);

        return [
            'main' => self::count(array_filter($people, fn (array $one) => ($main[$one['id']] ?? null) === $userId)),
            'all'  => self::count($people),
        ];
    }

    /** @return array<int, array{id:int, person:string, state:string, at:Carbon}>  oldest first */
    private function withStates(array $applications): array
    {
        $owner = $this->presence->accountsFor(array_map(fn ($application) => (int) $application->character_id, $applications));

        $byCorp = [];
        foreach ($applications as $application) {
            $byCorp[(int) $application->corporation_id][] = $application;
        }

        $out = [];
        foreach ($byCorp as $corporationId => $theirs) {
            $accounts = $this->presence->accountsInCorp($corporationId);
            $apart    = array_values(array_filter(
                array_map(fn ($application) => (int) $application->character_id, $theirs),
                fn (int $character) => !isset($accounts[$owner[$character] ?? 0])
            ));
            $listed = $this->listed($corporationId, array_values(array_filter($apart, fn (int $character) => !isset($owner[$character]))));
            $moved  = $this->lastMove($corporationId, $apart);

            foreach ($theirs as $application) {
                $character = (int) $application->character_id;
                $user      = $owner[$character] ?? 0;
                $here      = isset($accounts[$user]) || isset($listed[$character]);
                $joined    = $application->joined_corp_at !== null
                    || ($moved[$character] ?? '') >= (string) $application->submitted_at;

                $out[(int) $application->id] = [
                    'id'     => (int) $application->id,
                    'person' => $corporationId . ($user > 0 ? 'u' . $user : 'c' . $character),
                    'state'  => $here ? self::HERE : ($joined ? self::LEFT : self::WAITING),
                    'at'     => Carbon::parse($application->decided_at ?? $application->updated_at),
                ];
            }
        }
        ksort($out);

        return array_values($out);
    }

    /** Of these, who is on HR's member list. For people whose account is gone. */
    private function listed(int $corporationId, array $characterIds): array
    {
        $out = [];
        if (Schema::hasTable('hr_manager_corp_members')) {
            foreach (array_chunk($characterIds, self::CHUNK) as $chunk) {
                $out += DB::table('hr_manager_corp_members')->where('corporation_id', $corporationId)
                    ->whereIn('character_id', $chunk)->pluck('id', 'character_id')->all();
            }
        }

        return $out;
    }

    /**
     * When HR last saw these characters join or leave the corp. Somebody who is
     * gone again before the hourly look at new members has no join date on the
     * application.
     *
     * @return array<int, string>
     */
    private function lastMove(int $corporationId, array $characterIds): array
    {
        $out = [];
        if (Schema::hasTable('hr_manager_membership_events')) {
            foreach (array_chunk($characterIds, self::CHUNK) as $chunk) {
                $rows = DB::table('hr_manager_membership_events')->where('corporation_id', $corporationId)
                    ->whereIn('character_id', $chunk)
                    ->whereIn('change_type', [MembershipEvent::CHANGE_JOINED, MembershipEvent::CHANGE_LEFT])
                    ->get(['character_id', 'occurred_at']);
                foreach ($rows as $row) {
                    $out[(int) $row->character_id] = max($out[(int) $row->character_id] ?? '', (string) $row->occurred_at);
                }
            }
        }

        return $out;
    }

    private static function count(array $applications): array
    {
        $people = [];
        foreach ($applications as $application) {
            $people[$application['person']] = $application;
        }

        $none   = array_fill_keys(self::STATES, 0);
        $months = [];
        $from   = now()->startOfMonth()->subMonths(self::MONTHS - 1);
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $from->copy()->addMonths($i);
            $months[$month->format('Y-m')] = ['month' => $month] + $none;
        }

        $all = $none;
        foreach ($people as $one) {
            $all[$one['state']]++;
            $month = $one['at']->format('Y-m');
            if (isset($months[$month])) {
                $months[$month][$one['state']]++;
            }
        }

        return $all + ['months' => array_values($months)];
    }
}
