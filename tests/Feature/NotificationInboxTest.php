<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\PushNotifier;
use App\Services\WebPushService;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The bell on the site: what lands in it, and how seen and read differ. */
class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(WebPushService::class, new class extends WebPushService
        {
            public function send(Collection $subscriptions, PushMessage $message): array
            {
                return parent::emptyResult();
            }
        });
    }

    private function notify(User $user, string $category = NotificationCategory::CLAIM_REVIEWED, string $tag = 'claim:1', string $title = 'Approved'): void
    {
        app(PushNotifier::class)->toUser($user, new PushMessage($title, 'Body', '/events/1', $category, $tag));
    }

    #[Test]
    public function a_push_lands_in_the_bell_without_any_device(): void
    {
        $user = User::factory()->create(['push_opted_out_at' => now()]);

        $this->notify($user);

        $this->assertSame(1, UserNotification::where('user_id', $user->id)->count());
    }

    #[Test]
    public function a_category_switched_off_stays_out_of_the_bell(): void
    {
        $user = User::factory()->create([
            'notification_preferences' => [NotificationCategory::CLAIM_REVIEWED => false],
        ]);

        $this->notify($user);

        $this->assertSame(0, UserNotification::count());
    }

    #[Test]
    public function the_same_tag_rewrites_an_unread_line_instead_of_stacking(): void
    {
        $user = User::factory()->create();

        $this->notify($user, NotificationCategory::REVIEW_QUEUE, 'review:1', '2 claims waiting');
        $this->notify($user, NotificationCategory::REVIEW_QUEUE, 'review:1', '3 claims waiting');

        $this->assertSame(['3 claims waiting'], UserNotification::pluck('title')->all());
    }

    /** Clicking a reminder must not bring it straight back on the next sweep. */
    #[Test]
    public function a_read_reminder_stays_away_for_its_throttle_window(): void
    {
        $user = User::factory()->create();

        $this->notify($user, NotificationCategory::REVIEW_QUEUE, 'review:1');
        UserNotification::query()->update(['read_at' => now()]);

        $this->notify($user, NotificationCategory::REVIEW_QUEUE, 'review:1');
        $this->assertSame(1, UserNotification::count());

        $this->travel(2)->hours();
        $this->notify($user, NotificationCategory::REVIEW_QUEUE, 'review:1');
        $this->assertSame(2, UserNotification::count());
    }

    /** Push is throttled; the bell is not. */
    #[Test]
    public function an_unthrottled_category_adds_a_line_each_time(): void
    {
        $user = User::factory()->create();

        $this->notify($user, NotificationCategory::EVENT_STATUS, 'status:1');
        UserNotification::query()->update(['read_at' => now()]);
        $this->notify($user, NotificationCategory::EVENT_STATUS, 'status:1');

        $this->assertSame(2, UserNotification::count());
    }

    #[Test]
    public function opening_the_bell_clears_the_count_but_keeps_every_dot(): void
    {
        $user = User::factory()->create();
        $this->notify($user);

        $this->actingAs($user)->get('/notifications/latest')
            ->assertOk()
            ->assertJsonPath('unseen', 1)
            ->assertJsonPath('items.0.read', false);

        $this->actingAs($user)->postJson('/notifications/seen')->assertOk();

        $this->actingAs($user)->get('/notifications/latest')
            ->assertJsonPath('unseen', 0)
            ->assertJsonPath('items.0.read', false);
    }

    #[Test]
    public function clicking_a_line_marks_it_read(): void
    {
        $user = User::factory()->create();
        $this->notify($user);
        $line = UserNotification::firstOrFail();

        $this->actingAs($user)->postJson("/notifications/{$line->id}/read")->assertOk();

        $this->assertNotNull($line->fresh()->read_at);
        $this->assertNotNull($line->fresh()->seen_at);
    }

    #[Test]
    public function nobody_can_read_someone_elses_line(): void
    {
        $owner = User::factory()->create();
        $this->notify($owner);
        $line = UserNotification::firstOrFail();

        $this->actingAs(User::factory()->create())->postJson("/notifications/{$line->id}/read")->assertNotFound();

        $this->assertNull($line->fresh()->read_at);
    }

    #[Test]
    public function mark_all_as_read_only_touches_your_own_lines(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->notify($user);
        $this->notify($other);

        $this->actingAs($user)->postJson('/notifications/read-all')->assertOk();

        $this->assertSame(0, UserNotification::where('user_id', $user->id)->whereNull('read_at')->count());
        $this->assertSame(1, UserNotification::where('user_id', $other->id)->whereNull('read_at')->count());
    }

    /** The service worker has the session cookie but no CSRF token. */
    #[Test]
    public function tapping_the_push_marks_its_line_read(): void
    {
        $user = User::factory()->create();
        $this->notify($user, tag: 'claim:7');
        $this->notify($user, tag: 'claim:8');

        $this->actingAs($user)->postJson('/notifications/opened', ['tag' => 'claim:7'])->assertOk();

        $this->assertNotNull(UserNotification::where('tag', 'claim:7')->first()->read_at);
        $this->assertNull(UserNotification::where('tag', 'claim:8')->first()->read_at);
    }

    #[Test]
    public function every_page_carries_the_unseen_count(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        $this->notify($user);

        $this->actingAs($user)->get('/settings/notifications')
            ->assertInertia(fn ($page) => $page->where('notifications.unseen', 1));
    }

    #[Test]
    public function old_lines_are_pruned(): void
    {
        $user = User::factory()->create();
        $this->notify($user);
        UserNotification::query()->update(['created_at' => now()->subDays(UserNotification::RETENTION_DAYS + 1)]);

        $this->artisan('model:prune', ['--model' => [UserNotification::class]])->assertSuccessful();

        $this->assertSame(0, UserNotification::count());
    }

    #[Test]
    public function a_new_host_is_told_and_the_owner_who_added_them_is_not(): void
    {
        Http::fake();

        $owner = User::factory()->create(['osrs_username' => 'Main Sample']);
        $role = Role::findOrCreate('EDITOR', 'web');
        $role->givePermissionTo(Permission::findOrCreate('canCreateBoards', 'web'));
        $owner->assignRole($role);
        $cohost = User::factory()->create();

        $this->actingAs($owner)->post('/events', [
            'title' => 'Clan Skirmish',
            'type' => 'SNAKES_LADDERS',
            'description' => 'A test board.',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'size' => 'SIZE_7X7',
            'dice_roll_limit' => 3,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ])->assertSessionHasNoErrors();
        $event = Event::firstOrFail();

        $this->actingAs($owner)->patch("/events/{$event->id}", ['author_ids' => [$cohost->id]])->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch("/events/{$event->id}", ['author_ids' => [$cohost->id], 'title' => 'Renamed'])->assertSessionHasNoErrors();

        $lines = UserNotification::where('category', NotificationCategory::EVENT_ROLE)->get();
        $this->assertSame([$cohost->id], $lines->pluck('user_id')->all());
        $this->assertSame("/events/{$event->id}", $lines->first()->path);
    }

    #[Test]
    public function the_unread_filter_leaves_out_clicked_lines(): void
    {
        $user = User::factory()->create();
        $this->notify($user, tag: 'claim:1', title: 'First');
        $this->notify($user, tag: 'claim:2', title: 'Second');
        UserNotification::where('tag', 'claim:1')->update(['read_at' => now()]);

        $this->actingAs($user)->get('/notifications/latest?unread=1')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Second');
    }

    #[Test]
    public function the_page_lists_everything_a_page_at_a_time(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        foreach (range(1, 20) as $i) {
            $this->notify($user, tag: "claim:{$i}");
        }

        $this->actingAs($user)->get('/notifications')
            ->assertInertia(fn ($page) => $page
                ->component('Notifications/Index')
                ->has('items.data', 15)
                ->where('items.last_page', 2));

        $this->actingAs($user)->get('/notifications?per_page=30')
            ->assertInertia(fn ($page) => $page->has('items.data', 20)->where('filters.perPage', 30));

        $this->actingAs($user)->get('/notifications?per_page=1000')->assertSessionHasErrors('per_page');

        $this->assertSame(20, UserNotification::whereNull('seen_at')->count());
    }

    #[Test]
    public function the_page_searches_and_filters_by_kind(): void
    {
        $user = User::factory()->create(['osrs_username' => 'Main Sample']);
        $this->notify($user, NotificationCategory::CLAIM_REVIEWED, 'claim:1', 'Zulrah approved');
        $this->notify($user, NotificationCategory::CLAIM_REVIEWED, 'claim:2', 'Vorkath approved');
        $this->notify($user, NotificationCategory::EVENT_STATUS, 'status:1', 'Zulrah sprint paused');

        $this->actingAs($user)->get('/notifications?q=zulrah')
            ->assertInertia(fn ($page) => $page->has('items.data', 2));

        $this->actingAs($user)->get('/notifications?q=zulrah&category='.NotificationCategory::EVENT_STATUS)
            ->assertInertia(fn ($page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.title', 'Zulrah sprint paused'));
    }

    /** So the bell can be tried on a machine with no push at all. */
    #[Test]
    public function a_test_lands_in_the_bell_without_any_device(): void
    {
        $user = User::factory()->create([
            'osrs_username' => 'Main Sample',
            'notification_preferences' => [NotificationCategory::RANK_CHANGE => false],
        ]);

        $this->actingAs($user)
            ->post('/settings/notifications/preview', ['category' => NotificationCategory::RANK_CHANGE])
            ->assertSessionHas('board-save');

        $this->assertSame(['/settings/notifications'], UserNotification::where('user_id', $user->id)->pluck('path')->all());
    }
}
