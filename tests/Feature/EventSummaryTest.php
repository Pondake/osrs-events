<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BingoCompletion;
use App\Models\BoardMove;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\LostTile;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Services\BingoService;
use App\Services\EventSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Who did what in a finished event, behind the summary dialog on the event page. */
class EventSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function board(string $mode = 'TEAM', bool $ended = true, string $access = 'OPEN'): Event
    {
        $event = Event::create([
            'title' => 'Summary night',
            'type' => 'SNAKES_LADDERS',
            'mode' => $mode,
            'access_mode' => $access,
            'is_listed' => true,
            'start_date' => now()->subDays(5),
            'end_date' => $ended ? now()->subDay() : now()->addDay(),
        ]);
        $board = $event->board()->create(['size' => 'SIZE_5X5']);

        for ($position = 0; $position < $board->tileCount(); $position++) {
            Tile::create(['board_id' => $board->id, 'position' => $position, 'type' => 'NORMAL', 'title_override' => "Task {$position}"]);
        }

        return $event->fresh();
    }

    /** @return array{0: PlayerBoard, 1: list<User>} */
    private function team(Event $event, string $name, array $members, int $position = 5): array
    {
        $team = Team::create(['name' => $name]);
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $users = array_map(function (string $nickname) use ($team) {
            $user = User::factory()->create(['nickname' => $nickname, 'osrs_username' => $nickname]);
            TeamMember::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => 'MEMBER']);

            return $user;
        }, $members);

        $playerBoard = PlayerBoard::create([
            'user_id' => $users[0]->id,
            'team_id' => $team->id,
            'board_id' => $event->board->id,
            'current_position' => $position,
        ]);

        return [$playerBoard, $users];
    }

    private function complete(PlayerBoard $playerBoard, int $position, User $by, string $status = 'APPROVED', int $daysAgo = 3): void
    {
        CompletedTile::create([
            'player_board_id' => $playerBoard->id,
            'tile_id' => $playerBoard->board->tiles()->where('position', $position)->value('id'),
            'completed_at' => now()->subDays($daysAgo),
            'status' => $status,
            'marked_by' => $by->id,
        ]);
    }

    private function summary(Event $event, bool $named = true): ?array
    {
        return app(EventSummaryService::class)->for($event->fresh(), $named);
    }

    #[Test]
    public function it_counts_approved_tiles_per_member_and_names_the_mvp(): void
    {
        $event = $this->board();
        [$reds, [$ann, $bob]] = $this->team($event, 'Reds', ['Ann', 'Bob']);
        [$blues, [$cat]] = $this->team($event, 'Blues', ['Cat'], 9);

        $this->complete($reds, 0, $ann);
        $this->complete($reds, 1, $ann);
        $this->complete($reds, 2, $bob, daysAgo: 2);
        $this->complete($reds, 3, $bob, 'PENDING');
        $this->complete($reds, 4, $bob, 'REJECTED');
        $this->complete($blues, 0, $cat);

        $summary = $this->summary($event);

        $this->assertTrue($summary['complete']);
        $this->assertSame(['Blues', 'Reds'], array_column($summary['competitors'], 'name'));
        $this->assertSame([['name' => 'Ann', 'tiles' => 2], ['name' => 'Bob', 'tiles' => 1]], $summary['competitors'][1]['members']);
        $this->assertSame(['Ann'], array_column($summary['mvps'], 'name'));
        $this->assertSame('Reds', $summary['mvps'][0]['team']);
        $this->assertSame(['date' => now()->subDays(3)->toDateString(), 'tiles' => 3], $summary['busiestDay']);
    }

    #[Test]
    public function equal_counts_share_the_mvp(): void
    {
        $event = $this->board();
        [$reds, [$ann, $bob]] = $this->team($event, 'Reds', ['Ann', 'Bob']);
        $this->complete($reds, 0, $ann);
        $this->complete($reds, 1, $bob);

        $this->assertEqualsCanonicalizing(['Ann', 'Bob'], array_column($this->summary($event)['mvps'], 'name'));
    }

    #[Test]
    public function a_snake_keeps_the_tiles_it_takes_and_they_still_count(): void
    {
        $event = $this->board(ended: false);
        [$reds, [$ann]] = $this->team($event, 'Reds', ['Ann'], 10);
        $this->complete($reds, 1, $ann);
        $this->complete($reds, 5, $ann);
        $this->complete($reds, 10, $ann);
        Tile::where('board_id', $event->board->id)->whereBetween('position', [11, 16])->update(['type' => 'SNAKE', 'target_position' => 4]);

        $this->actingAs($ann)->post("/events/{$event->id}/roll")->assertSessionHas('last-roll');

        $this->assertSame(1, CompletedTile::count());
        $this->assertSame(2, LostTile::count());
        $this->assertSame(2, BoardMove::sole()->tiles_lost);

        $event->forceFill(['closed_at' => now()])->save();
        $summary = $this->summary($event);

        $this->assertTrue($summary['complete']);
        $this->assertSame(3, $summary['mvps'][0]['tiles']);
        $this->assertSame(['name' => 'Reds', 'tiles' => 2], $summary['mostLost']);
        $this->assertSame(['rolls' => 1, 'ladders' => 0, 'snakes' => 1], $summary['competitors'][0]['stats']);
    }

    #[Test]
    public function an_event_with_an_uncounted_snake_has_no_mvp(): void
    {
        $event = $this->board();
        [$reds, [$ann]] = $this->team($event, 'Reds', ['Ann']);
        $this->complete($reds, 0, $ann);
        BoardMove::create(['player_board_id' => $reds->id, 'seq' => 1, 'rolled' => 2, 'from_position' => 5, 'landed_position' => 7, 'to_position' => 5, 'jump' => 'snake']);

        $summary = $this->summary($event);

        $this->assertFalse($summary['complete']);
        $this->assertSame([], $summary['mvps']);
        $this->assertNull($summary['competitors'][0]['stats']);
    }

    #[Test]
    public function rolls_from_before_moves_were_saved_leave_no_mvp_either(): void
    {
        $event = $this->board();
        [$reds, [$ann]] = $this->team($event, 'Reds', ['Ann']);
        $this->complete($reds, 0, $ann);
        $reds->forceFill(['move_seq' => 4])->save();

        $this->assertFalse($this->summary($event)['complete']);
    }

    #[Test]
    public function a_reader_who_may_not_see_names_gets_none(): void
    {
        $event = $this->board();
        [$reds, [$ann]] = $this->team($event, 'Reds', ['Ann']);
        $this->complete($reds, 0, $ann);

        $json = json_encode($this->summary($event, false));

        $this->assertStringNotContainsString('Ann', $json);
        $this->assertStringNotContainsString('Reds', $json);
        $this->assertStringContainsString('"tiles":1', $json);
    }

    #[Test]
    public function bingo_counts_the_member_who_claimed(): void
    {
        $event = Event::create([
            'title' => 'Bingo', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true,
            'start_date' => now()->subDays(3), 'end_date' => now()->subDay(),
        ]);
        $card = $event->bingoCard()->create(['size' => 3, 'win_condition' => 'LINE']);
        app(BingoService::class)->ensureSquares($card);
        $ann = User::factory()->create(['nickname' => 'Ann']);
        $bob = User::factory()->create(['nickname' => 'Bob']);

        foreach ([[0, $ann, 'APPROVED'], [1, $ann, 'APPROVED'], [2, $bob, 'APPROVED'], [3, $bob, 'PENDING']] as [$position, $user, $status]) {
            BingoCompletion::create([
                'bingo_square_id' => $card->squares()->where('position', $position)->value('id'),
                'user_id' => $user->id, 'marked_by' => $user->id, 'status' => $status, 'claimed_at' => now()->subDays(2),
            ]);
        }

        $summary = $this->summary($event);

        $this->assertSame([['Ann', 2], ['Bob', 1]], array_map(fn ($c) => [$c['name'], $c['tiles']], $summary['competitors']));
        $this->assertSame(2, $summary['mvps'][0]['tiles']);
        $this->assertNull($summary['busiestDay']);
    }

    #[Test]
    public function a_deleted_account_keeps_its_tiles_without_a_name(): void
    {
        $event = $this->board();
        [$reds, [$ann, $bob]] = $this->team($event, 'Reds', ['Ann', 'Bob']);
        $this->complete($reds, 0, $bob);
        $this->complete($reds, 1, $bob);
        $this->complete($reds, 2, $ann);
        $bob->delete();

        $summary = $this->summary($event);

        $this->assertSame(3, $summary['competitors'][0]['tiles']);
        $this->assertSame(['Ann'], array_column($summary['mvps'], 'name'));
    }

    #[Test]
    public function the_page_sends_it_on_request_and_only_once_the_event_is_over(): void
    {
        $running = $this->board(ended: false);
        $this->assertNull($this->summary($running));

        $event = $this->board();
        [$reds, [$ann]] = $this->team($event, 'Reds', ['Ann']);
        $this->complete($reds, 0, $ann);

        $this->get("/events/{$event->id}")->assertInertia(fn ($page) => $page->missing('summary'));
        $this->get("/events/{$event->id}", [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'BoardShow',
            'X-Inertia-Partial-Data' => 'summary',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk()->assertJsonPath('props.summary.mvps.0.name', 'Ann');
    }
}
