<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The catalogue is reference data, so it has to be runnable on production —
 * which means bringing nothing else with it, and surviving a second run.
 */
class TaskSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_tasks_and_nothing_else(): void
    {
        $this->seed(TaskSeeder::class);

        $this->assertGreaterThan(50, Task::count());
        $this->assertSame(0, User::count());
        $this->assertSame(0, Event::count());
    }

    #[Test]
    public function running_it_twice_does_not_duplicate_a_task(): void
    {
        $this->seed(TaskSeeder::class);
        $first = Task::orderBy('title')->first();
        $count = Task::count();

        $this->seed(TaskSeeder::class);

        $this->assertSame($count, Task::count());
        $this->assertSame($first->id, Task::orderBy('title')->first()->id);
    }

    /** Every tile already pointing at a task must keep pointing at it. */
    #[Test]
    public function a_reseed_keeps_the_row_a_tile_is_attached_to(): void
    {
        $this->seed(TaskSeeder::class);
        $task = Task::orderBy('title')->first();
        $task->update(['description' => 'Edited by a host']);

        $this->seed(TaskSeeder::class);

        $this->assertSame($task->id, Task::find($task->id)?->id);
    }

    #[Test]
    public function the_deploy_sync_adds_what_is_missing_and_leaves_the_rest_alone(): void
    {
        $edited = Task::create(['title' => 'Kill cows', 'description' => 'Edited by an admin']);
        Task::create(['title' => 'Mine iron ore'])->delete();

        $this->artisan('tasks:sync')->assertSuccessful();

        $this->assertSame('Edited by an admin', $edited->fresh()->description);
        $this->assertFalse(Task::where('title', 'Mine iron ore')->exists());

        $count = Task::count();
        $this->artisan('tasks:sync')->expectsOutput('Added 0 tasks.')->assertSuccessful();
        $this->assertSame($count, Task::count());
    }

    #[Test]
    public function a_number_goes_in_the_count_and_not_in_the_title(): void
    {
        $this->artisan('tasks:sync');

        $this->assertSame(200, Task::firstWhere('title', 'Fletch arrows')->default_count);
        $this->assertSame([], Task::pluck('title')
            ->filter(fn (string $title) => preg_match('/\d/', $title) && ! str_starts_with($title, 'Reach level'))
            ->values()->all());
    }

    /** One click has to fill the largest grids: 64 squares of a battle, 81 tiles of a 9x9 board. */
    #[Test]
    public function the_catalogue_fills_the_largest_board_without_repeats(): void
    {
        $this->artisan('tasks:sync');

        $this->assertGreaterThanOrEqual(81, Task::count());
    }
}
