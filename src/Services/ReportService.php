<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Report;
use HrManager\Models\ReportMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Reports: a member tells HR something from My Corp and HR answers there.
 *
 * Two flags keep both sides from missing the other. awaiting_hr is up while the
 * member had the last word, member_unread while HR did something the member has
 * not opened yet.
 */
class ReportService
{
    public const MAX_SUBJECT = 150;
    public const MAX_BODY = 5000;
    public const MAX_REASON = 1000;

    /** Each one can ping a Discord role, so a day has a limit. */
    public const REPORTS_A_DAY = 10;
    public const MESSAGES_A_DAY = 30;

    /**
     * False between an update and the restart that migrates it. Without the
     * visibility column a note for HR could not be told from an answer.
     */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_reports') && Schema::hasTable('hr_manager_report_messages')
            && Schema::hasColumn('hr_manager_report_messages', 'visibility');
    }

    /**
     * Which kinds of report this person handles. Each kind has a permission of
     * its own and no other one gives it, Director included: an incident can be
     * about anybody.
     *
     * @return array<string>
     */
    public static function kindsFor($user): array
    {
        if ($user === null) {
            return [];
        }
        if ($user->can('hr-manager.admin')) {
            return Report::KINDS;
        }

        return array_values(array_filter([
            $user->can('hr-manager.issues') ? Report::KIND_ISSUE : null,
            $user->can('hr-manager.technical') ? Report::KIND_TECHNICAL : null,
            $user->can('hr-manager.incidents') ? Report::KIND_INCIDENT : null,
        ]));
    }

    /**
     * @param array<string, mixed> $in kind, subject, about, body
     * @return array{report: ?Report, errors: array<string, string>} errors by lang key
     */
    public function send(int $userId, int $corporationId, array $in): array
    {
        $kind = is_string($in['kind'] ?? null) ? $in['kind'] : '';
        $subject = self::oneLine($in['subject'] ?? '');
        // The form only hides this field when another kind is picked, so a name
        // typed for an incident would reach the people who handle that kind.
        $about = $kind === Report::KIND_INCIDENT ? self::oneLine($in['about'] ?? '') : '';
        $body = self::text($in['body'] ?? '');

        $errors = [];
        if (!in_array($kind, Report::KINDS, true)) {
            $errors['kind'] = 'need_kind';
        }
        if ($subject === '') {
            $errors['subject'] = 'need_subject';
        } elseif (mb_strlen($subject) > self::MAX_SUBJECT) {
            $errors['subject'] = 'too_long';
        }
        if (mb_strlen($about) > self::MAX_SUBJECT) {
            $errors['about'] = 'too_long';
        }
        $problem = self::bodyProblem($body);
        if ($problem !== null) {
            $errors['body'] = $problem;
        }
        if (empty($errors) && $this->sentToday('hr_manager_reports', $userId) >= self::REPORTS_A_DAY) {
            $errors['report'] = 'too_many';
        }
        if (!empty($errors)) {
            return ['report' => null, 'errors' => $errors];
        }

        $report = Report::create([
            'corporation_id' => $corporationId,
            'kind'           => $kind,
            'status'         => Report::STATUS_NEW,
            'user_id'        => $userId,
            'character_id'   => $this->mainOf($userId),
            'subject'        => $subject,
            'about'          => $about === '' ? null : $about,
            'body'           => $body,
            'awaiting_hr'    => true,
            'member_unread'  => false,
        ]);
        $this->tellHr($report, false);

        return ['report' => $report, 'errors' => []];
    }

    /** The member adds to their own report. @return ?string lang key of what is wrong */
    public function addFromMember(Report $report, $text): ?string
    {
        $body = self::text($text);
        $problem = self::bodyProblem($body);
        if ($problem !== null) {
            return $problem;
        }
        if ($report->isClosed()) {
            return 'closed_no_more';
        }
        if ($this->sentToday('hr_manager_report_messages', $report->user_id, ['from_hr' => false]) >= self::MESSAGES_A_DAY) {
            return 'too_many';
        }

        DB::transaction(function () use ($report, $body) {
            $this->say($report, $report->user_id, $body, false, ReportMessage::PUBLIC);
            $report->update(['awaiting_hr' => true]);
            $this->note($report, 'added', $report->user_id);
        });
        $this->tellHr($report, true);

        return null;
    }

    /**
     * HR writes on a report: to the member, to everybody who handles reports,
     * or only for themselves.
     *
     * @return ?string lang key of what is wrong
     */
    public function write(Report $report, int $handlerId, $text, $visibility): ?string
    {
        $body = self::text($text);
        $problem = self::bodyProblem($body);
        if ($problem !== null) {
            return $problem;
        }
        // Never a guess: the wrong one shows a note to the member.
        if (!in_array($visibility, ReportMessage::VISIBILITIES, true)) {
            return 'need_visibility';
        }

        DB::transaction(function () use ($report, $handlerId, $body, $visibility) {
            $this->say($report, $handlerId, $body, true, $visibility);

            // The member can see when a report last changed, and a note must
            // not give itself away there. One for its writer alone does not
            // show on the timeline either, which every handler reads.
            if ($visibility !== ReportMessage::PUBLIC) {
                if ($visibility === ReportMessage::TEAM) {
                    $this->note($report, 'noted', $handlerId);
                }

                return;
            }

            $report->update(['member_unread' => true, 'awaiting_hr' => false]);
            $this->note($report, 'answered', $handlerId);
            // An answer means somebody is on it, and is its own reason.
            if ($report->status === Report::STATUS_NEW) {
                $this->note($report, 'status', $handlerId, ['old' => Report::STATUS_NEW, 'new' => Report::STATUS_WORKING]);
                $report->update(['status' => Report::STATUS_WORKING]);
            }
        });
        if ($visibility === ReportMessage::PUBLIC) {
            $this->tellHandled($report, 'answered', $handlerId);
        }

        return null;
    }

    /**
     * HR moves a report on, or back. Always with a reason, which only the
     * people who handle reports see.
     *
     * @return ?string lang key of what is wrong
     */
    public function setStatus(Report $report, int $handlerId, $status, $why): ?string
    {
        $reason = self::text($why);
        if (!in_array($status, Report::STATUSES, true) || $status === $report->status) {
            return 'same_status';
        }
        if ($reason === '') {
            return 'need_reason';
        }
        if (mb_strlen($reason) > self::MAX_REASON) {
            return 'reason_too_long';
        }

        $wasClosed = $report->isClosed();
        DB::transaction(function () use ($report, $handlerId, $status, $reason) {
            $this->note($report, 'status', $handlerId, ['old' => $report->status, 'new' => $status, 'reason' => $reason]);
            $closes = $status === Report::STATUS_CLOSED;
            $report->update([
                'status'        => $status,
                'closed_at'     => $closes ? Carbon::now() : null,
                'member_unread' => true,
                'awaiting_hr'   => $closes ? false : $report->awaiting_hr,
            ]);
        });
        // Whoever read that it was closed has to hear that it no longer is.
        if ($status === Report::STATUS_CLOSED || $wasClosed) {
            $this->tellHandled($report, $wasClosed ? 'reopened' : 'closed', $handlerId);
        }

        return null;
    }

    /**
     * What happened to it, for the people who handle reports. The member never
     * gets this: it holds the reasons.
     */
    public function history(Report $report): array
    {
        $sent = [
            'event' => 'sent', 'at' => Carbon::parse($report->created_at), 'user_id' => $report->user_id,
            'character_id' => $report->character_id, 'old' => null, 'new' => null, 'reason' => null,
        ];

        return array_merge([$sent], app(TimelineService::class)->entries(TimelineService::REPORT, $report->id));
    }

    public function delete(Report $report): void
    {
        DB::transaction(function () use ($report) {
            app(TimelineService::class)->forget(TimelineService::REPORT, $report->id);
            DB::table('hr_manager_report_messages')->where('report_id', $report->id)->delete();
            DB::table('hr_manager_reports')->where('id', $report->id)->delete();
        });
    }

    /** A member's own reports in one corporation, newest first. */
    public function mine(int $userId, int $corporationId)
    {
        return Report::where('user_id', $userId)->where('corporation_id', $corporationId)
            ->orderByDesc('id')->limit(50)->get();
    }

    /** The member has opened it. Leaves updated_at alone: nothing changed for HR. */
    public function markRead(Report $report): void
    {
        if ($report->member_unread) {
            DB::table('hr_manager_reports')->where('id', $report->id)->update(['member_unread' => false]);
        }
    }

    /**
     * How many reports wait for HR, of the kinds and corporations given.
     *
     * @param array<string> $kinds
     * @param array<int>|null $corporationIds null = every one
     * @param ?int $handlerId whoever is asking: their own are for somebody else to answer
     */
    public function waiting(array $kinds, ?array $corporationIds, ?int $handlerId = null): int
    {
        if (empty($kinds) || !$this->available()) {
            return 0;
        }
        $query = DB::table('hr_manager_reports')->whereIn('kind', $kinds)->where('awaiting_hr', true);
        if ($corporationIds !== null) {
            $query->whereIn('corporation_id', $corporationIds);
        }
        if ($handlerId !== null) {
            $query->where('user_id', '!=', $handlerId);
        }

        return $query->count();
    }

    /** What the member may read, oldest first. */
    public function messagesForMember(Report $report)
    {
        return ReportMessage::where('report_id', $report->id)->where('visibility', ReportMessage::PUBLIC)->orderBy('id')->get();
    }

    /** What somebody handling it may read: all of it but other people's notes to themselves. */
    public function messagesForHandler(Report $report, int $handlerId)
    {
        return ReportMessage::where('report_id', $report->id)->orderBy('id')->get()
            ->filter(fn ($m) => in_array($m->visibility, [ReportMessage::PUBLIC, ReportMessage::TEAM], true)
                || ($m->visibility === ReportMessage::OWN && $m->user_id === $handlerId))
            ->values();
    }

    /**
     * Names for everybody on these reports or messages, by character.
     *
     * @return array<int, string>
     */
    public function names(iterable ...$lists): array
    {
        $ids = [];
        foreach ($lists as $list) {
            foreach ($list as $row) {
                $ids[] = (int) $row->character_id;
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));

        return empty($ids) ? [] : app(NameResolutionService::class)->getCharacterNames($ids);
    }

    /** One line on the report's timeline. */
    private function note(Report $report, string $event, int $userId, array $more = []): void
    {
        app(TimelineService::class)->record(TimelineService::REPORT, $report->id, $event, $userId, $more);
    }

    private function say(Report $report, int $userId, string $body, bool $fromHr, string $visibility): void
    {
        ReportMessage::create([
            'report_id'    => $report->id,
            'user_id'      => $userId,
            'character_id' => $this->mainOf($userId),
            'from_hr'      => $fromHr,
            'body'         => $body,
            'visibility'   => $visibility,
        ]);
        if ($visibility !== ReportMessage::PUBLIC) {
            return;
        }
        // The list is sorted by this, and a report already waiting for HR has
        // nothing else to change.
        DB::table('hr_manager_reports')->where('id', $report->id)
            ->update(['updated_at' => Carbon::now()->format('Y-m-d H:i:s')]);
    }

    /** A webhook that is down must not cost the member what they wrote. */
    private function tellHr(Report $report, bool $followUp): void
    {
        try {
            app(NotificationService::class)->notifyReport(
                $report,
                $report->isIncident() ? '' : ($this->names([$report])[$report->character_id] ?? ('User #' . $report->user_id)),
                $followUp
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not announce report ' . $report->id . ': ' . $e->getMessage());
        }
    }

    /** @param string $what answered, closed or reopened */
    private function tellHandled(Report $report, string $what, int $handlerId): void
    {
        try {
            $handler = $this->mainOf($handlerId);
            $names = $report->isIncident() ? [] : app(NameResolutionService::class)
                ->getCharacterNames(array_values(array_unique(array_filter([$report->character_id, $handler]))));
            app(NotificationService::class)->notifyReportHandled(
                $report,
                $what,
                $names[$handler] ?? ('User #' . $handlerId),
                $names[$report->character_id] ?? ('User #' . $report->user_id)
            );
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] could not announce that report ' . $report->id . ' was ' . $what . ': ' . $e->getMessage());
        }
    }

    private function sentToday(string $table, int $userId, array $and = []): int
    {
        $query = DB::table($table)->where('user_id', $userId)
            ->where('created_at', '>=', Carbon::now()->subDay()->format('Y-m-d H:i:s'));
        foreach ($and as $column => $value) {
            $query->where($column, $value);
        }

        return $query->count();
    }

    private function mainOf(int $userId): ?int
    {
        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);

        return $main > 0 ? $main : null;
    }

    private static function bodyProblem(string $body): ?string
    {
        if ($body === '') {
            return 'need_body';
        }

        return mb_strlen($body) > self::MAX_BODY ? 'too_long' : null;
    }

    private static function text($value): string
    {
        return is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
    }

    private static function oneLine($value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::text($value)));
    }
}
