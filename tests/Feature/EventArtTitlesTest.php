<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\UserGuild;
use App\Support\EventArtTitles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventArtTitlesTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('titles')]
    public function test_a_clan_name_is_left_out(string $title, string $clan, string $left): void
    {
        $this->assertSame($left, EventArtTitles::without($title, [$clan, null]));
    }

    public static function titles(): array
    {
        return [
            'plain' => ['Fishing Friends Bingo', 'Fishing Friends', 'Bingo'],
            'decorated server name' => ['fishing friends bingo', 'The Fishing Friends | OSRS Clan', 'bingo'],
            'possessive' => ["Fishing Friends' Bowling Night", 'Fishing Friends', "' Bowling Night"],
            'apostrophe left out' => ['Zuks Pizza Bingo', "Zuk's Pizza", 'Bingo'],
            'one word could be the subject' => ['Zulrah Race', 'Zulrah', 'Zulrah Race'],
            'part of a longer word' => ['Fishing Friendship', 'Fishing Friends', 'Fishing Friendship'],
            'another clan' => ['Fishing Bingo', 'Fishing Friends', 'Fishing Bingo'],
        ];
    }

    public function test_the_list_takes_the_names_from_the_hosts_servers(): void
    {
        $host = User::factory()->create();
        UserGuild::create(['user_id' => $host->id, 'guild_id' => '1', 'guild_name' => 'Fishing Friends']);

        foreach (['Fishing Friends Bingo', 'Bowling Night'] as $title) {
            $event = Event::create(['title' => $title, 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true, 'start_date' => now()]);
            $event->authors()->create(['user_id' => $host->id]);
        }

        $response = $this->get('/events')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('community', fn ($events) => collect($events)->pluck('art_title', 'title')->all() == ['Fishing Friends Bingo' => 'Bingo', 'Bowling Night' => null]));
        $this->assertStringNotContainsString('guild_name', $response->getContent());

        $this->actingAs($host)->get('/events')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('yours', fn ($events) => collect($events)->pluck('art_title', 'title')->get('Fishing Friends Bingo') === 'Bingo'));
    }
}
