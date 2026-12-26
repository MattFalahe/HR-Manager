<?php

namespace HrManager\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * The SeAT squads a corporation shows its members on My Corp.
 *
 * HR only keeps which ones and why. Applying and withdrawing post to SeAT's own
 * squad routes, so its rules, moderators and role changes stay the only ones.
 *
 * Manual squads only: SeAT fills the automatic ones by itself, and a hidden one
 * is hidden for a reason.
 */
class MemberSquadService
{
    public const MAX_NOTE = 500;

    private const TABLE = 'hr_manager_member_squads';

    public function available(): bool
    {
        foreach ([self::TABLE, 'squads', 'squad_member', 'squad_moderator', 'squad_applications'] as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /** Whether members have anything to see. A picked squad can be gone or automatic by now. */
    public function hasAny(int $corporationId): bool
    {
        if (!$this->available()) {
            return false;
        }
        $ids = array_keys($this->notes($corporationId));

        return !empty($ids) && DB::table('squads')->whereIn('id', $ids)->where('type', 'manual')->exists();
    }

    /**
     * The picked squads and where this account stands with each.
     *
     * state: in, applied, open (can apply), no (does not meet the squad's
     * rules) or unknown (SeAT could not say).
     *
     * @return array<int, array{id:int, name:string, about:string, logo:?string, state:string, applied_at:?Carbon, moderated:bool}>
     */
    public function forMember(int $userId, int $corporationId): array
    {
        if (!$this->available()) {
            return [];
        }
        $notes = $this->notes($corporationId);
        if (empty($notes)) {
            return [];
        }

        $squads = DB::table('squads')->whereIn('id', array_keys($notes))->where('type', 'manual')->orderBy('name')
            ->get(['id', 'name', 'description', 'logo']);
        $ids = $squads->map(fn ($s) => (int) $s->id)->all();
        $in = $this->squadIds(DB::table('squad_member')->where('user_id', $userId)->whereIn('squad_id', $ids));
        $moderated = $this->squadIds(DB::table('squad_moderator')->whereIn('squad_id', $ids));
        $applied = DB::table('squad_applications')->where('user_id', $userId)->whereIn('squad_id', $ids)
            ->pluck('created_at', 'squad_id')->all();

        $out = [];
        foreach ($squads as $squad) {
            $id = (int) $squad->id;
            if (in_array($id, $in, true)) {
                $state = 'in';
            } elseif (array_key_exists($id, $applied)) {
                $state = 'applied';
            } else {
                $state = match ($this->eligible($id, $userId)) {
                    true    => 'open',
                    false   => 'no',
                    default => 'unknown',
                };
            }
            $note = trim((string) $notes[$id]);

            $out[] = [
                'id'         => $id,
                'name'       => (string) $squad->name,
                'about'      => $note !== '' ? $note : self::plain((string) $squad->description),
                'logo'       => str_starts_with((string) $squad->logo, 'data:image/') ? (string) $squad->logo : null,
                'state'      => $state,
                'applied_at' => $state === 'applied' && $applied[$id] ? Carbon::parse($applied[$id]) : null,
                'moderated'  => in_array($id, $moderated, true),
            ];
        }

        return $out;
    }

    /**
     * Every squad a director can pick from, with what is picked now.
     *
     * @return array<int, array{id:int, name:string, picked:bool, note:string}>
     */
    public function choices(int $corporationId): array
    {
        if (!$this->available()) {
            return [];
        }
        $notes = $this->notes($corporationId);

        $out = [];
        foreach (DB::table('squads')->where('type', 'manual')->orderBy('name')->get(['id', 'name']) as $squad) {
            $id = (int) $squad->id;
            $out[] = ['id' => $id, 'name' => (string) $squad->name, 'picked' => array_key_exists($id, $notes), 'note' => (string) ($notes[$id] ?? '')];
        }

        return $out;
    }

    /**
     * Replace what a corporation shows with what the form says.
     *
     * @param array $input squad id => [show, note]
     * @return ?string lang key of what is wrong
     */
    public function save(int $corporationId, array $input): ?string
    {
        $wanted = [];
        foreach ($input as $id => $row) {
            if (!is_array($row) || empty($row['show'])) {
                continue;
            }
            $note = is_string($row['note'] ?? null) ? trim($row['note']) : '';
            if (mb_strlen($note) > self::MAX_NOTE) {
                return 'squad_note_long';
            }
            $wanted[(int) $id] = $note;
        }
        $real = empty($wanted) ? [] : DB::table('squads')->whereIn('id', array_keys($wanted))->where('type', 'manual')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($corporationId, $wanted, $real) {
            DB::table(self::TABLE)->where('corporation_id', $corporationId)->delete();
            $now = Carbon::now()->format('Y-m-d H:i:s');
            foreach ($real as $id) {
                DB::table(self::TABLE)->insert([
                    'corporation_id' => $corporationId,
                    'squad_id'       => $id,
                    'note'           => $wanted[$id] === '' ? null : $wanted[$id],
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
            }
        });

        return null;
    }

    /** How many picks members no longer see, because the squad is gone, automatic or hidden. */
    public function stale(): int
    {
        if (!$this->available()) {
            return 0;
        }
        $picked = $this->squadIds(DB::table(self::TABLE));
        if (empty($picked)) {
            return 0;
        }
        $live = DB::table('squads')->whereIn('id', $picked)->where('type', 'manual')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return count(array_diff($picked, $live));
    }

    /**
     * SeAT's own answer on whether the account may join. Null when it has none:
     * a filter saved by an older SeAT can throw, and one such squad must not
     * take the page down.
     */
    protected function eligible(int $squadId, int $userId): ?bool
    {
        try {
            $squad = \Seat\Web\Models\Squads\Squad::withoutGlobalScope(\Seat\Web\Http\Scopes\SquadScope::class)
                ->find($squadId, ['id', 'name', 'type', 'filters']);
            $user = \Seat\Web\Models\User::find($userId);

            return $squad && $user ? $squad->isUserEligible($user) : null;
        } catch (\Throwable $e) {
            Log::warning("[HR Manager] Could not check squad {$squadId} for My Corp: " . $e->getMessage());

            return null;
        }
    }

    /** @return array<int, ?string> squad id => explanation */
    private function notes(int $corporationId): array
    {
        return DB::table(self::TABLE)->where('corporation_id', $corporationId)->pluck('note', 'squad_id')->all();
    }

    /** @return array<int> */
    private function squadIds($query): array
    {
        return array_values(array_unique($query->pluck('squad_id')->map(fn ($id) => (int) $id)->all()));
    }

    /** SeAT keeps a squad's description as HTML. One line of it is enough here. */
    private static function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 200, '…', 'UTF-8');
    }
}
