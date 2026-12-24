<?php

namespace Tests\Feature;

use App\Models\BingoSquare;
use App\Models\Event;
use App\Models\EventBlueprint;
use App\Models\Task;
use App\Models\Tile;
use App\Services\BingoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaskCountMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrateAgain(): void
    {
        Schema::table('tasks', fn ($table) => $table->dropColumn('default_count'));

        (require database_path('migrations/2026_12_24_230000_move_the_number_out_of_task_titles.php'))->up();
    }

    #[Test]
    public function tiles_squares_and_templates_keep_asking_for_the_same(): void
    {
        $arrows = Task::create(['title' => 'Fletch 200 arrows']);
        $zulrah = Task::create(['title' => 'Kill 5 Zulrah']);
        $own = Task::create(['title' => 'Kill 50 cows in a dress']);
        $deleted = Task::create(['title' => 'Mine 200 iron ore']);
        $deleted->delete();

        $board = Event::create(['title' => 'Board', 'type' => 'SNAKES_LADDERS', 'mode' => 'SOLO', 'access_mode' => 'OPEN'])
            ->board()->create(['size' => 'SIZE_5X5']);
        $tile = fn (int $position, Task $task, array $with = []) => Tile::create([
            'board_id' => $board->id, 'position' => $position, 'type' => 'NORMAL', 'task_id' => $task->id, ...$with,
        ]);
        $plain = $tile(1, $arrows);
        $renamed = $tile(2, $arrows, ['title_override' => 'Fletch anything']);
        $twice = $tile(3, $zulrah, ['required_count' => 2]);
        $other = $tile(4, $own);

        $card = Event::create(['title' => 'Card', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN'])
            ->bingoCard()->create(['size' => 3]);
        app(BingoService::class)->ensureSquares($card);
        $square = BingoSquare::where('bingo_card_id', $card->id)->where('position', 0)->sole();
        $square->update(['task_id' => $zulrah->id]);

        $template = EventBlueprint::create(['title' => 'Template', 'type' => 'SNAKES_LADDERS', 'layout' => [
            ['position' => 1, 'type' => 'NORMAL', 'task_id' => $arrows->id, 'title' => 'Fletch 200 arrows', 'required_count' => 1],
            ['position' => 2, 'type' => 'NORMAL', 'task_id' => $arrows->id, 'title' => 'Fletch anything', 'required_count' => 1],
        ]]);

        $this->migrateAgain();

        $this->assertSame(['Fletch arrows', 200], [$arrows->fresh()->title, $arrows->fresh()->default_count]);
        $this->assertSame(['Kill 50 cows in a dress', 1], [$own->fresh()->title, $own->fresh()->default_count]);
        $this->assertSame([null, 200], [$plain->fresh()->title_override, $plain->fresh()->required_count]);
        $this->assertSame(['Fletch anything', 1], [$renamed->fresh()->title_override, $renamed->fresh()->required_count]);
        $this->assertSame(['Kill 5 Zulrah', 2], [$twice->fresh()->title_override, $twice->fresh()->required_count]);
        $this->assertSame(1, $other->fresh()->required_count);
        $this->assertSame(5, $square->fresh()->required_count);

        $layout = $template->fresh()->layout;
        $this->assertSame(['Fletch arrows', 200], [$layout[0]['title'], $layout[0]['required_count']]);
        $this->assertSame(['Fletch anything', 1], [$layout[1]['title'], $layout[1]['required_count']]);

        $this->artisan('tasks:sync');
        $this->assertSame(1, Task::where('title', 'Fletch arrows')->count());
        $this->assertFalse(Task::where('title', 'Mine iron ore')->exists());
    }
}
