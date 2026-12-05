<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventsIndexJsonLdTest extends TestCase
{
    use RefreshDatabase;

    private function jsonLd(string $path): array
    {
        $html = $this->get($path)->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        return collect($matches[1])->map(fn ($block) => json_decode($block, true))
            ->firstWhere('@type', 'ItemList') ?? [];
    }

    #[Test]
    public function the_events_index_lists_listed_events_only(): void
    {
        $listed = Event::create(['title' => 'Clan Bingo', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        Event::create(['title' => 'Secret night', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => false]);

        foreach (['/events', '/events/all'] as $path) {
            $list = $this->jsonLd($path);

            $this->assertSame(1, $list['numberOfItems'], $path);
            $item = $list['itemListElement'][0];
            $this->assertSame(url("/events/{$listed->id}"), $item['url']);
            $this->assertSame('Event', $item['item']['@type']);
            $this->assertSame('Clan Bingo', $item['item']['name']);
            $this->assertStringStartsWith('2026-12-01', $item['item']['startDate']);
            $this->assertSame('VirtualLocation', $item['item']['location']['@type']);
        }
    }

    #[Test]
    public function a_title_cannot_close_the_script_tag(): void
    {
        Event::create(['title' => 'Nice </script><script>alert(1)</script>', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true]);

        $this->assertStringNotContainsString('</script><script>alert(1)', $this->get('/events')->getContent());
    }
}
