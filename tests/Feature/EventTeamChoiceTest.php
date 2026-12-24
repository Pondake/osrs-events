<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\BoardInvite;
use App\Models\BoardTeam;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\PlayerBoard;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\BattleshipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Teams a host makes for one event, and players picking one of them. */
class EventTeamChoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $host;

    private Event $event;

    private function teamEvent(array $attributes = []): void
    {
        $this->host = User::factory()->create(['osrs_username' => 'Host']);
        $this->event = Event::create([
            'title' => 'Clan night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->addDay(),
            'end_date' => now()->addWeek(),
            ...$attributes,
        ]);

        if ($this->event->type === 'SNAKES_LADDERS') {
            $this->event->board()->create(['size' => 'SIZE_5X5']);
        }

        BoardAuthor::create(['event_id' => $this->event->id, 'user_id' => $this->host->id, 'is_owner' => true]);
    }

    private function eventTeam(string $name): Team
    {
        $this->actingAs($this->host)->postJson("/events/{$this->event->id}/teams", ['name' => $name])->assertOk();

        return Team::where('name', $name)->firstOrFail();
    }

    private function player(): User
    {
        return User::factory()->create(['osrs_username' => fake()->unique()->lexify('Player????')]);
    }

    private function join(User $user, ?Team $team = null)
    {
        return $this->actingAs($user)->post("/events/{$this->event->id}/join", $team ? ['team_id' => $team->id] : []);
    }

    /** @return list<string> */
    private function teamsOf(User $user): array
    {
        return TeamMember::where('user_id', $user->id)->pluck('team_id')->all();
    }

    #[Test]
    public function a_host_makes_a_team_without_being_in_it_and_still_runs_it(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');

        $this->assertSame($this->event->id, $team->event_id);
        $this->assertSame(0, $team->members()->count());
        $this->assertTrue($this->event->eventTeams()->where('team_id', $team->id)->exists());

        $this->actingAs($this->host)->patch("/teams/{$team->id}", ['name' => 'Crimsons'])->assertSessionHas('board-save');
        $this->assertSame('Crimsons', $team->fresh()->name);
    }

    #[Test]
    public function somebody_who_does_not_host_the_event_cannot_make_or_rename_its_teams(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $player = $this->player();

        $this->actingAs($player)->postJson("/events/{$this->event->id}/teams", ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($player)->patch("/teams/{$team->id}", ['name' => 'Mine'])->assertForbidden();
    }

    #[Test]
    public function an_event_team_is_not_offered_anywhere_else(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $player = $this->player();
        $this->join($player, $team);

        $this->assertFalse(Team::visibleTo($player)->whereKey($team->id)->exists());
        $this->assertFalse(Team::visibleTo($this->host)->whereKey($team->id)->exists());

        $other = Event::create(['title' => 'Other', 'type' => 'SNAKES_LADDERS', 'mode' => 'TEAM', 'access_mode' => 'OPEN', 'is_listed' => true]);
        BoardAuthor::create(['event_id' => $other->id, 'user_id' => $this->host->id, 'is_owner' => true]);
        $this->actingAs($this->host)->postJson("/events/{$other->id}/teams", ['team_id' => $team->id])->assertForbidden();
    }

    #[Test]
    public function a_player_picks_a_team_when_joining(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $player = $this->player();

        $this->join($player)->assertSessionHas('board-save-error');
        $this->assertDatabaseMissing('event_participants', ['user_id' => $player->id]);

        $this->join($player, $team)->assertSessionHas('board-save', trans('events.joined'));
        $this->assertSame([$team->id], $this->teamsOf($player));
        $this->assertDatabaseHas('event_participants', ['user_id' => $player->id]);
        $this->assertTrue(PlayerBoard::where('team_id', $team->id)->exists());
    }

    #[Test]
    public function a_player_changes_teams_until_the_start_and_not_after(): void
    {
        $this->teamEvent();
        [$reds, $blues] = [$this->eventTeam('Reds'), $this->eventTeam('Blues')];
        $player = $this->player();

        $this->join($player, $reds);
        $this->join($player, $blues)->assertSessionHas('board-save', trans('events.team_changed'));
        $this->assertSame([$blues->id], $this->teamsOf($player));

        $this->event->update(['start_date' => now()->subHour()]);
        $this->join($player, $reds)->assertSessionHas('board-save-error', trans('events.team_change_closed'));
        $this->assertSame([$blues->id], $this->teamsOf($player));

        $late = $this->player();
        $this->join($late, $reds);
        $this->assertSame([$reds->id], $this->teamsOf($late));
    }

    #[Test]
    public function a_player_cannot_pick_a_team_that_was_taken_off_the_event(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        TeamMember::create(['team_id' => $team->id, 'user_id' => $this->player()->id]);
        $this->actingAs($this->host)->deleteJson("/events/{$this->event->id}/teams/{$team->id}")->assertOk();

        $player = $this->player();
        $this->join($player, $team)->assertSessionHas('board-save-error', trans('events.team_gone'));
        $this->assertSame([], $this->teamsOf($player));
    }

    #[Test]
    public function an_empty_team_goes_when_it_is_removed_and_one_with_players_can_be_put_back(): void
    {
        $this->teamEvent();
        [$empty, $used] = [$this->eventTeam('Empty'), $this->eventTeam('Used')];
        $this->join($this->player(), $used);

        foreach ([$empty, $used] as $team) {
            $this->actingAs($this->host)->deleteJson("/events/{$this->event->id}/teams/{$team->id}")->assertOk();
        }

        $this->assertNull($empty->fresh());
        $this->actingAs($this->host)->getJson("/events/{$this->event->id}/teams")->assertJsonPath('available.0.id', $used->id);
        $this->actingAs($this->host)->postJson("/events/{$this->event->id}/teams", ['team_id' => $used->id])->assertOk();
        $this->assertSame(1, $used->members()->count());
    }

    #[Test]
    public function with_the_choice_off_players_wait_until_the_host_assigns_them(): void
    {
        $this->teamEvent(['players_pick_team' => false]);
        [$reds, $blues] = [$this->eventTeam('Reds'), $this->eventTeam('Blues')];
        $player = $this->player();

        $this->join($player, $reds)->assertSessionHas('board-save-error', trans('events.team_host_assigns'));
        $this->join($player)->assertSessionHas('board-save');
        $this->assertDatabaseHas('event_participants', ['user_id' => $player->id]);
        $this->assertSame([], $this->teamsOf($player));

        $url = "/events/{$this->event->id}/participants/{$player->id}/team";
        $this->actingAs($player)->put($url, ['team_id' => $reds->id])->assertForbidden();

        foreach ([$reds, $blues] as $team) {
            $this->actingAs($this->host)->put($url, ['team_id' => $team->id])->assertSessionHas('board-save');
            $this->assertSame([$team->id], $this->teamsOf($player));
        }

        $this->actingAs($this->host)->put($url, ['team_id' => null])->assertSessionHas('board-save');
        $this->assertSame([], $this->teamsOf($player));
    }

    #[Test]
    public function a_host_puts_themselves_on_a_team_without_joining_first(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $url = "/events/{$this->event->id}/participants/{$this->host->id}/team";

        $this->actingAs($this->host)->put($url, ['team_id' => $team->id])->assertSessionHas('board-save');
        $this->assertSame([$team->id], $this->teamsOf($this->host));
        $this->assertDatabaseHas('event_participants', ['user_id' => $this->host->id]);

        $this->actingAs($this->host)->put($url, ['team_id' => null])->assertSessionHas('board-save');
        $this->assertSame([], $this->teamsOf($this->host));
        $this->assertDatabaseMissing('event_participants', ['user_id' => $this->host->id]);
    }

    #[Test]
    public function a_host_can_only_assign_players_and_teams_of_this_event(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $clan = Team::create(['name' => 'Clan']);
        BoardTeam::create(['event_id' => $this->event->id, 'team_id' => $clan->id]);

        $stranger = $this->player();
        $this->actingAs($this->host)->put("/events/{$this->event->id}/participants/{$stranger->id}/team", ['team_id' => $team->id])->assertSessionHas('board-save-error');
        $this->assertSame([], $this->teamsOf($stranger));

        $player = $this->player();
        $this->join($player, $team);
        $this->actingAs($this->host)->put("/events/{$this->event->id}/participants/{$player->id}/team", ['team_id' => $clan->id])->assertSessionHas('board-save-error');
        $this->assertSame([$team->id], $this->teamsOf($player));

        $clanMember = $this->player();
        TeamMember::create(['team_id' => $clan->id, 'user_id' => $clanMember->id]);
        $this->join($clanMember, $team)->assertSessionHas('board-save-error', trans('events.team_already'));
        $this->assertSame([$clan->id], $this->teamsOf($clanMember));
    }

    #[Test]
    public function leaving_or_being_removed_frees_the_place_in_the_team(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        [$leaver, $removed, $stays] = [$this->player(), $this->player(), $this->player()];
        foreach ([$leaver, $removed, $stays] as $player) {
            $this->join($player, $team);
        }

        $this->actingAs($leaver)->delete("/events/{$this->event->id}/join")->assertSessionHas('board-save');
        $this->actingAs($this->host)->delete("/events/{$this->event->id}/participants/{$removed->id}")->assertSessionHas('board-save');

        $this->assertSame([$stays->id], $team->members()->pluck('user_id')->all());
        $this->assertTrue(PlayerBoard::where('team_id', $team->id)->exists());
    }

    #[Test]
    public function an_invite_leads_to_the_team_choice(): void
    {
        $this->teamEvent(['access_mode' => 'INVITE']);
        $team = $this->eventTeam('Reds');
        BoardInvite::create(['event_id' => $this->event->id, 'token' => 'tok', 'short_code' => 'ABC123', 'created_by' => $this->host->id]);

        [$byLink, $byCode, $uninvited] = [$this->player(), $this->player(), $this->player()];
        $chooser = route('events.show', [$this->event, 'join' => 1]);

        $this->actingAs($byLink)->get("/events/{$this->event->id}/join/tok")->assertRedirect($chooser);
        $this->actingAs($byCode)->post("/events/{$this->event->id}/join", ['token_or_code' => 'ABC123'])->assertRedirect($chooser);
        $this->join($byCode, $team)->assertSessionHas('board-save');

        $this->join($uninvited, $team)->assertSessionHasErrors('access');
        $this->assertSame([], $this->teamsOf($uninvited));
    }

    #[Test]
    public function the_page_offers_the_teams_and_never_an_email_address(): void
    {
        $this->teamEvent();
        $team = $this->eventTeam('Reds');
        $this->join(User::factory()->create(['osrs_username' => 'Mailer', 'nickname' => null, 'discord_username' => null, 'email' => 'secret@example.com']), $team);

        $this->actingAs($this->player())->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('teamEntry.choices.0.id', $team->id)
                ->where('teamEntry.choices.0.memberCount', 1)
                ->where('teamEntry.choices.0.members', []));
    }

    #[Test]
    public function a_visitor_without_an_account_learns_whether_there_is_a_team_to_pick(): void
    {
        $this->teamEvent();
        $url = "/events/{$this->event->id}";
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('teamEntry.playersPick', false));

        $this->eventTeam('Reds');
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teamEntry.playersPick', true)
            ->where('teamEntry.choices', []));

        $this->event->update(['players_pick_team' => false]);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teamEntry.playersPick', false)
            ->where('teamEntry.hostAssigns', true));
    }

    #[Test]
    public function creating_an_event_makes_its_new_teams_too(): void
    {
        $host = User::factory()->create();
        Role::findOrCreate('ADMIN', 'web');
        $host->assignRole('ADMIN');

        $this->actingAs($host)->post('/events', [
            'title' => 'Fresh', 'type' => 'SNAKES_LADDERS', 'mode' => 'TEAM', 'size' => 'SIZE_5X5',
            'start_date' => now()->addDay()->toIso8601String(), 'end_date' => now()->addWeek()->toIso8601String(),
            'players_pick_team' => false,
            'new_teams' => [['name' => 'Reds'], ['name' => 'Blues', 'icon_url' => null]],
        ])->assertSessionHasNoErrors();

        $event = Event::where('title', 'Fresh')->firstOrFail();
        $this->assertFalse($event->players_pick_team);
        $this->assertSame(['Blues', 'Reds'], Team::where('event_id', $event->id)->orderBy('name')->pluck('name')->all());
        $this->assertSame(2, $event->eventTeams()->count());
        $this->assertSame(0, TeamMember::count());
    }

    #[Test]
    public function in_a_battle_nobody_changes_sides_after_seeing_a_fleet(): void
    {
        $this->teamEvent(['type' => 'BATTLESHIP']);
        $sea = $this->event->battleSea()->create(['size' => 8]);
        [$reds, $blues] = [$this->eventTeam('Reds'), $this->eventTeam('Blues')];
        $this->actingAs($this->host)->postJson("/events/{$this->event->id}/teams", ['name' => 'Third'])->assertUnprocessable();

        $player = $this->player();
        $this->join($player, $reds);
        $this->assertTrue(app(BattleshipService::class)->isCaptain($reds, $player));
        $this->assertFalse(app(BattleshipService::class)->isCaptain($blues, $player));

        $sea->ships()->create(['team_id' => $reds->id, 'name' => 'x', 'length' => 2, 'position' => 1, 'vertical' => false]);

        $this->join($player, $blues)->assertSessionHas('board-save-error', trans('events.team_change_closed'));
        $this->actingAs($player)->delete("/events/{$this->event->id}/join")->assertSessionHas('board-save-error', trans('events.leave_has_fleet'));
        $this->assertSame([$reds->id], $this->teamsOf($player));
        $this->assertTrue(EventParticipant::where('user_id', $player->id)->exists());

        $url = "/events/{$this->event->id}/participants/{$this->host->id}/team";
        $this->actingAs($this->host)->put($url, ['team_id' => $reds->id])->assertSessionHas('board-save');
        $this->actingAs($this->host)->put($url, ['team_id' => $blues->id])->assertSessionHas('board-save-error', trans('events.team_change_closed'));
        $this->assertSame([$reds->id], $this->teamsOf($this->host));
    }
}
