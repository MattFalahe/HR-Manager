<?php

namespace HrManager\Services;

use Carbon\Carbon;
use HrManager\Models\Survey;
use HrManager\Models\TimelineEntry;
use Illuminate\Support\Facades\DB;
use HrManager\Support\Schema;

/**
 * The history shown on a survey and on a report.
 *
 * It never says who answered a survey: on an anonymous one that is exactly what
 * must not exist, and on a named one the results page has it.
 */
class TimelineService
{
    public const SURVEY = 'survey';
    public const REPORT = 'report';

    /** False between an update and the restart that migrates it. */
    public function available(): bool
    {
        return Schema::hasTable('hr_manager_timeline');
    }

    /**
     * @param ?int $userId null when nobody did it, such as a survey opening at its own date
     * @param array{old?: ?string, new?: ?string, reason?: ?string} $more
     */
    public function record(string $type, int $id, string $event, ?int $userId, array $more = []): void
    {
        if (!$this->available()) {
            return;
        }

        TimelineEntry::create([
            'subject_type' => $type,
            'subject_id'   => $id,
            'event'        => $event,
            'user_id'      => $userId,
            'character_id' => $userId === null ? null : $this->mainOf($userId),
            'old_value'    => $more['old'] ?? null,
            'new_value'    => $more['new'] ?? null,
            'reason'       => $more['reason'] ?? null,
        ]);
    }

    public function forget(string $type, int $id): void
    {
        if ($this->available()) {
            DB::table('hr_manager_timeline')->where('subject_type', $type)->where('subject_id', $id)->delete();
        }
    }

    /**
     * What happened, oldest first.
     *
     * @return array<int, array{event:string, at:Carbon, user_id:?int, character_id:?int, old:?string, new:?string, reason:?string}>
     */
    public function entries(string $type, int $id): array
    {
        if (!$this->available()) {
            return [];
        }

        $entries = [];
        foreach (TimelineEntry::where('subject_type', $type)->where('subject_id', $id)->orderBy('id')->get() as $row) {
            $entries[] = [
                'event'        => $row->event,
                'at'           => Carbon::parse($row->created_at),
                'user_id'      => $row->user_id,
                'character_id' => $row->character_id,
                'old'          => $row->old_value,
                'new'          => $row->new_value,
                'reason'       => $row->reason,
            ];
        }

        return $entries;
    }

    /**
     * A survey's history. One made before HR kept any still has the dates and
     * names on its own row, so those stand in for the entries it lacks.
     */
    public function forSurvey(Survey $survey): array
    {
        $entries = $this->entries(self::SURVEY, $survey->id);
        $have = array_flip(array_column($entries, 'event'));

        $own = [
            'created' => [$survey->created_at, $survey->created_by],
            'opened'  => [$survey->opened_notified_at, false],
            'closed'  => [$survey->closed_at, $survey->closed_by],
        ];
        foreach ($own as $event => [$at, $userId]) {
            if ($at === null || isset($have[$event]) || ($event === 'created' && isset($have['copied']))) {
                continue;
            }
            $entries[] = [
                // Nothing on the row says who opened it, which is not the same
                // as it having opened by itself.
                'event'        => $event . ($userId === false ? '_unknown' : ''),
                'at'           => Carbon::parse($at),
                'user_id'      => $userId ?: null,
                'character_id' => $userId ? $this->mainOf((int) $userId) : null,
                'old'          => null,
                'new'          => null,
                'reason'       => null,
            ];
        }
        usort($entries, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $entries;
    }

    /** @return array<int, string> names by character id */
    public function names(array $entries): array
    {
        $ids = array_values(array_unique(array_filter(array_column($entries, 'character_id'))));

        return empty($ids) ? [] : app(NameResolutionService::class)->getCharacterNames($ids);
    }

    private function mainOf(int $userId): ?int
    {
        $main = (int) (DB::table('users')->where('id', $userId)->value('main_character_id') ?? 0);

        return $main > 0 ? $main : null;
    }
}
