<?php

// A board and a bingo card that are nearly full, for a host to finish on camera.
use App\Models\BingoCard;
use App\Models\Board;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\Task;
use App\Models\Tile;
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

// Vorkath is what the clip searches for, so it is not on the board yet.
$tasks = Task::whereNotNull('icon_url')->where('title', 'not like', '%Vorkath%')->inRandomOrder(11)->get()->values();

$event = $make('SNAKES_LADDERS', 'Saturday Snakes & Ladders');
$board = Board::create(['event_id' => $event->id, 'size' => 'SIZE_7X7']);
$ladders = [4 => 18, 30 => 42];
$snakes = [47 => 33, 26 => 10];
$empty = [0, 24, 23, 22, 36, 48];
foreach (array_diff(range(0, 48), $empty) as $i => $p) {
    $type = isset($ladders[$p]) ? 'LADDER' : (isset($snakes[$p]) ? 'SNAKE' : 'NORMAL');
    Tile::create([
        'board_id' => $board->id, 'position' => $p, 'type' => $type,
        'target_position' => $ladders[$p] ?? $snakes[$p] ?? null,
        'task_id' => $type === 'NORMAL' ? $tasks[$i % $tasks->count()]->id : null,
    ]);
}
echo "BOARD {$event->id}\n";

$event = $make('BINGO', 'Sunday Bingo');
$card = BingoCard::create(['event_id' => $event->id, 'size' => 5]);
app(BingoService::class)->ensureSquares($card);
foreach ($card->squares()->orderBy('position')->get() as $i => $square) {
    if (! in_array($square->position, [6, 7, 12], true)) {
        $square->update(['task_id' => $tasks[$i % $tasks->count()]->id]);
    }
}
echo "CARD {$event->id}\n";
