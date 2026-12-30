<?php

namespace HrManager\Services;

use HrManager\Models\Application;
use HrManager\Models\ApplicationHandler;
use Illuminate\Support\Collection;

/**
 * Who handles an application. Whoever joined first is its main handler, and
 * everybody after them a helper.
 *
 * That is read from the order they joined in and stored nowhere, so when the
 * main handler leaves, the next one in line takes over by itself. The order is
 * the id: joined_at has no default, and on databases with the old timestamp
 * rules such a column jumps to now whenever the row changes.
 */
class HandlerService
{
    /**
     * Applications this person is on.
     *
     * @param ?int[] $corporationIds the ones they may see, null = every one
     */
    public function handledBy(int $userId, ?array $corporationIds)
    {
        $query = Application::whereHas('handlers', fn ($q) => $q->where('user_id', $userId));

        return $corporationIds === null ? $query : $query->whereIn('corporation_id', $corporationIds);
    }

    /** Still to be decided, whoever has waited longest first. */
    public function open(int $userId, ?array $corporationIds): Collection
    {
        return $this->handledBy($userId, $corporationIds)->pending()
            ->with(['character', 'handlers.mainCharacter'])->orderBy('submitted_at')->orderBy('id')->get();
    }

    /** Decided or withdrawn, the latest first. */
    public function past(int $userId, ?array $corporationIds, int $limit): Collection
    {
        return $this->handledBy($userId, $corporationIds)->decided()
            ->with(['character', 'handlers.mainCharacter'])
            ->orderByRaw('COALESCE(decided_at, updated_at) DESC')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array{all: int, main: int} how many of the past ones there are, and how many of those were theirs */
    public function pastCounts(int $userId, ?array $corporationIds): array
    {
        $ids = $this->handledBy($userId, $corporationIds)->decided()->pluck('id')->all();

        return ['all' => count($ids), 'main' => count(array_keys($this->mainHandlers($ids), $userId, true))];
    }

    /**
     * @param  int[] $applicationIds
     * @return array<int, int> user id by application id, without the ones nobody is on
     */
    public function mainHandlers(array $applicationIds): array
    {
        $main = [];
        foreach (array_chunk($applicationIds, 1000) as $some) {
            $rows = ApplicationHandler::whereIn('application_id', $some)
                ->orderBy('id')->get(['application_id', 'user_id']);
            foreach ($rows as $row) {
                $main[(int) $row->application_id] ??= (int) $row->user_id;
            }
        }

        return $main;
    }
}
