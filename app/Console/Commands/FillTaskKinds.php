<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\OsrsWikiService;
use Illuminate\Console\Command;

/**
 * Looks up monster or item for wiki tasks imported before the kind was stored.
 * New picks get it from the search itself, so this only has to run once.
 *
 *     php artisan tasks:fill-kinds
 */
class FillTaskKinds extends Command
{
    protected $signature = 'tasks:fill-kinds {--all : Also re-check tasks that already have a kind}';

    protected $description = 'Store whether each wiki task is a monster or an item';

    public function handle(OsrsWikiService $wiki): int
    {
        $tasks = Task::withTrashed()
            ->whereNotNull('wiki_page_id')
            ->when(! $this->option('all'), fn ($q) => $q->whereNull('wiki_kind'))
            ->get(['id', 'wiki_page_id', 'wiki_kind']);

        $kinds = $wiki->kinds($tasks->pluck('wiki_page_id')->all());

        $updated = 0;

        foreach ($tasks as $task) {
            if (! array_key_exists($task->wiki_page_id, $kinds) || $kinds[$task->wiki_page_id] === $task->wiki_kind) {
                continue;
            }

            $task->update(['wiki_kind' => $kinds[$task->wiki_page_id]]);
            $updated++;
        }

        $this->info("Checked {$tasks->count()} tasks, updated {$updated}.");

        return self::SUCCESS;
    }
}
