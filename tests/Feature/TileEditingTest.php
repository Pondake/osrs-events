<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\Task;
use App\Models\Tile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Editing the tiles of a Snakes & Ladders board.
 *
 * A tile is identified by (board_id, position) rather than by a pre-existing
 * row — the grid is not created up front, and clicking an empty square is
 * what brings its tile into being. That makes the endpoint an upsert taking
 * a position from the browser, which is a shape worth checking carefully:
 * the position has to be on the board, and the board has to exist.
 */
class TileEditingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event} */
    private function board(string $size = 'SIZE_5X5'): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Board night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        $event->board()->create(['size' => $size]);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        return [$owner, $event->fresh()];
    }

    // ------------------------------------------------------------- the happy path

    #[Test]
    public function an_author_can_put_a_task_on_a_tile(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Kill 50 cows']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'type' => 'NORMAL',
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->assertSame($task->id, $tile->task_id);
    }

    /** "This tile only counts from N." 1 by default, and a jump carries none. */
    #[Test]
    public function an_author_can_set_what_a_tile_counts_from(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Soaked page']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'type' => 'NORMAL',
            'min_quantity' => 25,
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();
        $this->assertSame(25, $tile->min_quantity);

        // Turned into a snake: nobody ever stands on one, so it can ask for
        // nothing — same reason its task and title are dropped.
        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'type' => 'SNAKE',
            'target_position' => 1,
            'min_quantity' => 25,
        ])->assertRedirect();

        $this->assertSame(1, $tile->fresh()->min_quantity);
    }

    #[Test]
    public function a_tile_threshold_below_one_is_refused(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)
            ->post("/events/{$event->id}/tiles", ['position' => 3, 'type' => 'NORMAL', 'min_quantity' => 0])
            ->assertSessionHasErrors('min_quantity');
    }

    /** "Do this N times", and a jump carries none of it either. */
    #[Test]
    public function an_author_can_set_how_many_times_a_tile_asks_for(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Zalcano shard']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 4,
            'task_id' => $task->id,
            'type' => 'NORMAL',
            'required_count' => 5,
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 4)->firstOrFail();
        $this->assertSame(5, $tile->required_count);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 4,
            'type' => 'LADDER',
            'target_position' => 6,
            'required_count' => 5,
        ])->assertRedirect();

        $this->assertSame(1, $tile->fresh()->required_count);
    }

    #[Test]
    public function a_tile_repetition_count_below_one_is_refused(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)
            ->post("/events/{$event->id}/tiles", ['position' => 3, 'type' => 'NORMAL', 'required_count' => 0])
            ->assertSessionHasErrors('required_count');
    }

    /** Editing the same position twice updates rather than duplicating. */
    #[Test]
    public function saving_the_same_position_twice_keeps_one_tile(): void
    {
        [$owner, $event] = $this->board();

        foreach (['First', 'Second'] as $title) {
            $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
                'position' => 3,
                'title_override' => $title,
                'type' => 'NORMAL',
            ])->assertRedirect();
        }

        $tiles = Tile::where('board_id', $event->board->id)->where('position', 3)->get();

        $this->assertCount(1, $tiles);
        $this->assertSame('Second', $tiles->first()->title_override);
    }

    #[Test]
    public function an_author_can_clear_a_tile(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", ['position' => 3, 'type' => 'NORMAL']);
        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->actingAs($owner)->delete("/events/{$event->id}/tiles/{$tile->id}")->assertRedirect();

        $this->assertNull(Tile::find($tile->id));
    }

    // -------------------------------------------------------------- permissions

    #[Test]
    public function somebody_who_cannot_edit_the_event_cannot_touch_its_tiles(): void
    {
        [, $event] = $this->board();
        $outsider = User::factory()->create(['osrs_username' => 'Nosy']);

        $this->actingAs($outsider)
            ->post("/events/{$event->id}/tiles", ['position' => 3, 'type' => 'NORMAL'])
            ->assertForbidden();
    }

    /**
     * A tile belongs to one board. Passing another event's tile id to this
     * event's delete route must not work — the same class of mix-up as
     * comparing a board id to an event id, which has bitten this codebase
     * before.
     */
    #[Test]
    public function a_tile_from_another_board_cannot_be_deleted_through_this_one(): void
    {
        [$owner, $mine] = $this->board();
        [, $theirs] = $this->board();

        $this->actingAs($owner)->post("/events/{$mine->id}/tiles", ['position' => 1, 'type' => 'NORMAL']);

        $strayTile = Tile::create([
            'board_id' => $theirs->board->id,
            'position' => 1,
            'type' => 'NORMAL',
        ]);

        $this->actingAs($owner)
            ->delete("/events/{$mine->id}/tiles/{$strayTile->id}")
            ->assertNotFound();

        $this->assertNotNull(Tile::find($strayTile->id));
    }

    // ------------------------------------------------------------- the bounds

    /**
     * A 5x5 board has 25 tiles. Position 99 is not one of them, and a row
     * there is an orphan: it renders nowhere, and it counts in every query
     * that asks how many tiles a board has.
     */
    #[Test]
    public function a_position_off_the_end_of_the_board_is_refused(): void
    {
        [$owner, $event] = $this->board('SIZE_5X5');

        $this->actingAs($owner)
            ->post("/events/{$event->id}/tiles", ['position' => 99, 'type' => 'NORMAL'])
            ->assertSessionHasErrors('position');

        $this->assertSame(0, Tile::where('board_id', $event->board->id)->count());
    }

    #[Test]
    public function the_last_position_on_the_board_is_accepted(): void
    {
        [$owner, $event] = $this->board('SIZE_5X5');

        $this->actingAs($owner)
            ->post("/events/{$event->id}/tiles", ['position' => 24, 'type' => 'NORMAL'])
            ->assertSessionHasNoErrors();
    }

    /** A snake pointing off the board sends a player nowhere. */
    #[Test]
    public function a_target_off_the_end_of_the_board_is_refused(): void
    {
        [$owner, $event] = $this->board('SIZE_5X5');

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'type' => 'SNAKE',
            'target_position' => 99,
        ])->assertSessionHasErrors('target_position');
    }

    /**
     * An event with no board at all — a bingo card or a race. The tile
     * endpoint identifies its row by (board_id, position), so a null board
     * would write a tile belonging to no board rather than refusing.
     */
    #[Test]
    public function an_event_with_no_board_has_no_tiles_to_edit(): void
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Card night',
            'type' => 'BINGO',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $this->actingAs($owner)
            ->post("/events/{$event->id}/tiles", ['position' => 0, 'type' => 'NORMAL'])
            ->assertNotFound();

        $this->assertSame(0, Tile::whereNull('board_id')->count());
    }

    // ------------------------------------------------- a jump carries no task

    /**
     * A snake or a ladder moves the player on within the same roll, so
     * nobody is ever standing on one to complete anything: a task there is
     * unreachable by construction, and it still drew an icon and a title on
     * the board next to an arrow saying the tile sends you away.
     *
     * The editors hide the fields, which is why this is asserted against the
     * ROW rather than the form — hidden inputs are a suggestion, and the
     * request is what the database believes.
     */
    #[Test]
    #[DataProvider('jumpTypes')]
    public function a_jump_tile_is_saved_without_the_task_it_was_sent(string $type, int $target): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Kill 50 cows']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'title_override' => 'Not this either',
            'type' => $type,
            'target_position' => $target,
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->assertNull($tile->task_id);
        $this->assertNull($tile->title_override);
        // The move itself is the point of the tile and must survive.
        $this->assertSame($target, $tile->target_position);
    }

    /**
     * The case the form alone cannot cover: the task was put there while the
     * tile was still NORMAL, and only the type changed afterwards. Nothing
     * in that request carries a task at all, so stripping only what was
     * submitted would have left the old row untouched.
     */
    #[Test]
    public function turning_a_normal_tile_into_a_jump_drops_the_task_it_already_had(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Kill 50 cows']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'type' => 'NORMAL',
        ])->assertRedirect();

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'type' => 'LADDER',
            'target_position' => 9,
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->assertSame('LADDER', $tile->type);
        $this->assertNull($tile->task_id);
    }

    /** And the ordinary tile keeps everything, which is the other half. */
    #[Test]
    public function turning_a_jump_back_into_a_normal_tile_accepts_a_task_again(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Kill 50 cows']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'type' => 'SNAKE',
            'target_position' => 1,
        ])->assertRedirect();

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'title_override' => 'Fifty of them',
            'type' => 'NORMAL',
        ])->assertRedirect();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->assertSame($task->id, $tile->task_id);
        $this->assertSame('Fifty of them', $tile->title_override);
    }

    /** @return array<string, array{string}> */
    public static function jumpTypes(): array
    {
        return [
            'snake' => ['SNAKE', 1],
            'ladder' => ['LADDER', 9],
        ];
    }

    // ------------------------------------------- a jump that cannot work is refused

    /**
     * Seen on production: a snake on tile 1 with no target. It moves nobody,
     * and the board drew it as if it did.
     */
    #[Test]
    #[DataProvider('brokenJumps')]
    public function a_jump_that_cannot_move_anyone_is_refused(string $type, int $position, ?int $target): void
    {
        [$owner, $event] = $this->board('SIZE_5X5');

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => $position,
            'type' => $type,
            'target_position' => $target,
        ])->assertSessionHasErrors('target_position');

        $this->assertSame(0, Tile::where('board_id', $event->board->id)->count());
    }

    public static function brokenJumps(): array
    {
        return [
            'snake on the first tile' => ['SNAKE', 0, null],
            'ladder on the first tile' => ['LADDER', 0, 5],
            'snake on the finish' => ['SNAKE', 24, 3],
            'snake without a target' => ['SNAKE', 10, null],
            'ladder without a target' => ['LADDER', 10, null],
            'snake going up' => ['SNAKE', 10, 15],
            'ladder going down' => ['LADDER', 10, 5],
            'snake onto itself' => ['SNAKE', 10, 10],
        ];
    }

    /** A target sent with a normal tile is not kept: it would draw an arrow. */
    #[Test]
    public function a_normal_tile_keeps_no_target(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'type' => 'NORMAL',
            'target_position' => 9,
        ])->assertSessionHasNoErrors();

        $this->assertNull(Tile::where('board_id', $event->board->id)->where('position', 3)->value('target_position'));
    }

    #[Test]
    public function a_reroll_tile_keeps_no_task_and_no_target(): void
    {
        [$owner, $event] = $this->board();
        $task = Task::create(['title' => 'Kill 50 cows']);

        $this->actingAs($owner)->post("/events/{$event->id}/tiles", [
            'position' => 3,
            'task_id' => $task->id,
            'title_override' => 'Cows',
            'required_count' => 4,
            'type' => 'REROLL',
            'target_position' => 9,
        ])->assertSessionHasNoErrors();

        $tile = Tile::where('board_id', $event->board->id)->where('position', 3)->firstOrFail();

        $this->assertSame(
            ['REROLL', null, null, null, 1],
            [$tile->type, $tile->task_id, $tile->title_override, $tile->target_position, $tile->required_count],
        );
    }

    #[Test]
    public function the_first_and_last_tile_cannot_be_a_reroll(): void
    {
        [$owner, $event] = $this->board();

        foreach ([0, 24] as $position) {
            $this->actingAs($owner)->post("/events/{$event->id}/tiles", ['position' => $position, 'type' => 'REROLL'])
                ->assertSessionHasErrors('type');
        }

        $this->assertSame(0, Tile::where('board_id', $event->board->id)->count());
    }
}
