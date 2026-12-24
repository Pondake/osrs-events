<?php

namespace Tests\Feature;

use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A live page refreshes parts of itself at any moment, also while an action
 * runs. That refresh may not cost the page the message of the action.
 */
class FlashOnPartialReloadTest extends TestCase
{
    use RefreshDatabase;

    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
        $this->sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $this->sessionId);

        Route::middleware('web')->get('/_test/read', fn () => 'ok');
        Route::middleware('web')->get('/_test/overtaken', function () {
            $this->flash();

            return 'ok';
        });
        Route::middleware('web')->get('/_test/writes', function () {
            session()->put('kept', 'yes');

            return 'ok';
        });
    }

    /** The session as another request at the same moment has it. */
    private function stored(): Session
    {
        $store = (new SessionManager(app()))->driver();
        $store->setId($this->sessionId);
        $store->start();

        return $store;
    }

    private function flash(): void
    {
        $store = $this->stored();
        $store->flash('board-save', 'Square cleared');
        $store->save();
    }

    private function partial(string $url, string $only = 'claims'): void
    {
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Component' => 'Events/Bingo', 'X-Inertia-Partial-Data' => $only])->assertOk();
        app('session')->forgetDrivers();
    }

    #[Test]
    public function a_reload_overtaken_by_an_action_keeps_its_message(): void
    {
        $this->partial('/_test/overtaken');

        $this->assertSame('Square cleared', $this->stored()->get('board-save'));
    }

    #[Test]
    public function a_reload_between_an_action_and_its_page_leaves_the_message(): void
    {
        $this->flash();

        $this->partial('/_test/read');
        $this->partial('/_test/read');

        $this->assertSame('Square cleared', $this->stored()->get('board-save'));
    }

    #[Test]
    public function a_reload_that_shows_the_message_uses_it_up(): void
    {
        $this->flash();

        $this->partial('/_test/read', 'claims,flash');

        $this->assertNull($this->stored()->get('board-save'));
    }

    #[Test]
    public function a_reload_that_changes_the_session_still_saves_it(): void
    {
        $this->partial('/_test/writes');

        $this->assertSame('yes', $this->stored()->get('kept'));
    }
}
