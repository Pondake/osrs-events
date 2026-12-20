<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BingoCompletion;
use App\Models\Event;
use App\Models\User;
use App\Services\BingoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The order a bingo card was claimed in, behind the claim order and the replay. */
class BingoTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $access = 'OPEN'): Event
    {
        $event = Event::create([
            'title' => 'Timeline bingo',
            'type' => 'BINGO',
            'mode' => 'SOLO',
            'access_mode' => $access,
            'is_listed' => true,
            'start_date' => now()->subDays(3),
            'end_date' => now()->subDay(),
        ]);

        $card = $event->bingoCard()->create(['size' => 3, 'win_condition' => 'LINE']);
        app(BingoService::class)->ensureSquares($card);

        return $event->fresh();
    }

    private function claim(Event $event, User $user, int $position, string $status, string $at): void
    {
        BingoCompletion::create([
            'bingo_square_id' => $event->bingoCard->squares()->where('position', $position)->value('id'),
            'user_id' => $user->id,
            'marked_by' => $user->id,
            'status' => $status,
            'claimed_at' => now()->subDays(3)->addHours((int) $at),
        ]);
    }

    private function timeline(Event $event): array
    {
        return $this->get("/events/{$event->id}", [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Events/Bingo',
            'X-Inertia-Partial-Data' => 'timeline',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk()->json('props.timeline');
    }

    #[Test]
    public function approved_claims_come_in_the_order_they_were_made(): void
    {
        $event = $this->event();
        $ann = User::factory()->create(['nickname' => 'Ann']);
        $bob = User::factory()->create(['nickname' => 'Bob']);

        $this->claim($event, $bob, 4, 'APPROVED', '5');
        $this->claim($event, $ann, 0, 'APPROVED', '1');
        $this->claim($event, $ann, 2, 'PENDING', '2');
        $this->claim($event, $ann, 8, 'REJECTED', '3');

        $timeline = $this->timeline($event);

        $this->assertSame([0, 4], array_column($timeline, 'position'));
        $this->assertSame(['Ann', 'Bob'], array_column($timeline, 'name'));
        $this->assertSame([$ann->id, $bob->id], array_column($timeline, 'competitor'));
    }

    #[Test]
    public function the_page_does_not_send_it_unless_asked(): void
    {
        $event = $this->event();

        $this->get("/events/{$event->id}")->assertOk()->assertInertia(fn ($page) => $page->missing('timeline'));
    }

    #[Test]
    public function names_stay_hidden_where_the_roster_is_private(): void
    {
        $event = $this->event('INVITE');
        $this->claim($event, User::factory()->create(['nickname' => 'Ann']), 0, 'APPROVED', '1');

        $timeline = $this->timeline($event);

        $this->assertCount(1, $timeline);
        $this->assertNull($timeline[0]['name']);
        $this->assertNull($timeline[0]['competitor']);
        $this->assertNull($timeline[0]['avatarUrl']);
    }
}
