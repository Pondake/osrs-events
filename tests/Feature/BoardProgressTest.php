<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\BoardMove;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\PlayerBoard;
use App\Models\Role;
use App\Models\TargetProgress;
use App\Models\Team;
use App\Models\Tile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The host's overview of where every team on a Snakes & Ladders board stands. */
class BoardProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = User::factory()->create(['osrs_username' => 'Host']);
        $this->event = Event::create([
            'title' => 'Clan clash',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        BoardAuthor::create(['event_id' => $this->event->id, 'user_id' => $this->host->id, 'is_owner' => true]);

        $board = $this->event->board()->create(['size' => 'SIZE_5X5', 'requires_approval' => true]);
        foreach (range(0, 24) as $position) {
            Tile::create([
                'board_id' => $board->id,
                'position' => $position,
                'type' => 'NORMAL',
                'title_override' => $position === 6 ? null : "Task {$position}",
                'required_count' => $position === 4 ? 5 : 1,
            ]);
        }
        $this->event->refresh();
    }

    private function team(string $name, ?int $position = null): ?PlayerBoard
    {
        $team = Team::create(['name' => $name]);
        BoardTeam::create(['event_id' => $this->event->id, 'team_id' => $team->id]);

        return $position === null ? null : PlayerBoard::create([
            'board_id' => $this->event->board->id,
            'team_id' => $team->id,
            'user_id' => User::factory()->create()->id,
            'current_position' => $position,
        ]);
    }

    private function tile(int $position): Tile
    {
        return $this->event->board->tiles()->where('position', $position)->firstOrFail();
    }

    private function claim(PlayerBoard $playerBoard, int $position, string $status): void
    {
        CompletedTile::create([
            'player_board_id' => $playerBoard->id,
            'tile_id' => $this->tile($position)->id,
            'completed_at' => now(),
            'completed_via' => 'MANUAL',
            'status' => $status,
        ]);
    }

    private function props(): array
    {
        return $this->actingAs($this->host)
            ->get("/events/{$this->event->id}/progress")
            ->assertOk()
            ->viewData('page')['props'];
    }

    #[Test]
    public function a_host_without_a_team_sees_every_team(): void
    {
        $this->team('Behind', 2);
        $this->team('Ahead', 9);
        $this->team('Not started');

        $rows = $this->props()['rows'];

        $this->assertSame(['Ahead', 'Behind', 'Not started'], array_column($rows, 'name'));
        $this->assertSame([9, 2, 0], array_column($rows, 'position'));
        $this->assertSame('Task 0', $rows[2]['task']['title']);
        $this->assertNull($rows[2]['lastRoll']);
    }

    #[Test]
    public function a_row_carries_the_count_on_the_current_tile_only(): void
    {
        $counting = $this->team('Counting', 4);
        $this->team('Fresh', 4);

        foreach ([[4, 'kc:1'], [4, 'kc:2'], [3, 'kc:3']] as [$position, $key]) {
            TargetProgress::create([
                'kind' => 'tile',
                'target_id' => $this->tile($position)->id,
                'competitor_key' => "board:{$counting->id}",
                'dedupe_key' => $key,
            ]);
        }

        $rows = collect($this->props()['rows'])->keyBy('name');

        $this->assertSame(2, $rows['Counting']['task']['done']);
        $this->assertSame(5, $rows['Counting']['task']['requiredCount']);
        $this->assertSame(0, $rows['Fresh']['task']['done']);
    }

    #[Test]
    public function the_state_follows_the_claim_on_the_current_tile(): void
    {
        $this->event->board->update(['dice_roll_limit' => 1]);

        $this->team('Working', 1);
        $this->claim($this->team('Waiting', 2), 2, 'PENDING');
        $this->claim($this->team('Refused', 3), 3, 'REJECTED');
        $this->claim($this->team('Approved', 5), 5, 'APPROVED');
        $this->team('Free tile', 6);
        $limited = $this->team('Out of rolls', 7);
        $this->claim($limited, 7, 'APPROVED');
        $limited->update(['dice_rolls_today' => 1, 'last_roll_date' => now()]);

        $props = $this->props();

        $this->assertEquals([
            'Working' => 'task',
            'Waiting' => 'pending',
            'Refused' => 'rejected',
            'Approved' => 'ready',
            'Free tile' => 'ready',
            'Out of rolls' => 'limit',
        ], array_column($props['rows'], 'state', 'name'));

        $waiting = collect($props['rows'])->firstWhere('name', 'Waiting');
        $this->assertSame([$waiting['id']], array_column($props['pending'], 'playerBoardId'));
    }

    #[Test]
    public function the_last_roll_is_the_latest_one_and_names_who_rolled(): void
    {
        $playerBoard = $this->team('Rollers', 8);
        $roller = User::factory()->create(['nickname' => 'Lucky']);

        foreach ([[1, 3, null], [2, 5, 'ladder']] as [$seq, $rolled, $jump]) {
            BoardMove::create([
                'player_board_id' => $playerBoard->id,
                'user_id' => $roller->id,
                'seq' => $seq,
                'rolled' => $rolled,
                'from_position' => 0,
                'landed_position' => $rolled,
                'to_position' => 8,
                'jump' => $jump,
            ]);
        }
        $playerBoard->update(['move_seq' => 2]);

        $roll = $this->props()['rows'][0]['lastRoll'];

        $this->assertSame([5, 'ladder', 'Lucky'], [$roll['rolled'], $roll['jump'], $roll['by']]);
    }

    #[Test]
    public function only_hosts_may_open_it(): void
    {
        $url = "/events/{$this->event->id}/progress";

        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['osrs_username' => 'Player']))->get($url)->assertForbidden();
    }

    #[Test]
    public function an_admin_who_does_not_host_may_look_but_gets_no_claims_to_review(): void
    {
        $this->claim($this->team('Waiting', 1), 1, 'PENDING');
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        $props = $this->actingAs($admin)->get("/events/{$this->event->id}/progress")->assertOk()->viewData('page')['props'];

        $this->assertSame('pending', $props['rows'][0]['state']);
        $this->assertSame([], $props['pending']);
    }

    #[Test]
    public function an_event_without_a_board_has_no_progress_page(): void
    {
        $race = Event::create(['title' => 'Race', 'type' => 'SKILL_RACE', 'metric' => 'mining', 'mode' => 'SOLO', 'access_mode' => 'OPEN']);
        BoardAuthor::create(['event_id' => $race->id, 'user_id' => $this->host->id, 'is_owner' => true]);

        $this->actingAs($this->host)->get("/events/{$race->id}/progress")->assertNotFound();
    }
}
