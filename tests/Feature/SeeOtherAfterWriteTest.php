<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A browser repeats PUT/PATCH/DELETE on a 301/302's target, and the target
 * of back() on an event page is DELETE /events/{id}. Every write that is
 * answered with a redirect must therefore be a 303.
 */
class SeeOtherAfterWriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->match(['POST', 'PUT', 'PATCH', 'DELETE'], '/__redirect-probe', fn () => back());
    }

    public static function writes(): array
    {
        return [['PUT'], ['PATCH'], ['DELETE']];
    }

    #[Test]
    #[DataProvider('writes')]
    public function a_redirect_after_a_write_is_a_see_other(string $method): void
    {
        $this->withHeader('Referer', url('/events/some-event'))
            ->call($method, '/__redirect-probe', ['_token' => csrf_token()])
            ->assertStatus(303);
    }

    #[Test]
    public function a_redirect_after_a_post_is_left_alone(): void
    {
        $this->withHeader('Referer', url('/events/some-event'))->post('/__redirect-probe')->assertStatus(302);
    }
}
