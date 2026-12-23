<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UmamiTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = 'https://stats.example.com/script.js';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.umami' => ['script' => self::SCRIPT, 'website_id' => 'test-website']]);
        $this->app['env'] = 'production';
    }

    #[Test]
    public function visitors_and_members_are_counted(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee(self::SCRIPT)
            ->assertSee('data-website-id="test-website"', false)
            ->assertSee('data-exclude-search="true"', false)
            ->assertSee('data-before-send="umamiBeforeSend"', false)
            ->assertDontSee('recorder.js');

        $this->actingAs(User::factory()->create())->get('/events')->assertOk()->assertSee(self::SCRIPT);
    }

    #[Test]
    public function admins_are_not_counted(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        $this->actingAs($admin)->get('/events')->assertOk()->assertDontSee(self::SCRIPT);
    }

    #[Test]
    public function nothing_loads_without_a_website_id(): void
    {
        config(['services.umami.website_id' => null]);

        $this->get('/login')->assertOk()->assertDontSee(self::SCRIPT);
    }

    #[Test]
    public function nothing_loads_outside_production(): void
    {
        $this->app['env'] = 'staging';

        $this->get('/login')->assertOk()->assertDontSee(self::SCRIPT);
    }
}
