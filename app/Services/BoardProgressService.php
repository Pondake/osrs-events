<?php

namespace App\Services;

use App\Models\BoardMove;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\PlayerBoard;
use App\Models\Tile;

/** Where every competitor on a Snakes & Ladders board stands, for the people running it. */
class BoardProgressService
{
    public function __construct(
        private BoardLeaderboardService $leaderboard,
        private TargetProgressService $progress,
    ) {}

    /** @return list<array<string, mixed>> */
    public function for(Event $event): array
    {
        $board = $event->board;
        $tiles = $board->tiles()->with('task:id,title,icon_url')->get()->keyBy('position');
        $playerBoards = $event->playerBoards()->get(['player_boards.*'])->keyBy('id');

        $claims = CompletedTile::whereIn('player_board_id', $playerBoards->keys())
            ->get(['id', 'player_board_id', 'tile_id', 'status'])
            ->keyBy(fn (CompletedTile $claim) => "{$claim->player_board_id}:{$claim->tile_id}");

        $moves = BoardMove::query()
            ->join('player_boards', fn ($join) => $join
                ->on('player_boards.id', '=', 'board_moves.player_board_id')
                ->on('player_boards.move_seq', '=', 'board_moves.seq'))
            ->where('player_boards.board_id', $board->id)
            ->with('user:id,discord_username,nickname')
            ->get(['board_moves.*'])
            ->keyBy('player_board_id');

        $counts = $this->progress->forPlayerBoards($playerBoards->values());

        $rows = collect($this->leaderboard->for($event, true)['entries'])
            ->map(function (array $entry) use ($playerBoards, $tiles, $claims, $moves, $counts, $board) {
                $playerBoard = $playerBoards[$entry['playerId']];
                $tile = $tiles->get($playerBoard->current_position);
                $claim = $tile === null ? null : $claims->get("{$playerBoard->id}:{$tile->id}");
                $move = $moves->get($playerBoard->id);

                return [
                    'id' => $playerBoard->id,
                    'name' => $entry['team']['name'] ?? $entry['user']['nickname'] ?? $entry['user']['discord_username'] ?? null,
                    'avatarUrl' => $entry['team']['icon_url'] ?? $entry['team']['guild_icon_url'] ?? $entry['user']['avatar_url'] ?? null,
                    'position' => $playerBoard->current_position,
                    'finishPlace' => $entry['finishPlace'],
                    'finishProvisional' => $entry['finishProvisional'],
                    'task' => $this->task($tile, $counts[$playerBoard->id][$tile?->id] ?? 0),
                    'state' => $entry['finishPlace'] !== null
                        ? 'finished'
                        : $this->state($tile, $claim, $playerBoard, $board->dice_roll_limit),
                    'lastRoll' => $move === null ? null : [
                        'rolled' => $move->rolled,
                        'jump' => $move->jump,
                        'by' => $playerBoard->team_id === null ? null : $move->user?->displayName(),
                        'at' => $move->created_at?->toIso8601String(),
                    ],
                ];
            });

        return $rows->concat($this->teamsWithoutBoard($event, $playerBoards->pluck('team_id')->filter()->all(), $tiles->get(0), $board->dice_roll_limit))
            ->values()
            ->all();
    }

    /** A team only gets a board once a member joins or rolls, and a host wants to see the ones that have not. */
    private function teamsWithoutBoard(Event $event, array $playing, ?Tile $start, ?int $rollLimit): array
    {
        if ($event->mode !== 'TEAM') {
            return [];
        }

        return $event->eventTeams()
            ->whereNotIn('team_id', $playing)
            ->with('team')
            ->get()
            ->pluck('team')
            ->filter()
            ->sortBy('name')
            ->map(fn ($team) => [
                'id' => $team->id,
                'name' => $team->name,
                'avatarUrl' => $team->icon_url ?? $team->guild_icon_url,
                'position' => 0,
                'finishPlace' => null,
                'finishProvisional' => false,
                'task' => $this->task($start, 0),
                'state' => $this->state($start, null, null, $rollLimit),
                'lastRoll' => null,
            ])
            ->values()
            ->all();
    }

    private function task(?Tile $tile, int $done): ?array
    {
        if (! $this->asksSomething($tile)) {
            return null;
        }

        return [
            'title' => $tile->title_override ?? $tile->task?->title,
            'iconUrl' => $tile->task?->icon_url,
            'minQuantity' => $tile->min_quantity,
            'requiredCount' => $tile->required_count,
            'done' => min($done, $tile->required_count),
        ];
    }

    /** Same rules as PlayerBoardService::rollRefusal(), without its queries per row. */
    private function state(?Tile $tile, ?CompletedTile $claim, ?PlayerBoard $playerBoard, ?int $rollLimit): string
    {
        if ($this->asksSomething($tile) && ! $claim?->isApproved()) {
            return match ($claim?->status) {
                'PENDING' => 'pending',
                'REJECTED' => 'rejected',
                default => 'task',
            };
        }

        return $rollLimit !== null && ($playerBoard?->rollsToday() ?? 0) >= $rollLimit ? 'limit' : 'ready';
    }

    private function asksSomething(?Tile $tile): bool
    {
        return $tile !== null && ($tile->task_id !== null || filled($tile->title_override));
    }
}
