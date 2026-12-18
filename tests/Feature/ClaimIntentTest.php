<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Services\BingoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Claiming and withdrawing share one endpoint per type. On a team board two
 * members (or a member and the RuneLite plugin) act on the same tile, so a
 * page that is a step behind must not turn "claim" into "withdraw my
 * teammate's claim", or "withdraw" into a fresh claim.
 */
class ClaimIntentTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: Event} */
    private function teamEvent(string $type): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);
        $first = User::factory()->create(['osrs_username' => 'First']);
        $second = User::factory()->create(['osrs_username' => 'Second']);

        $event = Event::create([
            'title' => 'Team night',
            'type' => $type,
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $team = Team::create(['name' => 'Toys']);
        foreach ([$first, $second] as $member) {
            TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id]);
        }
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        return [$first, $second, $event->fresh()];
    }

    private function tile(Event $event): Tile
    {
        $event->board()->create(['size' => 'SIZE_5X5', 'requires_approval' => false]);

        return Tile::create(['board_id' => $event->fresh()->board->id, 'position' => 0, 'type' => 'NORMAL', 'title_override' => 'Kill Zulrah']);
    }

    #[Test]
    public function a_teammate_completing_a_tile_already_completed_leaves_it_completed(): void
    {
        [$first, $second, $event] = $this->teamEvent('SNAKES_LADDERS');
        $tile = $this->tile($event);

        $this->actingAs($first)->post("/events/{$event->id}/tiles/{$tile->id}/toggle", ['claim' => true]);
        $this->actingAs($second)->post("/events/{$event->id}/tiles/{$tile->id}/toggle", ['claim' => true])
            ->assertSessionHas('board-save-error', trans('board.already_claimed'));

        $this->assertSame(1, CompletedTile::where('tile_id', $tile->id)->count());
    }

    #[Test]
    public function withdrawing_a_tile_nobody_holds_does_not_claim_it(): void
    {
        [$first, , $event] = $this->teamEvent('SNAKES_LADDERS');
        $tile = $this->tile($event);

        $this->actingAs($first)->post("/events/{$event->id}/tiles/{$tile->id}/toggle", ['withdraw' => true])->assertRedirect();

        $this->assertSame(0, CompletedTile::where('tile_id', $tile->id)->count());
    }

    #[Test]
    public function a_teammate_claiming_a_square_already_claimed_leaves_the_claim(): void
    {
        [$first, $second, $event] = $this->teamEvent('BINGO');
        $card = $event->bingoCard()->create(['size' => 3, 'win_condition' => 'LINE', 'requires_approval' => false]);
        app(BingoService::class)->ensureSquares($card);
        $square = $card->squares()->where('position', 0)->firstOrFail();

        $this->actingAs($first)->post("/events/{$event->id}/bingo/squares/{$square->id}/claim", ['claim' => true]);
        $this->actingAs($second)->post("/events/{$event->id}/bingo/squares/{$square->id}/claim", ['claim' => true])
            ->assertSessionHas('board-save-error', trans('bingo.already_claimed'));

        $this->assertSame(1, $square->completions()->count());
    }

    #[Test]
    public function withdrawing_a_square_nobody_holds_does_not_claim_it(): void
    {
        [$first, , $event] = $this->teamEvent('BINGO');
        $card = $event->bingoCard()->create(['size' => 3, 'win_condition' => 'LINE', 'requires_approval' => false]);
        app(BingoService::class)->ensureSquares($card);
        $square = $card->squares()->where('position', 0)->firstOrFail();

        $this->actingAs($first)->post("/events/{$event->id}/bingo/squares/{$square->id}/claim", ['withdraw' => true])->assertRedirect();

        $this->assertSame(0, $square->completions()->count());
    }
}
