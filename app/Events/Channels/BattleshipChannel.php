<?php

namespace App\Events\Channels;

use App\Events\Channels\Concerns\SignalsEventEdits;
use App\Models\BattleShip;
use App\Models\BattleShot;
use App\Models\BattleSquare;
use App\Models\Event;
use App\Models\TargetProgress;
use App\Services\BattleshipService;
use App\Services\EventFinishService;
use App\Support\EventCard;

/**
 * Shots and sunk ships. Every viewer shares this stream, the other team
 * included, so a floating ship may never be in it: the payload is state(),
 * which holds those back, and a team's own fleet comes with its page.
 */
class BattleshipChannel implements EventChannel
{
    use SignalsEventEdits;

    public function __construct(
        private readonly BattleshipService $battleship,
        private readonly EventFinishService $finishes,
    ) {}

    public function name(): string
    {
        return 'battleship';
    }

    public function fingerprint(Event $event): string
    {
        $sea = $event->battleSea()->first();

        if ($sea === null) {
            return 'no-sea#'.$this->eventVersion($event);
        }

        return md5(implode('#', [
            $this->shotsVersion($sea->id),
            $sea->requires_approval ? '1' : '0',
            $sea->free_shot_every,
            $sea->dealt_at?->timestamp,
            // Before the start a page only shows whether the list is complete.
            $sea->isDealt() ? $this->squaresVersion($sea->id) : $this->battleship->blocker($event, $sea),
            $event->eventTeams()->orderBy('team_id')->pluck('team_id')->implode(','),
            BattleShip::where('battle_sea_id', $sea->id)->whereNotNull('locked_at')->distinct()->orderBy('team_id')->pluck('team_id')->implode(','),
            $this->progressVersion($sea->id),
            $this->finishes->version($event),
            $this->eventVersion($event),
        ]));
    }

    private function shotsVersion(string $seaId): string
    {
        return md5(BattleShot::query()
            ->whereIn('battle_square_id', BattleSquare::where('battle_sea_id', $seaId)->select('id'))
            ->orderBy('id')
            ->get(['id', 'status'])
            ->map(fn (BattleShot $shot) => "{$shot->id}:{$shot->status}")
            ->implode('|'));
    }

    private function progressVersion(string $seaId): int
    {
        return TargetProgress::where('kind', 'battle_square')
            ->whereIn('target_id', BattleSquare::where('battle_sea_id', $seaId)->select('id'))
            ->count();
    }

    private function squaresVersion(string $seaId): string
    {
        return md5(BattleSquare::where('battle_sea_id', $seaId)
            ->orderBy('position')
            ->get(['task_id', 'title_override', 'min_quantity', 'gathered', 'required_count'])
            ->map(fn (BattleSquare $s) => "{$s->task_id}:{$s->title_override}:{$s->min_quantity}:{$s->gathered}:{$s->required_count}")
            ->implode('|'));
    }

    public function payload(Event $event): array
    {
        $fresh = Event::whereKey($event->id)->first() ?? $event;
        $sea = $fresh->battleSea;

        return [
            'event_version' => $this->eventVersion($event),
            'event' => EventCard::fresh($event),
            'claims_version' => $sea === null ? null : $this->shotsVersion($sea->id),
            'progress_version' => $sea === null ? null : $this->progressVersion($sea->id),
            'battle' => $sea === null ? null : $this->battleship->state($fresh, $sea),
            'squares' => $sea === null ? [] : $this->battleship->squares($sea),
            'finishes' => $this->finishes->places($fresh),
        ];
    }
}
