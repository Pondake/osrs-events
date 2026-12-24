<?php

namespace App\Services;

use App\Models\BattleShot;
use App\Models\BingoCompletion;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\LostTile;
use App\Models\PlayerBoard;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What everybody did in a finished event: tiles per player, per team, and the
 * MVP. A tile belongs to whoever claimed it, and one that was done again after
 * a snake counts both times.
 */
class EventSummaryService
{
    public function __construct(
        private readonly EventFinishService $finishes,
        private readonly BattleshipService $battleship,
    ) {}

    /** Null while the event is still going, and for the types that rank gains instead of tiles. */
    public function for(Event $event, bool $namesArePublic): ?array
    {
        if (! $event->isEnded()) {
            return null;
        }

        [$complete, $rows] = match (true) {
            $event->board !== null => $this->board($event),
            $event->bingoCard !== null => [true, $this->bingo($event)],
            $event->battleSea !== null => [true, $this->battle($event)],
            default => [true, null],
        };

        if ($rows === null) {
            return null;
        }

        $isTeam = $event->mode === 'TEAM';
        $claims = $rows->flatMap(fn (array $row) => $row['claims']);
        $players = User::whereIn('id', $claims->pluck('by')->filter()->unique())->get(['id', 'discord_username', 'nickname', 'avatar_url'])->keyBy('id');
        $places = collect($this->finishes->places($event))->mapWithKeys(fn (array $place) => [($place['teamId'] ?? $place['userId']) => $place['rank']]);

        $rows = $rows
            ->sortBy(fn (array $row) => [$places[$row['key']] ?? PHP_INT_MAX, -$row['progress'], $row['name']])
            ->values();

        return [
            'complete' => $complete,
            'team' => $isTeam,
            'tiles' => $claims->count(),
            'mvps' => $complete && $namesArePublic ? $this->mvps($rows, $players, $isTeam) : [],
            'competitors' => $rows->map(fn (array $row) => [
                'id' => $namesArePublic || $event->board !== null ? $row['id'] : null,
                'name' => $namesArePublic ? $row['name'] : null,
                'avatarUrl' => $namesArePublic ? $row['avatarUrl'] : null,
                'tiles' => $row['claims']->count(),
                'stats' => $row['stats'],
                'members' => $isTeam && $namesArePublic ? $this->members($row['claims'], $players) : [],
            ])->all(),
            'busiestDay' => $this->busiestDay($claims),
            'mostLost' => $complete && $namesArePublic ? $this->mostLost($rows) : null,
        ];
    }

    /** @return array{0: bool, 1: Collection<int, array<string, mixed>>} */
    private function board(Event $event): array
    {
        $boards = $event->playerBoards()
            ->with(['moves', 'team:id,name,icon_url,guild_id,guild_icon', 'user:id,discord_username,nickname,avatar_url'])
            ->get(['player_boards.*']);

        $withTask = fn ($q) => $q->whereNotNull('task_id')->orWhereNotNull('title_override');
        $kept = CompletedTile::whereIn('player_board_id', $boards->modelKeys())
            ->where('status', 'APPROVED')
            ->whereHas('tile', $withTask)
            ->get(['player_board_id', 'marked_by', 'completed_at'])
            ->groupBy('player_board_id');
        $lost = LostTile::whereIn('player_board_id', $boards->modelKeys())
            ->get(['player_board_id', 'marked_by', 'completed_at'])
            ->groupBy('player_board_id');

        // Rolls from before routes were kept leave a gap in the moves, and a
        // snake from before lost tiles were kept has no count.
        $complete = $boards->every(fn (PlayerBoard $pb) => $pb->moves->count() >= (int) $pb->move_seq
            && $pb->moves->every(fn ($move) => $move->jump !== 'snake' || $move->tiles_lost !== null));

        $rows = $boards->map(function (PlayerBoard $pb) use ($event, $kept, $lost, $complete) {
            $claims = collect($kept->get($pb->id, []))->concat($lost->get($pb->id, []));

            return [
                'id' => $pb->id,
                ...$this->competitor($event, $pb),
                'progress' => $pb->current_position,
                'lost' => collect($lost->get($pb->id, []))->count(),
                'claims' => $claims->map(fn ($claim) => ['by' => $claim->marked_by ?? $pb->user_id, 'at' => $claim->completed_at]),
                'stats' => $complete ? [
                    'rolls' => $pb->moves->count(),
                    'ladders' => $pb->moves->where('jump', 'ladder')->count(),
                    'snakes' => $pb->moves->where('jump', 'snake')->count(),
                ] : null,
            ];
        });

        return [$complete, $rows->filter(fn (array $row) => $row['progress'] > 0 || $row['claims']->isNotEmpty())->values()];
    }

    private function bingo(Event $event): Collection
    {
        return BingoCompletion::whereIn('bingo_square_id', $event->bingoCard->squares()->select('id'))
            ->where('status', 'APPROVED')
            ->with(['team:id,name,icon_url,guild_id,guild_icon', 'user:id,discord_username,nickname,avatar_url'])
            ->get()
            ->groupBy(fn (BingoCompletion $c) => $c->team_id ?? $c->user_id ?? '')
            ->map(fn (Collection $claims) => [
                'id' => $claims->first()->team_id ?? $claims->first()->user_id,
                ...$this->competitor($event, $claims->first()),
                'progress' => $claims->count(),
                'lost' => 0,
                'claims' => $claims->map(fn (BingoCompletion $c) => ['by' => $c->marked_by ?? $c->user_id, 'at' => $c->claimed_at])->toBase(),
                'stats' => null,
            ])
            ->values()
            ->toBase();
    }

    private function battle(Event $event): Collection
    {
        $state = collect($this->battleship->state($event, $event->battleSea)['teams']);
        $shots = BattleShot::whereIn('battle_square_id', $event->battleSea->squares()->select('id'))
            ->where('status', 'APPROVED')
            ->where('is_free', false)
            ->get()
            ->groupBy('team_id');

        return $state->filter(fn (array $team) => $team['shots'] > 0)->map(fn (array $team) => [
            'id' => $team['id'],
            'key' => $team['id'],
            'name' => $team['name'],
            'avatarUrl' => $team['avatarUrl'],
            'progress' => $team['hits'],
            'lost' => 0,
            'claims' => collect($shots->get($team['id'], []))->map(fn (BattleShot $shot) => ['by' => $shot->marked_by, 'at' => $shot->claimed_at]),
            'stats' => [
                'shots' => $team['shots'],
                'hits' => $team['hits'],
                'sunk' => collect($state->firstWhere('id', '!=', $team['id'])['ships'] ?? [])->where('sunk', true)->count(),
            ],
        ])->values();
    }

    /** @return array{key: ?string, name: string, avatarUrl: ?string} */
    private function competitor(Event $event, PlayerBoard|BingoCompletion $row): array
    {
        return $event->mode === 'TEAM'
            ? [
                'key' => $row->team_id,
                'name' => $row->team?->name ?? trans('common.unknown'),
                'avatarUrl' => $row->team?->icon_url ?? $row->team?->guild_icon_url,
            ]
            : [
                'key' => $row->user_id,
                'name' => $row->user?->displayName() ?? trans('common.unknown'),
                'avatarUrl' => $row->user?->avatar_url,
            ];
    }

    /** Everybody on the highest count. A deleted account keeps its tiles but cannot be named. */
    private function mvps(Collection $rows, Collection $players, bool $isTeam): array
    {
        $counts = $rows->flatMap(fn (array $row) => $row['claims']
            ->filter(fn (array $claim) => $players->has($claim['by'] ?? ''))
            ->countBy('by')
            ->map(fn (int $tiles, string $id) => ['id' => $id, 'tiles' => $tiles, 'team' => $isTeam ? $row['name'] : null])
            ->values());

        return $counts->where('tiles', $counts->max('tiles'))->map(fn (array $row) => [
            'name' => $players[$row['id']]->displayName(),
            'avatarUrl' => $players[$row['id']]->avatar_url,
            'team' => $row['team'],
            'tiles' => $row['tiles'],
        ])->values()->all();
    }

    private function members(Collection $claims, Collection $players): array
    {
        return $claims
            ->countBy(fn (array $claim) => $players->has($claim['by'] ?? '') ? $claim['by'] : '')
            ->map(fn (int $tiles, string $id) => [
                'name' => $id === '' ? trans('common.unknown') : $players[$id]->displayName(),
                'tiles' => $tiles,
            ])
            ->sortBy([['tiles', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /** @return array{date: string, tiles: int}|null */
    private function busiestDay(Collection $claims): ?array
    {
        $days = $claims->filter(fn (array $claim) => $claim['at'] !== null)
            ->countBy(fn (array $claim) => Carbon::parse($claim['at'])->toDateString())
            ->sortKeys();

        // One day is not a busiest day.
        return $days->count() < 2 ? null : ['date' => $days->search($days->max()), 'tiles' => $days->max()];
    }

    /** @return array{name: string, tiles: int}|null */
    private function mostLost(Collection $rows): ?array
    {
        $row = $rows->sortByDesc('lost')->first();

        return ($row['lost'] ?? 0) === 0 ? null : ['name' => $row['name'], 'tiles' => $row['lost']];
    }
}
