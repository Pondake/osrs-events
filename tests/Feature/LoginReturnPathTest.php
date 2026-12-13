<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A signed-out visitor sent to log in from an event comes back to that event. */
class LoginReturnPathTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function logging_in_returns_to_the_page_that_sent_the_visitor(): void
    {
        $user = User::factory()->create(['email' => 'back@example.test', 'password' => Hash::make('Correct-horse-1')]);

        $this->get('/login?return=/events/abc')->assertOk();

        $this->post('/login', ['email' => 'back@example.test', 'password' => 'Correct-horse-1'])
            ->assertRedirect(url('/events/abc'));
    }

    #[Test]
    public function the_signup_page_remembers_it_too(): void
    {
        $this->get('/register?return=/events/abc')->assertOk();

        $this->assertSame('/events/abc', session('url.intended'));
    }

    #[Test]
    #[DataProvider('foreignTargets')]
    public function only_a_path_on_this_site_is_remembered(string $target): void
    {
        $this->get('/login?return='.urlencode($target))->assertOk();

        $this->assertNull(session('url.intended'));
    }

    public static function foreignTargets(): array
    {
        return [
            'another origin' => ['https://evil.example/'],
            'protocol-relative' => ['//evil.example/'],
            'backslash' => ['/\\evil.example/'],
            'not a path' => ['events/abc'],
        ];
    }
}
