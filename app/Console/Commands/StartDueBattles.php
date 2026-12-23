<?php

namespace App\Console\Commands;

use App\Models\BattleSea;
use App\Services\BattleshipService;
use Illuminate\Console\Command;
use Throwable;

/** Deals the sea of every battle whose start moment has passed. */
class StartDueBattles extends Command
{
    protected $signature = 'battleship:start-due';

    protected $description = 'Spread the tasks and complete the fleets of every battle that is due to start';

    public function handle(BattleshipService $battleship): int
    {
        $started = 0;

        foreach (BattleSea::whereNull('dealt_at')->whereHas('event', fn ($q) => $q->where('start_date', '<=', now()))->with('event')->get() as $sea) {
            try {
                $started += (int) $battleship->dealIfDue($sea->event, $sea);
            } catch (Throwable $e) {
                $this->error("  {$sea->event->title}: {$e->getMessage()}");
                report($e);
            }
        }

        $this->info("Started {$started} battle(s).");

        return self::SUCCESS;
    }
}
