<?php

namespace App\Services;

use App\Models\BoardMove;
use App\Models\Event;

class BoardRouteService
{
    /**
     * Every move on the event's board, grouped by player board id, oldest first.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function forEvent(Event $event, bool $namesArePublic): array
    {
        if ($event->board === null) {
            return [];
        }

        return BoardMove::query()
            ->join('player_boards', 'player_boards.id', '=', 'board_moves.player_board_id')
            ->where('player_boards.board_id', $event->board->id)
            ->when($namesArePublic, fn ($q) => $q->with('user:id,discord_username,nickname'))
            ->orderBy('board_moves.seq')
            ->get(['board_moves.*'])
            ->groupBy('player_board_id')
            ->map(fn ($moves) => $moves->map(fn (BoardMove $m) => [
                'seq' => $m->seq,
                'rolled' => $m->rolled,
                'from' => $m->from_position,
                'landed' => $m->landed_position,
                'to' => $m->to_position,
                'jump' => $m->jump,
                'by' => $namesArePublic ? $m->user?->displayName() : null,
                'at' => $m->created_at?->toIso8601String(),
            ])->values()->all())
            ->all();
    }
}
