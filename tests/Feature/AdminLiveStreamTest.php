<?php

namespace Tests\Feature;

use App\Models\PluginRequestStat;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminLiveFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminLiveStreamTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        return $admin;
    }

    private function fingerprints(): AdminLiveFingerprint
    {
        return app(AdminLiveFingerprint::class);
    }

    #[Test]
    public function only_admins_get_the_stream(): void
    {
        $this->get('/admin/stream/dashboard')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->get('/admin/stream/dashboard')
            ->assertForbidden();
    }

    #[Test]
    public function an_unknown_page_has_no_stream(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/stream/users')
            ->assertNotFound();
    }

    #[Test]
    public function the_dashboard_version_moves_with_what_it_shows_and_nothing_else(): void
    {
        $this->freezeTime();
        $before = $this->fingerprints()->dashboard();

        $this->assertSame($before, $this->fingerprints()->dashboard());

        User::factory()->create();
        $this->assertNotSame($before, $this->fingerprints()->dashboard());
    }

    #[Test]
    public function the_dashboard_version_moves_with_the_clock(): void
    {
        $this->freezeTime();
        $before = $this->fingerprints()->dashboard();

        $this->travel(1)->minutes();

        $this->assertNotSame($before, $this->fingerprints()->dashboard());
    }

    #[Test]
    public function the_plugin_version_moves_with_every_plugin_request(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $before = $this->fingerprints()->plugin();

        PluginRequestStat::record($user->id, 'events', 200, 'server', '0.0.5');
        $first = $this->fingerprints()->plugin();
        $this->assertNotSame($before, $first);

        // Same hourly row, one more request.
        PluginRequestStat::record($user->id, 'events', 200, 'server', '0.0.5');
        $this->assertNotSame($first, $this->fingerprints()->plugin());
    }
}
