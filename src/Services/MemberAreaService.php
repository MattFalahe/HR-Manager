<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\CorpMonth;
use HrManager\Models\MemberMonth;
use HrManager\Models\MemberSummary;
use HrManager\Models\Setting;
use HrManager\Support\Standing;
use HrManager\Support\YearAgainstYear;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * Everything the members' page shows, for one account.
 *
 * Only ever about the signed-in member's own account. Nothing here reads HR's
 * notes, flags, categories or anything else directors keep about people, and
 * nothing computes a figure: the numbers come from the rows the daily
 * member-stats pass writes.
 */
class MemberAreaService
{
    /** Setting key prefix for the message HR leaves for a corporation's members. */
    public const MESSAGE_PREFIX = 'member_page_message_';

    /** The first year Corp Year offers. What SeAT has from before it only has in part. */
    public const FIRST_CORP_YEAR = 2026;

    /** Months the all-time chart shows. Older months still count in the totals. */
    public const CHART_MONTHS = 24;

    public const TABS = ['overview', 'board', 'activity', 'year', 'history', 'characters', 'squads', 'surveys', 'leave', 'reports'];

    private ?array $stintsMemo = null;
    private ?int $stintsUser = null;

    /**
     * The corporations HR looks after that this account has a character in
     * now, the main's first.
     *
     * @return array<int, string> corporation id => name
     */
    public function corporationsFor(int $userId): array
    {
        $monitored = app(MembershipChangeService::class)->monitoredCorporations();
        if (empty($monitored) || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        $rows = DB::table('refresh_tokens as rt')
            ->join('character_affiliations as ca', 'ca.character_id', '=', 'rt.character_id')
            ->where('rt.user_id', $userId)
            ->whereIn('ca.corporation_id', $monitored)
            ->get(['rt.character_id', 'ca.corporation_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);
        $counts = [];
        $mainCorp = null;
        foreach ($rows as $row) {
            $counts[(int) $row->corporation_id] = ($counts[(int) $row->corporation_id] ?? 0) + 1;
            if ((int) $row->character_id === $main) {
                $mainCorp = (int) $row->corporation_id;
            }
        }
        arsort($counts);
        $ids = array_keys($counts);
        if ($mainCorp !== null) {
            $ids = array_values(array_unique(array_merge([$mainCorp], $ids)));
        }

        $names = $this->corporationNames($ids);

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = $names[$id] ?? ('#' . $id);
        }

        return $out;
    }

    /**
     * The account's characters, main first, with whether each is in the
     * corporation now, whether SeAT still holds a working token for it, and
     * which of the required scopes a working one lacks.
     *
     * @return array<int, array{character_id:int, name:string, main:bool, in_corp:bool, corporation_id:?int, token_ok:bool, missing:array<int,string>}>
     */
    public function characters(int $userId, int $corporationId): array
    {
        $tokens = DB::table('refresh_tokens')->where('user_id', $userId)->get(['character_id', 'scopes', 'deleted_at']);
        if ($tokens->isEmpty()) {
            return [];
        }

        $health = app(TokenHealthService::class);
        $required = $health->requiredScopes();
        $ids = $tokens->pluck('character_id')->map(fn ($c) => (int) $c)->all();
        $names = app(NameResolutionService::class)->getCharacterNames($ids);
        $corps = Schema::hasTable('character_affiliations')
            ? DB::table('character_affiliations')->whereIn('character_id', $ids)->pluck('corporation_id', 'character_id')->all()
            : [];
        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);

        $out = [];
        foreach ($tokens as $token) {
            $id = (int) $token->character_id;
            $corp = isset($corps[$id]) ? (int) $corps[$id] : null;
            $out[] = [
                'character_id'   => $id,
                'name'           => $names[$id] ?? ('#' . $id),
                'main'           => $id === $main,
                'in_corp'        => $corp === $corporationId,
                'corporation_id' => $corp,
                'token_ok'       => $token->deleted_at === null,
                'missing'        => $health->classify($token, $required)['missing'],
            ];
        }

        usort($out, fn ($a, $b) => [!$a['main'], !$a['in_corp'], $a['name']] <=> [!$b['main'], !$b['in_corp'], $b['name']]);

        return $out;
    }

    /**
     * Whether linking a character again brings its missing scopes. SeAT asks
     * for the ones the main's key has now, so with a main that lacks some
     * itself every new link comes back just as short. Without a working key on
     * the main it goes by the profile. Pure.
     *
     * @param array $characters as characters() returns them
     */
    public static function relinkBringsScopes(array $characters): bool
    {
        foreach ($characters as $c) {
            if ($c['main'] && $c['token_ok'] && !empty($c['missing'])) {
                return false;
            }
        }

        return true;
    }

    public function stints(int $userId): array
    {
        if ($this->stintsUser === $userId && $this->stintsMemo !== null) {
            return $this->stintsMemo;
        }

        $ids = DB::table('refresh_tokens')->where('user_id', $userId)->pluck('character_id')
            ->map(fn ($c) => (int) $c)->all();

        $this->stintsUser = $userId;

        return $this->stintsMemo = app(CorpStintService::class)->forCharacters($ids);
    }

    /** Years the account has figures for in the corporation, newest first, always including this one. */
    public function years(int $userId, int $corporationId): array
    {
        $years = MemberMonth::where('user_id', $userId)->where('corporation_id', $corporationId)
            ->pluck('month')->map(fn ($m) => (int) $m->format('Y'))->unique()->all();
        $years[] = (int) Carbon::now()->format('Y');
        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }

    /**
     * The year to show when nobody asked for one. The new year has next to
     * nothing in it through January, which is when people want to see how the
     * old one came out.
     *
     * @param int[] $years newest first, the running one included
     */
    public static function openingYear(array $years): int
    {
        $last = Carbon::now()->year - 1;

        return Carbon::now()->month === 1 && in_array($last, $years, true) ? $last : $years[0];
    }

    /**
     * Which tab to show. A link that names a year but no tab means the year
     * tab, and a tab with nothing on it does not exist.
     */
    public static function tab(?string $asked, bool $namesYear, bool $hasSurveys, bool $hasReports = true, bool $hasSquads = true, bool $hasLeave = true, bool $hasBoard = true): string
    {
        $tab = $asked ?? ($namesYear ? 'year' : 'overview');

        $there = ['surveys' => $hasSurveys, 'reports' => $hasReports, 'squads' => $hasSquads, 'leave' => $hasLeave, 'board' => $hasBoard];

        return in_array($tab, self::TABS, true) && ($there[$tab] ?? true) ? $tab : 'overview';
    }

    /** How long the account has been in the corporation, for the page header. */
    public function timeIn(int $userId, int $corporationId): array
    {
        $presence = CorpStintService::presence($this->stints($userId), $corporationId);

        return ['since' => self::currentSince($presence), 'days' => CorpStintService::daysIn($presence)];
    }

    /** The first day SeAT has each kind of data for the account. */
    public function coverage(int $userId): array
    {
        $coverage = MemberSummary::where('user_id', $userId)->value('coverage');

        return is_array($coverage) ? $coverage : (json_decode((string) $coverage, true) ?: []);
    }

    /**
     * The year card: what the account did in the corporation in one year.
     */
    public function yearCard(int $userId, int $corporationId, int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->addYear();

        $rows = MemberMonth::where('user_id', $userId)->where('corporation_id', $corporationId)
            ->where('month', '>=', $start->toDateString())->where('month', '<', $end->toDateString())
            ->orderBy('month')->get();

        $card = self::summarise($rows->all());

        $presence = CorpStintService::presence($this->stints($userId), $corporationId);
        $card['year'] = $year;
        $card['days_in_corp'] = CorpStintService::daysIn($presence, $start, $end);
        $card['with_us_since'] = self::currentSince($presence);
        $card['first_joined'] = $presence[0]['start'] ?? null;
        $card['anniversary'] = self::anniversary($card['with_us_since'], $year);
        $card['anniversary_on'] = $card['with_us_since']?->copy()->addYears($card['anniversary'] ?? 0);
        $card['joined_this_year'] = $this->joinedIn($userId, $corporationId, $start, $end);
        $card['computed_at'] = $rows->max('computed_at');

        $names = $this->names($card);
        $card['type_names'] = $names['types'];
        $card['system_names'] = $names['systems'];
        $card['character_names'] = app(NameResolutionService::class)->getCharacterNames(array_keys($card['characters']));

        return $card;
    }

    /** The figures a member hears their place for. Losses are nothing to rank. */
    private const RANKED = ['kills', 'pve_isk', 'mined_m3'];

    /**
     * Where the account stands in the corporation for one year, per figure:
     * 0 for the most of all, 1 to 50 for "top n%", null for nothing to say.
     *
     * @return array<string, int|null>
     */
    public function standing(int $userId, int $corporationId, int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $amounts = $this->amounts($corporationId, $start, $start->copy()->addYear());

        // This year is measured against who is in the corporation now, also
        // whoever did nothing. A past year is measured against who took part
        // in it: people who came later were not there to do anything.
        if ($start->copy()->addYear()->isFuture()) {
            $amounts = self::amongst($amounts, $this->accountsIn($corporationId));
        }

        $out = [];
        foreach (self::RANKED as $field) {
            $out[$field] = Standing::told(Standing::place(array_map(fn ($own) => $own[$field], $amounts), $userId));
        }

        return $out;
    }

    /** How far up the account is with its PvE ISK over the last months, as Standing::place() says it. */
    public function pvePlace(int $userId, int $corporationId, int $months): ?float
    {
        $amounts = self::amongst(
            $this->amounts($corporationId, Carbon::now()->startOfMonth()->subMonths($months - 1), Carbon::now()->addDay()),
            $this->accountsIn($corporationId)
        );

        return Standing::place(array_map(fn ($own) => $own['pve_isk'], $amounts), $userId);
    }

    /** The people given and nobody else, with zeros for whoever has nothing. */
    private static function amongst(array $amounts, array $userIds): array
    {
        return array_intersect_key($amounts, array_flip($userIds))
            + array_fill_keys($userIds, array_fill_keys(self::RANKED, 0.0));
    }

    /** @return array<int, array<string, float>> what each account did between two dates, by user id */
    protected function amounts(int $corporationId, Carbon $from, Carbon $until): array
    {
        $out = [];
        $rows = DB::table('hr_manager_member_months')->where('corporation_id', $corporationId)
            ->where('month', '>=', $from->toDateString())->where('month', '<', $until->toDateString())
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(kills) AS kills, SUM(pve_isk) AS pve_isk, SUM(mined_m3) AS mined_m3')
            ->get();
        foreach ($rows as $row) {
            $out[(int) $row->user_id] = ['kills' => (float) $row->kills, 'pve_isk' => (float) $row->pve_isk, 'mined_m3' => (float) $row->mined_m3];
        }

        return $out;
    }

    /** @return int[] accounts with a character in the corporation now */
    protected function accountsIn(int $corporationId): array
    {
        return DB::table('refresh_tokens as rt')
            ->join('character_affiliations as ca', 'ca.character_id', '=', 'rt.character_id')
            ->where('ca.corporation_id', $corporationId)
            ->distinct()->pluck('rt.user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The account's year month by month, beside another one when asked. A
     * month counts from the day SeAT has that kind of data for the account and
     * from the day it joined, whichever came later.
     */
    public function yearByMonth(int $userId, int $corporationId, int $year, ?int $other): array
    {
        $coverage = $this->coverage($userId);
        $joined = CorpStintService::presence($this->stints($userId), $corporationId)[0]['start'] ?? null;
        $since = [];
        foreach (['kills' => 'killmails', 'losses' => 'killmails', 'pve_isk' => 'wallet', 'mined_m3' => 'mining'] as $field => $kind) {
            $data = empty($coverage[$kind]) ? null : Carbon::parse($coverage[$kind]);
            $since[$field] = $data !== null && $joined !== null && $joined->gt($data) ? $joined : $data;
        }

        return YearAgainstYear::build(
            MemberMonth::where('user_id', $userId)->where('corporation_id', $corporationId)->get(),
            $year,
            $other,
            array_fill_keys(array_keys($since), 'sum'),
            $since,
            Carbon::now()
        );
    }

    /**
     * Totals, best months and highlights from a set of month rows. Pure, so
     * the tests drive it.
     *
     * Best month is one per kind rather than one mixed score: a month with a
     * lot of kills and a month with a lot of ISK are both good, and weighing
     * one against the other would be a number nobody could explain.
     */
    public static function summarise(array $rows): array
    {
        $totals = ['kills' => 0, 'final_blows' => 0, 'losses' => 0, 'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0];
        $best = ['kills' => null, 'pve_isk' => null, 'mined_m3' => null];
        $biggestKill = null;
        $worstLoss = null;
        $firstKill = null;
        $pveSystems = [];
        $miningSystems = [];
        $corpCut = 0.0;
        $characters = [];
        $plugins = [];

        foreach ($rows as $row) {
            foreach ($totals as $field => $value) {
                $totals[$field] += $row->{$field};
            }
            foreach ($best as $field => $current) {
                if ($row->{$field} > 0 && ($current === null || $row->{$field} > $current['value'])) {
                    $best[$field] = ['month' => Carbon::parse($row->month), 'value' => $row->{$field}];
                }
            }

            $details = is_array($row->details) ? $row->details : (json_decode((string) $row->details, true) ?: []);
            if (!empty($details['biggest_kill']) && ($biggestKill === null || $details['biggest_kill']['value'] > $biggestKill['value'])) {
                $biggestKill = $details['biggest_kill'];
            }
            if (!empty($details['worst_loss']) && ($worstLoss === null || $details['worst_loss']['value'] > $worstLoss['value'])) {
                $worstLoss = $details['worst_loss'];
            }
            if (!empty($details['first_kill_at']) && ($firstKill === null || $details['first_kill_at'] < $firstKill)) {
                $firstKill = $details['first_kill_at'];
            }
            foreach ($details['pve_systems'] ?? [] as $system => $isk) {
                $pveSystems[(int) $system] = ($pveSystems[(int) $system] ?? 0) + $isk;
            }
            foreach ($details['mining_systems'] ?? [] as $system => $m3) {
                $miningSystems[(int) $system] = ($miningSystems[(int) $system] ?? 0) + $m3;
            }
            $corpCut += (float) ($details['corp_cut'] ?? 0);
            $plugins = array_unique(array_merge($plugins, $details['plugins'] ?? []));
            foreach ($details['characters'] ?? [] as $characterId => $own) {
                foreach ($own as $field => $amount) {
                    $characters[(int) $characterId][$field] = ($characters[(int) $characterId][$field] ?? 0) + $amount;
                }
            }
        }

        arsort($pveSystems);
        arsort($miningSystems);

        return [
            'has_any'        => $totals['kills'] + $totals['losses'] > 0 || $totals['pve_isk'] > 0 || $totals['mined_m3'] > 0,
            'totals'         => $totals,
            'best'           => $best,
            'biggest_kill'   => $biggestKill,
            'worst_loss'     => $worstLoss,
            'first_kill_at'  => $firstKill,
            'pve_systems'    => array_slice($pveSystems, 0, 3, true),
            'mining_systems' => array_slice($miningSystems, 0, 3, true),
            'corp_cut'       => $corpCut,
            'characters'     => $characters,
            'plugins'        => array_values($plugins),
        ];
    }

    /** Start of the stretch the account is in right now, if it is in. */
    public static function currentSince(array $presence): ?Carbon
    {
        $last = end($presence);

        return ($last && $last['end'] === null) ? $last['start'] : null;
    }

    /** Whole years reached in $year, counted from the start of the current stretch. */
    public static function anniversary(?Carbon $since, int $year): ?int
    {
        if ($since === null) {
            return null;
        }
        $years = $year - (int) $since->format('Y');

        return $years >= 1 ? $years : null;
    }

    /**
     * Characters of the account whose stint in the corporation began inside
     * the window, oldest first.
     */
    public function joinedIn(int $userId, int $corporationId, Carbon $from, Carbon $to): array
    {
        $joined = [];
        foreach ($this->stints($userId) as $characterId => $stints) {
            foreach ($stints as $stint) {
                if ($stint['corporation_id'] === $corporationId && $stint['start']->gte($from) && $stint['start']->lt($to)) {
                    $joined[] = ['character_id' => (int) $characterId, 'at' => $stint['start']];
                }
            }
        }
        usort($joined, fn ($a, $b) => $a['at'] <=> $b['at']);

        $names = app(NameResolutionService::class)->getCharacterNames(array_column($joined, 'character_id'));
        foreach ($joined as &$row) {
            $row['name'] = $names[$row['character_id']] ?? ('#' . $row['character_id']);
        }

        return $joined;
    }

    /**
     * All-time totals and the month-by-month chart.
     */
    public function allTime(int $userId, int $corporationId): array
    {
        $rows = MemberMonth::where('user_id', $userId)->where('corporation_id', $corporationId)
            ->orderBy('month')->get();

        $summary = self::summarise($rows->all());
        $presence = CorpStintService::presence($this->stints($userId), $corporationId);
        $summary['days_in_corp'] = CorpStintService::daysIn($presence);
        $summary['chart'] = self::chart($rows->all(), Carbon::now()->startOfMonth(), self::CHART_MONTHS);

        $summary['character_names'] = app(NameResolutionService::class)->getCharacterNames(array_keys($summary['characters']));
        $summary['coverage'] = $this->coverage($userId);
        $summary['computed_at'] = $rows->max('computed_at');

        return $summary;
    }

    /**
     * The last $count months up to $through, with empty months filled in, and
     * each kind's best month marked.
     */
    public static function chart(array $rows, Carbon $through, int $count): array
    {
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[Carbon::parse($row->month)->format('Y-m')] = $row;
        }

        $months = [];
        $cursor = $through->copy()->startOfMonth()->subMonths($count - 1);
        for ($i = 0; $i < $count; $i++) {
            $key = $cursor->format('Y-m');
            $row = $byMonth[$key] ?? null;
            $months[] = [
                'month'   => $cursor->copy(),
                'kills'   => $row ? (int) $row->kills : 0,
                'losses'  => $row ? (int) $row->losses : 0,
                'pve_isk' => $row ? (float) $row->pve_isk : 0.0,
                'mined_m3' => $row ? (float) $row->mined_m3 : 0.0,
            ];
            $cursor->addMonth();
        }

        $max = [];
        foreach (['kills', 'losses', 'pve_isk', 'mined_m3'] as $field) {
            $max[$field] = max(array_column($months, $field) ?: [0]);
        }
        foreach ($months as &$month) {
            foreach (['kills', 'pve_isk', 'mined_m3'] as $field) {
                $month['best_' . $field] = $max[$field] > 0 && $month[$field] === $max[$field];
            }
        }

        return ['months' => $months, 'max' => $max];
    }

    /**
     * Joins and departures of every character on the account in the
     * corporation, plus a few landmarks, oldest first.
     */
    public function timeline(int $userId, int $corporationId, array $allTime): array
    {
        $events = [];
        $otherCorps = [];
        $stints = $this->stints($userId);

        foreach ($stints as $characterId => $list) {
            foreach ($list as $stint) {
                if ($stint['corporation_id'] !== $corporationId) {
                    continue;
                }
                $events[] = ['kind' => 'joined', 'at' => $stint['start'], 'character_id' => (int) $characterId, 'corporation_id' => $stint['previous']];
                if ($stint['previous']) {
                    $otherCorps[] = $stint['previous'];
                }
                if ($stint['end'] !== null) {
                    $events[] = ['kind' => 'left', 'at' => $stint['end'], 'character_id' => (int) $characterId, 'corporation_id' => $stint['next']];
                    if ($stint['next']) {
                        $otherCorps[] = $stint['next'];
                    }
                }
            }
        }

        if (!empty($allTime['first_kill_at'])) {
            $events[] = ['kind' => 'first_kill', 'at' => Carbon::parse($allTime['first_kill_at']), 'character_id' => null, 'corporation_id' => null];
        }
        if (!empty($allTime['biggest_kill'])) {
            $events[] = ['kind' => 'biggest_kill', 'at' => Carbon::parse($allTime['biggest_kill']['at']), 'character_id' => null,
                'corporation_id' => null, 'type_id' => (int) $allTime['biggest_kill']['type_id'], 'value' => (float) $allTime['biggest_kill']['value']];
        }
        foreach (['kills', 'pve_isk', 'mined_m3'] as $field) {
            if (!empty($allTime['best'][$field])) {
                $events[] = ['kind' => 'best_' . $field, 'at' => $allTime['best'][$field]['month'], 'character_id' => null,
                    'corporation_id' => null, 'value' => $allTime['best'][$field]['value']];
            }
        }

        usort($events, fn ($a, $b) => $a['at'] <=> $b['at']);

        $characterNames = app(NameResolutionService::class)->getCharacterNames(
            array_values(array_unique(array_filter(array_column($events, 'character_id'))))
        );
        $corpNames = $this->corporationNames(array_values(array_unique($otherCorps)));
        $typeNames = $this->typeNames(array_values(array_filter(array_map(fn ($e) => $e['type_id'] ?? null, $events))));

        return ['events' => $events, 'characters' => $characterNames, 'corporations' => $corpNames, 'types' => $typeNames];
    }

    /**
     * The corporation's own year, for the panel above a survey.
     */
    public function corpYear(int $corporationId, int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $rows = CorpMonth::where('corporation_id', $corporationId)
            ->where('month', '>=', $start->toDateString())
            ->where('month', '<', $start->copy()->addYear()->toDateString())
            ->orderBy('month')->get();

        $totals = ['kills' => 0, 'losses' => 0, 'isk_in' => 0.0, 'isk_out' => 0.0, 'pve_isk' => 0.0, 'mined_m3' => 0.0, 'mined_isk' => 0.0];
        $income = [];
        $spending = [];
        $people = 0;
        foreach ($rows as $row) {
            foreach ($totals as $field => $value) {
                $totals[$field] += $row->{$field};
            }
            $people = max($people, (int) $row->active_members);
            foreach ($row->details['income'] ?? [] as $type => $isk) {
                $income[$type] = ($income[$type] ?? 0) + $isk;
            }
            foreach ($row->details['spending'] ?? [] as $type => $isk) {
                $spending[$type] = ($spending[$type] ?? 0) + $isk;
            }
        }
        arsort($income);
        arsort($spending);

        return [
            'year'        => $year,
            'has_any'     => $rows->isNotEmpty(),
            'totals'      => $totals,
            'income'      => array_slice($income, 0, 5, true),
            'spending'    => array_slice($spending, 0, 5, true),
            'busiest_month_people' => $people,
            'computed_at' => $rows->max('computed_at') ? Carbon::parse($rows->max('computed_at'))->toDateTimeString() : null,
        ];
    }

    /** Years a corporation has figures for, newest first, always with this one. */
    public function corporationYears(int $corporationId): array
    {
        $years = CorpMonth::where('corporation_id', $corporationId)
            ->where('month', '>=', self::FIRST_CORP_YEAR . '-01-01')
            ->pluck('month')->map(fn ($m) => (int) $m->format('Y'))->all();
        $years[] = (int) Carbon::now()->format('Y');
        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }

    /**
     * The corporation's year month by month, beside another one when asked.
     *
     * Nothing says when SeAT began to see a corporation, so each kind counts
     * from the month after the first one it has anything in: that first month
     * is hardly ever whole.
     */
    public function corporationByMonth(int $corporationId, int $year, ?int $other): array
    {
        $rows = CorpMonth::where('corporation_id', $corporationId)->orderBy('month')->get();

        $since = [];
        foreach ([['kills', 'losses'], ['isk_in', 'isk_out'], ['pve_isk'], ['mined_m3'], ['active_members']] as $together) {
            $first = $rows->first(fn ($row) => array_filter(array_map(fn ($field) => $row->{$field}, $together)) !== []);
            foreach ($together as $field) {
                $since[$field] = $first === null ? null : Carbon::parse($first->month)->addDay();
            }
        }
        $fields = array_fill_keys(array_keys($since), 'sum');
        $fields['active_members'] = 'average';

        return YearAgainstYear::build($rows, $year, $other, $fields, $since, Carbon::now());
    }

    /** The other year to show beside one: the one asked for, else the one before it. Null for neither. */
    public static function otherYear(array $years, int $year, $asked): ?int
    {
        if ($asked === 'none') {
            return null;
        }
        $others = array_values(array_diff($years, [$year]));

        return in_array((int) $asked, $others, true) ? (int) $asked : (in_array($year - 1, $others, true) ? $year - 1 : ($others[0] ?? null));
    }

    public function message(int $corporationId): string
    {
        return (string) Setting::getValue(self::MESSAGE_PREFIX . $corporationId, '');
    }

    public function setMessage(int $corporationId, string $text): void
    {
        Setting::setValue(self::MESSAGE_PREFIX . $corporationId, $text, 'string', 'Message on the members\' page');
    }

    // ------------------------------------------------------------------
    // Names, from SeAT's own tables only: a member opening their page
    // never waits on ESI.
    // ------------------------------------------------------------------

    public function corporationNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $names = Schema::hasTable('corporation_infos')
            ? DB::table('corporation_infos')->whereIn('corporation_id', $ids)->pluck('name', 'corporation_id')->all()
            : [];
        $missing = array_values(array_diff($ids, array_keys($names)));
        if (!empty($missing) && Schema::hasTable('universe_names')) {
            $names += DB::table('universe_names')->whereIn('entity_id', $missing)->pluck('name', 'entity_id')->all();
        }

        return array_map('strval', $names);
    }

    public function typeNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids) || !Schema::hasTable('invTypes')) {
            return [];
        }

        return DB::table('invTypes')->whereIn('typeID', $ids)->pluck('typeName', 'typeID')->map(fn ($n) => (string) $n)->all();
    }

    public function systemNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids) || !Schema::hasTable('solar_systems')) {
            return [];
        }

        return DB::table('solar_systems')->whereIn('system_id', $ids)->pluck('name', 'system_id')->map(fn ($n) => (string) $n)->all();
    }

    /** Ship and system names a summary refers to. */
    public function names(array $summary): array
    {
        $types = [];
        $systems = array_merge(array_keys($summary['pve_systems'] ?? []), array_keys($summary['mining_systems'] ?? []));
        foreach (['biggest_kill', 'worst_loss'] as $key) {
            if (!empty($summary[$key])) {
                $types[] = $summary[$key]['type_id'];
                $systems[] = $summary[$key]['system_id'];
            }
        }

        return ['types' => $this->typeNames($types), 'systems' => $this->systemNames($systems)];
    }
}
