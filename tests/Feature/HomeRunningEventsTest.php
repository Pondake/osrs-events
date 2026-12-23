<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HomeRunningEventsTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $title, array $attributes = []): Event
    {
        // closed_at and paused_at are not fillable on purpose, so they go through forceFill.
        $guarded = array_intersect_key($attributes, array_flip(['closed_at', 'paused_at']));

        return tap(Event::create([
            'title' => $title,
            'type' => 'BINGO',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            ...array_diff_key($attributes, $guarded),
        ]), fn (Event $event) => $guarded && $event->forceFill($guarded)->save());
    }

    #[Test]
    public function only_listed_events_that_are_live_right_now_are_shown(): void
    {
        $this->event('Live');
        $this->event('Unlisted', ['is_listed' => false]);
        $this->event('Upcoming', ['start_date' => now()->addDay()]);
        $this->event('Over', ['end_date' => now()->subHour()]);
        $this->event('Closed', ['closed_at' => now()->subHour()]);
        $this->event('Paused', ['paused_at' => now()->subHour()]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('running', 1)
                ->where('running.0.title', 'Live'));
    }

    #[Test]
    public function the_list_stops_at_four(): void
    {
        foreach (range(1, 6) as $n) {
            $this->event("Event {$n}");
        }

        $this->get('/')->assertInertia(fn ($page) => $page->has('running', 4));
    }
}
