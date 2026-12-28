<?php

namespace HrManager\Services;

use HrManager\Models\Setting;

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

    public const SETTING_PREFIX = 'corp_figures_for_members_';

    public function level(int $corporationId): string
    {
        $level = Setting::getValue(self::SETTING_PREFIX . $corporationId, self::DEFAULT);

        return in_array($level, self::LEVELS, true) ? $level : self::DEFAULT;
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
