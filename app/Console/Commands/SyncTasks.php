<?php

namespace App\Console\Commands;

use Database\Seeders\TaskSeeder;
use Illuminate\Console\Command;

/** Runs on every deploy, so new standard tasks reach a site that already has a library. */
class SyncTasks extends Command
{
    protected $signature = 'tasks:sync';

    protected $description = 'Add the standard tasks this site does not have yet';

    public function handle(TaskSeeder $catalogue): int
    {
        $this->info("Added {$catalogue->addMissing()} tasks.");
        $this->info("Linked {$catalogue->linkToWiki()} tasks to their wiki page.");

        return self::SUCCESS;
    }
}
