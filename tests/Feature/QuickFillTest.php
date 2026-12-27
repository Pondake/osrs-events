<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Task;
use App\Models\Tile;
use App\Models\User;
use App\Services\BingoFillService;
use App\Services\BingoService;
use App\Services\BoardFillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QuickFillTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event} */
    private function event(string $type = 'SNAKES_LADDERS'): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);
        $event = Event::create([
            'title' => 'Board night', 'type' => $type, 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true,
        ]);

        if ($type === 'BINGO') {
            app(BingoService::class)->ensureSquares($event->bingoCard()->create(['size' => 3]));
        } else {
            $event->board()->create(['size' => 'SIZE_5X5']);
        }

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        return [$owner, $event->fresh()];
    }

    #[Test]
    public function the_setting_decides_which_hosts_get_it(): void
    {
        foreach (['SNAKES_LADDERS', 'BINGO'] as $type) {
            [$owner, $event] = $this->event($type);

            foreach (['off' => false, 'admins' => false, 'everyone' => true] as $mode => $expected) {
                Setting::set('quick_fill_mode', $mode);

                $this->actingAs($owner)->get("/events/{$event->id}")
                    ->assertInertia(fn (AssertableInertia $page) => $page->where('quickFill', $expected));
            }

            $this->actingAs(User::factory()->create(['osrs_username' => 'Player'.$type]))->get("/events/{$event->id}")
                ->assertInertia(fn (AssertableInertia $page) => $page->where('quickFill', false));
        }
    }

    #[Test]
    public function an_admin_who_is_not_a_host_edits_a_square_through_the_admin_routes(): void
    {
        [$owner, $event] = $this->event('BINGO');
        $square = $event->bingoCard->squares()->first();
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        $this->actingAs($admin)->get("/events/{$event->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('quickFill', false)->where('adminQuickFill', true)->where('canEdit', false));
        $this->patchJson("/events/{$event->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])->assertForbidden();
        $this->patchJson("/admin/events/{$event->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])
            ->assertOk()->assertJson(['id' => $square->id]);
        $this->getJson("/admin/events/{$event->id}/tasks/suggestions")->assertOk();

        $this->assertSame('Moo', $square->fresh()->title_override);
        $this->assertEquals(['square' => 1, 'task' => ['from' => null, 'to' => 'Moo']], AuditLog::where('action', 'bingo.square_edited')->sole()->metadata);

        $this->actingAs($owner)->get("/events/{$event->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('adminQuickFill', false));
    }

    #[Test]
    public function an_admin_who_is_not_a_host_edits_a_tile_through_the_admin_route(): void
    {
        [, $event] = $this->event();
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));
        $moo = ['position' => 5, 'type' => 'NORMAL', 'title_override' => 'Moo', 'required_count' => 20];

        $this->actingAs($admin)->get("/events/{$event->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('quickFill', false)->where('adminQuickFill', true)->where('canEdit', false));
        $this->postJson("/events/{$event->id}/tiles", $moo)->assertForbidden();
        $this->postJson("/admin/events/{$event->id}/tiles", $moo)->assertOk();
        // The same again changes nothing, so it is not logged either.
        $this->postJson("/admin/events/{$event->id}/tiles", $moo)->assertOk();
        $this->postJson("/admin/events/{$event->id}/tiles", ['position' => 5, 'type' => 'LADDER', 'target_position' => 11])->assertOk();

        $this->assertEqualsCanonicalizing([
            ['tile' => 6, 'task' => ['from' => null, 'to' => 'Moo, 20x']],
            ['tile' => 6, 'task' => ['from' => 'Moo, 20x', 'to' => 'Ladder to 12']],
        ], AuditLog::where('action', 'board.tile_edited')->get()->pluck('metadata')->all());
    }

    #[Test]
    public function nobody_changes_a_tile_once_the_event_has_ended(): void
    {
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        [$owner, $board] = $this->event();
        $tile = $board->board->tiles()->create(['position' => 5, 'type' => 'NORMAL', 'title_override' => 'Kept']);
        $moo = ['position' => 5, 'type' => 'NORMAL', 'title_override' => 'Moo'];
        $board->forceFill(['closed_at' => now()])->save();

        $this->actingAs($owner)->postJson("/events/{$board->id}/tiles", $moo)->assertConflict();
        $this->post("/events/{$board->id}/tiles", $moo)->assertSessionHas('board-save-error');
        $this->post("/events/{$board->id}/tiles/fill")->assertSessionHas('board-save-error', trans('events.tiles_locked'));
        $this->delete("/events/{$board->id}/tiles/{$tile->id}")->assertSessionHas('board-save-error');
        $this->actingAs($admin)->postJson("/admin/events/{$board->id}/tiles", $moo)->assertConflict();
        $this->assertSame('Kept', $tile->fresh()->title_override);
        $this->assertSame(1, $board->board->tiles()->count());

        [$owner, $card] = $this->event('BINGO');
        $square = $card->bingoCard->squares()->first();
        $card->update(['end_date' => now()->subMinute()]);

        $this->actingAs($owner)->patchJson("/events/{$card->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])->assertConflict();
        $this->post("/events/{$card->id}/bingo/fill")->assertSessionHas('board-save-error', trans('events.tiles_locked'));
        $this->actingAs($admin)->patchJson("/admin/events/{$card->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])->assertConflict();
        $this->assertNull($square->fresh()->title_override);
        $this->assertSame(0, AuditLog::whereIn('action', ['board.tile_edited', 'bingo.square_edited'])->count());

        $card->update(['end_date' => now()->addDay()]);
        $this->actingAs($owner)->patchJson("/events/{$card->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])->assertOk();
    }

    #[Test]
    public function the_admin_routes_for_squares_are_for_admins_only(): void
    {
        [$owner, $event] = $this->event('BINGO');
        $square = $event->bingoCard->squares()->first();
        $editor = User::factory()->create(['osrs_username' => 'Editor']);
        $editor->givePermissionTo(Permission::findOrCreate('canCreateTiles', 'web'));

        foreach ([$owner, $editor] as $user) {
            $this->actingAs($user);
            $this->patchJson("/admin/events/{$event->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])->assertForbidden();
            $this->postJson("/admin/events/{$event->id}/tiles", ['position' => 5, 'type' => 'NORMAL'])->assertForbidden();
            $this->getJson("/admin/events/{$event->id}/tasks/suggestions")->assertForbidden();
            $this->getJson("/admin/events/{$event->id}/wiki/search?search=cow")->assertForbidden();
            $this->postJson("/admin/events/{$event->id}/wiki/tasks", ['page_id' => 1, 'title' => 'Cow'])->assertForbidden();
        }

        $this->assertNull($square->fresh()->title_override);
    }

    #[Test]
    public function an_admin_cannot_overwrite_a_square_that_is_not_drawn_yet(): void
    {
        [, $event] = $this->event('BINGO');
        $event->bingoCard->update(['reveal' => true]);
        $square = $event->bingoCard->squares()->first();
        $square->update(['title_override' => 'Secret']);
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        $this->actingAs($admin)
            ->patchJson("/admin/events/{$event->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])
            ->assertForbidden();
        $this->assertSame('Secret', $square->fresh()->title_override);
    }

    #[Test]
    public function the_migration_opens_it_to_every_host_unless_it_was_off(): void
    {
        $migration = require database_path('migrations/2026_12_24_210000_open_quick_fill_to_every_host.php');

        foreach (['admins' => 'everyone', 'off' => 'off'] as $before => $after) {
            Setting::set('quick_fill_mode', $before);
            $migration->up();

            $this->assertSame($after, Setting::get('quick_fill_mode'));
        }
    }

    #[Test]
    public function a_json_save_answers_with_the_id_and_no_flash(): void
    {
        [$owner, $event] = $this->event();

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/tiles", ['position' => 3, 'type' => 'LADDER', 'target_position' => 9])
            ->assertOk()
            ->assertJson(['id' => Tile::sole()->id])
            ->assertSessionMissing('board-save');

        [$owner, $event] = $this->event('BINGO');
        $square = $event->bingoCard->squares()->first();

        $this->actingAs($owner)
            ->patchJson("/events/{$event->id}/bingo/squares/{$square->id}", ['title_override' => 'Moo'])
            ->assertOk()
            ->assertJson(['id' => $square->id]);
        $this->assertSame('Moo', $square->fresh()->title_override);
    }

    #[Test]
    public function a_json_save_is_refused_like_any_other(): void
    {
        [$owner, $event] = $this->event();
        $snakeUp = ['position' => 3, 'type' => 'SNAKE', 'target_position' => 9];

        $this->actingAs($owner)->postJson("/events/{$event->id}/tiles", $snakeUp)->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson("/events/{$event->id}/tiles", $snakeUp)->assertForbidden();
        $this->assertSame(0, Tile::count());
    }

    #[Test]
    public function suggestions_leave_out_what_the_event_already_uses(): void
    {
        [$owner, $event] = $this->event();
        $used = Task::create(['title' => 'Used', 'icon_url' => 'https://example.test/a.png']);
        $free = Task::create(['title' => 'Free', 'icon_url' => 'https://example.test/b.png', 'default_count' => 200]);
        $event->board->tiles()->create(['position' => 1, 'type' => 'NORMAL', 'task_id' => $used->id]);

        $this->actingAs($owner)->getJson("/events/{$event->id}/tasks/suggestions")
            ->assertOk()
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.id', $free->id)
            ->assertJsonPath('tasks.0.default_count', 200);

        $this->actingAs(User::factory()->create())->getJson("/events/{$event->id}/tasks/suggestions")->assertForbidden();
    }

    #[Test]
    public function random_tasks_bring_their_own_count(): void
    {
        [, $event] = $this->event();
        [, $bingo] = $this->event('BINGO');
        Task::create(['title' => 'Fletch arrows', 'default_count' => 200]);

        app(BoardFillService::class)->fill($event->board);
        app(BingoFillService::class)->fill($bingo->bingoCard);

        $this->assertSame([200], $event->board->tiles()->whereNotNull('task_id')->pluck('required_count')->unique()->values()->all());
        $this->assertSame([200], $bingo->bingoCard->squares()->whereNotNull('task_id')->pluck('required_count')->all());
    }
}
