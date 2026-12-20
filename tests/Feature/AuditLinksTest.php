<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Audit rows link to the person and the thing they are about, on the audit
 * page and in the dashboard's recent activity, as long as those still exist.
 */
class AuditLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['osrs_username' => 'TheAdmin']);
        $this->admin->assignRole(Role::findOrCreate('ADMIN', 'web'));
        $this->actingAs($this->admin);
    }

    private function event(string $title): Event
    {
        return Event::create([
            'title' => $title,
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
        ]);
    }

    /** @return array<string, array<string, mixed>> keyed by action */
    private function auditRows(): array
    {
        return collect($this->get('/admin/audit')->viewData('page')['props']['logs']['data'])
            ->keyBy('action')
            ->all();
    }

    #[Test]
    public function rows_link_to_the_actor_and_the_target(): void
    {
        $event = $this->event('Board night');
        $player = User::factory()->create();

        AuditLog::record('event.paused', $event);
        AuditLog::record('user.role_granted', $player, ['role' => 'EDITOR']);
        AuditLog::record('settings.updated', null, ['discord_support_url' => ['old' => null, 'new' => 'x']]);

        $rows = $this->auditRows();

        $this->assertSame("/admin/users/{$this->admin->id}", $rows['event.paused']['actor_url']);
        $this->assertSame("/events/{$event->id}", $rows['event.paused']['target_url']);
        $this->assertSame("/admin/users/{$player->id}", $rows['user.role_granted']['target_url']);
        $this->assertSame('/admin/site', $rows['settings.updated']['target_url']);
    }

    #[Test]
    public function a_deleted_event_links_to_the_deleted_list_and_a_deleted_user_to_nothing(): void
    {
        $event = $this->event('Gone night');
        $player = User::factory()->create();

        AuditLog::record('event.deleted', $event);
        AuditLog::record('user.deleted', $player);
        $event->delete();
        $player->forceDelete();

        $rows = $this->auditRows();

        $this->assertSame('/admin/events?status=deleted&search=Gone+night', $rows['event.deleted']['target_url']);
        $this->assertNull($rows['user.deleted']['target_url']);
    }

    #[Test]
    public function the_dashboard_activity_carries_the_same_links(): void
    {
        $event = $this->event('Board night');
        AuditLog::record('event.paused', $event);

        $entry = $this->get('/admin')->viewData('page')['props']['recentActivity'][0];

        $this->assertSame("/events/{$event->id}", $entry['target_url']);
        $this->assertSame("/admin/users/{$this->admin->id}", $entry['actor_url']);
    }
}
