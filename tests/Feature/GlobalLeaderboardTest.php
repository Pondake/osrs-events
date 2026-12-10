<?php

namespace Tests\Feature;

use App\Models\BingoCard;
use App\Models\BingoCompletion;
use App\Models\BoardAuthor;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventStanding;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\Tile;
use App\Models\User;
use App\Services\BingoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `/leaderboards`: totals over every listed OPEN event that has ended. Being a
 * public page that names people, what it leaves out matters as much as the
 * counting.
 */
class GlobalLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private int $position = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function player(string $name): User
    {
        return User::factory()->create(['osrs_username' => $name]);
    }

    private function event(array $attributes = []): Event
    {
        return Event::create([
            'title' => 'Finished event',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->subDays(20),
            'end_date' => now()->subDays(2),
            ...$attributes,
        ]);
    }

    private function snakesTiles(Event $event, User $user, int $count, string $status = 'APPROVED', ?User $markedBy = null): void
    {
        $board = $event->board ?? $event->board()->create(['size' => 'SIZE_5X5']);
        $playerBoard = PlayerBoard::create(['user_id' => $user->id, 'board_id' => $board->id, 'current_position' => $count]);

        for ($i = 0; $i < $count; $i++) {
            $tile = Tile::create(['board_id' => $board->id, 'position' => $this->position++, 'type' => 'NORMAL']);
            CompletedTile::create([
                'player_board_id' => $playerBoard->id,
                'tile_id' => $tile->id,
                'completed_at' => now()->subDays(3),
                'status' => $status,
                'marked_by' => ($markedBy ?? $user)->id,
            ]);
        }
    }

    private function bingoCard(Event $event): BingoCard
    {
        $card = $event->bingoCard()->create(['size' => 3, 'win_condition' => 'FULL_HOUSE']);
        app(BingoService::class)->ensureSquares($card);

        return $card->fresh();
    }

    private function race(string $metric, string $type = 'SKILL_RACE', array $attributes = []): Event
    {
        return $this->event(['type' => $type, 'metric' => $metric, 'title' => "Race {$metric}", ...$attributes]);
    }

    private function standing(Event $event, ?User $user, string $username, int $gained): void
    {
        EventStanding::create([
            'event_id' => $event->id,
            'user_id' => $user?->id,
            'username' => $username,
            'start_value' => 0,
            'gained' => $gained,
            'synced_at' => now(),
        ]);
    }

    private function props(?User $viewer = null, string $query = ''): array
    {
        $request = $viewer ? $this->actingAs($viewer) : $this;

        return $request->get('/leaderboards'.$query)->assertOk()->viewData('page')['props'];
    }

    private function names(array $board): array
    {
        return array_column($board['entries'], 'value', 'name');
    }

    #[Test]
    public function a_guest_can_read_it(): void
    {
        $this->get('/leaderboards')->assertOk();
    }

    #[Test]
    public function tiles_add_up_snakes_and_bingo_and_only_approved_ones(): void
    {
        $ann = $this->player('Ann');
        $bob = $this->player('Bob');

        $snakes = $this->event();
        $this->snakesTiles($snakes, $ann, 3);
        $this->snakesTiles($snakes, $bob, 2, 'PENDING');

        $bingo = $this->event(['type' => 'BINGO', 'mode' => 'TEAM']);
        $team = Team::create(['name' => 'Squad']);
        $squares = $this->bingoCard($bingo)->squares;
        foreach ($squares->take(2) as $square) {
            BingoCompletion::create(['bingo_square_id' => $square->id, 'team_id' => $team->id, 'marked_by' => $bob->id, 'status' => 'APPROVED']);
        }

        $tiles = $this->props()['boards']['tiles'];

        $this->assertSame(['Ann' => 3, 'Bob' => 2], $this->names($tiles));
        $this->assertSame(['snakes' => 0, 'bingo' => 2], $tiles['entries'][1]['detail']);
    }

    /** A host ticking a tile off for a solo player does not earn it. */
    #[Test]
    public function a_solo_tile_counts_for_the_player_whoever_marked_it(): void
    {
        $player = $this->player('Player');
        $host = $this->player('Host');

        $this->snakesTiles($this->event(), $player, 2, 'APPROVED', $host);

        $this->assertSame(['Player' => 2], $this->names($this->props()['boards']['tiles']));
    }

    #[Test]
    public function running_unlisted_and_restricted_events_do_not_count(): void
    {
        $ann = $this->player('Ann');

        $this->snakesTiles($this->event(['end_date' => now()->addDays(3)]), $ann, 1);
        $this->snakesTiles($this->event(['is_listed' => false]), $ann, 1);
        $this->snakesTiles($this->event(['access_mode' => 'INVITE']), $ann, 1);
        $this->snakesTiles($this->event(['access_mode' => 'GUILD', 'required_guild_id' => '123']), $ann, 1);

        $this->assertSame([], $this->props()['boards']['tiles']['entries']);
    }

    #[Test]
    public function a_closed_event_counts_before_its_end_date(): void
    {
        $ann = $this->player('Ann');
        $event = $this->event(['end_date' => now()->addDays(3)]);
        $event->forceFill(['closed_at' => now()])->save();
        $this->snakesTiles($event, $ann, 1);

        $this->assertSame(['Ann' => 1], $this->names($this->props()['boards']['tiles']));
    }

    #[Test]
    public function it_counts_events_played_and_hosted(): void
    {
        $ann = $this->player('Ann');
        $bob = $this->player('Bob');

        foreach ([$this->event(), $this->event()] as $event) {
            EventParticipant::create(['event_id' => $event->id, 'user_id' => $ann->id]);
            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $bob->id, 'is_owner' => true]);
        }

        $props = $this->props();

        $this->assertSame(['Ann' => 2], $this->names($props['boards']['played']));
        $this->assertSame(['Bob' => 2], $this->names($props['boards']['hosted']));
    }

    #[Test]
    public function ties_share_a_rank(): void
    {
        $event = $this->event();
        $this->snakesTiles($event, $this->player('Ann'), 2);
        $this->snakesTiles($event, $this->player('Bob'), 2);
        $this->snakesTiles($event, $this->player('Cat'), 1);

        $this->assertSame([1, 1, 3], array_column($this->props()['boards']['tiles']['entries'], 'rank'));
    }

    #[Test]
    public function the_viewer_sees_their_own_place(): void
    {
        $event = $this->event();
        $this->snakesTiles($event, $this->player('Ann'), 3);
        $me = $this->player('Me');
        $this->snakesTiles($event, $me, 1);

        $mine = $this->props($me)['boards']['tiles']['me'];

        $this->assertSame(2, $mine['rank']);
        $this->assertSame(2, $mine['behind']);
    }

    #[Test]
    public function the_hall_of_fame_keeps_the_biggest_gain_per_metric(): void
    {
        $first = $this->race('fishing');
        $second = $this->race('fishing');
        $this->standing($first, $this->player('Ann'), 'Ann', 1_000);
        $this->standing($second, $this->player('Bob'), 'Bob', 5_000);
        $this->standing($this->race('zulrah', 'DROP_RACE'), $this->player('Cat'), 'Cat', 40);

        $fame = collect($this->props()['fame'])->keyBy('metric');

        $this->assertSame('Bob', $fame['fishing']['name']);
        $this->assertSame(5_000, $fame['fishing']['gained']);
        $this->assertSame('boss', $fame['zulrah']['kind']);
    }

    #[Test]
    public function a_deleted_account_keeps_its_record_as_a_deleted_player(): void
    {
        $this->standing($this->race('fishing'), null, 'Gone', 9_000);

        $record = $this->props()['fame'][0];

        $this->assertNull($record['name']);
        $this->assertSame(9_000, $record['gained']);
    }

    #[Test]
    public function opting_out_hides_you_everywhere_and_the_next_record_moves_up(): void
    {
        $ann = $this->player('Ann');
        $bob = $this->player('Bob');

        $event = $this->event();
        $this->snakesTiles($event, $ann, 3);
        $this->snakesTiles($event, $bob, 1);
        $race = $this->race('fishing');
        $this->standing($race, $ann, 'Ann', 5_000);
        $this->standing($race, $bob, 'Bob', 1_000);

        $this->props();

        $this->actingAs($ann)->put('/settings/privacy', ['show_on_leaderboards' => false])->assertRedirect();

        $props = $this->props($ann);

        $this->assertSame(['Bob' => 1], $this->names($props['boards']['tiles']));
        $this->assertSame('Bob', $props['fame'][0]['name']);
        $this->assertNull($props['boards']['tiles']['me']);
        $this->assertTrue($props['viewerHidden']);
    }

    #[Test]
    public function the_privacy_page_turns_it_back_on(): void
    {
        $user = $this->player('Ann');
        $user->update(['leaderboard_opt_out_at' => now()]);

        $this->actingAs($user)->get('/settings/privacy')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/Privacy')->where('showOnLeaderboards', false));

        $this->actingAs($user)->put('/settings/privacy', ['show_on_leaderboards' => true])->assertRedirect();

        $this->assertNull($user->fresh()->leaderboard_opt_out_at);
    }

    #[Test]
    public function a_year_narrows_it_to_events_that_ended_then(): void
    {
        $ann = $this->player('Ann');
        $this->snakesTiles($this->event(['start_date' => '2025-01-01', 'end_date' => '2025-02-01']), $ann, 2);
        $this->snakesTiles($this->event(), $ann, 1);

        $props = $this->props(null, '?year=2025');

        $this->assertSame(2025, $props['year']);
        $this->assertContains(2025, $props['years']);
        $this->assertSame(['Ann' => 2], $this->names($props['boards']['tiles']));
    }
}
