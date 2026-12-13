<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventDraft;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventDraftTest extends TestCase
{
    use RefreshDatabase;

    private function creator(): User
    {
        $user = User::factory()->create();
        $user->grantStarterAccess();

        return $user;
    }

    private function draft(array $overrides = []): array
    {
        return [
            'title' => 'Clan Bingo Night',
            'type' => 'BINGO',
            'step' => 'format',
            'data' => ['title' => 'Clan Bingo Night', 'type' => 'BINGO', 'bingo_size' => 4],
            ...$overrides,
        ];
    }

    #[Test]
    public function a_draft_is_saved_and_listed_back(): void
    {
        $user = $this->creator();

        $id = $this->actingAs($user)->postJson('/event-drafts', $this->draft())->assertOk()->json('id');

        $this->actingAs($user)->getJson('/event-drafts')
            ->assertOk()
            ->assertJsonPath('drafts.0.id', $id)
            ->assertJsonPath('drafts.0.step', 'format')
            ->assertJsonPath('drafts.0.data.bingo_size', 4);
    }

    #[Test]
    public function saving_with_an_id_updates_that_draft(): void
    {
        $user = $this->creator();
        $id = $this->actingAs($user)->postJson('/event-drafts', $this->draft())->json('id');

        $this->actingAs($user)->postJson('/event-drafts', $this->draft(['id' => $id, 'title' => 'Renamed']))
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->assertSame(1, EventDraft::count());
        $this->assertSame('Renamed', EventDraft::first()->title);
    }

    #[Test]
    public function a_sixth_draft_replaces_the_oldest(): void
    {
        $user = $this->creator();

        $ids = [];
        foreach (range(1, 6) as $i) {
            $this->travel(1)->minutes();
            $ids[] = $this->actingAs($user)->postJson('/event-drafts', $this->draft(['title' => "Draft {$i}"]))->json('id');
        }

        $this->assertSame(EventDraft::MAX_PER_USER, EventDraft::where('user_id', $user->id)->count());
        $this->assertNull(EventDraft::find($ids[0]));
        $this->assertNotNull(EventDraft::find($ids[5]));
    }

    #[Test]
    public function updating_a_draft_saves_it_from_being_replaced(): void
    {
        $user = $this->creator();

        $ids = [];
        foreach (range(1, 5) as $i) {
            $this->travel(1)->minutes();
            $ids[] = $this->actingAs($user)->postJson('/event-drafts', $this->draft(['title' => "Draft {$i}"]))->json('id');
        }

        $this->travel(1)->minutes();
        $this->actingAs($user)->postJson('/event-drafts', $this->draft(['id' => $ids[0], 'title' => 'Draft 1 again']));

        $this->travel(1)->minutes();
        $this->actingAs($user)->postJson('/event-drafts', $this->draft(['title' => 'Draft 6']));

        $this->assertNotNull(EventDraft::find($ids[0]));
        $this->assertNull(EventDraft::find($ids[1]));
    }

    #[Test]
    public function drafts_are_private_to_their_owner(): void
    {
        $owner = $this->creator();
        $other = $this->creator();
        $id = $this->actingAs($owner)->postJson('/event-drafts', $this->draft())->json('id');

        $this->actingAs($other)->getJson('/event-drafts')->assertJsonCount(0, 'drafts');
        $this->actingAs($other)->deleteJson("/event-drafts/{$id}")->assertNotFound();

        $this->actingAs($other)->postJson('/event-drafts', $this->draft(['id' => $id, 'title' => 'Hijacked']))->assertOk();
        $this->assertSame('Clan Bingo Night', EventDraft::find($id)->title);
    }

    #[Test]
    public function an_account_that_cannot_create_events_has_no_drafts(): void
    {
        $player = User::factory()->create();
        $player->assignRole(Role::findOrCreate('PLAYER', 'web'));

        $this->actingAs($player)->getJson('/event-drafts')->assertForbidden();
        $this->actingAs($player)->postJson('/event-drafts', $this->draft())->assertForbidden();
    }

    #[Test]
    public function creating_the_event_removes_its_draft(): void
    {
        $user = $this->creator();
        $id = $this->actingAs($user)->postJson('/event-drafts', $this->draft())->json('id');

        $this->actingAs($user)->post('/events', [
            'title' => 'Clan Bingo Night',
            'type' => 'BINGO',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addWeek()->toDateString(),
            'draft_id' => $id,
        ])->assertSessionHasNoErrors();

        $this->assertNotNull(Event::where('title', 'Clan Bingo Night')->first());
        $this->assertSame(0, EventDraft::count());
    }

    #[Test]
    public function the_owner_can_discard_a_draft(): void
    {
        $user = $this->creator();
        $id = $this->actingAs($user)->postJson('/event-drafts', $this->draft())->json('id');

        $this->actingAs($user)->deleteJson("/event-drafts/{$id}")->assertOk();

        $this->assertSame(0, EventDraft::count());
    }
}
