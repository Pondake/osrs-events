<?php

// An empty board and an empty bingo card, for a host to fill on camera.
use App\Models\BingoCard;
use App\Models\Board;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\User;
use App\Services\BingoService;
use Database\Seeders\TaskSeeder;
use Illuminate\Support\Carbon;

(new TaskSeeder)->run();

$owner = User::where('discord_username', 'e2e_owner')->firstOrFail();
$make = function (string $type, string $title) use ($owner): Event {
    Event::where('title', $title)->get()->each->forceDelete();
    $event = Event::create([
        'title' => $title, 'type' => $type, 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => false,
        'start_date' => Carbon::now()->addDays(2), 'end_date' => Carbon::now()->addDays(16),
    ]);
    BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

    return $event;
};

$event = $make('SNAKES_LADDERS', 'Saturday Snakes & Ladders');
Board::create(['event_id' => $event->id, 'size' => 'SIZE_5X5']);
echo "BOARD {$event->id}\n";

$event = $make('BINGO', 'Sunday Bingo');
app(BingoService::class)->ensureSquares(BingoCard::create(['event_id' => $event->id, 'size' => 5]));
echo "CARD {$event->id}\n";
