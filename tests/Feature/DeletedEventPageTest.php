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

/** A deleted event stays readable for an admin, and gone for everybody else. */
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
    public function its_host_and_a_visitor_get_a_404(): void
    {
        $host = User::factory()->create(['osrs_username' => 'The Host']);
        $event = $this->deletedEvent('SNAKES_LADDERS', null, $host);
        $urls = ["/events/{$event->id}", "/events/{$event->id}/participants"];

        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->actingAs($host);

        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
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
