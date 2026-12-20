<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BoardAuthor;
use App\Models\BoardMove;
use App\Models\BoardTeam;
use App\Models\Event;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Every roll on a Snakes & Ladders board is kept, so the route a piece took can be drawn. */
class BoardRouteTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event} */
    private function board(string $mode = 'SOLO', string $access = 'OPEN'): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Route night',
            'type' => 'SNAKES_LADDERS',
            'mode' => $mode,
            'access_mode' => $access,
            'is_listed' => true,
        ]);

        $board = $event->board()->create(['size' => 'SIZE_5X5']);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        for ($position = 0; $position < $board->tileCount(); $position++) {
            Tile::create(['board_id' => $board->id, 'position' => $position, 'type' => 'NORMAL']);
        }

        return [$owner, $event->fresh()];
    }

    private static function partial(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'BoardShow',
            'X-Inertia-Partial-Data' => 'routes',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
    }

    #[Test]
    public function every_roll_is_recorded_in_order(): void
    {
        [$owner, $event] = $this->board();

        Tile::where('board_id', $event->board->id)
            ->whereBetween('position', [1, 6])
            ->update(['type' => 'LADDER', 'target_position' => 15]);

        $this->actingAs($owner)->post("/events/{$event->id}/roll");
        $this->actingAs($owner)->post("/events/{$event->id}/roll");

        $moves = BoardMove::orderBy('seq')->get();

        $this->assertCount(2, $moves);
        $this->assertSame([1, 2], $moves->pluck('seq')->all());
        $this->assertSame(0, $moves[0]->from_position);
        $this->assertSame($moves[0]->from_position + $moves[0]->rolled, $moves[0]->landed_position);
        $this->assertSame(15, $moves[0]->to_position);
        $this->assertSame('ladder', $moves[0]->jump);
        $this->assertSame(15, $moves[1]->from_position);
        $this->assertSame($owner->id, $moves[0]->user_id);
        $this->assertSame($moves[1]->seq, PlayerBoard::first()->move_seq);
    }

    #[Test]
    public function a_team_move_remembers_which_member_rolled(): void
    {
        [$owner, $event] = $this->board('TEAM');

        $team = Team::create(['name' => 'Blue']);
        $mate = User::factory()->create(['osrs_username' => 'Mate']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => 'OWNER']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $mate->id, 'role' => 'MEMBER']);
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $this->actingAs($owner)->post("/events/{$event->id}/roll");
        $this->actingAs($mate)->post("/events/{$event->id}/roll");

        $this->assertSame([$owner->id, $mate->id], BoardMove::orderBy('seq')->pluck('user_id')->all());
    }

    #[Test]
    public function routes_are_only_sent_when_asked_for(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)->post("/events/{$event->id}/roll");
        $playerBoard = PlayerBoard::first();

        $this->actingAs($owner)->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->missing('routes'));

        $this->actingAs($owner)->get("/events/{$event->id}", self::partial())
            ->assertJsonCount(1, "props.routes.{$playerBoard->id}")
            ->assertJsonPath("props.routes.{$playerBoard->id}.0.seq", 1)
            ->assertJsonPath("props.routes.{$playerBoard->id}.0.from", 0)
            ->assertJsonPath("props.routes.{$playerBoard->id}.0.by", $owner->displayName());
    }

    #[Test]
    public function a_route_on_an_anonymous_board_does_not_say_who_rolled(): void
    {
        [$owner, $event] = $this->board('SOLO', 'INVITE');

        $playerBoard = PlayerBoard::create(['user_id' => $owner->id, 'board_id' => $event->board->id, 'current_position' => 3]);
        BoardMove::create([
            'player_board_id' => $playerBoard->id, 'user_id' => $owner->id, 'seq' => 1, 'rolled' => 3,
            'from_position' => 0, 'landed_position' => 3, 'to_position' => 3,
        ]);

        $this->get("/events/{$event->id}", self::partial())
            ->assertJsonPath("props.routes.{$playerBoard->id}.0.rolled", 3)
            ->assertJsonPath("props.routes.{$playerBoard->id}.0.by", null);
    }

    #[Test]
    public function a_route_goes_with_its_piece(): void
    {
        [$owner, $event] = $this->board();

        $this->actingAs($owner)->post("/events/{$event->id}/roll");
        PlayerBoard::first()->delete();

        $this->assertSame(0, BoardMove::count());
    }

    #[Test]
    public function a_route_outlives_the_account_that_rolled_it_without_its_name(): void
    {
        [$owner, $event] = $this->board('TEAM');

        $team = Team::create(['name' => 'Blue']);
        $mate = User::factory()->create(['osrs_username' => 'Mate']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => 'OWNER']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $mate->id, 'role' => 'MEMBER']);
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $this->actingAs($mate)->post("/events/{$event->id}/roll");
        $this->actingAs($owner)->post("/events/{$event->id}/roll");

        app(AccountDeletionService::class)->delete($mate->fresh());

        $this->assertSame(2, BoardMove::count());
        $this->assertSame([null, $owner->id], BoardMove::orderBy('seq')->pluck('user_id')->all());
    }
}
