<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BingoCompletion;
use App\Models\BoardAccess;
use App\Models\BoardAuthor;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ParticipantRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function boardEvent(array $attributes = []): Event
    {
        $event = Event::create([
            'title' => 'Board night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            ...$attributes,
        ]);
        $event->board()->create(['size' => 'SIZE_5X5']);

        return $event->fresh();
    }

    private function host(Event $event, bool $owner = true): User
    {
        $host = User::factory()->create();
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $host->id, 'is_owner' => $owner]);

        return $host;
    }

    /** A player with a move and a completed tile behind them. */
    private function playerWithProgress(Event $event): array
    {
        $player = User::factory()->create(['osrs_username' => 'Main Sample']);
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $player->id]);
        BoardAccess::create(['event_id' => $event->id, 'user_id' => $player->id, 'access_mode' => $event->access_mode]);

        $board = PlayerBoard::create(['board_id' => $event->board->id, 'user_id' => $player->id, 'current_position' => 4]);
        $tile = Tile::create(['board_id' => $event->board->id, 'position' => 2, 'type' => 'NORMAL']);
        CompletedTile::create(['player_board_id' => $board->id, 'tile_id' => $tile->id]);

        return [$player, $board];
    }

    #[Test]
    public function a_host_removes_a_player_and_their_progress(): void
    {
        $event = $this->boardEvent(['access_mode' => 'INVITE']);
        $host = $this->host($event);
        [$player, $board] = $this->playerWithProgress($event);

        $this->actingAs($host)
            ->delete("/events/{$event->id}/participants/{$player->id}")
            ->assertSessionHas('board-save');

        $this->assertDatabaseMissing('event_participants', ['event_id' => $event->id, 'user_id' => $player->id]);
        $this->assertDatabaseMissing('board_accesses', ['event_id' => $event->id, 'user_id' => $player->id]);
        $this->assertNull($board->fresh());
        $this->assertSame(0, CompletedTile::where('player_board_id', $board->id)->count());
        $this->assertTrue(AuditLog::where('action', 'board.participant_removed')->exists());
    }

    #[Test]
    public function a_cohost_may_remove_a_player_too(): void
    {
        $event = $this->boardEvent();
        $this->host($event);
        $cohost = $this->host($event, owner: false);
        [$player] = $this->playerWithProgress($event);

        $this->actingAs($cohost)->delete("/events/{$event->id}/participants/{$player->id}")->assertSessionHas('board-save');

        $this->assertDatabaseMissing('event_participants', ['event_id' => $event->id, 'user_id' => $player->id]);
    }

    #[Test]
    public function somebody_who_does_not_run_the_event_is_refused(): void
    {
        $event = $this->boardEvent();
        $this->host($event);
        [$player, $board] = $this->playerWithProgress($event);
        $other = User::factory()->create();

        $this->actingAs($other)->delete("/events/{$event->id}/participants/{$player->id}")->assertForbidden();

        $this->assertNotNull($board->fresh());
    }

    #[Test]
    public function an_admin_who_is_not_a_host_is_refused_here(): void
    {
        $event = $this->boardEvent();
        $this->host($event);
        [$player] = $this->playerWithProgress($event);
        $admin = User::factory()->create();
        $admin->assignRole(\App\Models\Role::findOrCreate('ADMIN', 'web'));

        $this->actingAs($admin)->delete("/events/{$event->id}/participants/{$player->id}")->assertForbidden();
    }

    #[Test]
    public function a_host_cannot_be_removed(): void
    {
        $event = $this->boardEvent();
        $owner = $this->host($event);
        $cohost = $this->host($event, owner: false);

        $this->actingAs($owner)
            ->delete("/events/{$event->id}/participants/{$cohost->id}")
            ->assertSessionHas('board-save-error', trans('participants.remove_host_refused'));

        $this->assertDatabaseHas('board_authors', ['event_id' => $event->id, 'user_id' => $cohost->id]);
    }

    #[Test]
    public function removing_a_team_member_leaves_the_team_board_alone(): void
    {
        $event = $this->boardEvent(['mode' => 'TEAM']);
        $host = $this->host($event);

        $team = Team::create(['name' => 'Iron Squad']);
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);
        $player = User::factory()->create();
        TeamMember::create(['team_id' => $team->id, 'user_id' => $player->id, 'role' => 'MEMBER']);
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $player->id]);
        $teamBoard = PlayerBoard::create(['board_id' => $event->board->id, 'team_id' => $team->id, 'current_position' => 7]);

        $this->actingAs($host)->delete("/events/{$event->id}/participants/{$player->id}")->assertSessionHas('board-save');

        $this->assertNotNull($teamBoard->fresh());
        $this->assertDatabaseMissing('event_participants', ['event_id' => $event->id, 'user_id' => $player->id]);
    }

    #[Test]
    public function removing_a_solo_bingo_player_takes_their_squares_with_them(): void
    {
        $event = Event::create(['title' => 'Bingo', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true]);
        $card = $event->bingoCard()->create(['size' => 3]);
        $square = $card->squares()->create(['position' => 0, 'title_override' => 'Kill a goblin']);
        $host = $this->host($event);
        $player = User::factory()->create();
        $bystander = User::factory()->create();
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $player->id]);

        BingoCompletion::create(['bingo_square_id' => $square->id, 'user_id' => $player->id, 'marked_by' => $player->id]);
        BingoCompletion::create(['bingo_square_id' => $square->id, 'user_id' => $bystander->id, 'marked_by' => $bystander->id]);

        $this->actingAs($host)->delete("/events/{$event->id}/participants/{$player->id}")->assertSessionHas('board-save');

        $this->assertSame(0, BingoCompletion::where('user_id', $player->id)->count());
        $this->assertSame(1, BingoCompletion::where('user_id', $bystander->id)->count());
    }
}
