<?php

namespace App\Services;

use App\Models\BattleShot;
use App\Models\Event;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Support\Collection;

/** What a shot is worth telling somebody whose page is closed. */
class BattleshipNotifier
{
    public function __construct(private readonly PushNotifier $push) {}

    /** The verdict to whoever claimed it, and the result to their team. */
    public function reviewed(Event $event, BattleShot $shot, array $result, User $reviewer): void
    {
        $approved = $shot->status === 'APPROVED';

        if ($shot->markedBy !== null && $shot->markedBy->id !== $reviewer->id) {
            $this->push->toUser($shot->markedBy, new PushMessage(
                title: trans($approved ? $this->resultKey($result) : 'notifications.push_claim_rejected_title', $this->shipName($result)),
                body: match (true) {
                    $approved => trans('notifications.push_battle_shot_body', $this->where($event, $shot)),
                    filled($shot->review_note) => trans('notifications.push_claim_rejected_body_note', ['square' => $shot->square->label(), 'event' => $event->title, 'note' => $shot->review_note]),
                    default => trans('notifications.push_claim_rejected_body', ['square' => $shot->square->label(), 'event' => $event->title]),
                },
                path: "/events/{$event->id}",
                category: NotificationCategory::CLAIM_REVIEWED,
                tag: 'claim:'.$shot->id,
            ));
        }

        if ($approved) {
            $this->landed($event, $shot, $result);
        }
    }

    public function landed(Event $event, BattleShot $shot, array $result): void
    {
        $crew = $this->crew($shot);

        if ($crew->isEmpty()) {
            return;
        }

        $this->push->toUsers($crew, new PushMessage(
            title: trans($this->resultKey($result), $this->shipName($result)),
            body: trans('notifications.push_battle_team_body', [
                'player' => $shot->markedBy?->displayName() ?? trans('notifications.someone'),
                ...$this->where($event, $shot),
            ]),
            path: "/events/{$event->id}",
            category: NotificationCategory::TEAM_ACTIVITY,
            tag: 'team:'.$event->id,
        ));
    }

    private function crew(BattleShot $shot): Collection
    {
        return TeamMember::where('team_id', $shot->team_id)
            ->when($shot->marked_by, fn ($q) => $q->where('user_id', '!=', $shot->marked_by))
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter()
            ->values();
    }

    private function resultKey(array $result): string
    {
        return match (true) {
            $result['sunk'] !== null => 'battleship.result_sunk',
            $result['result'] === 'HIT' => 'battleship.result_hit',
            default => 'battleship.result_miss',
        };
    }

    private function shipName(array $result): array
    {
        return $result['sunk'] === null ? [] : ['ship' => trans('battleship.ship_'.strtolower($result['sunk']))];
    }

    private function where(Event $event, BattleShot $shot): array
    {
        return [
            'coordinate' => BattleshipService::coordinate($event->battleSea->size, $shot->square->position),
            'event' => $event->title,
        ];
    }
}
