<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\AltRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Alt invites: a member asks for a character of theirs, HR sends the invite in
 * EVE and says so here, and the request closes itself when the character is in.
 */
class AltRequestService
{
    public const MAX_TEXT = 500;

    /** Each one can ping a Discord role, so a day has a limit. */
    public const A_DAY = 10;

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_alt_requests');
    }

    /** Recruiters send the invites, and everybody above them can. */
    public static function mayHandle($user): bool
    {
        if ($user === null) {
            return false;
        }
        foreach (['recruiter', 'personnel', 'director', 'admin'] as $permission) {
            if ($user->can('hr-manager.' . $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The caller has made sure somebody on the account is in the corporation.
     *
     * @return ?string lang key of what is wrong
     */
    public function ask(int $userId, int $corporationId, int $characterId, $note): ?string
    {
        $note = self::text($note);
        if (mb_strlen($note) > self::MAX_TEXT) {
            return 'too_long';
        }

        $request = null;
        $problem = DB::transaction(function () use ($userId, $corporationId, $characterId, $note, &$request) {
            // Two clicks on the button arrive together. The second waits here
            // and then finds the first one's request.
            $main = (int) DB::table('users')->where('id', $userId)->lockForUpdate()->value('main_character_id');

            $own = DB::table('refresh_tokens')->where('user_id', $userId)->where('character_id', $characterId)
                ->whereNull('deleted_at')->exists();
            if (!$own) {
                return 'not_yours';
            }
            if (($this->corporationsOf([$characterId])[$characterId] ?? null) === $corporationId) {
                return 'already_in';
            }
            $open = AltRequest::where('character_id', $characterId)->where('corporation_id', $corporationId)
                ->whereIn('status', AltRequest::OPEN)->exists();
            if ($open) {
                return 'already_asked';
            }
            $today = DB::table('hr_manager_alt_requests')->where('user_id', $userId)
                ->where('created_at', '>=', Carbon::now()->subDay()->format('Y-m-d H:i:s'))->count();
            if ($today >= self::A_DAY) {
                return 'too_many';
            }

            $request = AltRequest::create([
                'corporation_id'    => $corporationId,
                'user_id'           => $userId,
                'character_id'      => $characterId,
                'main_character_id' => $main > 0 ? $main : null,
                'note'              => $note === '' ? null : $note,
                'status'            => AltRequest::STATUS_NEW,
                'member_unread'     => false,
            ]);

            return null;
        });
        if ($request !== null) {
            $this->tellHr($request);
        }

        return $problem;
    }

    /** @return ?string lang key of what is wrong */
    public function withdraw(AltRequest $request): ?string
    {
        if (!$request->isOpen()) {
            return 'already_closed';
        }
        // Two clicks arrive together, and HR should hear of it once.
        $took = AltRequest::where('id', $request->id)->whereIn('status', AltRequest::OPEN)
            ->update(['status' => AltRequest::STATUS_WITHDRAWN, 'member_unread' => false]);
        if (!$took) {
            return 'already_closed';
        }
        $request->status = AltRequest::STATUS_WITHDRAWN;
        $this->tellHr($request, AltRequest::STATUS_WITHDRAWN);

        return null;
    }

    /**
     * HR sent the invite or said no. A no can still turn into an invite, an
     * invite stays one.
     *
     * @return ?string lang key of what is wrong
     */
    public function answer(AltRequest $request, int $handlerId, $status, $answer): ?string
    {
        $answer = self::text($answer);
        if (mb_strlen($answer) > self::MAX_TEXT) {
            return 'too_long';
        }
        if (!in_array($status, AltRequest::BY_HR, true)) {
            return 'need_status';
        }
        // Turning an old no into an invite would leave two open for one character.
        $newer = AltRequest::where('character_id', $request->character_id)->where('corporation_id', $request->corporation_id)
            ->where('id', '>', $request->id)->exists();

        $main = (int) (DB::table('users')->where('id', $handlerId)->value('main_character_id') ?? 0);
        $before = null;
        $problem = DB::transaction(function () use ($request, $newer, $status, $answer, $handlerId, $main, &$before) {
            // Two recruiters can have the same request open. The second one
            // waits here, and must neither take the invite over nor announce
            // it again.
            $now = DB::table('hr_manager_alt_requests')->where('id', $request->id)->lockForUpdate()->value('status');
            $before = $now;
            if ($now === AltRequest::STATUS_INVITED) {
                return 'already_invited';
            }
            if (!in_array($now, AltRequest::ANSWERABLE, true)) {
                return 'already_closed';
            }
            if ($newer) {
                return 'asked_again';
            }
            $request->update([
                'status'                  => $status,
                'answer'                  => $answer === '' ? null : $answer,
                'handled_by_user_id'      => $handlerId,
                'handled_by_character_id' => $main > 0 ? $main : null,
                'handled_at'              => Carbon::now(),
                'member_unread'           => true,
            ]);

            return null;
        });
        // Saying no again only changes the reason, which is for the member.
        if ($problem === null && $status !== $before) {
            $this->tellHr($request, $status);
        }
        if ($problem === null && $status === AltRequest::STATUS_INVITED) {
            try {
                app(AltJoinService::class)->invited($request);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] could not close the join of alt request ' . $request->id . ': ' . $e->getMessage());
            }
        }

        return $problem;
    }

    /**
     * Close every open request whose character has made it into the corp. Run
     * whenever requests are about to be shown or counted, so nobody has to
     * tick them off.
     */
    public function settleJoined(): int
    {
        $open = AltRequest::whereIn('status', AltRequest::OPEN)->get();
        if ($open->isEmpty()) {
            return 0;
        }
        $corps = $this->corporationsOf($open->map(fn ($r) => $r->character_id)->all());
        $in = $open->filter(fn ($r) => ($corps[$r->character_id] ?? null) === $r->corporation_id)
            ->map(fn ($r) => $r->id)->values()->all();
        if (empty($in)) {
            return 0;
        }

        return AltRequest::whereIn('id', $in)->update(['status' => AltRequest::STATUS_JOINED, 'member_unread' => false]);
    }

    /**
     * A member's newest request for each character.
     *
     * @return array<int, AltRequest> by character id
     */
    public function mine(int $userId, int $corporationId): array
    {
        $out = [];
        foreach (AltRequest::where('user_id', $userId)->where('corporation_id', $corporationId)->orderByDesc('id')->limit(100)->get() as $request) {
            $out[$request->character_id] ??= $request;
        }

        return $out;
    }

    /** The member has seen the answers. Leaves updated_at alone: nothing changed for HR. */
    public function markRead(int $userId, int $corporationId): void
    {
        DB::table('hr_manager_alt_requests')->where('user_id', $userId)->where('corporation_id', $corporationId)
            ->where('member_unread', true)->update(['member_unread' => false]);
    }

    /** @param array<int>|null $corporationIds null = every one */
    public function waiting(?array $corporationIds): int
    {
        if (!$this->available()) {
            return 0;
        }
        $this->settleJoined();
        $query = DB::table('hr_manager_alt_requests')->where('status', AltRequest::STATUS_NEW);
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }

        return $query->count();
    }

    /**
     * What HR wants to know before sending an invite.
     *
     * @return array<int, array{corporation_id: ?int, key_ok: bool, asker_in_corp: bool}> by request id
     */
    public function facts(iterable $requests): array
    {
        $rows = [];
        foreach ($requests as $request) {
            $rows[] = $request;
        }
        if (empty($rows)) {
            return [];
        }

        $tokens = DB::table('refresh_tokens')->whereIn('user_id', array_values(array_unique(array_map(fn ($r) => $r->user_id, $rows))))
            ->get(['user_id', 'character_id', 'deleted_at']);
        $characters = array_map(fn ($r) => $r->character_id, $rows);
        $accounts = [];
        $working = [];
        foreach ($tokens as $token) {
            $accounts[(int) $token->user_id][] = (int) $token->character_id;
            $characters[] = (int) $token->character_id;
            if ($token->deleted_at === null) {
                $working[(int) $token->user_id . ':' . (int) $token->character_id] = true;
            }
        }
        $corps = $this->corporationsOf($characters);

        $out = [];
        foreach ($rows as $r) {
            $there = array_filter($accounts[$r->user_id] ?? [], fn ($c) => ($corps[$c] ?? null) === $r->corporation_id);
            $out[$r->id] = [
                'corporation_id' => $corps[$r->character_id] ?? null,
                'key_ok'         => isset($working[$r->user_id . ':' . $r->character_id]),
                'asker_in_corp'  => !empty($there),
            ];
        }

        return $out;
    }

    /**
     * When the character of each joined request got into the corp.
     *
     * A request closes when HR Manager next looks, which can be long after the
     * join, so the time is EVE's own: from the character's corporation history,
     * or from the corp's member list while the history in SeAT is behind. With
     * neither, it is when the request closed, and that is not exact.
     *
     * @return array<int, array{at: Carbon, exact: bool}> by request id
     */
    public function joinedAt(iterable $requests): array
    {
        $joined = [];
        foreach ($requests as $request) {
            if ($request->status === AltRequest::STATUS_JOINED) {
                $joined[$request->id] = $request;
            }
        }
        if (empty($joined)) {
            return [];
        }

        $characters = array_values(array_unique(array_map(fn ($r) => $r->character_id, $joined)));
        $stints = (new CorpStintService())->forCharacters($characters);
        $listed = [];
        if (Schema::hasTable('corporation_member_trackings')) {
            foreach (DB::table('corporation_member_trackings')->whereIn('character_id', $characters)->get(['character_id', 'corporation_id', 'start_date']) as $row) {
                $listed[(int) $row->character_id . ':' . (int) $row->corporation_id] = $row->start_date;
            }
        }

        $out = [];
        foreach ($joined as $id => $r) {
            $closed = Carbon::parse($r->updated_at);
            // SeAT hears of a join an hour or so late, so somebody can ask for
            // a character that is in already. Anything older than a day is an
            // earlier time in the same corp.
            $earliest = Carbon::parse($r->created_at)->subDay();

            $history = null;
            foreach ($stints[$r->character_id] ?? [] as $stint) {
                if ($stint['start']->lte($closed)) {
                    $history = $stint['corporation_id'] === $r->corporation_id ? $stint['start'] : null;
                }
            }
            $list = $listed[$r->character_id . ':' . $r->corporation_id] ?? null;

            $out[$id] = ['at' => $closed, 'exact' => false];
            foreach ([$history, $list === null ? null : Carbon::parse($list)] as $at) {
                if ($at !== null && $at->gte($earliest) && $at->lte($closed)) {
                    $out[$id] = ['at' => $at, 'exact' => true];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<int> $characterIds
     * @return array<int, int> character id => corporation id
     */
    private function corporationsOf(array $characterIds): array
    {
        $characterIds = array_values(array_unique($characterIds));
        if (empty($characterIds) || !Schema::hasTable('character_affiliations')) {
            return [];
        }

        return array_map('intval', array_filter(
            DB::table('character_affiliations')->whereIn('character_id', $characterIds)->pluck('corporation_id', 'character_id')->all()
        ));
    }

    /**
     * A webhook that is down must not cost the member their request, or HR
     * their answer.
     *
     * @param string $status what the request has just become
     */
    private function tellHr(AltRequest $request, string $status = AltRequest::STATUS_NEW): void
    {
        $byHr = in_array($status, AltRequest::BY_HR, true);
        try {
            $names = app(NameResolutionService::class)->getCharacterNames(array_values(array_filter([
                $request->character_id, $request->main_character_id, $byHr ? $request->handled_by_character_id : null,
            ])));
            $main = $names[$request->main_character_id] ?? ('User #' . $request->user_id);
            $alt = $names[$request->character_id] ?? ('#' . $request->character_id);
            $handler = $byHr ? ($names[$request->handled_by_character_id] ?? ('User #' . $request->handled_by_user_id)) : '';
            $notifications = app(NotificationService::class);
            match ($status) {
                AltRequest::STATUS_INVITED   => $notifications->notifyAltInvited($request, $handler, $main, $alt),
                AltRequest::STATUS_DECLINED  => $notifications->notifyAltDeclined($request, $handler, $main, $alt),
                AltRequest::STATUS_WITHDRAWN => $notifications->notifyAltWithdrawn($request, $main, $alt),
                default                      => $notifications->notifyAltRequested($request, $main, $alt),
            };
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not announce alt request ' . $request->id . ': ' . $e->getMessage());
        }
    }

    private static function text($value): string
    {
        return is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
    }
}
