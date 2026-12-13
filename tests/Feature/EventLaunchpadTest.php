<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\PluginToken;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventLaunchpadTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://discord.com/api/webhooks/123/abc';

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('discord_webhooks_enabled', true);
        Setting::set('runelite_plugin_mode', 'live');
    }

    private function event(array $overrides = []): Event
    {
        return Event::create([
            'title' => 'Clan Bingo Night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->addDays(3),
            'end_date' => now()->addDays(17),
            ...$overrides,
        ]);
    }

    private function host(Event $event): User
    {
        $host = User::factory()->create();
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $host->id, 'is_owner' => true]);

        return $host;
    }

    #[Test]
    public function a_host_of_a_new_event_gets_the_launchpad(): void
    {
        $event = $this->event();

        $this->actingAs($this->host($event))
            ->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page
                ->where('launchpad.webhooksEnabled', true)
                ->where('launchpad.hasWebhook', false)
                ->where('launchpad.plugin.connected', false));
    }

    #[Test]
    public function a_player_does_not(): void
    {
        $event = $this->event();

        $this->actingAs(User::factory()->create())
            ->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->where('launchpad', null));
    }

    #[Test]
    public function it_is_gone_once_the_event_is_over(): void
    {
        $event = $this->event(['start_date' => now()->subDays(20), 'end_date' => now()->subDays(2)]);

        $this->actingAs($this->host($event))
            ->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->where('launchpad', null));
    }

    #[Test]
    public function a_connected_plugin_ticks_its_step(): void
    {
        $event = $this->event();
        $host = $this->host($event);
        PluginToken::issueFor($host);
        PluginToken::where('user_id', $host->id)->update(['last_used_at' => now()]);

        $this->actingAs($host)
            ->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->where('launchpad.plugin.connected', true));
    }

    #[Test]
    public function a_race_offers_no_plugin_step(): void
    {
        $event = $this->event(['type' => 'SKILL_RACE', 'metric' => 'woodcutting']);

        $this->actingAs($this->host($event))
            ->get("/events/{$event->id}")
            ->assertInertia(fn ($page) => $page->where('launchpad.plugin', null));
    }

    #[Test]
    public function a_webhook_that_takes_the_test_is_saved(): void
    {
        Http::fake(['discord.com/*' => Http::response(null, 204)]);
        $event = $this->event();

        $this->actingAs($this->host($event))
            ->post("/events/{$event->id}/webhook-test", ['discord_webhook_url' => self::URL])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::URL, $event->fresh()->discord_webhook_url);
        Http::assertSent(fn ($request) => $request->url() === self::URL && str_contains($request['content'], 'Clan Bingo Night'));
    }

    #[Test]
    public function a_webhook_discord_refuses_is_not_saved(): void
    {
        Http::fake(['discord.com/*' => Http::response(['message' => 'Unknown Webhook'], 404)]);
        $event = $this->event();

        $this->actingAs($this->host($event))
            ->post("/events/{$event->id}/webhook-test", ['discord_webhook_url' => self::URL])
            ->assertSessionHasErrors('discord_webhook_url');

        $this->assertNull($event->fresh()->discord_webhook_url);
        $this->assertNull($event->fresh()->discord_webhook_failed_at);
    }

    #[Test]
    public function only_discord_webhooks_are_accepted(): void
    {
        Http::fake();
        $event = $this->event();

        $this->actingAs($this->host($event))
            ->post("/events/{$event->id}/webhook-test", ['discord_webhook_url' => 'https://example.com/api/webhooks/1/x'])
            ->assertSessionHasErrors('discord_webhook_url');

        Http::assertNothingSent();
    }

    #[Test]
    public function a_player_cannot_set_the_webhook(): void
    {
        Http::fake();
        $event = $this->event();

        $this->actingAs(User::factory()->create())
            ->post("/events/{$event->id}/webhook-test", ['discord_webhook_url' => self::URL])
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
