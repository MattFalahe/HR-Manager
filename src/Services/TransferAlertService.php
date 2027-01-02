<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\DonationFlag;
use HrManager\Models\WebhookConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use HrManager\Support\Schema;

/**
 * Tells the webhooks that asked for it about newly flagged ISK transfers.
 *
 * Runs after the nightly scan and reads what it wrote. A webhook hears only of
 * transfers made after it was switched on: the first scan reads years of
 * wallet history, and none of that is news.
 */
class TransferAlertService
{
    private const TOLD = 'hr_manager_transfer_alerts';

    public function __construct(
        private NotificationService $notifications,
        private AccountCharacterResolver $accounts
    ) {
    }

    /** @return int transfers announced */
    public function announce(): int
    {
        if (!Schema::hasTable(self::TOLD) || !Schema::hasTable('hr_manager_donation_flags')) {
            return 0;
        }

        $webhooks = $this->listening();
        if ($webhooks === []) {
            return 0;
        }

        $since = min(array_map(fn ($webhook) => Carbon::parse($webhook->hostile_transfer_since), $webhooks));
        $flags = $this->unannounced($since);
        if ($flags === []) {
            return 0;
        }

        $announced = 0;
        foreach ($this->byPerson($flags) as $theirs) {
            try {
                $announced += $this->tell($webhooks, $theirs);
            } catch (\Throwable $e) {
                Log::warning('[HR Manager] ISK transfer message failed: ' . $e->getMessage());
            }
        }

        return $announced;
    }

    /**
     * Whether flagged transfers reach anybody, for Diagnostics.
     *
     * @return array<int, array{label: string, status: string, message: string}>
     */
    public function diagnosticChecks(): array
    {
        $scan = app(DonationScanService::class);
        $label = 'ISK transfer flags';

        if (!Schema::hasTable(self::TOLD)) {
            return [['label' => $label, 'status' => 'warn', 'message' => 'Its tables are missing. Restart SeAT to run the migrations']];
        }
        $listening = count($this->listening());

        if (!$scan->isEnabled()) {
            return [$listening > 0
                ? ['label' => $label, 'status' => 'warn', 'message' => 'A webhook has the ISK transfer category on, but the flags themselves are off in Settings, Standings, so it never gets one']
                : ['label' => $label, 'status' => 'info', 'message' => 'Switched off in Settings, Standings']];
        }

        $says = $scan->scope() === DonationScanService::SCOPE_OUTSIDE
            ? 'Flags anybody outside the alliance and entities rated badly'
            : 'Flags entities rated badly';
        $says .= ', ' . count($scan->excluded()) . ' on the exclusion list. ';
        if ($listening === 0) {
            $told = 'No webhook has the category on, so they only show on the player page.';
        } elseif (!$this->notifications->hostileTransfersOn()) {
            $told = $listening . ' webhook(s) ask for them, but the message is switched off in Settings.';
        } else {
            $told = 'New ones go to ' . $listening . ' webhook(s).';
        }
        $checks = [['label' => $label, 'status' => 'ok', 'message' => $says . $told]];

        // Runs every night. Two days without it means nobody is looking.
        $last = DB::table('hr_manager_donation_scan_state')->max('scanned_at');
        $late = $last !== null && Carbon::parse($last)->lt(now()->subDays(2));
        $checks[] = [
            'label'   => 'ISK transfer scan',
            'status'  => $last === null ? 'info' : ($late ? 'warn' : 'ok'),
            'message' => $last === null
                ? 'Has not run yet. It runs every night, or by hand with hr-manager:scan-donations'
                : 'Last ran ' . Carbon::parse($last)->diffForHumans()
                    . ($late ? '. It should run every night: check that hr-manager:scan-donations is on SeAT\'s schedule' : ''),
        ];

        return $checks;
    }

    /** @return array<int, object> enabled webhooks with the category on */
    private function listening(): array
    {
        return WebhookConfiguration::where('is_enabled', true)
            ->where('notify_hostile_transfer', true)
            ->get()
            ->filter(fn ($webhook) => !empty($webhook->hostile_transfer_since))
            ->values()
            ->all();
    }

    /** @return array<int, object> */
    private function unannounced(Carbon $since): array
    {
        // An alt can be linked between the scan that flagged it and the message.
        $flags = $this->accounts->betweenDifferentPeople(DonationFlag::where('occurred_at', '>=', $since)->orderBy('occurred_at')->get());
        if ($flags === []) {
            return [];
        }

        $told = [];
        $rows = DB::table(self::TOLD)
            ->whereIn('character_id', array_values(array_unique(array_map(fn ($flag) => (int) $flag->character_id, $flags))))
            ->get(['character_id', 'journal_id']);
        foreach ($rows as $row) {
            $told[$row->character_id . '|' . $row->journal_id] = true;
        }

        return array_values(array_filter($flags, fn ($flag) => !isset($told[$flag->character_id . '|' . $flag->journal_id])));
    }

    /**
     * One message per person and corp, however many of their characters it was.
     *
     * @param  array<int, object> $flags
     * @return array<string, array<int, object>>
     */
    private function byPerson(array $flags): array
    {
        $accounts = $this->accounts->accountKeysFor(array_values(array_unique(array_map(fn ($flag) => (int) $flag->character_id, $flags))));

        $people = [];
        foreach ($flags as $flag) {
            $person = $accounts[(int) $flag->character_id] ?? 'char:' . $flag->character_id;
            $people[$flag->corporation_id . '|' . $person][] = $flag;
        }

        return $people;
    }

    /**
     * @param array<int, object> $webhooks
     * @param array<int, object> $flags one person's, in one corp
     */
    private function tell(array $webhooks, array $flags): int
    {
        $corporationId = (int) $flags[0]->corporation_id;
        $sent = [];
        $done = [];

        foreach ($webhooks as $webhook) {
            if ($webhook->corporation_id !== null && (int) $webhook->corporation_id !== $corporationId) {
                continue;
            }
            $since = Carbon::parse($webhook->hostile_transfer_since);
            $new = array_values(array_filter($flags, fn ($flag) => Carbon::parse($flag->occurred_at)->gte($since)));
            if ($new === []) {
                continue;
            }

            $took = $this->notifications->notifyHostileTransfers($webhook, $corporationId, $new);
            foreach ($new as $flag) {
                $key = $flag->character_id . '|' . $flag->journal_id;
                // Switched off in Settings counts as dealt with, or switching
                // it back on would send the whole backlog. A webhook that
                // failed does not, so the next night tries again.
                if ($took !== false) {
                    $done[$key] = $flag;
                }
                if ($took === true) {
                    $sent[$key] = true;
                }
            }
        }

        foreach ($done as $flag) {
            DB::table(self::TOLD)->insertOrIgnore([
                'character_id' => (int) $flag->character_id,
                'journal_id'   => (int) $flag->journal_id,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        return count($sent);
    }
}
