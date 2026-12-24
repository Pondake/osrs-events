<?php

namespace Tests\Feature;

use Tests\TestCase;

class PingTest extends TestCase
{
    public function test_ping_answers_only_while_the_site_is_up(): void
    {
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);

        $this->get('/api/ping')->assertNoContent();

        $this->artisan('down')->assertSuccessful();
        $this->get('/api/ping')->assertStatus(503);

        $this->artisan('up')->assertSuccessful();
        $this->get('/api/ping')->assertNoContent();
    }
}
