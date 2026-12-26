<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\AltRequest;
use HrManager\Models\Application;
use HrManager\Models\MembershipEvent;
use HrManager\Models\Setting;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * Who let an alt into the corporation.
 *
 * An invite asked for on My Corp and marked as sent has a name on it, and so
 * has an accepted application. An alt that joined any other way is fine to be
 * in, but nobody knows whose decision it was. Those wait on Alt Invites until
 * somebody puts it on record.
 */
class AltJoinService
{
    /** HR marked the invite as sent. */
    public const INVITED = 'invited';
    /** The character has an application of its own that somebody accepted. */
    public const ACCEPTED = 'accepted';
    /** The member asked, and nobody marked an invite as sent. */
    public const ASKED = 'asked';
    public const DECLINED = 'declined';
    public const WITHDRAWN = 'withdrawn';
    public const NOTHING = 'nothing';

    /** Somebody's name is on these. */
    public const SETTLED = [self::INVITED, self::ACCEPTED];

    public const MAX_NOTE = 400;

    /** How many explained ones the page looks back on. */
    private const LISTED = 30;

    private const SETTING_PREFIX = 'alt_requests_expected_';

    /** Whether alts of members are meant to come in through a request here. */
    public static function expected(int $corporationId): bool
    {
        return (bool) (int) Setting::getValue(self::SETTING_PREFIX . $corporationId, 1);
    }

    /** Keep what was picked, for the corporations given and nothing else. */
    public static function saveExpected(array $picked, array $corporationIds): void
    {
        foreach ($corporationIds as $corporationId) {
            if (isset($picked[$corporationId]) && is_scalar($picked[$corporationId]) && (bool) $picked[$corporationId] !== self::expected($corporationId)) {
                Setting::setValue(self::SETTING_PREFIX . $corporationId, (int) (bool) $picked[$corporationId], 'integer', 'Alts joining without a request are flagged');
            }
        }
    }

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_alt_requests') && Schema::hasTable('hr_manager_membership_events');
    }

    /**
     * What is on record about how this character got in. What let it in the
     * time before last does not count for this time.
     *
     * @return array{how: string, by_user_id: ?int, by_character_id: ?int, at: ?Carbon}
     */
    public function onRecord(int $corporationId, int $characterId): array
    {
        $left = MembershipEvent::where('corporation_id', $corporationId)->where('character_id', $characterId)
            ->where('change_type', MembershipEvent::CHANGE_LEFT)->orderByDesc('id')->first();
        $since = $left?->created_at;
        $counts = fn ($when) => $since === null || ($when !== null && Carbon::parse($when)->gt($since));

        $request = AltRequest::where('corporation_id', $corporationId)->where('character_id', $characterId)->orderByDesc('id')->first();
        if ($request !== null && !$counts($request->updated_at)) {
            $request = null;
        }
        $sent = $request !== null && $request->handled_by_user_id && in_array($request->status, [AltRequest::STATUS_INVITED, AltRequest::STATUS_JOINED], true);
        if ($sent) {
            return ['how' => self::INVITED, 'by_user_id' => $request->handled_by_user_id, 'by_character_id' => $request->handled_by_character_id, 'at' => $request->handled_at];
        }

        $application = Application::where('corporation_id', $corporationId)->where('character_id', $characterId)
            ->where('status', 'accepted')->orderByDesc('id')->first();
        if ($application !== null && $counts($application->decided_at)) {
            return ['how' => self::ACCEPTED, 'by_user_id' => $application->decided_by ? (int) $application->decided_by : null, 'by_character_id' => null, 'at' => $application->decided_at];
        }

        return match ($request?->status) {
            AltRequest::STATUS_DECLINED  => ['how' => self::DECLINED, 'by_user_id' => $request->handled_by_user_id, 'by_character_id' => $request->handled_by_character_id, 'at' => $request->handled_at],
            AltRequest::STATUS_WITHDRAWN => ['how' => self::WITHDRAWN, 'by_user_id' => null, 'by_character_id' => null, 'at' => $request->updated_at],
            null                         => ['how' => self::NOTHING, 'by_user_id' => null, 'by_character_id' => null, 'at' => null],
            default                      => ['how' => self::ASKED, 'by_user_id' => null, 'by_character_id' => null, 'at' => $request->created_at],
        };
    }

    /**
     * Alts nobody has explained yet, longest waiting first.
     *
     * @param array<int>|null $corporationIds null = every one
     */
    public function unexplained(?array $corporationIds)
    {
        $query = MembershipEvent::where('classification', MembershipEvent::CLASS_ALT_NO_REQUEST)->whereNull('reviewed_at');
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }

        return $query->orderBy('id');
    }

    /** @param array<int>|null $corporationIds null = every one */
    public function waiting(?array $corporationIds): int
    {
        return $this->available() ? $this->unexplained($corporationIds)->count() : 0;
    }

    /**
     * The last ones somebody did explain.
     *
     * @param array<int>|null $corporationIds null = every one
     */
    public function explained(?array $corporationIds)
    {
        $query = MembershipEvent::where('classification', MembershipEvent::CLASS_ALT_NO_REQUEST)->whereNotNull('reviewed_at');
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }

        return $query->orderByDesc('reviewed_at')->limit(self::LISTED)->get();
    }

    /**
     * Somebody marked the invite as sent after the alt was seen in the corp:
     * that is the answer the list was waiting for.
     */
    public function invited(AltRequest $request): void
    {
        if (!$this->available()) {
            return;
        }
        $event = MembershipEvent::where('classification', MembershipEvent::CLASS_ALT_NO_REQUEST)->whereNull('reviewed_at')
            ->where('corporation_id', $request->corporation_id)->where('character_id', $request->character_id)->orderByDesc('id')->first();
        if ($event !== null && $request->handled_by_user_id) {
            $this->explain($event, $request->handled_by_user_id, true, null);
        }
    }

    /**
     * Put on record who let an alt in: whoever is saying it, or what they know.
     *
     * @return ?string lang key of what is wrong
     */
    public function explain(MembershipEvent $event, int $userId, bool $mine, $note): ?string
    {
        $note = is_string($note) ? trim(str_replace("\r\n", "\n", $note)) : '';
        if (mb_strlen($note) > self::MAX_NOTE) {
            return 'too_long';
        }
        if (!$mine && $note === '') {
            return 'say_who';
        }
        $said = $mine ? 'I invited it.' . ($note === '' ? '' : ' ' . $note) : $note;

        // Two people can have the list open. The first answer is the one kept.
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $took = DB::table('hr_manager_membership_events')->where('id', $event->id)
            ->where('classification', MembershipEvent::CLASS_ALT_NO_REQUEST)->whereNull('reviewed_at')
            ->update(['reviewed_at' => $now, 'reviewed_by' => $userId, 'review_note' => $said, 'updated_at' => $now]);

        return $took ? null : 'already_said';
    }
}
