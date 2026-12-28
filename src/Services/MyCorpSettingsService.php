<?php

namespace HrManager\Services;

use HrManager\Models\Setting;
use Illuminate\Support\Facades\Log;

/**
 * What each corporation picked under Settings, My Corp.
 *
 * Only the ones somebody set up are listed. HR looks after every corporation
 * SeAT has a member list for, a hundred of them on a server that hosts a few
 * alliances, and nearly all of those are fine with the defaults.
 */
class MyCorpSettingsService
{
    /** Having any of these is what makes a corporation set up. */
    private const PREFIXES = [CorpFiguresService::SETTING_PREFIX, VoteValueService::ALT_DAYS_SETTING, AltJoinService::SETTING_PREFIX];

    /**
     * The corporations set up, and those there are to add: first the ones HR
     * is used for, then the rest it has members for.
     *
     * @return array{listed: array<int, array{name: string, level: string, alt_days: int, alt_requests: bool}>, in_use: array<int, string>, others: array<int, string>}
     */
    public function page(): array
    {
        $listed = $this->listed();
        $lookedAfter = $this->corporations('monitoredCorporations');
        $inUse = array_intersect($lookedAfter, $this->corporations('corporationsInUse'));
        $names = app(MemberAreaService::class)->corporationNames(array_merge($listed, $lookedAfter));

        $rows = [];
        foreach ($this->named($listed, $names) as $id => $name) {
            $rows[$id] = ['name' => $name] + $this->choices($id);
        }

        return [
            'listed' => $rows,
            'in_use' => $this->named($inUse, $names),
            'others' => $this->named(array_diff($lookedAfter, $inUse), $names),
        ];
    }

    /**
     * What counts for a corporation now, picked or default.
     *
     * @return array{level: string, alt_days: int, alt_requests: bool}
     */
    public function choices(int $corporationId): array
    {
        return [
            'level'        => app(CorpFiguresService::class)->level($corporationId),
            'alt_days'     => VoteValueService::altDays($corporationId),
            'alt_requests' => AltJoinService::expected($corporationId),
        ];
    }

    /**
     * Keep what was picked, for corporations HR looks after or that are set up
     * already, and nothing else. Whatever is not one of the choices is left as
     * it was. A corporation somebody added is kept even with the defaults
     * picked, or it would be gone from the page again.
     *
     * @param array $levels   by corporation id, like the next two
     * @param array $added    corporation ids
     * @param array $removed  corporation ids that go back to the defaults
     */
    public function save(array $levels, array $altDays, array $requests, array $added = [], array $removed = []): void
    {
        $listed = $this->listed();
        $added = self::ids($added);
        $removed = array_diff(array_intersect($listed, self::ids($removed)), $added);
        foreach ($removed as $id) {
            Setting::whereIn('key', array_map(fn (string $prefix) => $prefix . $id, self::PREFIXES))->delete();
        }

        $allowed = array_diff(array_merge($this->corporations('monitoredCorporations'), $listed), $removed);
        $posted = array_merge($added, self::ids(array_keys($levels + $altDays + $requests)));
        foreach (array_unique(array_intersect($allowed, $posted)) as $id) {
            $now = $this->choices($id);
            $new = $now;
            if (in_array($levels[$id] ?? null, CorpFiguresService::LEVELS, true)) {
                $new['level'] = $levels[$id];
            }
            $days = $altDays[$id] ?? null;
            if (is_scalar($days) && ctype_digit((string) $days) && (int) $days <= VoteValueService::ALT_DAYS_TO) {
                $new['alt_days'] = (int) $days;
            }
            if (is_scalar($requests[$id] ?? null)) {
                $new['alt_requests'] = (bool) $requests[$id];
            }
            if ($new === $now && !in_array($id, $added, true)) {
                continue;
            }

            Setting::setValue(CorpFiguresService::SETTING_PREFIX . $id, $new['level'], 'string', 'What members see of the corporation\'s year');
            Setting::setValue(VoteValueService::ALT_DAYS_SETTING . $id, $new['alt_days'], 'integer', 'Days in the corporation before an alt adds to a vote');
            Setting::setValue(AltJoinService::SETTING_PREFIX . $id, (int) $new['alt_requests'], 'integer', 'Alts joining without a request are flagged');
        }
    }

    /** @return array<int> the corporations somebody set up */
    private function listed(): array
    {
        $ids = [];
        foreach (self::PREFIXES as $prefix) {
            foreach (Setting::where('key', 'like', $prefix . '%')->pluck('key') as $key) {
                $ids[] = substr((string) $key, strlen($prefix));
            }
        }

        return self::ids($ids);
    }

    private function corporations(string $which): array
    {
        try {
            return self::ids(app(MembershipChangeService::class)->{$which}());
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] corporations for the My Corp settings failed: ' . $e->getMessage());

            return [];
        }
    }

    /** @return array<int, string> names by id, in the order of the names */
    private function named(array $ids, array $names): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = $names[$id] ?? ('#' . $id);
        }
        uasort($out, 'strcasecmp');

        return $out;
    }

    /** @return array<int> */
    private static function ids(array $values): array
    {
        $values = array_filter($values, fn ($value) => is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0);

        return array_values(array_unique(array_map('intval', $values)));
    }
}
