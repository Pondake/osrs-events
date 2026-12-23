<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A deleted event stays readable for its owner and an admin until it is erased. */
class DeletedEventPageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, ?string, string, string}> */
    public static function types(): array
    {
        return [
            'snakes and ladders' => ['SNAKES_LADDERS', null, 'BoardShow', 'board'],
            'bingo' => ['BINGO', null, 'Events/Bingo', 'event'],
            'skill race' => ['SKILL_RACE', 'mining', 'Events/SkillRace', 'event'],
            'drop race' => ['DROP_RACE', 'zulrah', 'Events/SkillRace', 'event'],
        ];
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['osrs_username' => 'TheAdmin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        return $admin;
    }

    private function deletedEvent(string $type, ?string $metric, User $host, string $accessMode = 'OPEN'): Event
    {
        $event = Event::create([
            'title' => 'Gone night',
            'type' => $type,
            'metric' => $metric,
            'mode' => 'SOLO',
            'access_mode' => $accessMode,
            'is_listed' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
        ]);

        if ($type === 'SNAKES_LADDERS') {
            $event->board()->create(['id' => (string) str()->uuid(), 'size' => 'SIZE_5X5']);
        }

        BoardAuthor::create(['id' => (string) str()->uuid(), 'event_id' => $event->id, 'user_id' => $host->id, 'is_owner' => true]);
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $host->id]);
        $event->delete();

        return $event;
    }

    #[Test]
    #[DataProvider('types')]
    public function an_admin_reads_it_without_any_controls_even_as_its_host(string $type, ?string $metric, string $page, string $prop): void
    {
        $admin = $this->admin();
        $event = $this->deletedEvent($type, $metric, $admin, 'INVITE');

        $this->actingAs($admin)->get("/events/{$event->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                ->component($page)
                ->whereNot("{$prop}.deleted_at", null)
                ->where('canEdit', false)
                ->where('canStream', false)
                ->where('needsInvite', false)
                ->where('viewingAsAdmin', false)
                ->where('adminEditUrl', null)
                ->where($page === 'Events/SkillRace' ? 'isParticipant' : 'joined', false));

        $this->get("/events/{$event->id}/participants")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                ->whereNot('event.deleted_at', null)
                ->where('canEdit', false));
    }

    #[Test]
    public function the_owner_reads_and_restores_it(): void
    {
        $owner = User::factory()->create(['osrs_username' => 'The Owner']);
        $event = $this->deletedEvent('SNAKES_LADDERS', null, $owner, 'INVITE');

        $this->actingAs($owner)->get("/events/{$event->id}")->assertOk();
        $this->get("/events/{$event->id}/participants")->assertOk();
        $this->get('/my-events')->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->has('boards', 0)
            ->has('deleted', 1)
            ->where('deleted.0.id', $event->id));

        $this->post("/events/{$event->id}/restore")->assertRedirect();

        $this->assertNull($event->fresh()->purge_at);
        $this->assertNotSoftDeleted('events', ['id' => $event->id]);
        $this->post("/events/{$event->id}/restore")->assertNotFound();
    }

    #[Test]
    public function a_cohost_a_player_and_a_visitor_get_a_404(): void
    {
        $event = $this->deletedEvent('SNAKES_LADDERS', null, User::factory()->create());
        $cohost = User::factory()->create(['osrs_username' => 'Co Host']);
        $player = User::factory()->create(['osrs_username' => 'Player One']);
        BoardAuthor::create(['id' => (string) str()->uuid(), 'event_id' => $event->id, 'user_id' => $cohost->id, 'is_owner' => false]);
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $player->id]);

        foreach ([null, $cohost, $player] as $user) {
            if ($user) {
                $this->actingAs($user)->post("/events/{$event->id}/restore")->assertNotFound();
                $this->get('/my-events')->assertInertia(fn (AssertableInertia $inertia) => $inertia->has('deleted', 0));
            }

            $this->get("/events/{$event->id}")->assertNotFound();
            $this->get("/events/{$event->id}/participants")->assertNotFound();
        }

        $this->assertSoftDeleted('events', ['id' => $event->id]);
    }

    #[Test]
    public function it_is_erased_with_its_board_after_the_term_and_not_before(): void
    {
        $event = $this->deletedEvent('SNAKES_LADDERS', null, User::factory()->create());
        $kept = Event::create(['title' => 'Still here', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN']);

        $this->travel(Event::DELETED_RETENTION_DAYS - 1)->days();
        $this->artisan('model:prune', ['--model' => [Event::class]]);
        $this->assertSoftDeleted('events', ['id' => $event->id]);

        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [Event::class]]);
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertDatabaseMissing('boards', ['event_id' => $event->id]);
        $this->assertDatabaseHas('events', ['id' => $kept->id]);
    }

    #[Test]
    public function an_admin_still_cannot_act_on_it(): void
    {
        $admin = $this->admin();
        $event = $this->deletedEvent('SNAKES_LADDERS', null, $admin);

        $this->actingAs($admin)->post("/events/{$event->id}/join")->assertNotFound();
        $this->post("/events/{$event->id}/roll")->assertNotFound();
        $this->patch("/events/{$event->id}", ['title' => 'Back'])->assertNotFound();
    }
}
