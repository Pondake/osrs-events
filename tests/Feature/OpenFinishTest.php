<?php

namespace Tests\Feature;

use App\Models\BoardMove;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventFinish;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\Tile;
use App\Models\User;
use App\Services\EventFinishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A last tile without a task: landing on it is finishing. */
class OpenFinishTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = [], array $board = []): Event
    {
        $event = Event::create([
            'title' => 'Board night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            ...$attributes,
        ]);
        $event->board()->create(['size' => 'SIZE_5X5', ...$board]);

        return $event->fresh();
    }

    private function standing(Event $event, int $position): PlayerBoard
    {
        return PlayerBoard::create([
            'user_id' => User::factory()->create(['osrs_username' => fake()->unique()->lexify('player????')])->id,
            'board_id' => $event->board->id,
            'current_position' => $position,
        ]);
    }

    #[Test]
    public function rolling_onto_it_finishes_the_board_even_when_the_roll_overshoots(): void
    {
        $event = $this->event();
        $player = $this->standing($event, 23);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");

        $this->assertSame(24, $player->fresh()->current_position);
        $this->assertSame($player->user_id, EventFinish::sole()->user_id);
    }

    #[Test]
    public function it_waits_for_nobody_on_a_board_that_reviews_claims(): void
    {
        $event = $this->event(['finish_rule' => 'STOP'], ['requires_approval' => true]);
        $player = $this->standing($event, 23);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");

        $this->assertNotNull($event->fresh()->closed_at);
    }

    #[Test]
    public function a_ladder_to_the_top_finishes_too(): void
    {
        $event = $this->event();
        foreach (range(11, 16) as $position) {
            Tile::create(['board_id' => $event->board->id, 'position' => $position, 'type' => 'LADDER', 'target_position' => 24]);
        }
        $player = $this->standing($event, 10);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");

        $this->assertSame(1, EventFinish::count());
    }

    #[Test]
    public function an_emptied_last_tile_counts_as_open(): void
    {
        $event = $this->event();
        Tile::create(['board_id' => $event->board->id, 'position' => 24, 'type' => 'NORMAL', 'title_override' => '']);
        $player = $this->standing($event, 23);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");

        $this->assertSame(1, EventFinish::count());
    }

    #[Test]
    public function a_task_on_it_still_has_to_be_done(): void
    {
        $event = $this->event(board: ['requires_approval' => false]);
        $last = Tile::create(['board_id' => $event->board->id, 'position' => 24, 'type' => 'NORMAL', 'title_override' => 'Kill Zuk']);
        $player = $this->standing($event, 23);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");
        $this->assertSame(0, EventFinish::count());

        $this->actingAs($player->user)->post("/events/{$event->id}/tiles/{$last->id}/toggle");
        $this->assertSame(1, EventFinish::count());
    }

    #[Test]
    public function nobody_finishes_without_getting_there(): void
    {
        $event = $this->event(board: ['requires_approval' => false]);
        $last = Tile::create(['board_id' => $event->board->id, 'position' => 24, 'type' => 'NORMAL']);
        $player = $this->standing($event, 5);

        $this->actingAs($player->user)->post("/events/{$event->id}/tiles/{$last->id}/toggle");

        $this->assertSame(0, EventFinish::count());
    }

    #[Test]
    public function a_whole_team_finishes_on_one_members_roll(): void
    {
        $event = $this->event(['mode' => 'TEAM']);
        $member = User::factory()->create(['osrs_username' => 'Member']);
        $team = Team::create(['name' => 'Red']);
        $team->members()->create(['user_id' => $member->id]);
        $event->eventTeams()->create(['team_id' => $team->id]);
        PlayerBoard::create(['user_id' => $member->id, 'team_id' => $team->id, 'board_id' => $event->board->id, 'current_position' => 23]);

        $this->actingAs($member)->post("/events/{$event->id}/roll");

        $this->assertSame($team->id, EventFinish::sole()->team_id);
    }

    /** Somebody who reached an empty last tile before that counted finishes on their next roll, as of when they arrived. */
    #[Test]
    public function the_finish_is_timed_by_the_arrival(): void
    {
        $event = $this->event();
        $player = $this->standing($event, 24);
        $arrival = Carbon::parse('2026-12-20 10:00:00');

        foreach ([[22, 24, $arrival], [24, 24, $arrival->copy()->addDay()]] as $i => [$from, $to, $at]) {
            BoardMove::create([
                'player_board_id' => $player->id, 'user_id' => $player->user_id, 'seq' => $i + 1, 'rolled' => 2,
                'from_position' => $from, 'landed_position' => $to, 'to_position' => $to, 'created_at' => $at,
            ]);
        }

        app(EventFinishService::class)->evaluateSnakesLadders($event, $player);

        $this->assertTrue($arrival->equalTo(EventFinish::sole()->finished_at));
    }

    #[Test]
    public function a_claim_left_on_an_emptied_last_tile_does_not_hold_up_the_result(): void
    {
        $event = $this->event(['finish_rule' => 'STOP'], ['requires_approval' => true]);
        $last = Tile::create(['board_id' => $event->board->id, 'position' => 24, 'type' => 'NORMAL']);
        $waiting = $this->standing($event, 5);
        CompletedTile::create(['player_board_id' => $waiting->id, 'tile_id' => $last->id, 'status' => 'PENDING', 'completed_at' => now()->subDay(), 'marked_by' => $waiting->user_id]);
        $player = $this->standing($event, 23);

        $this->actingAs($player->user)->post("/events/{$event->id}/roll");

        $this->assertNotNull($event->fresh()->closed_at);
    }

    #[Test]
    public function the_first_roll_needs_nothing_done_on_an_open_start(): void
    {
        $event = $this->event();
        $user = User::factory()->create(['osrs_username' => 'Starter']);

        $this->actingAs($user)->post("/events/{$event->id}/roll")->assertSessionHas('last-roll');
    }
}
