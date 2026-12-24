<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Bingo, Skill Race and Drop Race guides — same host/player two-track
 * shape as SnakesAndLadders, added once all three event types actually
 * shipped (Event::EVENT_TYPES) rather than leaving them undocumented on the
 * public site.
 */
class NewGuidePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('battleship_mode', 'everyone');
    }

    public static function guides(): array
    {
        return [
            'bingo' => ['/osrs-bingo', 'OsrsBingo'],
            'skill race' => ['/osrs-skill-race', 'OsrsSkillRace'],
            'drop race' => ['/osrs-drop-race', 'OsrsDropRace'],
            'battleship' => ['/osrs-battleship', 'OsrsBattleship'],
        ];
    }

    #[Test]
    #[DataProvider('guides')]
    public function it_renders_with_host_and_player_steps_and_a_faq(string $path, string $component): void
    {
        $this->get($path)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component($component)
                ->has('hostSteps', 5)
                ->has('playerSteps', 4)
                ->has('modes', 3)
                ->has('faqs.0.answer'));
    }

    #[Test]
    #[DataProvider('guides')]
    // `$component` is unused here and declared anyway — see the same shape in
    // LandingPageFaqTest: a shared provider wider than the method it feeds is
    // a PHPUnit 12 warning, and a warning makes the suite exit non-zero.
    public function its_faq_reaches_the_json_ld(string $path, string $component): void
    {
        $html = $this->get($path)->getContent();

        $this->assertStringContainsString('"@type":"FAQPage"', $html);
    }

    #[Test]
    #[DataProvider('faqGuides')]
    public function every_question_is_translated_and_none_is_left_out(string $path, string $key): void
    {
        $written = collect(array_keys(json_decode(file_get_contents(lang_path('en.json')), true)))
            ->filter(fn (string $k) => preg_match("/^landing\\.{$key}\\.faq_q\\d+$/", $k) === 1);

        $this->get($path)->assertInertia(fn ($page) => $page
            ->has('faqs', $written->count())
            ->where('faqs', fn ($faqs) => collect($faqs)->every(
                fn ($faq) => ! str_starts_with($faq['question'], 'landing.') && ! str_starts_with($faq['answer'], 'landing.'),
            )));
    }

    public static function faqGuides(): array
    {
        return [
            'snakes and ladders' => ['/osrs-snakes-and-ladders', 'snakes'],
            'bingo' => ['/osrs-bingo', 'bingo'],
            'tile ideas' => ['/osrs-bingo-tile-ideas', 'tile_ideas'],
            'skill race' => ['/osrs-skill-race', 'skill_race'],
            'drop race' => ['/osrs-drop-race', 'drop_race'],
            'battleship' => ['/osrs-battleship', 'battleship'],
            'clan events' => ['/osrs-clan-events', 'clan_events'],
        ];
    }

    #[Test]
    public function the_battleship_guide_stays_hidden_while_the_event_type_is_in_beta(): void
    {
        Setting::set('battleship_mode', 'admins');

        $this->get('/osrs-battleship')->assertNotFound();
        $this->get('/')->assertInertia(fn ($page) => $page->where('site.battleshipGuide', false));
        $this->get('/sitemap.xml')->assertDontSee(url('/osrs-battleship'), false);

        $this->actingAs(User::factory()->create())->get('/osrs-battleship')->assertNotFound();

        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));
        $this->actingAs($admin)->get('/osrs-battleship')->assertOk();
    }

    #[Test]
    public function the_battleship_guide_opens_with_the_event_type(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->where('site.battleshipGuide', true));
        $this->get('/sitemap.xml')->assertSee(url('/osrs-battleship'), false);
    }
}
