<?php

namespace HrManager\Services;

use HrManager\Models\Setting;
use Illuminate\Support\Facades\Log;

/**
 * How much of a corporation's own year its members get to see.
 *
 * Members meet those figures in one place, above a survey. Directors have the
 * Corp Year page, which this never touches. What a survey froze when it closed
 * is kept whole and cut down when it is shown, so changing the choice counts
 * for old surveys too.
 */
class CorpFiguresService
{
    public const NOTHING = 'none';

    /** Kills and losses, which zKillboard shows everybody anyway. */
    public const FIGHTS = 'fights';

    public const EVERYTHING = 'all';

    public const LEVELS = [self::NOTHING, self::FIGHTS, self::EVERYTHING];

    /** A corporation shows its ISK only once somebody has decided it should. */
    public const DEFAULT = self::FIGHTS;

    private const SETTING_PREFIX = 'corp_figures_for_members_';

    public function level(int $corporationId): string
    {
        $level = Setting::getValue(self::SETTING_PREFIX . $corporationId, self::DEFAULT);

        return in_array($level, self::LEVELS, true) ? $level : self::DEFAULT;
    }

    /**
     * Every corporation HR looks after, with what its members see.
     *
     * @return array<int, array{name: string, level: string}>
     */
    public function choices(): array
    {
        try {
            $ids = array_map('intval', app(MembershipChangeService::class)->monitoredCorporations());
            $names = app(MemberAreaService::class)->corporationNames($ids);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] corporations for the My Corp settings failed: ' . $e->getMessage());

            return [];
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['name' => $names[$id] ?? ('#' . $id), 'level' => $this->level($id)];
        }
        uasort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /** Keep what was picked, for corporations HR looks after and nothing else. */
    public function save(array $picked): void
    {
        foreach ($this->choices() as $corporationId => $now) {
            $level = $picked[$corporationId] ?? null;
            if ($level !== $now['level'] && in_array($level, self::LEVELS, true)) {
                Setting::setValue(self::SETTING_PREFIX . $corporationId, $level, 'string', 'What members see of the corporation\'s year');
            }
        }
    }

    /** The figures as this person may see them: whoever has Corp Year sees them all. */
    public function shownTo($user, int $corporationId, ?array $numbers): ?array
    {
        return self::seesAll($user) ? $numbers : self::cutTo($numbers, $this->level($corporationId));
    }

    public static function seesAll($user): bool
    {
        return $user !== null && ($user->can('hr-manager.director') || $user->can('hr-manager.admin'));
    }

    /**
     * Take out what a level does not show. Done here rather than in a view, so
     * a hidden figure never reaches a page. Pure.
     */
    public static function cutTo(?array $numbers, string $level): ?array
    {
        if ($numbers === null || $level === self::EVERYTHING) {
            return $numbers;
        }
        if ($level !== self::FIGHTS) {
            return null;
        }

        return [
            'year'        => $numbers['year'] ?? null,
            'has_any'     => $numbers['has_any'] ?? false,
            'totals'      => array_intersect_key($numbers['totals'] ?? [], ['kills' => true, 'losses' => true]),
            'computed_at' => $numbers['computed_at'] ?? null,
        ];
    }
}
