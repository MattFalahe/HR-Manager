<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Leave;
use HrManager\Models\PlayerStatus;
use HrManager\Support\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Leave of absence: a member asks for it from one day to another, HR says yes
 * or no, and it begins and ends by itself.
 *
 * What the rest of HR Manager goes by is still the player's status. This
 * service sets it on the first day and takes it back after the last one. A
 * purge always wins: while one is open the leave waits, and it carries on if
 * the purge is cancelled before the last day.
 */
class LeaveService
{
    public const MAX_TEXT = 500;

    /** The longest leave, and how far ahead one can begin. */
    public const MAX_DAYS = 365;

    /** Each one can ping a Discord role, so a day has a limit. */
    public const A_DAY = 5;

    /** How many days before the end My Corp reminds the member. */
    public const ENDS_SOON = 3;

    public const PERMISSION = 'hr-manager.leave';

    /** What the player's status says where a director's own reason would be. */
    private const ASKED_FOR = 'Asked for on My Corp';

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_leaves');
    }

    /** A permission of its own that no other one gives, Director included. */
    public static function mayHandle($user): bool
    {
        return $user !== null && ($user->can(self::PERMISSION) || $user->can('hr-manager.admin'));
    }

    /**
     * The caller has made sure somebody on the account is in the corporation.
     *
     * @return ?string lang key of what is wrong
     */
    public function ask(int $userId, int $corporationId, $from, $to, $reason): ?string
    {
        $from = self::day($from);
        $to = self::day($to);
        $reason = self::text($reason);
        if ($from === null || $to === null) {
            return 'need_dates';
        }
        if ($from->lt(Carbon::today())) {
            return 'from_past';
        }
        if ($to->lt($from)) {
            return 'to_before_from';
        }
        if ($from->gt(Carbon::today()->addDays(self::MAX_DAYS))) {
            return 'too_far';
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            return 'too_many_days';
        }
        if (mb_strlen($reason) > self::MAX_TEXT) {
            return 'too_long';
        }

        $leave = null;
        $problem = DB::transaction(function () use ($userId, $corporationId, $from, $to, $reason, &$leave) {
            // Two clicks on the button arrive together. The second waits here
            // and then finds the first one's request.
            $main = (int) DB::table('users')->where('id', $userId)->lockForUpdate()->value('main_character_id');

            if ($this->overlaps($userId, $corporationId, $from, $to)) {
                return 'overlaps';
            }
            $today = DB::table('hr_manager_leaves')->where('user_id', $userId)
                ->where('created_at', '>=', Carbon::now()->subDay()->format('Y-m-d H:i:s'))->count();
            if ($today >= self::A_DAY) {
                return 'too_many';
            }

            $leave = Leave::create([
                'corporation_id'    => $corporationId,
                'user_id'           => $userId,
                'main_character_id' => $main > 0 ? $main : null,
                'starts_on'         => $from->toDateString(),
                'ends_on'           => $to->toDateString(),
                'reason'            => $reason === '' ? null : $reason,
                'status'            => Leave::STATUS_NEW,
                'by_hr'             => false,
                'member_unread'     => false,
            ]);

            return null;
        });
        if ($leave !== null) {
            $this->tell($leave, 'leave_asked');
        }

        return $problem;
    }

    /**
     * The member's one button: takes back what has not begun, and says they are
     * back once it has.
     *
     * @return ?string lang key of what is wrong
     */
    public function end(Leave $leave): ?string
    {
        if (!$leave->isOpen()) {
            return 'already_closed';
        }
        $wasRunning = $leave->isRunning();
        $took = $wasRunning
            ? $this->close($leave, Leave::STATUS_OVER, Carbon::today(), $leave->user_id, 'back early')
            : $this->close($leave, Leave::STATUS_WITHDRAWN, null, $leave->user_id);
        if (!$took) {
            return 'already_closed';
        }
        $this->tell($leave, $wasRunning ? 'leave_back' : 'leave_withdrawn');

        return null;
    }

    /** @return ?string lang key of what is wrong */
    public function approve(Leave $leave, int $handlerId, $answer): ?string
    {
        $answer = self::text($answer);
        if ($problem = $this->notTheirs($leave, $handlerId, $answer)) {
            return $problem;
        }
        if (!in_array($leave->status, Leave::APPROVABLE, true)) {
            return 'already_closed';
        }
        if ($leave->isPast()) {
            return 'dates_passed';
        }
        $facts = $this->facts([$leave])[$leave->id];
        if (!$facts['in_corp']) {
            return 'left_corp';
        }
        // Cancelling a purge is a director's call, and a yes here would be one.
        if ($facts['purge']) {
            return 'purge_open';
        }
        if ($this->overlaps($leave->user_id, $leave->corporation_id, $leave->starts_on, $leave->ends_on, $leave->id)) {
            return 'overlaps_other';
        }

        // Two handlers can have the same request open. Only the first counts.
        if (!$this->turn($leave, Leave::STATUS_APPROVED, $this->handledBy($handlerId, $answer))) {
            return 'already_closed';
        }
        $this->tell($leave, 'leave_approved');
        if (!$leave->starts_on->isFuture()) {
            $this->begin($leave, 'leave_requested');
        }

        return null;
    }

    /** @return ?string lang key of what is wrong */
    public function decline(Leave $leave, int $handlerId, $answer): ?string
    {
        $answer = self::text($answer);
        if ($problem = $this->notTheirs($leave, $handlerId, $answer)) {
            return $problem;
        }
        if ($leave->status !== Leave::STATUS_NEW
            || !$this->turn($leave, Leave::STATUS_DECLINED, $this->handledBy($handlerId, $answer))) {
            return 'already_closed';
        }
        $this->tell($leave, 'leave_declined');

        return null;
    }

    /**
     * HR ends a leave that is running, or takes back one that has not begun.
     *
     * @return ?string lang key of what is wrong
     */
    public function stop(Leave $leave, int $handlerId, $answer): ?string
    {
        $answer = self::text($answer);
        if ($problem = $this->notTheirs($leave, $handlerId, $answer)) {
            return $problem;
        }
        if (!in_array($leave->status, [Leave::STATUS_APPROVED, Leave::STATUS_RUNNING], true)) {
            return 'already_closed';
        }
        $wasRunning = $leave->isRunning();
        $took = $this->close($leave, Leave::STATUS_STOPPED, $wasRunning ? Carbon::today() : null, $handlerId, 'ended by HR',
            $this->handledBy($handlerId, $answer));
        if (!$took) {
            return 'already_closed';
        }
        $this->tell($leave, $wasRunning ? 'leave_stopped' : 'leave_cancelled');

        return null;
    }

    /**
     * A director has put somebody on leave on the player page, or changed how
     * long it runs. Kept here as well, so it ends by itself like any other.
     */
    public function setByDirector(PlayerStatus $status, int $directorId): void
    {
        if (!$this->available()) {
            return;
        }
        $userId = (int) $status->user_id;
        $corporationId = (int) $status->corporation_id;
        $today = Carbon::today();
        $handled = $this->handledBy($directorId, '');
        unset($handled['answer'], $handled['member_unread']);
        $dates = ['ends_on' => $status->loa_until?->toDateString()];

        // The director's dates are the ones that count now.
        foreach ($this->openOf($userId, $corporationId) as $leave) {
            if ($leave->status === Leave::STATUS_APPROVED && ($status->loa_until === null || !$leave->starts_on->gt($status->loa_until))) {
                $this->turn($leave, Leave::STATUS_STOPPED, $handled);
            }
        }
        $running = $this->openOf($userId, $corporationId)->first(fn ($l) => $l->isRunning());
        if ($running !== null) {
            $running->update($dates + $handled);

            return;
        }
        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);
        Leave::create($dates + $handled + [
            'corporation_id'    => $corporationId,
            'user_id'           => $userId,
            'main_character_id' => $main > 0 ? $main : null,
            'starts_on'         => $today->toDateString(),
            'status'            => Leave::STATUS_RUNNING,
            'by_hr'             => true,
            'started_at'        => Carbon::now(),
            'member_unread'     => false,
        ]);
    }

    /** A director has cleared the leave on the player page, and said so in the channels for that. */
    public function clearedByDirector(int $userId, int $corporationId, int $directorId): void
    {
        if (!$this->available()) {
            return;
        }
        $running = $this->openOf($userId, $corporationId)->first(fn ($l) => $l->isRunning());
        if ($running !== null && $this->turn($running, Leave::STATUS_STOPPED, ['back_on' => Carbon::today()->toDateString()] + $this->handledBy($directorId, ''))) {
            $this->tell($running, 'leave_stopped', 'status_cleared');
        }
    }

    /** The purge that stood in the way has been cancelled, so nobody waits for the next run. */
    public function carryOnAfterPurge(int $userId, int $corporationId): void
    {
        if (!$this->available()) {
            return;
        }
        foreach ($this->openOf($userId, $corporationId) as $leave) {
            if ($leave->isRunning() && !$leave->isPast()) {
                $this->carryOn($leave);
            }
        }
    }

    /**
     * Begin what is due and end what is over.
     *
     * @return array{started:int, over:int, lapsed:int}
     */
    public function tick(): array
    {
        $done = ['started' => 0, 'over' => 0, 'lapsed' => 0];
        if (!$this->available()) {
            return $done;
        }

        // Ending first: somebody can have the next leave start the day after.
        foreach (Leave::whereIn('status', Leave::OPEN)->get() as $leave) {
            try {
                $what = $this->endIfDue($leave);
                if ($what !== null) {
                    $done[$what]++;
                }
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] could not end leave ' . $leave->id . ': ' . $e->getMessage());
            }
        }
        foreach (Leave::whereIn('status', [Leave::STATUS_APPROVED, Leave::STATUS_RUNNING])->get() as $leave) {
            if ($leave->starts_on->isFuture()) {
                continue;
            }
            try {
                if ($leave->status === Leave::STATUS_APPROVED) {
                    $done['started'] += $this->begin($leave) ? 1 : 0;
                } else {
                    $this->carryOn($leave);
                }
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] could not begin leave ' . $leave->id . ': ' . $e->getMessage());
            }
        }

        return $done;
    }

    /** @return ?string which of tick()'s counts it belongs to */
    private function endIfDue(Leave $leave): ?string
    {
        if ($leave->isRunning() && $this->leftCorp($leave)) {
            return $this->close($leave, Leave::STATUS_OVER, Carbon::today(), null, 'left the corp') ? 'over' : null;
        }
        if (!$leave->isPast()) {
            return null;
        }
        if ($leave->status === Leave::STATUS_NEW) {
            if (!$this->turn($leave, Leave::STATUS_LAPSED, ['member_unread' => true])) {
                return null;
            }
            $this->tell($leave, 'leave_lapsed');

            return 'lapsed';
        }
        if ($leave->status === Leave::STATUS_APPROVED) {
            // A purge stood in its way on every one of its days.
            $this->turn($leave, Leave::STATUS_STOPPED, ['member_unread' => true]);

            return null;
        }
        if (!$this->close($leave, Leave::STATUS_OVER, $leave->ends_on->copy()->addDay(), null, 'the last day has passed')) {
            return null;
        }
        // Nobody is back if the next leave begins where this one ends.
        $goesOn = $this->openOf($leave->user_id, $leave->corporation_id)
            ->contains(fn ($l) => $l->status === Leave::STATUS_APPROVED && !$l->starts_on->isFuture());
        if (!$goesOn) {
            $this->tell($leave, 'leave_over');
        }

        return 'over';
    }

    /**
     * The first day has come: the player's status says so from now on.
     *
     * @param ?string $told a type of message whose webhooks need no other one about this
     */
    private function begin(Leave $leave, ?string $told = null): bool
    {
        if ($this->statusOf($leave)?->status === PlayerStatus::STATUS_MARKED_FOR_PURGE || $this->leftCorp($leave)) {
            return false;
        }
        if (!$this->turn($leave, Leave::STATUS_RUNNING, ['started_at' => Carbon::now()])) {
            return false;
        }
        $this->putOnLeave($leave);
        // Named after whoever approved it, also when the first day came later.
        $this->history('hr.player.loa_marked', $leave, self::ASKED_FOR, $leave->handled_by_user_id);
        $this->tell($leave, 'leave_started', $told);

        return true;
    }

    /** A purge that was cancelled left the status at normal while the leave still runs. */
    private function carryOn(Leave $leave): void
    {
        $status = $this->statusOf($leave);
        if ($status !== null && $status->status === PlayerStatus::STATUS_ACTIVE && !$this->leftCorp($leave)) {
            $this->putOnLeave($leave);
            $this->history('hr.player.loa_marked', $leave, 'Still on leave after the purge was cancelled', null);
        }
    }

    private function putOnLeave(Leave $leave): void
    {
        PlayerStatus::updateOrCreate(
            ['user_id' => $leave->user_id, 'corporation_id' => $leave->corporation_id],
            [
                'status'              => PlayerStatus::STATUS_LOA,
                'loa_until'           => $leave->ends_on?->toDateString(),
                'purge_scheduled_for' => null,
                'reason'              => $leave->by_hr ? null : self::ASKED_FOR,
                'status_set_by'       => $leave->handled_by_user_id,
                'status_set_at'       => Carbon::now(),
            ]
        );
    }

    /**
     * End a leave, and the status with it if it had begun.
     *
     * @param array<string, mixed> $more columns to write along with it
     */
    private function close(Leave $leave, string $status, ?Carbon $back, ?int $actorId, string $how = '', array $more = []): bool
    {
        $wasRunning = $leave->isRunning();
        if (!$this->turn($leave, $status, ['back_on' => $back?->toDateString()] + $more + ['member_unread' => false])) {
            return false;
        }
        if (!$wasRunning) {
            return true;
        }

        $player = $this->statusOf($leave);
        // A purge, or dates somebody has set since, are not this leave's to clear.
        if ($player !== null && $player->status === PlayerStatus::STATUS_LOA
            && $player->loa_until?->toDateString() === $leave->ends_on?->toDateString()) {
            $player->update([
                'status'        => PlayerStatus::STATUS_ACTIVE,
                'loa_until'     => null,
                'reason'        => null,
                'status_set_by' => $actorId ?? 0,
                'status_set_at' => Carbon::now(),
            ]);
        }
        $this->history('hr.player.loa_ended', $leave, $how, $actorId);

        return true;
    }

    /**
     * Change the status, unless somebody else was quicker.
     *
     * @param array<string, mixed> $more
     */
    private function turn(Leave $leave, string $status, array $more = []): bool
    {
        if (!Leave::where('id', $leave->id)->where('status', $leave->status)->update(['status' => $status] + $more)) {
            return false;
        }
        foreach (['status' => $status] + $more as $column => $value) {
            $leave->$column = $value;
        }

        return true;
    }

    private function notTheirs(Leave $leave, int $handlerId, string $answer): ?string
    {
        if ($leave->user_id === $handlerId) {
            return 'own';
        }

        return mb_strlen($answer) > self::MAX_TEXT ? 'too_long' : null;
    }

    /** @return array<string, mixed> */
    private function handledBy(int $handlerId, string $answer): array
    {
        $main = (int) (DB::table('users')->where('id', $handlerId)->value('main_character_id') ?? 0);

        return [
            'answer'                  => $answer === '' ? null : $answer,
            'handled_by_user_id'      => $handlerId,
            'handled_by_character_id' => $main > 0 ? $main : null,
            'handled_at'              => Carbon::now(),
            'member_unread'           => true,
        ];
    }

    /** Whether an open leave of the account has a day in common with these. */
    private function overlaps(int $userId, int $corporationId, Carbon $from, Carbon $to, ?int $except = null): bool
    {
        return $this->openOf($userId, $corporationId)->contains(fn ($l) => $l->id !== $except
            && !$l->starts_on->gt($to)
            && ($l->ends_on === null || !$l->ends_on->lt($from)));
    }

    /** @return Collection<int, Leave> */
    private function openOf(int $userId, int $corporationId): Collection
    {
        return Leave::where('user_id', $userId)->where('corporation_id', $corporationId)->whereIn('status', Leave::OPEN)->get();
    }

    private function statusOf(Leave $leave): ?PlayerStatus
    {
        return PlayerStatus::where('user_id', $leave->user_id)->where('corporation_id', $leave->corporation_id)->first();
    }

    /** Only once HR has seen them go: a member list that failed to load is not a departure. */
    private function leftCorp(Leave $leave): bool
    {
        $presence = app(CorpPresenceService::class);

        return $presence->hasLeft($leave->user_id, $leave->corporation_id)
            && !$presence->isInCorp($leave->user_id, $leave->corporation_id);
    }

    /**
     * The first day the account was expected again after its latest leave, which
     * is when inactivity starts to count.
     */
    public function backSince(int $userId, int $corporationId): ?Carbon
    {
        if (!$this->available()) {
            return null;
        }
        $latest = DB::table('hr_manager_leaves')->where('user_id', $userId)->where('corporation_id', $corporationId)
            ->max('back_on');

        return $latest === null ? null : Carbon::parse($latest);
    }

    /** @return Collection<int, Leave> a member's own, the newest first */
    public function mine(int $userId, int $corporationId): Collection
    {
        return Leave::where('user_id', $userId)->where('corporation_id', $corporationId)->orderByDesc('id')->limit(20)->get();
    }

    /** The next one that is approved and has not begun, for the player page. */
    public function upcoming(int $userId, int $corporationId): ?Leave
    {
        return $this->available()
            ? $this->openOf($userId, $corporationId)->filter(fn ($l) => $l->status === Leave::STATUS_APPROVED)->sortBy(fn ($l) => $l->starts_on)->first()
            : null;
    }

    /** The member has seen the answers. Leaves updated_at alone: nothing changed for HR. */
    public function markRead(int $userId, int $corporationId): void
    {
        DB::table('hr_manager_leaves')->where('user_id', $userId)->where('corporation_id', $corporationId)
            ->where('member_unread', true)->update(['member_unread' => false]);
    }

    /**
     * How many wait for this person to say yes or no.
     *
     * @param array<int>|null $corporationIds null = every one
     */
    public function toDecide($user, ?array $corporationIds): int
    {
        if (!self::mayHandle($user) || !$this->available()) {
            return 0;
        }
        $query = DB::table('hr_manager_leaves')->where('status', Leave::STATUS_NEW)->where('user_id', '!=', (int) $user->id);
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }

        return $query->count();
    }

    /**
     * What HR should know before answering, and what can hold a leave up.
     *
     * @param iterable<Leave> $leaves
     * @return array<int, array{in_corp: bool, purge: bool}> by leave id
     */
    public function facts(iterable $leaves): array
    {
        $rows = [];
        foreach ($leaves as $leave) {
            $rows[] = $leave;
        }
        if (empty($rows)) {
            return [];
        }
        $users = array_values(array_unique(array_map(fn ($l) => $l->user_id, $rows)));

        $characters = [];
        foreach (DB::table('refresh_tokens')->whereIn('user_id', $users)->get(['user_id', 'character_id']) as $token) {
            $characters[(int) $token->character_id] = (int) $token->user_id;
        }
        $there = [];
        if (!empty($characters) && Schema::hasTable('character_affiliations')) {
            foreach (DB::table('character_affiliations')->whereIn('character_id', array_keys($characters))->pluck('corporation_id', 'character_id')->all() as $character => $corporation) {
                $there[$characters[(int) $character] . ':' . (int) $corporation] = true;
            }
        }
        $purges = [];
        foreach (PlayerStatus::whereIn('user_id', $users)->where('status', PlayerStatus::STATUS_MARKED_FOR_PURGE)->get() as $status) {
            $purges[(int) $status->user_id . ':' . (int) $status->corporation_id] = true;
        }

        $out = [];
        foreach ($rows as $leave) {
            $key = $leave->user_id . ':' . $leave->corporation_id;
            $out[$leave->id] = ['in_corp' => isset($there[$key]), 'purge' => isset($purges[$key])];
        }

        return $out;
    }

    private function history(string $event, Leave $leave, string $reason, ?int $actorId): void
    {
        try {
            app(HistoryEventService::class)->record($event, [
                'leave_id'  => $leave->id,
                'loa_until' => $leave->ends_on?->toDateString(),
                'reason'    => $reason,
                'by_itself' => $actorId === null,
            ], [
                'user_id'        => $leave->user_id,
                'corporation_id' => $leave->corporation_id,
                'actor_user_id'  => $actorId,
                'occurred_at'    => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] history for leave ' . $leave->id . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * A webhook that is down must not cost the member their leave.
     *
     * @param ?string $told a type of message whose webhooks need no other one about this
     */
    private function tell(Leave $leave, string $event, ?string $told = null): void
    {
        try {
            $names = app(NameResolutionService::class)->getCharacterNames(array_values(array_filter([
                $leave->main_character_id, $leave->handled_by_character_id,
            ])));
            app(NotificationService::class)->notifyLeave(
                $leave,
                $event,
                $names[$leave->main_character_id] ?? ('User #' . $leave->user_id),
                $names[$leave->handled_by_character_id] ?? ('User #' . $leave->handled_by_user_id),
                $told
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not announce leave ' . $leave->id . ': ' . $e->getMessage());
        }
    }

    /** A day as a date field sends it, or null for anything else. */
    private static function day($value): ?Carbon
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $value);
    }

    private static function text($value): string
    {
        return is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
    }
}
