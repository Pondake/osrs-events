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
    private const DO = 'kill|defeat|slay|beat|complete|win|finish|play|do|open|loot|harvest|pickpocket|forge';

    private const GATHER = 'catch|fish|chop|mine|cook|bake|craft|fletch|smith|smelt|make|enchant|cast|burn|bury|pick|spin|build|grow|clean|empty|run';

    private const DROP = 'get|obtain|receive|find';

    /**
     * Groups of tasks that look alike: the same wiki page, or the same name
     * but for the wording or one typo. Whether two of them really ask for
     * the same is up to sameGoal().
     *
     * @return Collection<int, Collection<int, Task>>
     */
    public function lookalikes(): Collection
    {
        $groups = [];

        foreach (Task::orderBy('title')->get() as $task) {
            $keys = self::keys($task);
            $tasks = collect([$task]);

            foreach ($groups as $i => $group) {
                if (self::alike($keys, $group['keys'])) {
                    $keys = array_unique([...$keys, ...$group['keys']]);
                    $tasks = $group['tasks']->concat($tasks);
                    unset($groups[$i]);
                }
            }

            $groups[] = ['keys' => $keys, 'tasks' => $tasks];
        }

        return collect($groups)->pluck('tasks')->filter(fn (Collection $tasks) => $tasks->count() > 1)->values();
    }

    /** "Mine iron ore" and the item "Iron ore" share a page, but the plugin counts the second as a drop. */
    public function sameGoal(Task $a, Task $b): bool
    {
        $goals = [$this->goal($a), $this->goal($b)];

        return in_array(null, $goals, true) || $goals[0] === $goals[1];
    }

    /** @return 'do'|'drop'|'gather'|'level'|null null when an own task does not say */
    public function goal(Task $task): ?string
    {
        if ($task->wiki_page_id !== null) {
            return $task->wiki_kind === 'item' ? 'drop' : 'do';
        }

        foreach (['do' => self::DO, 'gather' => self::GATHER, 'drop' => self::DROP, 'level' => 'reach'] as $goal => $verbs) {
            if (preg_match("/^($verbs) /i", $task->title)) {
                return $goal;
            }
        }

        return null;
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

    /** @return list<string> */
    private static function keys(Task $task): array
    {
        $name = self::key($task->title);
        // What you fish is the raw item, which has a page of its own.
        $raw = preg_match('/^(catch|fish) /i', $task->title) ? "raw $name" : null;

        return array_values(array_unique(array_filter([$name, $raw, self::key((string) $task->wikiPageName())])));
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function alike(array $a, array $b): bool
    {
        foreach ($a as $x) {
            foreach ($b as $y) {
                if ($x === $y || (min(strlen($x), strlen($y)) >= 6 && levenshtein($x, $y) === 1 && self::numbers($x) === self::numbers($y))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** "Floor 1" and "Floor 2", or "(t)" and "(g)", differ by one letter without being a typo. */
    private static function numbers(string $key): array
    {
        preg_match_all('/\d+|\b[ivx]+\b|\([^)]*\)/', $key, $matches);

        return $matches[0];
    }

    private static function key(string $name): string
    {
        $name = str_replace(["'", '’'], '', mb_strtolower($name));
        $name = trim(preg_replace('/[^\p{L}\p{N}()]+/u', ' ', $name));
        $name = preg_replace('/^('.self::DO.'|'.self::GATHER.'|'.self::DROP.') (?=.)/', '', $name);
        $name = preg_replace('/^(the|an|a) (?=.)/', '', $name);

        return preg_replace('/(?<=\p{L}{3})s$/u', '', $name);
    }
}
