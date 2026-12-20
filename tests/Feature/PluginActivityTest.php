<?php

namespace Tests\Feature;

use App\Models\PluginCompletion;
use App\Models\PluginRequestStat;
use App\Models\PluginToken;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PluginActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('runelite_plugin_mode', 'live');
        $this->player = User::factory()->create(['osrs_username' => 'Iron Sample']);
        $this->code = PluginToken::issueFor($this->player);
    }

    private function api(array $headers = []): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->code}", 'X-Plugin-Version' => '0.0.5', ...$headers]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        return $admin;
    }

    #[Test]
    public function answered_requests_are_counted_per_hour_not_stored_one_by_one(): void
    {
        $this->api()->getJson('/api/plugin/v1/events')->assertOk();
        $this->api()->getJson('/api/plugin/v1/events')->assertOk();

        $row = PluginRequestStat::sole();
        $this->assertSame($this->player->id, $row->user_id);
        $this->assertSame('events', $row->endpoint);
        $this->assertSame(200, $row->status);
        $this->assertSame('server', $row->source);
        $this->assertSame('0.0.5', $row->plugin_version);
        $this->assertSame(2, $row->requests);
        $this->assertNull($row->last_error);
    }

    #[Test]
    public function a_refused_request_is_counted_with_its_message(): void
    {
        $this->withHeader('Authorization', 'Bearer ose_wrong')->getJson('/api/plugin/v1/events')->assertUnauthorized();

        $this->api()->postJson('/api/plugin/v1/completions', [
            'client_event_id' => 'a',
            'kind' => 'npc_kill',
            'name' => 'Zulrah',
            'quantity' => 1,
            'rsn' => 'Someone Else',
            'occurred_at' => now()->toIso8601String(),
        ])->assertStatus(422);

        $unknown = PluginRequestStat::where('status', 401)->sole();
        $this->assertNull($unknown->user_id);
        $this->assertNotNull($unknown->last_error);

        $rejected = PluginRequestStat::where('status', 422)->sole();
        $this->assertSame($this->player->id, $rejected->user_id);
        $this->assertSame('completions', $rejected->endpoint);
        $this->assertStringContainsString('Someone Else', $rejected->last_error);
    }

    #[Test]
    public function a_switched_off_plugin_is_counted_as_404(): void
    {
        Setting::set('runelite_plugin_mode', 'off');

        $this->api()->getJson('/api/plugin/v1/events')->assertNotFound();

        $this->assertSame(404, PluginRequestStat::sole()->status);
    }

    #[Test]
    public function failures_the_site_never_saw_are_taken_from_the_next_request(): void
    {
        $this->api(['X-Plugin-Failures' => 'completions:504:2,events:-1:1,events:500:9,bogus:503:1,events:503:x'])
            ->getJson('/api/plugin/v1/events')->assertOk();

        $client = PluginRequestStat::where('source', 'client')->orderBy('status')->get();

        $this->assertSame([[-1, 'events', 1], [504, 'completions', 2]], $client->map(fn ($row) => [$row->status, $row->endpoint, $row->requests])->all());
        $this->assertTrue($client->every(fn ($row) => $row->user_id === $this->player->id));
    }

    #[Test]
    public function an_unknown_code_cannot_report_failures(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer ose_wrong', 'X-Plugin-Failures' => 'events:504:50'])
            ->getJson('/api/plugin/v1/events')->assertUnauthorized();

        $this->assertSame(0, PluginRequestStat::where('source', 'client')->count());
    }

    #[Test]
    public function counts_older_than_the_retention_period_are_pruned(): void
    {
        PluginRequestStat::record($this->player->id, 'events', 200, 'server', null);
        $this->travel(PluginRequestStat::RETENTION_DAYS + 1)->days();
        PluginRequestStat::record($this->player->id, 'events', 200, 'server', null);

        $this->artisan('model:prune', ['--model' => [PluginRequestStat::class]])->assertSuccessful();

        $this->assertSame(1, PluginRequestStat::count());
    }

    #[Test]
    public function the_admin_page_sums_usage_and_errors(): void
    {
        PluginRequestStat::record($this->player->id, 'events', 200, 'server', '0.0.5', 120);
        PluginRequestStat::record($this->player->id, 'events', 200, 'server', '0.0.5', 80);
        PluginRequestStat::record($this->player->id, 'completions', 504, 'client', '0.0.5', requests: 3);
        PluginRequestStat::record($this->player->id, 'completions', 500, 'server', '0.0.5', 30, 'QueryException: boom');
        PluginCompletion::create([
            'user_id' => $this->player->id, 'client_event_id' => 'x', 'kind' => 'npc_kill', 'name' => 'Zulrah',
            'quantity' => 1, 'rsn' => 'Iron Sample', 'occurred_at' => now(), 'claims' => [['event_id' => 'e'], ['event_id' => 'f']],
        ]);

        $this->actingAs($this->admin())->get('/admin/plugin?period=24h')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/PluginActivity')
                ->where('period', '24h')
                ->where('report.summary.requests', 6)
                ->where('report.summary.ok', 2)
                ->where('report.summary.failed', 4)
                ->where('report.summary.activeAccounts', 1)
                ->where('report.summary.reports', 1)
                ->where('report.summary.claims', 2)
                ->where('report.endpoints.0.averageMs', 100)
                ->where('report.endpoints.0.maxMs', 120)
                ->where('report.failures.0.status', 504)
                ->where('report.failures.0.source', 'client')
                ->where('report.failures.1.lastError', 'QueryException: boom')
                ->where('report.accounts.0.id', $this->player->id)
                ->where('report.accounts.0.failed', 4)
                ->where('report.accounts.0.characters.0', ['username' => 'Iron Sample', 'isMain' => true, 'proven' => false])
                ->has('report.timeline.slots', 24)
            );
    }

    #[Test]
    public function the_users_list_marks_who_has_the_plugin_and_who_has_trouble(): void
    {
        $other = User::factory()->create();
        PluginRequestStat::record($this->player->id, 'completions', 504, 'client', '0.0.5', requests: 2);

        $this->actingAs($this->admin())->get('/admin/users')
            ->assertInertia(fn (Assert $page) => $page
                ->where('users', fn ($users) => collect($users)->firstWhere('id', $this->player->id)['plugin']['failedThisWeek'] === 2
                    && collect($users)->firstWhere('id', $other->id)['plugin'] === null)
            );
    }

    #[Test]
    public function an_account_page_shows_its_own_plugin_errors(): void
    {
        PluginRequestStat::record($this->player->id, 'events', 200, 'server', '0.0.5');
        PluginRequestStat::record($this->player->id, 'completions', 422, 'server', '0.0.5', 10, 'Wrong name');
        PluginRequestStat::record(User::factory()->create()->id, 'events', 500, 'server', '0.0.5');

        $this->actingAs($this->admin())->get("/admin/users/{$this->player->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('pluginActivity.ok', 1)
                ->where('pluginActivity.failed', 1)
                ->has('pluginActivity.failures', 1)
                ->where('pluginActivity.failures.0.lastError', 'Wrong name')
            );
    }

    #[Test]
    public function only_admins_see_it(): void
    {
        $this->actingAs($this->player)->get('/admin/plugin')->assertForbidden();
    }
}
