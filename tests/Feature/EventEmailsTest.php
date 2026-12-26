<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventEmailsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private User $host;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database', 'mail.default' => 'array']);

        $this->event = Event::create(['title' => 'Clan Bingo', 'type' => 'BINGO', 'mode' => 'SOLO', 'access_mode' => 'OPEN', 'is_listed' => true]);
        $this->host = User::factory()->create(['osrs_username' => 'Host', 'email' => 'host@example.com']);
        BoardAuthor::create(['event_id' => $this->event->id, 'user_id' => $this->host->id, 'is_owner' => true]);
        $this->player = User::factory()->create(['osrs_username' => 'Player', 'email' => 'player@example.com']);
        EventParticipant::create(['event_id' => $this->event->id, 'user_id' => $this->player->id]);
    }

    private function pause(bool $paused, array $extra = [])
    {
        return $this->actingAs($this->host)->patch("/events/{$this->event->id}/pause", ['paused' => $paused, ...$extra]);
    }

    /** Runs the real queue after the delay and returns "recipient: subject" for everything it mailed. */
    private function delivered(): array
    {
        $this->travel(3)->minutes();
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $sent = $transport->messages()->map(fn ($message) => $message->getEnvelope()->getRecipients()[0]->getAddress().': '.$message->getOriginalMessage()->getSubject())->all();
        $transport->flush();

        return $sent;
    }

    #[Test]
    public function only_the_people_who_joined_get_one_mail_each(): void
    {
        User::factory()->create(['email' => 'stranger@example.com']);
        EventParticipant::create(['event_id' => $this->event->id, 'user_id' => $this->host->id]);

        $this->pause(true);
        $this->pause(true);

        $this->assertSame(['player@example.com: Clan Bingo is on hold'], $this->delivered());
    }

    #[Test]
    public function nothing_leaves_before_the_delay_is_over(): void
    {
        $this->pause(true);
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    #[Test]
    public function a_change_taken_back_in_time_mails_nobody(): void
    {
        $this->pause(true);
        $this->pause(false)->assertSessionHas('board-save', fn ($message) => str_contains($message, trans('events.notified_undone')));

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function flipping_back_and_forth_sends_one_mail_about_where_it_ended_up(): void
    {
        foreach ([true, false, true, false, true] as $paused) {
            $this->pause($paused);
        }

        $this->assertSame(['player@example.com: Clan Bingo is on hold'], $this->delivered());
    }

    #[Test]
    public function a_resume_after_the_mail_went_out_is_mailed_too(): void
    {
        $this->pause(true);
        $this->delivered();
        $this->pause(false);

        $this->assertSame(['player@example.com: Clan Bingo is back on'], $this->delivered());
    }

    #[Test]
    public function a_quiet_resume_stops_the_waiting_pause_mail(): void
    {
        $this->pause(true);
        $this->pause(false, ['notify' => false]);

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function a_quiet_pause_is_resumed_quietly_from_the_event_page(): void
    {
        $this->pause(true, ['notify' => false]);
        $this->travel(5)->minutes();
        $this->pause(false);

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function a_quiet_delete_is_restored_quietly(): void
    {
        $this->actingAs($this->host)->delete("/events/{$this->event->id}", ['notify' => false]);
        $this->travel(5)->minutes();
        $this->post("/events/{$this->event->id}/restore")->assertRedirect();

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function a_cancelled_mail_still_arrives_after_the_event_is_gone(): void
    {
        $this->actingAs($this->host)->delete("/events/{$this->event->id}");

        $this->assertSame(['player@example.com: Clan Bingo has been cancelled'], $this->delivered());
    }

    #[Test]
    public function somebody_who_switched_them_off_gets_none_and_is_not_counted(): void
    {
        $this->actingAs($this->player)->patch('/settings/notifications/email', ['event_emails' => false])->assertRedirect();

        $this->pause(true)->assertSessionHas('board-save', fn ($message) => str_contains($message, trans('events.notified_none', ['total' => 1])));

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function switching_them_off_also_stops_a_mail_that_is_waiting(): void
    {
        $this->pause(true);
        $this->player->update(['event_emails' => false]);

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function email_and_push_are_switched_off_separately(): void
    {
        $this->player->update(['push_opted_out_at' => now()]);
        $this->assertTrue($this->player->fresh()->wantsEventEmails());

        $this->player->update(['push_opted_out_at' => null, 'event_emails' => false]);
        $this->assertTrue($this->player->fresh()->wantsNotification('event_status'));
    }

    #[Test]
    public function a_password_reset_arrives_with_event_mail_off(): void
    {
        Notification::fake();
        $this->player->update(['event_emails' => false]);

        $this->post('/forgot-password', ['email' => 'player@example.com']);

        Notification::assertSentTo($this->player, ResetPassword::class);
    }

    #[Test]
    public function the_link_in_the_mail_stops_them_without_signing_in(): void
    {
        $this->pause(true);
        $this->travel(3)->minutes();
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);
        auth()->logout();

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $url = trim($message->getHeaders()->get('List-Unsubscribe')->getBodyAsString(), '<>');
        $this->assertStringContainsString(e($url), $message->getHtmlBody());
        $this->assertStringContainsString($url, $message->getTextBody());

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('EventEmails')->where('subscribed', true));
        $this->assertTrue($this->player->fresh()->wantsEventEmails());

        $this->post($url)->assertRedirect();
        $this->assertFalse($this->player->fresh()->wantsEventEmails());
    }

    #[Test]
    public function a_link_for_somebody_else_is_refused(): void
    {
        $url = URL::signedRoute('event-emails.show', $this->host, absolute: false);

        $this->post(str_replace($this->host->id, $this->player->id, $url))->assertForbidden();
        $this->assertTrue($this->player->fresh()->wantsEventEmails());
    }

    #[Test]
    public function an_event_that_runs_out_mails_once_and_pressing_end_after_that_adds_nothing(): void
    {
        $this->event->update(['end_date' => now()->subMinutes(70)]);

        $this->artisan('push:sweep');
        $this->artisan('push:sweep');
        $this->assertSame(['player@example.com: Final results: Clan Bingo'], $this->delivered());

        $this->actingAs($this->host)->patch("/events/{$this->event->id}/close", ['closed' => true])
            ->assertSessionHas('board-save', fn ($message) => str_contains($message, trans('events.notified_repeat')));
        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function an_event_the_host_closed_is_not_mailed_again_at_its_end_date(): void
    {
        $this->event->update(['end_date' => now()->addMinutes(10)]);
        $this->actingAs($this->host)->patch("/events/{$this->event->id}/close", ['closed' => true, 'notify' => false]);

        $this->travel(80)->minutes();
        $this->artisan('push:sweep');

        $this->assertSame([], $this->delivered());
    }

    #[Test]
    public function a_dry_run_mails_nobody(): void
    {
        $this->event->update(['end_date' => now()->subMinutes(70)]);

        $this->artisan('push:sweep', ['--dry-run' => true])->expectsOutputToContain('would mail: end of Clan Bingo');

        $this->assertSame([], $this->delivered());
    }
}
