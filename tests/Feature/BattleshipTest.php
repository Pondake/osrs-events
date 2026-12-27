<?php

namespace Tests\Feature;

use App\Events\Channels\BattleshipChannel;
use App\Models\AuditLog;
use App\Models\BattleSea;
use App\Models\BattleShot;
use App\Models\BattleSquare;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\EventBlueprint;
use App\Models\EventFinish;
use App\Models\Permission;
use App\Models\PluginToken;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\BattleshipService;
use App\Services\EventSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BattleshipTest extends TestCase
{
    use RefreshDatabase;

    /** Rows A1-D1, A2-C2, A3-C3 and A4-B4: positions 0-3, 8-10, 16-18, 24-25. */
    private const CORNER = [
        ['name' => 'SLOOP', 'position' => 0, 'vertical' => false],
        ['name' => 'SKIFF', 'position' => 8, 'vertical' => false],
        ['name' => 'LONGBOAT', 'position' => 16, 'vertical' => false],
        ['name' => 'RAFT', 'position' => 24, 'vertical' => false],
    ];

    private const CORNER_CELLS = [0, 1, 2, 3, 8, 9, 10, 16, 17, 18, 24, 25];

    private Event $event;

    private BattleSea $sea;

    private User $host;

    private User $redCaptain;

    private User $redMember;

    private User $blueCaptain;

    private Team $reds;

    private Team $blues;

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = User::factory()->create();
        [$this->redCaptain, $this->reds] = $this->team('Reds');
        [$this->blueCaptain, $this->blues] = $this->team('Blues');
        $this->redMember = User::factory()->create(['osrs_username' => 'Red Mate']);
        TeamMember::create(['team_id' => $this->reds->id, 'user_id' => $this->redMember->id, 'role' => 'MEMBER']);

        $this->event = Event::create([
            'title' => 'Winter Broadside',
            'type' => 'BATTLESHIP',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'finish_rule' => 'STOP',
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(8),
        ]);
        BoardAuthor::create(['event_id' => $this->event->id, 'user_id' => $this->host->id, 'is_owner' => true]);
        $this->event->eventTeams()->createMany([['team_id' => $this->reds->id], ['team_id' => $this->blues->id]]);
        $this->sea = $this->event->battleSea()->create(['size' => 8, 'requires_approval' => false, 'free_shot_every' => 10]);
        app(BattleshipService::class)->ensureSquares($this->sea);
        $this->sea->squares()->each(fn (BattleSquare $s) => $s->update(['title_override' => "Task {$s->position}"]));
    }

    /** @return array{0: User, 1: Team} */
    private function team(string $name): array
    {
        $captain = User::factory()->create(['osrs_username' => "{$name} Cap"]);
        $team = Team::create(['name' => $name]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $captain->id, 'role' => 'OWNER']);

        return [$captain, $team];
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        Role::findOrCreate('ADMIN', 'web');
        $admin->assignRole('ADMIN');

        return $admin;
    }

    private function place(User $user, array $ships = self::CORNER, bool $lock = true)
    {
        return $this->actingAs($user)->put("/events/{$this->event->id}/battleship/fleet", ['ships' => $ships, 'lock' => $lock]);
    }

    /** Both fleets in the corner, and the clock past the start. */
    private function start(): void
    {
        $this->place($this->redCaptain)->assertSessionHasNoErrors();
        $this->place($this->blueCaptain)->assertSessionHasNoErrors();
        $this->travelTo($this->event->start_date->copy()->addMinute());
        $this->artisan('battleship:start-due')->assertSuccessful();
        $this->event->refresh();
        $this->sea->refresh();
        $this->assertTrue($this->sea->isDealt());
    }

    private function url(int $position, string $action = 'claim'): string
    {
        return "/events/{$this->event->id}/battleship/squares/{$this->sea->squares()->where('position', $position)->value('id')}/{$action}";
    }

    private function claim(User $user, int $position, array $data = [])
    {
        return $this->actingAs($user)->post($this->url($position), $data);
    }

    private function fireAll(Team $team, array $positions, string $status = 'APPROVED'): void
    {
        foreach ($positions as $position) {
            app(BattleshipService::class)->fire($this->sea->squares()->where('position', $position)->first(), $team->id, ['status' => $status]);
        }
    }

    private function state(): array
    {
        return app(BattleshipService::class)->state($this->event->fresh(), $this->sea->fresh());
    }

    private function shotAt(Team $team, int $position): ?BattleShot
    {
        return BattleShot::where('team_id', $team->id)->whereRelation('square', 'position', $position)->first();
    }

    // ------------------------------------------------------------- creating

    private function draft(array $extra = []): array
    {
        return [
            'title' => 'Sea fight', 'type' => 'BATTLESHIP', 'mode' => 'SOLO', 'finish_rule' => 'CONTINUE',
            'start_date' => now()->addDay()->toIso8601String(), 'end_date' => now()->addWeek()->toIso8601String(), ...$extra,
        ];
    }

    #[Test]
    public function a_new_battle_always_has_teams_and_ends_at_the_first_finish(): void
    {
        $this->actingAs($this->admin())->post('/events', $this->draft())->assertSessionHasNoErrors();

        $event = Event::where('title', 'Sea fight')->firstOrFail();
        $this->assertSame(['TEAM', 'STOP'], [$event->mode, $event->finish_rule]);
        $this->assertSame(64, $event->battleSea->squares()->count());
        $this->assertTrue($event->battleSea->requires_approval);
        $this->assertSame(10, $event->battleSea->free_shot_every);
    }

    #[Test]
    public function only_the_accounts_in_the_beta_can_create_one(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('canCreateBoards', 'web'));

        Setting::set('battleship_mode', 'admins');
        $this->actingAs($user)->post('/events', $this->draft())->assertSessionHasErrors('type');
        $this->actingAs($user)->get('/events')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.eventTypes', fn ($types) => ! collect($types)->pluck('value')->contains('BATTLESHIP')));

        Setting::set('battleship_mode', 'everyone');
        $this->actingAs($user)->post('/events', $this->draft())->assertSessionHasNoErrors();
    }

    #[Test]
    public function a_battle_takes_two_teams_and_no_third(): void
    {
        [, $greens] = $this->team('Greens');
        $admin = $this->admin();

        $this->actingAs($admin)->post('/events', $this->draft(['team_ids' => [$this->reds->id, $this->blues->id, $greens->id]]))
            ->assertSessionHasErrors('team_ids');

        BoardAuthor::create(['event_id' => $this->event->id, 'user_id' => $admin->id, 'is_owner' => false]);
        $this->actingAs($admin)->postJson("/events/{$this->event->id}/teams", ['team_id' => $greens->id])->assertUnprocessable();

        $this->start();
        $this->actingAs($admin)->deleteJson("/events/{$this->event->id}/teams/{$this->reds->id}")->assertUnprocessable();
        $this->assertSame(2, $this->event->eventTeams()->count());
    }

    #[Test]
    public function a_template_carries_the_tasks_of_a_battle(): void
    {
        $blueprint = EventBlueprint::create([
            'title' => 'Sea', 'type' => 'BATTLESHIP', 'is_active' => true,
            'settings' => EventBlueprint::settingsFrom($this->event), 'layout' => EventBlueprint::layoutFrom($this->event),
        ]);

        $this->actingAs($this->admin())->post('/events', $this->draft(['blueprint_id' => $blueprint->id]))->assertSessionHasNoErrors();

        $copy = Event::where('title', 'Sea fight')->firstOrFail()->battleSea;
        $this->assertSame('Task 5', $copy->squares()->where('position', 5)->first()->label());
    }

    // ------------------------------------------------------------- placing

    #[Test]
    public function only_a_captain_places_the_fleet(): void
    {
        $this->place($this->redMember)->assertForbidden();
        $this->place($this->host)->assertForbidden();
        $this->place($this->admin())->assertForbidden();
        $this->place($this->redCaptain)->assertSessionHas('board-save');

        $this->assertSame(4, $this->sea->ships()->where('team_id', $this->reds->id)->whereNotNull('locked_at')->count());
        $this->assertSame([true, false], collect($this->state()['teams'])->sortByDesc('name')->pluck('ready')->values()->all());
    }

    #[Test]
    public function a_fleet_that_breaks_the_rules_is_refused(): void
    {
        $with = fn (int $i, array $change) => array_replace_recursive(self::CORNER, [$i => $change]);

        // Off the right edge, off the bottom, across another ship, one ship short.
        $this->place($this->redCaptain, $with(0, ['position' => 5]))->assertSessionHasErrors('ships');
        $this->place($this->redCaptain, $with(0, ['position' => 47, 'vertical' => true]))->assertSessionHasErrors('ships');
        $this->place($this->redCaptain, $with(3, ['position' => 9]))->assertSessionHasErrors('ships');
        $this->place($this->redCaptain, array_slice(self::CORNER, 0, 3))->assertSessionHasErrors('ships');
        $this->assertSame(0, $this->sea->ships()->count());

        // Half a fleet can be kept, just not locked.
        $this->place($this->redCaptain, array_slice(self::CORNER, 0, 3), lock: false)->assertSessionHasNoErrors();
        $this->assertFalse(collect($this->state()['teams'])->firstWhere('name', 'Reds')['ready']);
    }

    #[Test]
    public function a_fleet_can_change_until_the_battle_starts(): void
    {
        $moved = array_replace_recursive(self::CORNER, [3 => ['position' => 60]]);

        $this->place($this->redCaptain)->assertSessionHasNoErrors();
        $this->place($this->redCaptain, $moved)->assertSessionHasNoErrors();
        $this->assertSame(60, $this->sea->ships()->where(['team_id' => $this->reds->id, 'name' => 'RAFT'])->first()->position);

        $this->start();
        $this->place($this->redCaptain, $moved)->assertSessionHasErrors('ships');
    }

    // ------------------------------------------------------------ starting

    #[Test]
    public function a_host_starts_the_battle_before_its_time(): void
    {
        $url = "/events/{$this->event->id}/battleship/start";
        $this->place($this->redCaptain, lock: false);

        $this->actingAs($this->redCaptain)->post($url)->assertForbidden();

        $square = $this->sea->squares()->first();
        $title = $square->only(['task_id', 'title_override']);
        $square->update(['task_id' => null, 'title_override' => null]);
        $this->actingAs($this->host)->post($url)->assertSessionHas('board-save-error', trans('battleship.blocked_tasks'));
        $this->assertTrue($this->event->refresh()->isUpcoming());

        $square->update($title);
        $this->actingAs($this->host)->post($url)->assertSessionHas('board-save', trans('battleship.started'));

        $this->assertFalse($this->event->refresh()->isUpcoming());
        $this->assertTrue($this->sea->refresh()->isDealt());
        $this->assertSame(8, $this->sea->ships()->whereNotNull('position')->whereNotNull('locked_at')->count());
        $this->assertSame(self::CORNER[3]['position'], $this->sea->ships()->where(['team_id' => $this->reds->id, 'name' => 'RAFT'])->value('position'));
        $this->assertSame(0, $this->sea->ships()->where(['team_id' => $this->reds->id, 'placed_at_random' => true])->count());
        $this->assertSame(4, $this->sea->ships()->where(['team_id' => $this->blues->id, 'placed_at_random' => true])->count());
        $this->actingAs($this->blueCaptain)->get("/events/{$this->event->id}")->assertInertia(fn ($page) => $page->where('fleet.0.random', true));

        $this->actingAs($this->host)->post($url)->assertSessionHas('board-save-error', trans('battleship.already_started'));
    }

    #[Test]
    public function the_start_shuffles_the_tasks_and_completes_a_late_fleet(): void
    {
        $this->place($this->redCaptain, array_slice(self::CORNER, 0, 2), lock: false);
        $this->artisan('battleship:start-due');
        $this->assertFalse($this->sea->fresh()->isDealt());

        $this->travelTo($this->event->start_date->copy()->addMinute());
        $this->artisan('battleship:start-due');

        $labels = $this->sea->squares()->orderBy('position')->pluck('title_override')->all();
        $listed = array_map(fn (int $i) => "Task {$i}", range(0, 63));
        $this->assertNotSame($listed, $labels);
        $this->assertEqualsCanonicalizing($listed, $labels);
        $this->assertSame(range(0, 63), $this->sea->squares()->orderBy('position')->pluck('position')->all());

        foreach ([$this->reds, $this->blues] as $team) {
            $cells = $this->sea->ships()->where('team_id', $team->id)->get()
                ->flatMap(fn ($ship) => BattleshipService::cells(8, $ship->position, $ship->length, $ship->vertical));
            $this->assertCount(12, $cells);
            $this->assertCount(12, $cells->unique());
        }

        $this->assertSame(0, $this->sea->ships()->where(['team_id' => $this->reds->id, 'name' => 'SLOOP'])->first()->position);
    }

    #[Test]
    public function a_battle_waits_for_its_tasks_and_its_teams(): void
    {
        $this->sea->squares()->where('position', 7)->update(['title_override' => null]);
        $this->travelTo($this->event->start_date->copy()->addMinute());

        $this->artisan('battleship:start-due');
        $this->assertSame('tasks', $this->state()['blocker']);
        $this->claim($this->redCaptain, 0)->assertSessionHas('board-save-error');

        $this->sea->squares()->where('position', 7)->update(['title_override' => 'Late task']);
        $this->event->eventTeams()->where('team_id', $this->blues->id)->delete();
        $this->artisan('battleship:start-due');
        $this->assertSame('teams', $this->state()['blocker']);

        $this->event->eventTeams()->create(['team_id' => $this->blues->id]);
        $this->artisan('battleship:start-due');
        $this->assertNotNull($this->state()['dealtAt']);
    }

    // -------------------------------------------------------------- secrets

    #[Test]
    public function nobody_is_told_where_a_floating_enemy_ship_lies(): void
    {
        $this->start();
        // One hit on the sloop, and the raft sunk.
        $this->fireAll($this->reds, [0, 24, 25, 40]);

        foreach ([$this->blueCaptain, $this->redCaptain, $this->redMember, $this->host, $this->admin(), null] as $viewer) {
            $viewer === null ? auth()->logout() : $this->actingAs($viewer);

            $this->get("/events/{$this->event->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Events/Battleship')
                ->where('battle.teams', fn ($teams) => $this->onlySunkShipsShow(collect($teams)->toArray()))
                ->where('fleet', fn ($fleet) => ($fleet !== null) === in_array($viewer?->id, [$this->blueCaptain->id, $this->redCaptain->id, $this->redMember->id], true)));
        }

        $payload = app(BattleshipChannel::class)->payload($this->event);
        $this->assertTrue($this->onlySunkShipsShow($payload['battle']['teams']));
        $this->assertArrayNotHasKey('fleet', $payload);
        $this->assertStringNotContainsString('battle_sea_id', json_encode($payload));
    }

    #[Test]
    public function only_a_site_admin_can_look_at_both_fleets_and_it_is_logged(): void
    {
        $this->start();
        $url = "/events/{$this->event->id}/battleship/fleets";

        foreach ([$this->redCaptain, $this->host] as $viewer) {
            $this->actingAs($viewer)->postJson($url)->assertForbidden();
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'battleship.fleets_viewed']);

        $this->actingAs($this->admin())->postJson($url)->assertOk()->assertJsonCount(2, 'teams')->assertJsonPath('teams.0.ships.0.position', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'battleship.fleets_viewed']);
    }

    private function onlySunkShipsShow(array $teams): bool
    {
        $blue = collect($teams)->firstWhere('id', $this->blues->id);
        $raft = collect($blue['ships'])->firstWhere('name', 'RAFT');
        $floating = collect($teams)->flatMap(fn ($team) => $team['ships'])->where('sunk', false);

        return $raft['sunk'] && $raft['position'] === 24
            && $floating->count() === 7
            && $floating->every(fn ($ship) => $ship['position'] === null && $ship['vertical'] === null);
    }

    #[Test]
    public function the_tasks_stay_hidden_from_players_until_the_start(): void
    {
        $this->actingAs($this->redCaptain)->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->has('squares', 0));
        $this->actingAs($this->host)->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->has('squares', 64));
        $this->assertSame([], app(BattleshipChannel::class)->payload($this->event)['squares']);

        $this->start();
        $this->actingAs($this->redCaptain)->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->has('squares', 64)->has('taskIcons', 0));
    }

    #[Test]
    public function players_see_which_tasks_are_in_play_but_not_where(): void
    {
        $squares = $this->event->battleSea->squares()->orderBy('position')->get();
        foreach (['/z.png', '/a.png'] as $i => $icon) {
            $squares[$i]->update(['task_id' => Task::create(['title' => "Icon {$i}", 'icon_url' => $icon])->id, 'title_override' => null]);
        }

        $this->actingAs($this->redCaptain)->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('taskIcons', ['/a.png', '/z.png']));
        $this->actingAs(User::factory()->create())->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->has('taskIcons', 0));
    }

    #[Test]
    public function a_square_saved_from_the_board_answers_json(): void
    {
        $square = $this->event->battleSea->squares()->first();

        $this->actingAs($this->host)
            ->patchJson("/events/{$this->event->id}/battleship/squares/{$square->id}", ['title_override' => 'Own words'])
            ->assertOk()->assertJson(['id' => $square->id]);
        $this->assertSame('Own words', $square->fresh()->title_override);
    }

    #[Test]
    public function an_admin_who_is_not_a_host_changes_a_task_nobody_has_fired_at(): void
    {
        $this->start();
        $admin = $this->admin();
        [$free, $taken] = [$this->sea->squares()->firstWhere('position', 40), $this->sea->squares()->firstWhere('position', 41)];
        $free->update(['title_override' => 'Old']);
        $this->fireAll($this->reds, [41], 'PENDING');
        $path = fn (BattleSquare $square, string $prefix = '/admin') => "{$prefix}/events/{$this->event->id}/battleship/squares/{$square->id}";

        $this->actingAs($admin)->get("/events/{$this->event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', false)->where('adminQuickFill', true));
        $this->patchJson($path($free, ''), ['title_override' => 'New'])->assertForbidden();
        $this->patchJson($path($free), ['title_override' => 'New'])->assertOk();
        $this->patchJson($path($taken), ['title_override' => 'New'])->assertConflict();
        $this->actingAs($this->host)->patchJson($path($free), ['title_override' => 'Mine'])->assertForbidden();

        $this->assertSame('New', $free->fresh()->title_override);
        $this->assertEquals(
            ['square' => 41, 'task' => ['from' => 'Old', 'to' => 'New']],
            AuditLog::where('action', 'battleship.square_edited')->sole()->metadata,
        );
    }

    #[Test]
    public function nobody_changes_a_task_once_the_battle_is_over(): void
    {
        $square = $this->sea->squares()->first();
        $before = $square->title_override;
        $this->event->forceFill(['closed_at' => now()])->save();
        $path = "/events/{$this->event->id}/battleship/squares/{$square->id}";

        $this->actingAs($this->host)->patchJson($path, ['title_override' => 'New'])->assertConflict();
        $this->post("/events/{$this->event->id}/battleship/fill")->assertSessionHas('board-save-error', trans('events.tiles_locked'));
        $this->actingAs($this->admin())->patchJson("/admin{$path}", ['title_override' => 'New'])->assertConflict();
        $this->assertSame($before, $square->fresh()->title_override);
    }

    // --------------------------------------------------------------- firing

    #[Test]
    public function finishing_a_task_fires_at_that_square(): void
    {
        $this->start();

        $this->claim($this->redMember, 63)->assertSessionHas('board-save', 'Miss');
        $this->claim($this->redMember, 24)->assertSessionHas('board-save', 'Hit!');
        $this->claim($this->redMember, 25)->assertSessionHas('board-save', 'Hit! Raft sunk');
        $this->claim($this->redCaptain, 25)->assertSessionHas('board-save-error');
        // The same square is still open for the other team.
        $this->claim($this->blueCaptain, 25)->assertSessionHas('board-save', 'Hit!');

        $this->assertSame(['MISS', 'HIT', 'HIT', 'HIT'], array_column($this->state()['shots'], 'result'));
        $this->claim($this->host, 5)->assertSessionHas('board-save-error');
    }

    #[Test]
    public function a_claim_waits_for_the_host_and_says_nothing_until_then(): void
    {
        $this->sea->update(['requires_approval' => true]);
        $this->start();

        $this->claim($this->redMember, 24)->assertSessionHasErrors('proof_url');
        $this->claim($this->redMember, 24, ['proof_url' => 'https://i.imgur.com/a.png'])->assertSessionHas('board-save');

        $shot = $this->state()['shots'][0];
        $this->assertSame(['PENDING', null], [$shot['status'], $shot['result']]);
        $this->assertStringNotContainsString('HIT', json_encode(app(BattleshipService::class)->pendingQueue($this->sea)));

        $review = fn (string $status, User $as) => $this->actingAs($as)
            ->patch("/events/{$this->event->id}/battleship/shots/{$this->shotAt($this->reds, 24)->id}", ['status' => $status]);

        $review('APPROVED', $this->redMember)->assertForbidden();
        $review('REJECTED', $this->host)->assertSessionHas('board-save');
        $this->assertSame([], $this->state()['shots']);

        // Rejected means open again, for the same team.
        $this->claim($this->redCaptain, 24, ['proof_url' => 'https://i.imgur.com/b.png'])->assertSessionHas('board-save');
        $review('APPROVED', $this->host)->assertSessionHas('board-save', 'Hit!');

        // And a hit can be taken back.
        $review('REJECTED', $this->host);
        $this->assertSame([0, 0], array_column($this->state()['teams'], 'hits'));
    }

    #[Test]
    public function a_waiting_claim_can_be_withdrawn_and_a_landed_shot_cannot(): void
    {
        $this->sea->update(['requires_approval' => true]);
        $this->start();

        $this->claim($this->redMember, 24, ['proof_url' => 'https://i.imgur.com/a.png']);
        $this->claim($this->redMember, 24, ['withdraw' => true])->assertSessionHas('board-save');
        $this->assertNull($this->shotAt($this->reds, 24));

        $this->fireAll($this->reds, [24]);
        $this->claim($this->redMember, 24, ['withdraw' => true])->assertSessionHas('board-save-error');
        $this->assertNotNull($this->shotAt($this->reds, 24));
    }

    #[Test]
    public function nobody_fires_before_the_start_or_during_a_pause(): void
    {
        $this->claim($this->redCaptain, 0)->assertSessionHas('board-save-error');

        $this->start();
        $this->event->forceFill(['paused_at' => now()])->save();
        $this->claim($this->redCaptain, 0)->assertSessionHas('board-save-error');
        $this->assertSame(0, BattleShot::count());
    }

    #[Test]
    public function ten_finished_tasks_earn_the_captain_one_free_shot(): void
    {
        $this->start();
        $this->fireAll($this->reds, range(30, 38));
        $this->actingAs($this->redCaptain)->post($this->url(0, 'free-shot'))->assertSessionHas('board-save-error');

        $this->fireAll($this->reds, [39]);
        $this->actingAs($this->redMember)->post($this->url(0, 'free-shot'))->assertForbidden();
        $this->actingAs($this->redCaptain)->post($this->url(0, 'free-shot'))->assertSessionHas('board-save', 'Hit!');
        $this->actingAs($this->redCaptain)->post($this->url(1, 'free-shot'))->assertSessionHas('board-save-error');
        $this->assertTrue($this->shotAt($this->reds, 0)->is_free);
    }

    #[Test]
    public function a_square_keeps_its_task_once_a_team_fired_at_it(): void
    {
        $this->start();
        $this->fireAll($this->reds, [5]);
        $edit = fn (int $position) => $this->actingAs($this->host)->patch(rtrim($this->url($position, ''), '/'), ['title_override' => 'Changed']);

        $edit(5)->assertSessionHas('board-save-error');
        $edit(6)->assertSessionHas('board-save');
        $this->actingAs($this->host)->post("/events/{$this->event->id}/battleship/fill")->assertSessionHas('board-save-error');
    }

    // -------------------------------------------------------------- winning

    #[Test]
    public function sinking_the_last_ship_ends_the_battle_and_shows_both_fleets(): void
    {
        $this->start();
        $this->fireAll($this->reds, array_slice(self::CORNER_CELLS, 0, 11));
        $this->assertNull($this->event->fresh()->closed_at);

        $this->claim($this->redMember, 25)->assertSessionHas('board-save', 'Hit! Raft sunk');

        $this->assertNotNull($this->event->fresh()->closed_at);
        $this->assertSame($this->reds->id, EventFinish::sole()->team_id);
        $this->assertTrue($this->state()['revealed']);
        $this->assertNotContains(null, collect($this->state()['teams'])->flatMap(fn ($t) => array_column($t['ships'], 'position'))->all());
        $this->claim($this->blueCaptain, 0)->assertSessionHas('board-save-error');

        // The fleets are out, so there is no way back in.
        $this->actingAs($this->host)->patch("/events/{$this->event->id}/close", ['closed' => false])->assertSessionHas('board-save-error');
        $this->assertNotNull($this->event->fresh()->closed_at);
    }

    #[Test]
    public function an_earlier_claim_that_would_win_holds_the_result_open(): void
    {
        $this->start();
        $this->fireAll($this->blues, array_slice(self::CORNER_CELLS, 0, 11));
        $this->fireAll($this->blues, [25], 'PENDING');
        $this->travel(5)->minutes();
        $this->fireAll($this->reds, array_slice(self::CORNER_CELLS, 0, 11));
        $this->claim($this->redMember, 25);

        $this->assertNull($this->event->fresh()->closed_at);

        $this->actingAs($this->host)->patch("/events/{$this->event->id}/battleship/shots/{$this->shotAt($this->blues, 25)->id}", ['status' => 'APPROVED']);
        $this->assertNotNull($this->event->fresh()->closed_at);
        $this->assertSame($this->blues->id, $this->event->finishes()->first()->team_id);
    }

    #[Test]
    public function when_time_runs_out_ships_count_before_hits(): void
    {
        $this->start();
        $this->fireAll($this->reds, [24, 25]);
        $this->fireAll($this->blues, [0, 1, 2, 8, 9]);
        $this->travelTo($this->event->end_date->copy()->addMinute());

        $winner = fn () => app(BattleshipService::class)->leaderId($this->event->fresh(), $this->sea);
        $this->assertSame($this->reds->id, $winner());
        $this->get("/events/{$this->event->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('finishes.0.label', 'Reds')->has('finishes', 1));

        $this->fireAll($this->blues, [3]);
        $this->assertSame($this->blues->id, $winner());
        BattleShot::query()->delete();
        $this->assertNull($winner());
    }

    #[Test]
    public function a_running_battle_keeps_its_start_and_a_finished_one_its_end(): void
    {
        $this->start();
        $save = fn (array $data) => $this->actingAs($this->host)->patch("/events/{$this->event->id}", $data);
        $start = $this->event->start_date->toIso8601String();

        $save(['start_date' => now()->addDays(2)->toIso8601String(), 'end_date' => now()->addDays(9)->toIso8601String()])->assertSessionHasErrors('start_date');
        $save(['start_date' => $start, 'end_date' => now()->addDays(9)->toIso8601String()])->assertSessionHasNoErrors();
        $save(['free_shot_every' => 5])->assertSessionHasErrors('free_shot_every');
        $save(['mode' => 'SOLO', 'finish_rule' => 'CONTINUE', 'requires_approval' => true])->assertSessionHasNoErrors();
        $this->assertSame(['TEAM', 'STOP'], [$this->event->fresh()->mode, $this->event->fresh()->finish_rule]);
        $this->assertTrue($this->sea->fresh()->requires_approval);

        $this->travelTo($this->event->fresh()->end_date->copy()->addMinute());
        $save(['start_date' => $start, 'end_date' => now()->addDays(3)->toIso8601String()])->assertSessionHasErrors('end_date');
    }

    // --------------------------------------------------------------- stream

    #[Test]
    public function the_stream_wakes_for_a_shot_and_not_for_a_secret(): void
    {
        $print = fn () => app(BattleshipChannel::class)->fingerprint($this->event);

        $before = $print();
        $this->place($this->redCaptain, array_slice(self::CORNER, 0, 1), lock: false);
        $this->assertSame($before, $print());

        $this->start();
        $running = $print();
        $this->assertNotSame($before, $running);
        $this->fireAll($this->reds, [0]);
        $this->assertNotSame($running, $print());
    }

    // --------------------------------------------------------------- plugin

    private function report(User $user, string $name, int $kc = 1)
    {
        return $this->withHeader('Authorization', 'Bearer '.PluginToken::issueFor($user))->postJson('/api/plugin/v1/completions', [
            'client_event_id' => (string) str()->uuid(),
            'kind' => 'npc_kill',
            'name' => $name,
            'quantity' => 1,
            'rsn' => $user->osrs_username,
            'occurred_at' => now()->toIso8601String(),
            'context' => ['source' => 'npc_kill', 'kill_count' => $kc],
        ]);
    }

    #[Test]
    public function one_kill_in_runelite_is_one_shot(): void
    {
        Setting::set('runelite_plugin_mode', 'testing');
        $task = Task::create(['title' => 'Zulrah', 'wiki_page_id' => 42]);
        $this->start();
        $this->sea->squares()->whereIn('position', [0, 1])->update(['task_id' => $task->id, 'title_override' => null]);
        $this->sea->squares()->where('position', 2)->update(['task_id' => $task->id, 'title_override' => null, 'required_count' => 2]);
        $this->actingAs($this->redMember)->post("/events/{$this->event->id}/join")->assertSessionHasNoErrors();
        auth()->logout();

        $this->report($this->redMember, 'Zulrah', 1)->assertCreated()->assertJsonCount(1, 'claims')->assertJsonPath('claims.0.position', 0);
        $this->assertSame([0], array_column($this->state()['shots'], 'position'));

        $this->report($this->redMember, 'Zulrah', 2)->assertJsonPath('claims.0.position', 1);
        $this->report($this->redMember, 'Zulrah', 3)->assertJsonCount(0, 'claims')->assertJsonPath('progress.0.done', 1);
        $this->report($this->redMember, 'Zulrah', 4)->assertJsonPath('claims.0.position', 2);
        $this->assertCount(3, $this->state()['shots']);

        $this->withHeader('Authorization', 'Bearer '.PluginToken::issueFor($this->redMember))->getJson('/api/plugin/v1/events')
            ->assertOk()->assertJsonPath('events.0.type', 'BATTLESHIP')->assertJsonPath('events.0.standing.at', 3)
            ->assertJsonMissingPath('events.0.targets.0.hit');
    }

    #[Test]
    public function the_summary_counts_shots_per_member_but_not_the_free_ones(): void
    {
        $this->start();
        $squares = $this->sea->squares()->pluck('id', 'position');

        foreach ([[0, $this->redMember, false], [40, $this->redMember, false], [1, $this->redCaptain, false], [41, $this->redCaptain, true]] as [$position, $user, $free]) {
            BattleShot::create(['battle_square_id' => $squares[$position], 'team_id' => $this->reds->id, 'marked_by' => $user->id, 'completed_via' => $free ? 'FREE' : 'MANUAL', 'is_free' => $free, 'status' => 'APPROVED']);
        }
        $this->event->fresh()->forceFill(['closed_at' => now()])->save();

        $summary = app(EventSummaryService::class)->for($this->event->fresh(), true);

        $this->assertSame(3, $summary['competitors'][0]['tiles']);
        $this->assertSame(['shots' => 4, 'hits' => 2, 'sunk' => 0], $summary['competitors'][0]['stats']);
        $this->assertSame($this->redMember->displayName(), $summary['mvps'][0]['name']);
    }
}
