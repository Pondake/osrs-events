<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventsTypeFilterTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $title, string $type, ?User $host = null, array $extra = []): Event
    {
        $event = Event::create([
            'title' => $title, 'type' => $type, 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true,
            'start_date' => now()->subDay(), 'end_date' => now()->addWeek(), ...$extra,
        ]);

        if ($host) {
            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $host->id, 'is_owner' => true]);
        }

        return $event;
    }

    private function hub(User $user, string $query): array
    {
        return $this->actingAs($user)->get("/events{$query}")->assertOk()->viewData('page')['props'];
    }

    #[Test]
    public function your_own_events_stay_whole_with_the_chosen_type_first(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        $this->event('My race', 'SKILL_RACE', $user, ['start_date' => now()->subDays(3)]);
        $this->event('My bingo', 'BINGO', $user);

        $props = $this->hub($user, '?type=skill-race');

        $this->assertSame('SKILL_RACE', $props['type']);
        $this->assertTrue($props['runsOwnOfType']);
        $this->assertSame(['My race', 'My bingo'], array_column($props['yours'], 'title'));
        $this->assertSame(2, $props['yoursTotal']);
    }

    #[Test]
    public function an_event_of_yours_that_is_over_does_not_count_as_running(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        $this->event('Old battle', 'BATTLESHIP', $user, ['end_date' => now()->subHour()]);

        $this->assertFalse($this->hub($user, '?type=battleship')['runsOwnOfType']);
    }

    #[Test]
    public function an_unknown_type_shows_everything(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        $this->event('My bingo', 'BINGO', $user);

        foreach (['', '?type=chess', '?type[]=bingo'] as $query) {
            $props = $this->hub($user, $query);

            $this->assertNull($props['type'], $query);
            $this->assertCount(1, $props['yours'], $query);
        }
    }
}
