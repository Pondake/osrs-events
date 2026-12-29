<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\Permission;
use App\Models\PushSubscription;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\FeedbackReceived;
use App\Services\WebPushService;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** /feedback, who hears about it, and the admin list behind it. */
class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private const IDEA = ['kind' => 'idea', 'message' => 'Show who is closest to a line.'];

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function admin(array $attributes = []): User
    {
        $user = User::factory()->create(['osrs_username' => 'TheAdmin', 'email' => fake()->unique()->safeEmail(), ...$attributes]);
        $user->assignRole(Role::findOrCreate('ADMIN', 'web'));

        return $user;
    }

    private function feedback(array $attributes = []): Feedback
    {
        return Feedback::create([...self::IDEA, ...$attributes]);
    }

    /** @return array<string, mixed> */
    private function listed(User $admin, string $status): array
    {
        return $this->actingAs($admin)->get("/admin/feedback?status={$status}")->assertOk()->viewData('page')['props'];
    }

    #[Test]
    public function anybody_can_send_something_without_an_account(): void
    {
        $this->assertSame('Feedback', $this->get('/feedback')->assertOk()->viewData('page')['component']);

        $this->from('/feedback')->post('/feedback', self::IDEA)->assertRedirect('/feedback')->assertSessionHasNoErrors();

        $row = Feedback::sole();
        $this->assertSame(self::IDEA['message'], $row->message);
        $this->assertNull($row->user_id);
        $this->assertFalse($row->is_spam);
    }

    #[Test]
    public function a_submission_reaches_every_admin_by_mail_and_push_and_nobody_else(): void
    {
        $admins = [$this->admin(), $this->admin(['osrs_username' => 'Second'])];
        $sender = User::factory()->create();

        foreach ([...$admins, $sender] as $user) {
            PushSubscription::create([
                'user_id' => $user->id,
                'endpoint' => 'https://push.example/'.$user->id,
                'public_key' => 'key',
                'auth_token' => 'token',
            ]);
        }

        $this->mock(WebPushService::class)
            ->shouldReceive('send')
            ->once()
            ->withArgs(fn ($subscriptions, PushMessage $message) => $subscriptions->pluck('user_id')->sort()->values()->all() === collect($admins)->pluck('id')->sort()->values()->all()
                && $message->category === NotificationCategory::FEEDBACK_RECEIVED
                && $message->path === '/admin/feedback'
                && $message->body === self::IDEA['message'])
            ->andReturn(['sent' => 2, 'expired' => 0, 'failed' => 0, 'skipped' => 0]);

        $this->actingAs($sender)->post('/feedback', self::IDEA)->assertSessionHasNoErrors();

        $this->assertSame($sender->id, Feedback::sole()->user_id);
        Notification::assertSentTo($admins, FeedbackReceived::class);
        Notification::assertNotSentTo($sender, FeedbackReceived::class);
        $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count());
    }

    #[Test]
    public function a_filled_honeypot_is_kept_as_spam_and_tells_nobody(): void
    {
        $admin = $this->admin();

        $this->from('/feedback')->post('/feedback', [...self::IDEA, 'website' => 'https://spam.example'])
            ->assertRedirect('/feedback')
            ->assertSessionHasNoErrors();

        $this->assertTrue(Feedback::sole()->is_spam);
        Notification::assertNothingSent();
        $this->assertSame(0, UserNotification::count());
        $this->assertCount(0, $this->listed($admin, 'open')['feedback']['data']);
        $this->assertCount(1, $this->listed($admin, 'spam')['feedback']['data']);
    }

    #[Test]
    public function an_admin_without_a_working_address_only_gets_the_push_half(): void
    {
        $without = $this->admin(['email' => null]);
        $bounced = $this->admin(['email_bounced_at' => now()]);

        $this->post('/feedback', self::IDEA);

        Notification::assertNothingSent();
        $this->assertSame(1, UserNotification::where('user_id', $without->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $bounced->id)->count());
    }

    #[Test]
    public function two_submissions_are_two_notifications(): void
    {
        $this->admin();

        $this->post('/feedback', self::IDEA);
        $this->post('/feedback', [...self::IDEA, 'kind' => 'feedback']);

        $this->assertSame(2, UserNotification::count());
    }

    #[Test]
    public function the_sixth_in_ten_minutes_is_held_back_with_an_error_on_the_form(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from('/feedback')->post('/feedback', self::IDEA)->assertSessionHasNoErrors();
        }

        $this->from('/feedback')->post('/feedback', self::IDEA)->assertRedirect('/feedback')->assertSessionHasErrors('message');
        $this->assertSame(5, Feedback::count());

        $this->travel(11)->minutes();
        $this->from('/feedback')->post('/feedback', self::IDEA)->assertSessionHasNoErrors();
        $this->assertSame(6, Feedback::count());
    }

    #[Test]
    public function an_empty_a_too_long_and_an_unknown_kind_are_refused(): void
    {
        $this->post('/feedback', [...self::IDEA, 'message' => '  '])->assertSessionHasErrors('message');
        $this->post('/feedback', [...self::IDEA, 'message' => str_repeat('a', Feedback::MAX_LENGTH + 1)])->assertSessionHasErrors('message');
        $this->post('/feedback', [...self::IDEA, 'kind' => 'bribe'])->assertSessionHasErrors('kind');

        $this->assertSame(0, Feedback::count());
    }

    #[Test]
    public function the_form_works_while_the_site_is_locked(): void
    {
        Setting::set('site_lock_enabled', true);

        $this->get('/feedback')->assertOk();
        $this->from('/feedback')->post('/feedback', self::IDEA)->assertRedirect('/feedback');

        $this->assertSame(1, Feedback::count());
    }

    #[Test]
    public function an_admin_moves_a_submission_between_the_lists(): void
    {
        $admin = $this->admin();
        $row = $this->feedback(['user_id' => $admin->id]);

        $props = $this->listed($admin, 'open');
        $this->assertSame(['open' => 1, 'handled' => 0, 'spam' => 0], collect($props['counts'])->all());
        $this->assertSame($admin->displayName(), $props['feedback']['data'][0]['sender']['name']);

        $this->patch("/admin/feedback/{$row->id}", ['handled' => true])->assertRedirect();
        $this->assertCount(1, $this->listed($admin, 'handled')['feedback']['data']);

        $this->patch("/admin/feedback/{$row->id}", ['handled' => false])->assertRedirect();
        $this->patch("/admin/feedback/{$row->id}", ['is_spam' => true])->assertRedirect();
        $this->assertSame(['open' => 0, 'handled' => 0, 'spam' => 1], collect($this->listed($admin, 'spam')['counts'])->all());

        $this->patch("/admin/feedback/{$row->id}", ['is_spam' => false])->assertRedirect();
        $this->assertCount(1, $this->listed($admin, 'open')['feedback']['data']);

        $this->delete("/admin/feedback/{$row->id}")->assertRedirect();
        $this->assertSame(0, Feedback::count());
        $this->assertSame('feedback.deleted', AuditLog::sole()->action);
    }

    #[Test]
    public function only_an_admin_reads_or_changes_the_list(): void
    {
        $editor = User::factory()->create(['osrs_username' => 'Editor']);
        $editor->givePermissionTo(Permission::findOrCreate('canCreateTiles', 'web'));
        $row = $this->feedback();

        $this->get('/admin/feedback')->assertRedirect();
        $this->actingAs($editor)->get('/admin/feedback')->assertForbidden();
        $this->actingAs($editor)->patch("/admin/feedback/{$row->id}", ['is_spam' => true])->assertForbidden();
        $this->actingAs($editor)->delete("/admin/feedback/{$row->id}")->assertForbidden();

        $this->assertFalse($row->fresh()->is_spam);
    }

    #[Test]
    public function only_an_admin_is_offered_the_notification_switch(): void
    {
        $offered = fn (User $user) => array_column(
            $this->actingAs($user)->get('/settings/notifications')->assertOk()->viewData('page')['props']['categories'],
            'key',
        );

        $this->assertContains(NotificationCategory::FEEDBACK_RECEIVED, $offered($this->admin()));
        $this->assertNotContains(NotificationCategory::FEEDBACK_RECEIVED, $offered(User::factory()->create(['osrs_username' => 'Player'])));
    }

    #[Test]
    public function closing_an_account_removes_what_it_sent(): void
    {
        $user = User::factory()->create();
        $this->feedback(['user_id' => $user->id]);

        $user->delete();

        $this->assertSame(0, Feedback::count());
    }

    #[Test]
    public function the_mail_shows_what_was_written_as_plain_text(): void
    {
        foreach (Feedback::KINDS as $kind) {
            $mail = (new FeedbackReceived($kind, "First.\n\n[click me](https://evil.example)", '**Loud**'))
                ->toMail(new User(['nickname' => 'Zezima']));
            $html = (string) $mail->render();

            $this->assertStringNotContainsString('notifications.', $mail->subject.$html);
            $this->assertStringContainsString('First. [click me](https://evil.example)', $html);
            $this->assertStringNotContainsString('href="https://evil.example"', $html);
            $this->assertStringContainsString('From **Loud**', $html);
            $this->assertStringContainsString('href="'.route('admin.feedback').'"', $html);
        }
    }
}
