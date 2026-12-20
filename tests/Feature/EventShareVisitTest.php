<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The count behind the share button: opens of a shared link, once a day per visitor, never the host's own. */
class EventShareVisitTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event} */
    private function event(string $access = 'OPEN', bool $listed = true): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Share night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => $access,
            'is_listed' => $listed,
        ]);
        $event->board()->create(['size' => 'SIZE_5X5']);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        return [$owner, $event];
    }

    private function visits(Event $event): int
    {
        return (int) Event::query()->whereKey($event->id)->value('share_visits');
    }

    #[Test]
    public function a_visitor_counts_once_a_day(): void
    {
        [, $event] = $this->event();

        $this->post("/events/{$event->id}/share-visit")->assertNoContent();
        $this->post("/events/{$event->id}/share-visit")->assertNoContent();
        $this->assertSame(1, $this->visits($event));

        $this->post("/events/{$event->id}/share-visit", [], ['REMOTE_ADDR' => '10.0.0.2']);
        $this->assertSame(2, $this->visits($event));

        $this->travel(25)->hours();
        $this->post("/events/{$event->id}/share-visit");
        $this->assertSame(3, $this->visits($event));
    }

    #[Test]
    public function the_hosts_own_visits_do_not_count(): void
    {
        [$owner, $event] = $this->event();
        $cohost = User::factory()->create(['osrs_username' => 'Cohost']);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $cohost->id, 'is_owner' => false]);

        $this->actingAs($owner)->post("/events/{$event->id}/share-visit")->assertNoContent();
        $this->actingAs($cohost)->post("/events/{$event->id}/share-visit")->assertNoContent();

        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));
        $this->actingAs($admin)->post("/events/{$event->id}/share-visit")->assertNoContent();

        $this->assertSame(0, $this->visits($event));
    }

    #[Test]
    public function a_visitor_who_cannot_see_the_event_does_not_count(): void
    {
        [, $event] = $this->event('INVITE', listed: false);

        $this->post("/events/{$event->id}/share-visit")->assertNoContent();

        $this->assertSame(0, $this->visits($event));
    }

    #[Test]
    public function counting_leaves_the_event_untouched(): void
    {
        [, $event] = $this->event();
        $before = $event->fresh()->updated_at;

        $this->travel(5)->minutes();
        $this->post("/events/{$event->id}/share-visit");

        $this->assertEquals($before, $event->fresh()->updated_at);
    }

    #[Test]
    public function only_a_host_is_told_the_count(): void
    {
        [$owner, $event] = $this->event();
        $this->post("/events/{$event->id}/share-visit");

        $this->get("/events/{$event->id}")->assertInertia(fn ($page) => $page->where('shareVisits', null));
        $this->actingAs($owner)->get("/events/{$event->id}")->assertInertia(fn ($page) => $page->where('shareVisits', 1));
    }
}
