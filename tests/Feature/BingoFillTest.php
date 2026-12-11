<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BingoCard;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Services\BingoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BingoFillTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event, 2: BingoCard} */
    private function card(int $size = 3): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Clan Bingo',
            'type' => 'BINGO',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $card = $event->bingoCard()->create(['size' => $size]);
        app(BingoService::class)->ensureSquares($card);

        return [$owner, $event->fresh(), $card->fresh()];
    }

    private function library(int $count): void
    {
        foreach (range(1, $count) as $i) {
            Task::create(['title' => "Task {$i}"]);
        }
    }

    #[Test]
    public function every_empty_square_gets_a_different_task_and_set_squares_stay(): void
    {
        [$owner, $event, $card] = $this->card();
        $this->library(20);

        $card->squares()->where('position', 0)->update(['title_override' => 'Own wording']);
        $card->squares()->where('position', 4)->update(['is_wildcard' => true]);

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill")
            ->assertSessionHas('board-save', trans('tile_list.fill_random_done', ['count' => 7]));

        $squares = $card->squares()->orderBy('position')->get();

        $this->assertNull($squares[0]->task_id);
        $this->assertSame('Own wording', $squares[0]->title_override);
        $this->assertNull($squares[4]->task_id);

        $filled = $squares->pluck('task_id')->filter();
        $this->assertCount(7, $filled);
        $this->assertCount(7, $filled->unique());
        $this->assertSame(1, AuditLog::where('action', 'bingo.auto_filled')->count());
    }

    #[Test]
    public function a_small_library_never_repeats_a_task_on_the_card(): void
    {
        [$owner, $event, $card] = $this->card(5);
        $this->library(3);

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill")
            ->assertSessionHas('board-save-error', trans('tile_list.fill_random_partial', ['count' => 3, 'left' => 22]));

        $taskIds = $card->squares()->whereNotNull('task_id')->pluck('task_id');
        $this->assertCount(3, $taskIds);
        $this->assertCount(3, $taskIds->unique());
    }

    #[Test]
    public function a_reroll_with_nothing_new_left_keeps_the_square(): void
    {
        [$owner, $event, $card] = $this->card();
        $this->library(1);
        $task = Task::first();
        $card->squares()->where('position', 0)->update(['task_id' => $task->id]);

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill", ['positions' => [0]])
            ->assertSessionHas('board-save-error', trans('tile_list.fill_library_used_up'));

        $this->assertSame($task->id, $card->squares()->where('position', 0)->value('task_id'));
    }

    #[Test]
    public function one_square_can_be_rolled_again(): void
    {
        [$owner, $event, $card] = $this->card();
        $this->library(20);

        $square = $card->squares()->where('position', 2)->first();
        $old = Task::first();
        $square->update(['task_id' => $old->id, 'title_override' => 'Mine', 'required_count' => 5, 'points' => 3]);

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill", ['positions' => [2]])
            ->assertSessionHas('board-save', trans('tile_list.rerolled', ['n' => 3]));

        $square->refresh();
        $this->assertNotNull($square->task_id);
        $this->assertNotSame($old->id, $square->task_id);
        $this->assertNull($square->title_override);
        $this->assertSame(1, $square->required_count);
        $this->assertSame(3, $square->points);
        $this->assertSame(1, $card->squares()->whereNotNull('task_id')->count());
    }

    #[Test]
    public function a_free_square_is_never_rolled(): void
    {
        [$owner, $event, $card] = $this->card();
        $this->library(5);
        $card->squares()->where('position', 4)->update(['is_wildcard' => true]);

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill", ['positions' => [4]])
            ->assertSessionHas('board-save', trans('tile_list.fill_nothing_left'));

        $this->assertNull($card->squares()->where('position', 4)->value('task_id'));
    }

    #[Test]
    public function an_empty_library_is_reported(): void
    {
        [$owner, $event, $card] = $this->card();

        $this->actingAs($owner)->post("/events/{$event->id}/bingo/fill")->assertSessionHas('board-save-error');

        $this->assertSame(0, $card->squares()->whereNotNull('task_id')->count());
    }

    #[Test]
    public function somebody_who_cannot_edit_the_event_cannot_fill_it(): void
    {
        [, $event, $card] = $this->card();
        $this->library(10);

        $this->actingAs(User::factory()->create(['osrs_username' => 'Stranger']))
            ->post("/events/{$event->id}/bingo/fill")
            ->assertForbidden();

        $this->assertSame(0, $card->squares()->whereNotNull('task_id')->count());
    }
}
