<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BrevoWebhookTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.brevo.webhook_token' => 'secret']);
        $this->user = User::factory()->create(['osrs_username' => 'Player', 'email' => 'player@example.com']);
    }

    private function report(string $event, string $email = 'player@example.com')
    {
        return $this->withToken('secret')->postJson('/api/mail/brevo', ['event' => $event, 'email' => $email, 'id' => 1, 'subject' => 'x']);
    }

    #[Test]
    #[DataProvider('permanent')]
    public function an_address_that_does_not_work_is_switched_off_and_the_player_is_told_once(string $event): void
    {
        $this->report($event, 'Player@Example.com')->assertNoContent();
        $this->report($event);

        $this->assertFalse($this->user->fresh()->getsEventEmails());

        $line = UserNotification::sole();
        $this->assertSame($this->user->id, $line->user_id);
        $this->assertSame('/settings/account', $line->path);
        $this->assertStringNotContainsString('notifications.', $line->title.$line->body);
    }

    public static function permanent(): array
    {
        return [['hard_bounce'], ['invalid_email'], ['blocked']];
    }

    #[Test]
    public function a_soft_bounce_only_counts_the_third_time(): void
    {
        $this->report('soft_bounce');
        $this->report('soft_bounce');
        $this->assertTrue($this->user->fresh()->getsEventEmails());

        $this->report('soft_bounce');
        $this->assertFalse($this->user->fresh()->getsEventEmails());
    }

    #[Test]
    public function a_spam_report_switches_event_emails_off(): void
    {
        $this->report('spam');

        $this->assertFalse($this->user->fresh()->wantsEventEmails());
        $this->assertNull($this->user->fresh()->email_bounced_at);
        $this->assertSame(0, UserNotification::count());
    }

    #[Test]
    public function other_reports_and_unknown_addresses_change_nothing(): void
    {
        $this->report('delivered')->assertNoContent();
        $this->report('hard_bounce', 'nobody@example.com')->assertNoContent();
        $this->withToken('secret')->postJson('/api/mail/brevo', ['nonsense' => true])->assertNoContent();

        $this->assertTrue($this->user->fresh()->getsEventEmails());
    }

    #[Test]
    public function a_batch_is_read_whole(): void
    {
        $this->withToken('secret')->postJson('/api/mail/brevo', [
            ['event' => 'delivered', 'email' => 'x@example.com'],
            ['event' => 'hard_bounce', 'email' => 'player@example.com'],
        ])->assertNoContent();

        $this->assertFalse($this->user->fresh()->getsEventEmails());
    }

    #[Test]
    public function saving_an_address_switches_it_back_on(): void
    {
        $this->report('hard_bounce');

        $this->actingAs($this->user->fresh())->get('/settings/account')->assertInertia(fn ($page) => $page->where('emailBounced', true));
        $this->put('/settings/account/email', ['email' => 'new@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();

        $this->assertTrue($this->user->fresh()->getsEventEmails());
    }

    #[Test]
    public function only_brevo_gets_in(): void
    {
        $body = ['event' => 'hard_bounce', 'email' => 'player@example.com'];

        $this->postJson('/api/mail/brevo', $body)->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/mail/brevo', $body)->assertUnauthorized();
        $this->assertTrue($this->user->fresh()->getsEventEmails());

        $this->flushHeaders()->withBasicAuth('brevo', 'secret')->postJson('/api/mail/brevo', $body)->assertNoContent();
        $this->assertFalse($this->user->fresh()->getsEventEmails());

        config(['services.brevo.webhook_token' => null]);
        $this->report('hard_bounce')->assertNotFound();
    }
}
