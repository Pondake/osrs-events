<?php

namespace Tests\Feature;

use App\Models\BoardAuthor;
use App\Models\BoardTeam;
use App\Models\Event;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The settings modal adds and removes teams with fetch(), which follows a 302
 * with the original method. A redirect back to the event page turned "remove
 * team" into DELETE /events/{event} and deleted the owner's event.
 */
class EventTeamAssignmentTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Event, 2: Team} */
    private function teamEvent(): array
    {
        $owner = User::factory()->create(['osrs_username' => 'Owner']);

        $event = Event::create([
            'title' => 'Misfit night',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
        ]);
        $event->board()->create(['size' => 'SIZE_9X9']);
        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);
        Tile::create(['board_id' => $event->board->id, 'position' => 3, 'type' => 'NORMAL', 'title_override' => 'Kill Zulrah']);

        $team = Team::create(['name' => 'Toys']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => TeamMember::OWNER]);

        return [$owner, $event->fresh(), $team];
    }

    #[Test]
    public function removing_a_team_from_the_modal_answers_json_instead_of_a_redirect(): void
    {
        [$owner, $event, $team] = $this->teamEvent();
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $this->actingAs($owner)
            ->withHeader('Referer', url("/events/{$event->id}"))
            ->deleteJson("/events/{$event->id}/teams/{$team->id}")
            ->assertOk()
            ->assertJson(['removed' => true]);

        $this->assertDatabaseMissing('board_teams', ['event_id' => $event->id, 'team_id' => $team->id]);
        $this->assertNotSoftDeleted('events', ['id' => $event->id]);
        $this->assertDatabaseHas('tiles', ['board_id' => $event->board->id, 'position' => 3]);
    }

    #[Test]
    public function adding_a_team_from_the_modal_answers_json_instead_of_a_redirect(): void
    {
        [$owner, $event, $team] = $this->teamEvent();

        $this->actingAs($owner)
            ->withHeader('Referer', url("/events/{$event->id}"))
            ->postJson("/events/{$event->id}/teams", ['team_id' => $team->id])
            ->assertOk()
            ->assertJson(['added' => true]);

        $this->assertDatabaseHas('board_teams', ['event_id' => $event->id, 'team_id' => $team->id]);
    }

    #[Test]
    public function a_plain_form_request_still_goes_back(): void
    {
        [$owner, $event, $team] = $this->teamEvent();
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $this->actingAs($owner)
            ->from("/events/{$event->id}")
            ->delete("/events/{$event->id}/teams/{$team->id}")
            ->assertRedirect("/events/{$event->id}");
    }

    #[Test]
    public function the_admin_route_answers_json_too(): void
    {
        [, $event, $team] = $this->teamEvent();
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);
        $admin = User::factory()->create(['osrs_username' => 'Admin']);
        $admin->assignRole(Role::findOrCreate('ADMIN', 'web'));

        $this->actingAs($admin)
            ->deleteJson("/admin/events/{$event->id}/teams/{$team->id}")
            ->assertOk();

        $this->assertNotSoftDeleted('events', ['id' => $event->id]);
    }

    #[Test]
    public function a_team_the_host_cannot_see_cannot_be_added(): void
    {
        [$owner, $event] = $this->teamEvent();
        $stranger = Team::create(['name' => 'Someone else']);

        $this->actingAs($owner)
            ->postJson("/events/{$event->id}/teams", ['team_id' => $stranger->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('board_teams', ['event_id' => $event->id, 'team_id' => $stranger->id]);
    }

    #[Test]
    public function a_plain_form_removal_is_answered_with_see_other(): void
    {
        [$owner, $event, $team] = $this->teamEvent();
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        $this->actingAs($owner)
            ->from("/events/{$event->id}")
            ->delete("/events/{$event->id}/teams/{$team->id}")
            ->assertStatus(303);
    }

    #[Test]
    public function a_new_event_cannot_be_created_with_a_team_the_host_cannot_see(): void
    {
        $creator = User::factory()->create(['osrs_username' => 'Creator']);
        $creator->givePermissionTo(Permission::findOrCreate('canCreateBoards', 'web'));
        $stranger = Team::create(['name' => 'Someone else']);

        $this->actingAs($creator)
            ->post('/events', ['title' => 'Team night', 'type' => 'SNAKES_LADDERS', 'mode' => 'TEAM', 'size' => 'SIZE_9X9', 'start_date' => '2026-09-01', 'end_date' => '2026-09-15', 'team_ids' => [$stranger->id]])
            ->assertSessionHasErrors('team_ids');

        $this->assertDatabaseMissing('events', ['title' => 'Team night']);
    }
}
