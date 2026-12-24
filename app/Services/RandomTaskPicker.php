<?php

namespace App\Services;

use App\Models\Task;
use Illuminate\Support\Collection;

class RandomTaskPicker
{
    /**
     * Tasks from the library in random order, the ones not in use yet first.
     * Once the library runs out, the least-used come round again rather than
     * leaving squares empty.
     *
     * @param  Collection<int, string|null>  $inUse  task ids already on the board
     * @return array<int, string>
     */
    public function pick(int $needed, Collection $inUse): array
    {
        if ($needed <= 0) {
            return [];
        }

        $library = Task::query()->pluck('id');

        if ($library->isEmpty()) {
            return [];
        }

        $used = $inUse->filter()->countBy();
        $picked = [];

        while (count($picked) < $needed) {
            $round = $library
                ->shuffle()
                ->sortBy(fn (string $id) => $used->get($id, 0))
                ->take($needed - count($picked));

            foreach ($round as $id) {
                $picked[] = $id;
                $used->put($id, $used->get($id, 0) + 1);
            }
        }

        return $picked;
    }

    /**
     * How many times each of these tasks is asked for unless a host says otherwise.
     *
     * @param  array<int, string>  $taskIds
     * @return Collection<string, int>
     */
    public function counts(array $taskIds): Collection
    {
        return Task::whereIn('id', $taskIds)->pluck('default_count', 'id');
    }

    /**
     * Tasks that are not in use yet, in random order, never repeating.
     * Fewer than asked for when the library runs out.
     *
     * @param  Collection<int, string|null>  $inUse
     * @return array<int, string>
     */
    public function pickUnused(int $needed, Collection $inUse): array
    {
        if ($needed <= 0) {
            return [];
        }

        return Task::query()
            ->whereNotIn('id', $inUse->filter()->unique()->values())
            ->inRandomOrder()
            ->limit($needed)
            ->pluck('id')
            ->all();
    }
}
