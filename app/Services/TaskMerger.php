<?php

namespace App\Services;

use App\Models\BattleSquare;
use App\Models\BingoSquare;
use App\Models\EventBlueprint;
use App\Models\Task;
use App\Models\Tile;
use Database\Seeders\TaskSeeder;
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

    /**
     * Every group of lookalikes, divided into suggestions (tasks that can
     * become one, the task to keep first) and the ones that stay separate.
     *
     * @return Collection<int, array{suggestions: list<Collection<int, Task>>, separate: Collection<int, Task>}>
     */
    public function suggestions(): Collection
    {
        $standard = array_flip((new TaskSeeder)->titles());
        $uses = $this->uses();
        $excluded = $this->exclusions();

        return $this->lookalikes()->map(function (Collection $group) use ($standard, $uses, $excluded) {
            $left = $group->each(function (Task $task) use ($uses, $excluded, $group) {
                $task->setAttribute('uses', $uses[$task->id] ?? 0);
                $task->setAttribute('goal', $this->goal($task));
                $task->setAttribute('excluded', $group->contains(fn (Task $other) => isset($excluded[$task->id][$other->id])));
            })->sortBy([
                fn (Task $a, Task $b) => isset($standard[$b->title]) <=> isset($standard[$a->title]),
                fn (Task $a, Task $b) => ($b->goal !== null) <=> ($a->goal !== null),
                fn (Task $a, Task $b) => $b->uses <=> $a->uses,
                fn (Task $a, Task $b) => $a->created_at <=> $b->created_at,
            ])->values();

            $suggestions = [];
            $separate = collect();

            while ($left->isNotEmpty()) {
                $same = collect();

                foreach ($left as $task) {
                    if ($same->every(fn (Task $other) => $this->sameGoal($task, $other) && ! isset($excluded[$task->id][$other->id]))) {
                        $same->push($task);
                    }
                }

                $same->count() > 1 ? $suggestions[] = $same : $separate->push(...$same);
                $left = $left->diff($same)->values();
            }

            return ['suggestions' => $suggestions, 'separate' => $separate];
        });
    }

    /**
     * An admin says this task is not the same as the others.
     *
     * @param  list<string>  $others
     */
    public function exclude(Task $task, array $others): void
    {
        DB::table('task_exclusions')->insertOrIgnore(array_map(
            fn (string $other) => ['task_id' => min($task->id, $other), 'other_id' => max($task->id, $other)],
            $others,
        ));
    }

    public function forgetExclusions(Task $task): void
    {
        DB::table('task_exclusions')->where('task_id', $task->id)->orWhere('other_id', $task->id)->delete();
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

            $this->exclude($into, array_values(array_diff(array_keys($this->exclusions()[$from->id] ?? []), [$into->id])));
            $this->forgetExclusions($from);

            $wiki = $from->only(['wiki_page_id', 'wiki_url', 'wiki_kind', 'wiki_synced_at']);
            $from->update(['wiki_page_id' => null]);
            $from->delete();

            if ($into->wiki_page_id === null && $wiki['wiki_page_id'] !== null) {
                $into->update($wiki);
            }
        });
    }

    /** @return array<string, int> how many tiles and squares use each task */
    private function uses(): array
    {
        $uses = [];

        foreach ([Tile::class, BingoSquare::class, BattleSquare::class] as $model) {
            foreach ($model::whereNotNull('task_id')->groupBy('task_id')->selectRaw('task_id, count(*) as uses')->pluck('uses', 'task_id') as $id => $count) {
                $uses[$id] = ($uses[$id] ?? 0) + $count;
            }
        }

        return $uses;
    }

    /** @return array<string, array<string, true>> both ways round */
    private function exclusions(): array
    {
        $excluded = [];

        foreach (DB::table('task_exclusions')->get() as $pair) {
            $excluded[$pair->task_id][$pair->other_id] = true;
            $excluded[$pair->other_id][$pair->task_id] = true;
        }

        return $excluded;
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
