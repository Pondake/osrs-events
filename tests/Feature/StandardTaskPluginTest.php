<?php

namespace Tests\Feature;

use App\Models\BingoSquare;
use App\Models\Event;
use App\Models\EventBlueprint;
use App\Models\EventParticipant;
use App\Models\PluginToken;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Services\BingoService;
use Database\Seeders\TaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Standard tasks keep their own wording and are followed through their wiki page. */
class StandardTaskPluginTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('runelite_plugin_mode', 'testing');
        $this->seed(TaskSeeder::class);
        $this->player = User::factory()->create(['osrs_username' => 'Iron Sample']);
        $this->code = PluginToken::issueFor($this->player);
    }

    private function event(string $type): Event
    {
        $event = (new Event)->forceFill(['title' => "Clan {$type}", 'type' => $type, 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true]);
        $event->save();
        EventParticipant::create(['event_id' => $event->id, 'user_id' => $this->player->id]);

        return $event;
    }

    /** @param array<int, array{0: string, 1: int}> $squares title and count, by position */
    private function card(array $squares): void
    {
        $card = $this->event('BINGO')->bingoCard()->create(['size' => 3]);
        app(BingoService::class)->ensureSquares($card);

        foreach ($squares as $position => [$title, $count]) {
            $card->squares()->where('position', $position)->update([
                'task_id' => Task::where('title', $title)->sole()->id,
                'required_count' => $count,
            ]);
        }
    }

    private function events(): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$this->code}")->getJson('/api/plugin/v1/events')->assertOk();
    }

    private function report(string $name, ?int $killCount = null): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$this->code}")->postJson('/api/plugin/v1/completions', [
            'client_event_id' => (string) str()->uuid(),
            'kind' => 'npc_kill',
            'name' => $name,
            'quantity' => 1,
            'rsn' => 'Iron Sample',
            'occurred_at' => now()->toIso8601String(),
            'context' => ['source' => 'kill_count', 'kill_count' => $killCount],
        ])->assertSuccessful();
    }

    #[Test]
    public function a_standard_task_is_shown_and_claimed_under_its_name_in_the_game(): void
    {
        $this->card([0 => ['Kill Vorkath', 1], 1 => ['Catch lobsters', 50]]);

        $this->events()
            ->assertJsonCount(1, 'events.0.targets')
            ->assertJsonPath('events.0.targets.0.label', 'Kill Vorkath')
            ->assertJsonPath('events.0.targets.0.match', 'vorkath')
            ->assertJsonPath('watch', ['kill vorkath', 'vorkath']);

        $this->report('Vorkath', 12)->assertJsonPath('claims.0.label', 'Kill Vorkath');
    }

    #[Test]
    public function a_counted_standard_task_moves_with_every_kill(): void
    {
        $this->card([0 => ['Kill cows', 2]]);

        $this->report('Cow')->assertJsonPath('progress.0.done', 1);
        $this->report('Cow')->assertJsonPath('claims.0.label', 'Kill cows');
    }

    #[Test]
    public function a_board_tile_says_whether_the_plugin_can_complete_it(): void
    {
        $board = $this->event('SNAKES_LADDERS')->board()->create(['size' => 'SIZE_5X5', 'requires_approval' => false]);
        $tile = $board->tiles()->updateOrCreate(['position' => 0], ['type' => 'NORMAL', 'task_id' => Task::where('title', 'Kill Zulrah')->sole()->id]);

        $this->events()->assertJsonPath('events.0.tile.automatic', true)->assertJsonPath('watch', ['kill zulrah', 'zulrah']);

        $tile->update(['task_id' => Task::where('title', 'Mine coal')->sole()->id]);

        $this->events()->assertJsonPath('events.0.tile.automatic', false)->assertJsonPath('watch', []);
    }

    #[Test]
    public function a_task_a_host_picked_for_the_same_page_is_merged_and_its_squares_keep_their_text(): void
    {
        $standard = Task::where('title', 'Kill Vorkath')->sole();
        $standard->update(['wiki_page_id' => null, 'wiki_kind' => null]);
        $picked = Task::create(['title' => 'Vorkath', 'wiki_page_id' => 108371, 'wiki_kind' => 'monster', 'wiki_url' => 'https://oldschool.runescape.wiki/w/Vorkath']);
        $this->card([0 => ['Vorkath', 1], 1 => ['Vorkath', 1], 2 => ['Kill Vorkath', 1]]);
        BingoSquare::where('position', 1)->update(['title_override' => 'Blue dragon']);
        $blueprint = EventBlueprint::create(['title' => 'Bosses', 'type' => 'BINGO', 'layout' => [['position' => 0, 'task_id' => $picked->id], ['position' => 1, 'task_id' => null]]]);

        $this->artisan('tasks:sync')->assertSuccessful();

        $this->assertSame(['Vorkath', 'Blue dragon', null], BingoSquare::orderBy('position')->limit(3)->pluck('title_override')->all());
        $this->assertSame([$standard->id], BingoSquare::whereNotNull('task_id')->distinct()->pluck('task_id')->all());
        $this->assertSame([$standard->id, null], array_column($blueprint->fresh()->layout, 'task_id'));
        $this->assertSoftDeleted($picked);
        $this->assertSame([108371, 'monster', 'Kill Vorkath'], [$standard->refresh()->wiki_page_id, $standard->wiki_kind, $standard->title]);

        $this->artisan('tasks:sync')->expectsOutput('Added 0 tasks.')->expectsOutput('Linked 0 tasks to their wiki page.');
    }

    #[Test]
    public function a_deploy_does_not_bring_back_the_old_title_of_a_renamed_task(): void
    {
        Task::where('title', 'Kill Vorkath')->sole()->update(['title' => 'Slay Vorkath']);

        $this->artisan('tasks:sync')->expectsOutput('Added 0 tasks.');

        $this->assertFalse(Task::where('title', 'Kill Vorkath')->exists());
    }
}
