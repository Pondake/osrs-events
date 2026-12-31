<?php

namespace App\Services;

use App\Models\BattleSquare;
use App\Models\BingoSquare;
use App\Models\EventBlueprint;
use App\Models\Task;
use App\Models\Tile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Tasks that ask for the same thing, and making one out of two. */
class TaskMerger
{
    /**
     * Groups of tasks that carry the same name, or link the page the other is
     * named after: "Vorkath", "Kill Vorkath" and "kill the vorkath".
     *
     * Only words for a kill are looked past. "Catch lobsters" is fishing them
     * and "Lobster" is getting one as a drop, so those two are not the same.
     *
     * @return Collection<int, Collection<int, Task>>
     */
    public function duplicates(): Collection
    {
        $groups = [];

        foreach (Task::orderBy('title')->get() as $task) {
            $keys = array_filter([
                self::key($task->title),
                $task->wiki_page_id === null ? '' : self::key((string) $task->wikiPageName()),
            ]);
            $group = collect([$task]);

            foreach ($groups as $i => $other) {
                if (array_intersect($keys, $other['keys']) !== []) {
                    $keys = [...$keys, ...$other['keys']];
                    $group = $other['tasks']->concat($group);
                    unset($groups[$i]);
                }
            }

            $groups[] = ['keys' => $keys, 'tasks' => $group];
        }

        return collect($groups)->pluck('tasks')->filter(fn (Collection $tasks) => $tasks->count() > 1)->values();
    }

    /** Everything that uses `$from` uses `$into` afterwards; tiles keep the text they had. */
    public function merge(Task $from, Task $into): void
    {
        DB::transaction(function () use ($from, $into) {
            foreach ([Tile::class, BingoSquare::class, BattleSquare::class] as $model) {
                $model::where('task_id', $from->id)
                    ->where(fn ($q) => $q->whereNull('title_override')->orWhere('title_override', ''))
                    ->update(['title_override' => $from->title]);
                $model::where('task_id', $from->id)->update(['task_id' => $into->id]);
            }

            foreach (EventBlueprint::where('layout', 'like', "%{$from->id}%")->get() as $blueprint) {
                $blueprint->update(['layout' => array_map(
                    fn (array $entry) => ($entry['task_id'] ?? null) === $from->id ? [...$entry, 'task_id' => $into->id] : $entry,
                    $blueprint->layout,
                )]);
            }

            $wiki = $from->only(['wiki_page_id', 'wiki_url', 'wiki_kind', 'wiki_synced_at']);
            $from->update(['wiki_page_id' => null]);
            $from->delete();

            if ($into->wiki_page_id === null && $wiki['wiki_page_id'] !== null) {
                $into->update($wiki);
            }
        });
    }

    private static function key(string $name): string
    {
        $name = str_replace(["'", '’'], '', mb_strtolower($name));
        $name = trim(preg_replace('/[^\p{L}\p{N}()]+/u', ' ', $name));
        $name = preg_replace('/^(kill|defeat|slay|beat) (?=.)/', '', $name);
        $name = preg_replace('/^(the|an|a) (?=.)/', '', $name);

        return preg_replace('/(?<=\p{L}{3})s$/u', '', $name);
    }
}
