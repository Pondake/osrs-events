<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * After the task seeder `/admin/tasks` runs into the hundreds of rows, and a
 * task without a wiki link has no explanation to point at from the tile card
 * or the claim dialog — so the gaps have to be findable.
 */
class AdminTaskFilterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['osrs_username' => 'TheAdmin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        return $admin;
    }

    /** @return Collection<int, string> */
    private function titles(string $query)
    {
        return collect($this->actingAs($this->admin())
            ->get('/admin/tasks'.$query)
            ->viewData('page')['props']['tasks'])->pluck('title');
    }

    private function seedTasks(): void
    {
        Task::create(['title' => 'Cow', 'wiki_url' => 'https://oldschool.runescape.wiki/w/Cow', 'icon_url' => 'https://example.test/cow.png']);
        Task::create(['title' => 'Cow hide', 'wiki_url' => null, 'icon_url' => null]);
        // The empty-string case: nothing in the schema stops one, and a row
        // written outside a request never passes through
        // ConvertEmptyStringsToNull.
        Task::create(['title' => 'Cowardly sheep', 'wiki_url' => '', 'icon_url' => '']);
    }

    #[Test]
    public function no_filter_shows_every_task(): void
    {
        $this->seedTasks();

        $this->assertSame(['Cow', 'Cow hide', 'Cowardly sheep'], $this->titles('')->all());
    }

    #[Test]
    public function with_wiki_shows_only_tasks_that_have_a_link(): void
    {
        $this->seedTasks();

        $this->assertSame(['Cow'], $this->titles('?filter=with_wiki')->all());
    }

    #[Test]
    public function without_wiki_counts_an_empty_string_as_missing(): void
    {
        $this->seedTasks();

        $this->assertSame(['Cow hide', 'Cowardly sheep'], $this->titles('?filter=without_wiki')->all());
    }

    #[Test]
    public function without_icon_counts_an_empty_string_as_missing(): void
    {
        $this->seedTasks();

        $this->assertSame(['Cow hide', 'Cowardly sheep'], $this->titles('?filter=without_icon')->all());
    }

    #[Test]
    public function the_filter_and_a_search_term_narrow_together(): void
    {
        $this->seedTasks();
        Task::create(['title' => 'Shrimp', 'wiki_url' => null, 'icon_url' => null]);

        $this->assertSame(['Cow hide', 'Cowardly sheep'], $this->titles('?filter=without_wiki&search=cow')->all());
        $this->assertSame(['Cow'], $this->titles('?filter=with_wiki&search=cow')->all());
    }

    /** A query string nobody meant to type by hand shows everything, not nothing. */
    #[Test]
    public function an_unrecognised_filter_falls_back_to_all(): void
    {
        $this->seedTasks();

        $this->assertCount(3, $this->titles('?filter=nonsense'));
    }

    #[Test]
    public function duplicates_shows_tasks_that_look_alike_together(): void
    {
        $this->seedTasks();
        $page = 'https://oldschool.runescape.wiki/w/';
        Task::create(['title' => 'Kill the cows']);
        Task::create(['title' => 'Slay the lizard', 'wiki_page_id' => 5, 'wiki_url' => $page.'Kree%27arra']);
        Task::create(['title' => "Kill Kree'ara"]);
        Task::create(['title' => 'Hallowed Sepulchre Floor 1']);
        Task::create(['title' => 'Hallowed Sepulchre Floor 2']);

        $this->assertEqualsCanonicalizing([['Cow', 'Kill the cows'], ["Kill Kree'ara", 'Slay the lizard']], $this->suggested(''));
        $this->assertEqualsCanonicalizing([['Cow', 'Kill the cows']], $this->suggested('&search=the+cows'));
    }

    /** @return list<list<string>> the titles in each suggestion */
    private function suggested(string $query): array
    {
        $groups = $this->actingAs($this->admin())->get('/admin/tasks?filter=duplicates'.$query)->viewData('page')['props']['duplicates'];

        return collect($groups)->flatMap(fn ($group) => $group['suggestions'])
            ->map(fn ($tasks) => collect($tasks)->pluck('title')->sort()->values()->all())->all();
    }

    #[Test]
    public function the_standard_task_is_the_one_to_keep(): void
    {
        Task::create(['title' => 'Cow', 'wiki_page_id' => 12398]);
        Task::create(['title' => 'Kill cows']);

        $this->actingAs($this->admin())->get('/admin/tasks?filter=duplicates')
            ->assertInertia(fn ($inertia) => $inertia->where('duplicates.0.suggestions.0.0.title', 'Kill cows'));
    }

    #[Test]
    public function a_task_marked_as_not_the_same_stays_out_until_it_is_put_back(): void
    {
        [$cow, $cows, $kill] = array_map(fn (string $title) => Task::create(['title' => $title]), ['Kill cow', 'Kill cows', 'Slay cows']);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/tasks/{$kill->id}/exclusions", ['others' => [$cow->id, $cows->id]])->assertRedirect();
        $this->assertSame([['Kill cow', 'Kill cows']], $this->suggested(''));

        $this->actingAs($admin)->post("/admin/tasks/{$cows->id}/merge", ['from' => [$cow->id]])->assertRedirect();
        $this->assertSame([], $this->suggested(''));

        $this->actingAs($admin)->delete("/admin/tasks/{$kill->id}/exclusions")->assertRedirect();
        $this->assertSame([['Kill cows', 'Slay cows']], $this->suggested(''));

        $this->actingAs(User::factory()->create())->post("/admin/tasks/{$kill->id}/exclusions", ['others' => [$cows->id]])->assertForbidden();
        $this->actingAs(User::factory()->create())->delete("/admin/tasks/{$kill->id}/exclusions")->assertForbidden();
    }

    #[Test]
    public function a_fish_caught_and_the_same_fish_as_a_drop_cannot_be_merged(): void
    {
        $page = 'https://oldschool.runescape.wiki/w/Raw_lobster';
        $caught = Task::create(['title' => 'Catch lobsters', 'wiki_url' => $page]);
        $drop = Task::create(['title' => 'Raw lobster', 'wiki_page_id' => 15868, 'wiki_url' => $page, 'wiki_kind' => 'item']);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/tasks?filter=duplicates')->assertInertia(fn ($inertia) => $inertia
            ->where('duplicates.0.suggestions', [])
            ->has('duplicates.0.separate', 2));
        $this->actingAs($admin)->post("/admin/tasks/{$drop->id}/merge", ['from' => [$caught->id]])->assertStatus(422);
        $this->assertNotSoftDeleted($caught);
    }

    #[Test]
    public function merging_moves_the_wiki_page_along_and_removes_the_other(): void
    {
        $from = Task::create(['title' => 'Cow', 'wiki_page_id' => 12398, 'wiki_url' => 'https://oldschool.runescape.wiki/w/Cow']);
        $into = Task::create(['title' => 'Kill cows']);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/tasks/{$into->id}/merge", ['from' => [$into->id]])->assertSessionHasErrors('from.0');
        $this->actingAs(User::factory()->create())->post("/admin/tasks/{$into->id}/merge", ['from' => [$from->id]])->assertForbidden();
        $this->actingAs($admin)->post("/admin/tasks/{$into->id}/merge", ['from' => [$from->id]])->assertRedirect();

        $this->assertSoftDeleted($from);
        $this->assertSame(12398, $into->refresh()->wiki_page_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.merged']);
    }
}
