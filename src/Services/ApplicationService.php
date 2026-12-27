<?php

namespace HrManager\Services;

use HrManager\Models\Application;
use HrManager\Models\ApplicationAnswer;
use HrManager\Models\ApplicationHandler;
use HrManager\Models\ApplicationStatusHistory;
use HrManager\Models\FormTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ApplicationService
{
    /**
     * Valid state transitions.
     */
    private const TRANSITIONS = [
        'applied'      => ['under_review', 'rejected', 'withdrawn'],
        'under_review' => ['interview', 'accepted', 'rejected', 'withdrawn'],
        'interview'    => ['accepted', 'rejected', 'withdrawn', 'under_review'],
        'accepted'     => [],
        'rejected'     => [],
        'withdrawn'    => [],
    ];

    /**
     * Statuses that require director permission.
     */
    private const REQUIRES_DIRECTOR = ['accepted', 'rejected'];

    /**
     * Event-bus schema version for hr.application.* events.
     */
    private const EVENT_SCHEMA_VERSION = 1;

    private NotificationService $notifications;

    public function __construct(NotificationService $notifications)
    {
        $this->notifications = $notifications;
    }

    /**
     * Submit a new application.
     */
    public function submitApplication(int $characterId, int $templateId, ?int $corporationId, array $answers, ?int $submitterUserId = null): Application
    {
        // Require an authenticated submitter — never default to 0
        $userId = $submitterUserId ?? auth()->user()?->id;
        if (!$userId) {
            throw new \RuntimeException('Cannot submit application without an authenticated user context.');
        }

        $application = DB::transaction(function () use ($characterId, $templateId, $corporationId, $answers, $userId) {
            $application = Application::create([
                'character_id'   => $characterId,
                'template_id'    => $templateId,
                'corporation_id' => $corporationId,
                'status'         => 'applied',
                'submitted_at'   => now(),
                // Unguessable public-tracking slug for /recruit/track/{token}.
                // 48 chars of base62 → ~286 bits of entropy, well past the
                // collision threshold for a unique-indexed column.
                'tracking_token' => Str::random(48),
            ]);

            // Get template questions for snapshotting (fail if template doesn't exist)
            $template = FormTemplate::with('questions')->findOrFail($templateId);

            foreach ($template->questions as $question) {
                ApplicationAnswer::create([
                    'application_id' => $application->id,
                    'question_id'    => $question->id,
                    'question_text'  => $question->question_text,
                    'answer_text'    => $answers[$question->id] ?? null,
                ]);
            }

            // Record initial status
            ApplicationStatusHistory::create([
                'application_id' => $application->id,
                'old_status'     => null,
                'new_status'     => 'applied',
                'changed_by'     => $userId,
                'comment'        => 'Application submitted.',
            ]);

            return $application;
        });

        // Side effects fire OUTSIDE the transaction — a failed notification or
        // event publish must not roll back the application row.
        $this->safelyNotify(fn() => $this->notifications->notifyApplicationSubmitted($application));
        $this->publishApplicationEvent('hr.application.submitted', $application, null, null);

        // Screen the WHOLE applying account against the blacklist + intel: a hit
        // notifies directors, records the discovered link on the history timeline,
        // and (opt-in) auto-flags the rest of the account. Best-effort — a
        // screening failure must never block the submit.
        try {
            app(\HrManager\Services\ApplicantScreeningService::class)->screen($application, (int) $userId);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] applicant screening on submit failed: ' . $e->getMessage());
        }

        // Mint a temporary `seat-connector.view` grant so the applicant can
        // reach the SeAT Connector identity page and link their Discord while
        // the application is open. No-ops when the feature is off or the
        // Connector isn't installed. Held until they join the corp (or the
        // application closes); see ApplicantConnectorAccessService.
        try {
            app(\HrManager\Services\ApplicantConnectorAccessService::class)
                ->grant($application, (int) $userId);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] connector access grant on submit failed: ' . $e->getMessage());
        }

        return $application;
    }

    /**
     * Update application status with validation.
     */
    public function updateStatus(Application $application, string $newStatus, int $userId, ?string $comment = null): bool
    {
        $oldStatus = null;

        $success = DB::transaction(function () use ($application, $newStatus, $userId, $comment, &$oldStatus) {
            // Lock the row to prevent concurrent status changes
            $locked = Application::lockForUpdate()->find($application->id);

            if (!$locked || !$this->canTransition($locked->status, $newStatus)) {
                return false;
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status'      => $newStatus,
                'reviewed_at' => $newStatus === 'under_review' ? now() : $locked->reviewed_at,
                'decided_at'  => in_array($newStatus, ['accepted', 'rejected']) ? now() : $locked->decided_at,
                'decided_by'  => in_array($newStatus, ['accepted', 'rejected']) ? $userId : $locked->decided_by,
            ]);

            ApplicationStatusHistory::create([
                'application_id' => $locked->id,
                'old_status'     => $oldStatus,
                'new_status'     => $newStatus,
                'changed_by'     => $userId,
                'comment'        => $comment,
            ]);

            // Auto-track this user as a handler. Idempotent via the
            // (application_id, user_id) unique constraint — re-changing
            // status doesn't double-row. firstOrCreate keeps joined_at
            // as the first time they touched it, role_label sticky.
            // Snapshot their main_character_id for portrait rendering.
            $mainCharId = optional(\Seat\Web\Models\User::find($userId))->main_character_id;
            ApplicationHandler::firstOrCreate(
                [
                    'application_id' => $locked->id,
                    'user_id'        => $userId,
                ],
                [
                    'character_id' => $mainCharId,
                    'joined_at'    => now(),
                ]
            );

            // Mutate the caller's $application reference so post-transaction
            // side effects see the new status without an extra DB round trip.
            $application->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($success && $oldStatus !== null) {
            $this->safelyNotify(fn() => $this->notifications->notifyStatusChange($application, $oldStatus, $newStatus, $userId, $comment));
            $this->safelyNotify(fn() => $this->notifications->notifyHandlerStatus($application, $oldStatus, $newStatus, $userId, $comment));
            $this->publishApplicationEvent($this->eventNameForStatus($newStatus), $application, $oldStatus, $comment);
            $this->revokeOnApplicationClose($application, $newStatus);
        }

        return (bool) $success;
    }

    /**
     * Undo the most recent status change as an accidental mistake. The erroneous
     * status_history row is VOIDED (kept internally, hidden from the applicant's
     * tracking timeline) and the application is restored to the status it held
     * before that change. Director-gated at the controller; a written reason is
     * required. Deliberately bypasses canTransition (a mistaken rejected ->
     * interview is not a normal transition) and creates NO new public history row
     * (the void IS the correction).
     *
     * NOTE: this reverses the STATUS and its applicant-facing visibility only. It
     * does NOT undo side effects that already fired on the voided transition (the
     * recruiter / Connector access revoked on a close, Discord onboarding on an
     * accept, the original webhook that already went out). The controller warns
     * on 'accepted'.
     *
     * @return array{voided:string, restored:string}|false false when there is
     *         nothing revertable (no rows, or only the initial 'applied' row,
     *         which has no prior state to restore to).
     */
    public function revertLastStatus(Application $application, int $userId, string $reason)
    {
        $result = DB::transaction(function () use ($application, $userId, $reason) {
            $locked = Application::lockForUpdate()->find($application->id);
            if (!$locked) {
                return false;
            }

            $last = ApplicationStatusHistory::where('application_id', $locked->id)
                ->whereNull('voided_at')
                ->orderByDesc('id')
                ->first();

            if (!$last || $last->old_status === null) {
                return false;
            }

            $voided   = (string) $last->new_status;
            $restored = (string) $last->old_status;

            $last->update([
                'voided_at'   => now(),
                'voided_by'   => $userId,
                'void_reason' => $reason,
            ]);

            $updates = ['status' => $restored];
            // Undo the decision stamp when reverting an accept / reject.
            if (in_array($voided, ['accepted', 'rejected'], true)) {
                $updates['decided_at'] = null;
                $updates['decided_by'] = null;
            }
            $locked->update($updates);

            $application->setRawAttributes($locked->getAttributes(), true);

            return ['voided' => $voided, 'restored' => $restored];
        });

        if ($result !== false) {
            $this->safelyNotify(fn() => $this->notifications->notifyStatusReverted(
                $application,
                $result['voided'],
                $result['restored'],
                $userId,
                $reason
            ));
            $this->safelyNotify(fn() => $this->notifications->notifyHandlerStatus(
                $application,
                $result['voided'],
                $result['restored'],
                $userId,
                $reason,
                undone: true
            ));
        }

        return $result;
    }

    /**
     * The transition a revert would undo (the last non-voided row that has a
     * prior state), or null when nothing is revertable. Lets the director view
     * show / label the Undo control and warn when it would undo an 'accepted'.
     */
    public function revertableLastTransition(Application $application): ?ApplicationStatusHistory
    {
        $last = ApplicationStatusHistory::where('application_id', $application->id)
            ->whereNull('voided_at')
            ->orderByDesc('id')
            ->first();

        return ($last && $last->old_status !== null) ? $last : null;
    }

    /**
     * Applicant-initiated withdrawal from the public tracking page (gated by
     * the `allow_withdrawal` setting in the controller). Mirrors the close-side
     * effects of a recruiter status change — notify, publish
     * hr.application.withdrawn, revoke recruiter + Connector grants — but
     * records the APPLICANT as the actor and never auto-adds a handler.
     *
     * Returns false when the application can't be withdrawn (wrong state) or
     * the applicant's SeAT account can't be resolved (changed_by is NOT NULL,
     * so an unattributable withdrawal is refused rather than mis-recorded).
     */
    public function applicantWithdraw(Application $application, ?string $reason = null): bool
    {
        // The applicant logged in to apply, so resolve their SeAT user_id from
        // the applying character for the history actor.
        $actorUserId = DB::table('refresh_tokens')
            ->where('character_id', $application->character_id)
            ->whereNull('deleted_at')
            ->value('user_id');
        if ($actorUserId === null) {
            return false;
        }
        $actorUserId = (int) $actorUserId;

        // Compose the status-history comment. The applicant's reason (when the
        // operator asks for one) rides in the comment field — directors see it
        // in the timeline; it is never echoed on the public tracking page.
        $reason  = $reason !== null ? trim($reason) : '';
        $reason  = $reason !== '' ? mb_substr($reason, 0, 1000) : '';
        $comment = $reason !== ''
            ? 'Withdrawn by the applicant. Reason: ' . $reason
            : 'Withdrawn by the applicant.';

        $oldStatus = null;
        $success = DB::transaction(function () use ($application, $actorUserId, $comment, &$oldStatus) {
            $locked = Application::lockForUpdate()->find($application->id);
            if (!$locked || !$this->canTransition($locked->status, 'withdrawn')) {
                return false;
            }

            $oldStatus = $locked->status;
            $locked->update(['status' => 'withdrawn']);

            ApplicationStatusHistory::create([
                'application_id' => $locked->id,
                'old_status'     => $oldStatus,
                'new_status'     => 'withdrawn',
                'changed_by'     => $actorUserId,
                'comment'        => $comment,
            ]);

            $application->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($success && $oldStatus !== null) {
            $this->safelyNotify(fn() => $this->notifications->notifyStatusChange($application, $oldStatus, 'withdrawn', $actorUserId, $comment));
            $this->safelyNotify(fn() => $this->notifications->notifyHandlerStatus($application, $oldStatus, 'withdrawn', null, $comment));
            $this->publishApplicationEvent('hr.application.withdrawn', $application, $oldStatus, $comment);
            $this->revokeOnApplicationClose($application, 'withdrawn');
        }

        return (bool) $success;
    }

    /**
     * Close-side cleanup shared by recruiter status changes and applicant
     * self-withdrawal:
     *  - On any close (accepted / rejected / withdrawn): pull every recruiter's
     *    temporary SeAT access to the applicant's character data. Each
     *    recruiter's attachment to the per-application role is detached
     *    individually; the role itself drops when zero recruiters remain. Other
     *    roles (Director, etc.) are unaffected.
     *  - On a close WITHOUT a join (rejected / withdrawn): pull the applicant's
     *    own temporary Connector-link grant. On 'accepted' it is KEPT — they
     *    still need to link before the in-game join, and DetectCorpJoinsCommand
     *    revokes it once they actually appear in the corp.
     */
    private function revokeOnApplicationClose(Application $application, string $newStatus): void
    {
        if (in_array($newStatus, ['accepted', 'rejected', 'withdrawn'], true)) {
            try {
                app(\HrManager\Services\ApplicantAccessService::class)
                    ->revokeAllForApplication((int) $application->id, 'application_' . $newStatus);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] access revoke on application close failed: ' . $e->getMessage());
            }
        }

        if (in_array($newStatus, ['rejected', 'withdrawn'], true)) {
            try {
                app(\HrManager\Services\ApplicantConnectorAccessService::class)
                    ->revokeForApplication((int) $application->id, 'application_' . $newStatus);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] connector access revoke on application close failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Assign a recruiter to an application.
     */
    public function assignRecruiter(Application $application, int $recruiterId): void
    {
        $application->update(['assigned_recruiter' => $recruiterId]);
    }

    /**
     * Check if a transition is valid.
     */
    public function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? []);
    }

    /**
     * Get available next statuses for current status.
     */
    public function getAvailableStatuses(string $currentStatus): array
    {
        return self::TRANSITIONS[$currentStatus] ?? [];
    }

    /**
     * Check if transitioning to this status requires director permission.
     */
    public function requiresDirector(string $newStatus): bool
    {
        return in_array($newStatus, self::REQUIRES_DIRECTOR);
    }

    /**
     * Whether a character has reached the configured limit of concurrent
     * pending applications. Respects the `max_pending` setting (default 1, so
     * the historical "one pending at a time" behaviour is unchanged unless an
     * operator raises it). Used as the apply-flow gate.
     */
    public function hasPendingApplication(int $characterId): bool
    {
        $max = max(1, (int) \HrManager\Models\Setting::getValue(
            'max_pending',
            config('hr-manager.applications.max_pending_per_character', 1)
        ));

        return Application::where('character_id', $characterId)
            ->pending()
            ->count() >= $max;
    }

    /**
     * Map a destination status to a published-event name.
     */
    private function eventNameForStatus(string $status): string
    {
        return match ($status) {
            'accepted'  => 'hr.application.accepted',
            'rejected'  => 'hr.application.rejected',
            'withdrawn' => 'hr.application.withdrawn',
            default     => 'hr.application.status_changed',
        };
    }

    /**
     * Publish an event to Manager Core's EventBus when MC is installed.
     * Never throws — publish failure does not affect the calling write path.
     */
    private function publishApplicationEvent(string $eventName, Application $application, ?string $oldStatus, ?string $comment): void
    {
        // Topics::publish is the canonical publish path (registry lookup +
        // required-field validation + idempotency-template composition +
        // payload sanitization). It internally no-ops when MC is absent, so
        // the class_exists guard below is belt-and-suspenders for standalone.
        if (!class_exists('\\ManagerCore\\Topics')) {
            return;
        }

        try {
            // Enrich the payload with current handler user_ids so EventBus
            // subscribers (SeAT Broadcast etc.) can target the right
            // recruiters with DMs / mentions instead of broadcasting to
            // the whole corp recruitment channel.
            $handlerUserIds = ApplicationHandler::where('application_id', $application->id)
                ->pluck('user_id')
                ->map(fn($id) => (int) $id)
                ->all();

            $payload = [
                'source_plugin'   => 'hr-manager',
                'schema_version'  => self::EVENT_SCHEMA_VERSION,
                'event_id'        => 'hr-evt-' . Str::uuid()->toString(),
                'application_id'  => $application->id,
                'character_id'    => $application->character_id,
                'corporation_id'  => $application->corporation_id,
                'template_id'     => $application->template_id,
                'status'          => $application->status,
                'old_status'      => $oldStatus,
                'submitted_at'    => optional($application->submitted_at)->toIso8601String(),
                'decided_at'      => optional($application->decided_at)->toIso8601String(),
                'decided_by'      => $application->decided_by,
                'comment'         => $comment,
                'handler_user_ids' => $handlerUserIds,
            ];

            // Publisher attribution + idempotency key are resolved from the
            // topic registry entry (publisher => hr-manager), so we pass only
            // the topic name and payload here.
            \ManagerCore\Topics::publish($eventName, $payload);
        } catch (\Throwable $e) {
            Log::warning("[HR Manager] Topics publish failed for {$eventName}: " . $e->getMessage());
        }
    }

    /**
     * Run a notification side effect. Swallow + log any throw so a webhook
     * outage cannot roll back a submitted application.
     */
    private function safelyNotify(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] Notification dispatch failed: ' . $e->getMessage());
        }
    }
}
