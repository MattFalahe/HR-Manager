<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Setting;
use HrManager\Services\Ecosystem\PluginStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * How much one person's answer to a survey counts for.
 *
 * Equal is one vote each. By characters it is how many the person has in the
 * corporation. By contribution it is what reached the corporation from them,
 * averaged over those characters and held against the corporation's own average
 * per character: 1 is average.
 *
 * An alt is only one of those characters once it has been in the corporation
 * for a while, so nobody pulls in a row of them to be heard louder. A main
 * always is, from its first day, and nobody loses their own voice over it.
 *
 * Contribution only reads what another plugin already counts for the
 * corporation, so it needs at least one of them. SeAT alone knows what somebody
 * earned, not what the corporation got from it.
 */
class VoteValueService
{
    public const EQUAL = 'equal';
    public const CHARACTERS = 'characters';
    public const CONTRIBUTION = 'contribution';
    public const KINDS = [self::EQUAL, self::CHARACTERS, self::CONTRIBUTION];

    /** Nobody's answer is worth nothing, however little they bring in. */
    public const LOWEST = 0.5;

    /** The most one answer counts for by contribution, unless the survey says otherwise. */
    public const HIGHEST = 3;

    /** Somebody in the corporation for less than this, in months, is new to it. */
    public const NEW_FOR_MONTHS = 3;

    /** Days an alt needs in the corporation to count, unless an admin picks another number. */
    public const ALT_DAYS = 30;
    public const ALT_DAYS_TO = 365;
    private const ALT_DAYS_SETTING = 'survey_alt_days_';

    /** What a survey may set as its highest. */
    public const HIGHEST_FROM = 2;
    public const HIGHEST_TO = 100;

    /** What counts as contribution, by the keys PluginStatus detects each source with. */
    public const AREAS = [
        'ratting'    => ['manager-core', 'ratting-manager-figures'],
        'mining_tax' => ['mining-manager'],
        'mining_ops' => ['mining-manager'],
        'fleets'     => ['manager-core', 'seat-broadcast-events'],
    ];

    private const CACHE_MINUTES = 10;

    /** Mining Manager's bills are read as models, so a large corporation goes in parts. */
    private const CHUNK = 200;

    /** @return array<int, string> the areas a plugin is installed for */
    public function areas(): array
    {
        $installed = $this->installed();

        return array_values(array_filter(
            array_keys(self::AREAS),
            fn (string $area) => array_filter(self::AREAS[$area], fn (string $key) => empty($installed[$key])) === []
        ));
    }

    public function canMeasure(): bool
    {
        return $this->areas() !== [];
    }

    /** @return array<string, bool> */
    protected function installed(): array
    {
        return PluginStatus::detect();
    }

    /** The most an answer to this kind of survey counts for, or null for no limit. */
    public static function highest(string $kind, ?int $set): ?int
    {
        return $set ?? ($kind === self::CONTRIBUTION ? self::HIGHEST : null);
    }

    /** How many days an alt needs in this corporation before a survey opens to count on it. */
    public static function altDays(int $corporationId): int
    {
        return min(self::ALT_DAYS_TO, max(0, (int) Setting::getValue(self::ALT_DAYS_SETTING . $corporationId, self::ALT_DAYS)));
    }

    /** Keep the days picked, for the corporations given and nothing else. Whatever is no whole number in range is left as it was. */
    public static function saveAltDays(array $picked, array $corporationIds): void
    {
        foreach ($corporationIds as $corporationId) {
            $days = $picked[$corporationId] ?? null;
            if (is_scalar($days) && ctype_digit((string) $days) && (int) $days <= self::ALT_DAYS_TO && (int) $days !== self::altDays($corporationId)) {
                Setting::setValue(self::ALT_DAYS_SETTING . $corporationId, (int) $days, 'integer', 'Days in the corporation before an alt adds to a vote');
            }
        }
    }

    /**
     * What everybody in the corporation counts for now, by account, with the
     * areas it was worked out from and how many alts were still too new.
     *
     * @param ?int $altDays days an alt needs in the corporation, up to $opened; null counts them all
     * @return array{values: array<int, float>, areas: array<int, string>, too_new: array<int, int>}
     */
    public function forCorporation(int $corporationId, string $kind, ?int $max = null, ?int $altDays = null, ?Carbon $opened = null): array
    {
        if ($kind === self::EQUAL) {
            return ['values' => [], 'areas' => [], 'too_new' => []];
        }

        $opened = ($opened ?? Carbon::now())->copy();
        $everybody = $this->accounts($corporationId);
        $accounts = $altDays === null ? $everybody : self::counted(
            $everybody,
            $this->mains(array_keys($everybody)),
            app(CorpStintService::class)->joined(array_merge([], ...array_values($everybody)), $corporationId),
            $opened->copy()->subDays($altDays)
        );
        $tooNew = [];
        foreach ($everybody as $userId => $all) {
            if (count($all) > count($accounts[$userId])) {
                $tooNew[$userId] = count($all) - count($accounts[$userId]);
            }
        }

        $highest = self::highest($kind, $max);
        if ($kind === self::CHARACTERS) {
            return ['values' => self::byCharacters($accounts, $highest), 'areas' => [], 'too_new' => $tooNew];
        }

        return self::byContribution(
            $accounts,
            $this->figures($corporationId, $accounts),
            (float) $highest,
            $altDays === null ? [] : self::newTo(app(CorpStintService::class)->firstJoined(array_keys($everybody), $corporationId), $opened)
        ) + ['too_new' => $tooNew];
    }

    /** The same, a few minutes old at most, for pages that are read over and over. */
    public function current(int $corporationId, string $kind, ?int $max = null, ?int $altDays = null, ?Carbon $opened = null): array
    {
        return $kind === self::EQUAL ? $this->forCorporation($corporationId, $kind) : Cache::remember(
            "hr-vote-value-{$corporationId}-{$kind}-" . ($max ?? 'x') . '-' . ($altDays ?? 'x') . '-' . ($altDays === null ? 'x' : ($opened ?? Carbon::now())->format('YmdH')),
            self::CACHE_MINUTES * 60,
            fn () => $this->forCorporation($corporationId, $kind, $max, $altDays, $opened)
        );
    }

    /**
     * The characters that count: a main always, an alt when it was in the
     * corporation by a date and has been since. One SeAT has no date for is
     * taken for new, which is what it is. Pure.
     *
     * @param array<int, array<int>> $accounts characters in the corporation by account
     * @param array<int, int> $mains by account
     * @param array<int, Carbon> $joined by character
     * @return array<int, array<int>> every account, also with nobody left in it
     */
    public static function counted(array $accounts, array $mains, array $joined, Carbon $by): array
    {
        $out = [];
        foreach ($accounts as $userId => $characters) {
            $out[$userId] = array_values(array_filter($characters, fn (int $id) => $id === ($mains[$userId] ?? 0)
                || (isset($joined[$id]) && $joined[$id]->lte($by))));
        }

        return $out;
    }

    /**
     * Who was new to the corporation when a survey opened. By the day, so that
     * a date kept with an answer says the same later. Pure.
     *
     * @param array<int, Carbon> $firstJoined by account
     * @return array<int> accounts
     */
    public static function newTo(array $firstJoined, Carbon $opened): array
    {
        return array_keys(array_filter($firstJoined, fn (Carbon $joined) => self::isNew($joined, $opened)));
    }

    public static function isNew(Carbon $joined, Carbon $opened): bool
    {
        return $joined->toDateString() > $opened->copy()->subMonthsNoOverflow(self::NEW_FOR_MONTHS)->toDateString();
    }

    /** @return array<int, int> main character by account */
    protected function mains(array $userIds): array
    {
        $mains = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            foreach (DB::table('users')->whereIn('id', $chunk)->get(['id', 'main_character_id']) as $user) {
                $mains[(int) $user->id] = (int) $user->main_character_id;
            }
        }

        return $mains;
    }

    /** 1, 1.4, 7: without a decimal that says nothing. */
    public static function say(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    /**
     * Pure.
     *
     * @param array<int, array<int>> $accounts characters in the corporation by account
     * @return array<int, float>
     */
    public static function byCharacters(array $accounts, ?int $highest): array
    {
        return array_map(
            fn (array $characters) => (float) max(1, $highest === null ? count($characters) : min($highest, count($characters))),
            $accounts
        );
    }

    /**
     * Every area counts the same, however different its unit: each is held
     * against its own average first. An area nobody has anything in says
     * nothing about anybody, so it is left out rather than pulling all down.
     *
     * Somebody new had no months to bring anything in yet. They count as
     * average at least, so that being new does not make their voice smaller.
     * Pure.
     *
     * @param array<int, array<int>> $accounts characters in the corporation by account
     * @param array<string, array<int, float>> $figures by area, then account
     * @param array<int> $new accounts new to the corporation
     * @return array{values: array<int, float>, areas: array<int, string>}
     */
    public static function byContribution(array $accounts, array $figures, float $highest, array $new = []): array
    {
        $characters = array_sum(array_map('count', $accounts));
        $averages = [];
        foreach ($figures as $area => $people) {
            $total = array_sum(array_intersect_key($people, $accounts));
            if ($characters > 0 && $total > 0) {
                $averages[$area] = $total / $characters;
            }
        }

        $values = [];
        foreach ($accounts as $userId => $own) {
            $shares = [];
            foreach ($averages as $area => $average) {
                $shares[] = ($figures[$area][$userId] ?? 0) / max(1, count($own)) / $average;
            }
            $values[$userId] = $shares === []
                ? 1.0
                : round(min($highest, max(in_array($userId, $new, true) ? 1.0 : self::LOWEST, array_sum($shares) / count($shares))), 1);
        }

        return ['values' => $values, 'areas' => array_keys($averages)];
    }

    /**
     * Characters in the corporation by account, the way who may answer is
     * decided: a character whose key stopped working is still in the corp.
     *
     * @return array<int, array<int>>
     */
    protected function accounts(int $corporationId): array
    {
        if (!Schema::hasTable('character_affiliations')) {
            return [];
        }

        $accounts = [];
        foreach (DB::table('refresh_tokens as rt')
            ->join('character_affiliations as ca', 'ca.character_id', '=', 'rt.character_id')
            ->where('ca.corporation_id', $corporationId)
            ->get(['rt.user_id', 'rt.character_id']) as $row) {
            $accounts[(int) $row->user_id][(int) $row->character_id] = (int) $row->character_id;
        }

        return array_map('array_values', $accounts);
    }

    /**
     * What reached the corporation in the last months, by area and account. A
     * plugin that is installed and does not answer leaves its area out.
     *
     * @param array<int, array<int>> $accounts
     * @return array<string, array<int, float>>
     */
    protected function figures(int $corporationId, array $accounts): array
    {
        $owners = [];
        foreach ($accounts as $userId => $characters) {
            $owners += array_fill_keys($characters, $userId);
        }
        $ids = array_keys($owners);
        $months = PlayerActivityService::window();

        $figures = [];
        foreach ($this->areas() as $area) {
            try {
                if ($area === 'fleets') {
                    $figures[$area] = app(FcActivityService::class)->calledBy(array_keys($accounts), $months);
                    continue;
                }
                $people = match ($area) {
                    'ratting'    => array_map(fn (array $row) => (float) ($row['corp_tax'] ?? 0), app(RattingManagerService::class)->characters($ids, $corporationId, $months)),
                    'mining_tax' => $this->miningTax($ids, $months),
                    'mining_ops' => app(CrossPluginDataService::class)->opsJoined($ids, $corporationId, $months),
                };
                foreach ($people as $characterId => $amount) {
                    if (isset($owners[$characterId])) {
                        $figures[$area][$owners[$characterId]] = ($figures[$area][$owners[$characterId]] ?? 0) + $amount;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[HR Manager] vote value, {$area} failed: " . $e->getMessage());
                unset($figures[$area]);
            }
        }

        return $figures;
    }

    /** @return array<int, float> mining tax paid, by character */
    private function miningTax(array $characterIds, int $months): array
    {
        $paid = [];
        foreach (array_chunk($characterIds, self::CHUNK) as $chunk) {
            foreach (app(CrossPluginDataService::class)->getTaxTotals($chunk, $months) ?? [] as $id => $bills) {
                $paid[(int) $id] = $bills['paid'];
            }
        }

        return $paid;
    }
}
