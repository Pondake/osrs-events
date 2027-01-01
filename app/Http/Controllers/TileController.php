<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Board;
use App\Models\Event;
use App\Models\Task;
use App\Models\Tile;
use App\Services\BoardFillService;
use App\Services\RandomTaskPicker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ported from TilesService::upsert() — a tile is identified by (board_id,
 * position), not a pre-existing row: the old app never auto-generated a
 * full grid on board creation, GameBoard.vue just rendered placeholder
 * "empty-{position}" tiles for any position with no Tile row yet, and
 * clicking one created it via this same upsert. Ported that model exactly
 * rather than pre-seeding every position on board creation.
 */
class TileController extends Controller
{
    public function upsert(Request $request, Event $event, bool $asAdmin = false): RedirectResponse|JsonResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        // A bingo card and a race have no board, so there is no tile here to
        // upsert. Without this the identifying pair below is (null,
        // position) — which is not "no match", it is a row belonging to no
        // board, and the insert died on the NOT NULL constraint with a 500
        // rather than a 404.
        $board = $event->board;
        abort_unless($board !== null, 404);

        if ($refusal = $this->endedRefusal($request, $event)) {
            return $refusal;
        }

        $lastPosition = $board->tileCount() - 1;

        $data = $request->validate([
            // Bounded by the board, not just by zero. A tile at position 99
            // on a 5x5 renders nowhere and counts in every query that asks
            // how many tiles a board has.
            'position' => ['required', 'integer', 'min:0', "max:{$lastPosition}"],
            'task_id' => ['nullable', 'uuid', 'exists:tasks,id'],
            'title_override' => ['nullable', 'string', 'max:255'],
            // "This tile only counts from N." Bounded by what a stack can
            // hold, so the bar cannot be set where no drop could clear it.
            'min_quantity' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'obtain' => ['nullable', Rule::in(Tile::OBTAIN)],
            // "Do this N times." See BingoController::updateSquare for the
            // same bound and the same reason.
            'required_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'type' => ['required', 'in:NORMAL,SNAKE,LADDER,REROLL'],
            // Same bound: a snake pointing off the end of the board sends a
            // player somewhere that does not exist.
            'target_position' => ['nullable', 'integer', 'min:0', "max:{$lastPosition}"],
        ]);

        $jumpError = $board->jumpError($data['type'], $data['position'], $data['target_position'] ?? null);

        if ($jumpError !== null) {
            throw ValidationException::withMessages([$data['type'] === 'REROLL' ? 'type' : 'target_position' => $jumpError]);
        }

        // A snake or a ladder is a move, not a thing to do. Landing on one
        // takes the player somewhere else in the same roll, so any task on
        // it is a task nobody can ever be standing on to complete — and one
        // that still drew an icon and a title on the board, next to an arrow
        // saying the tile sends you away. The editors hide the fields; this
        // is what makes it true of the row, including for a tile that was
        // given a task while it was still NORMAL.
        // A reroll tile asks for nothing either.
        $hasTask = $data['type'] === 'NORMAL';
        $isJump = in_array($data['type'], ['SNAKE', 'LADDER'], true);

        $tile = Tile::updateOrCreate(
            // A tile belongs to the BOARD — `tiles` has no event_id column
            // at all, so this identified nothing.
            ['board_id' => $board->id, 'position' => $data['position']],
            [
                'id' => (string) str()->uuid(),
                'task_id' => $hasTask ? ($data['task_id'] ?? null) : null,
                'title_override' => $hasTask ? ($data['title_override'] ?? null) : null,
                // A jump asks for nothing, so it can hold no threshold either
                // — same reason its task and title are dropped above.
                'min_quantity' => $hasTask ? ($data['min_quantity'] ?? 1) : 1,
                'obtain' => $hasTask ? ($data['obtain'] ?? 'any') : 'any',
                'required_count' => $hasTask ? ($data['required_count'] ?? 1) : 1,
                'type' => $data['type'],
                'target_position' => $isJump ? $data['target_position'] : null,
            ],
        );

        // Quick fill saves on every pick and shows the result on the board.
        if ($request->expectsJson()) {
            return response()->json(['id' => $tile->id]);
        }

        return back()->with('board-save', trans('admin.tile_saved'));
    }

    /** "Fill the rest": a task on every empty tile but Start and Finish, and snakes and ladders if there are none. */
    public function fill(Request $request, Event $event, BoardFillService $filler): RedirectResponse
    {
        $this->assertCanEditEvent($request->user(), $event);

        $board = $event->board;
        abort_unless($board !== null, 404);

        if ($refusal = $this->endedRefusal($request, $event)) {
            return $refusal;
        }

        if (! Task::query()->exists()) {
            return back()->with('board-save-error', trans('tile_list.fill_random_no_tasks'));
        }

        $result = $filler->fill($board);

        if (array_sum($result) === 0) {
            return back()->with('board-save', trans('tile_list.fill_nothing_left'));
        }

        AuditLog::record('board.auto_filled', $event, $result);

        return back()->with('board-save', trans('tile_list.fill_done', $result));
    }

    public function destroy(Request $request, Event $event, Tile $tile): RedirectResponse
    {
        $this->assertCanEditEvent($request->user(), $event);

        // Against the BOARD's id, not the event's. Those coincide for rows
        // the split migration created, which is exactly why this needed
        // catching — on a newly created event they differ.
        //
        // The null check is separate on purpose: `null === null` is true, so
        // comparing straight against `$event->board?->id` would have let a
        // board-less event delete any tile that somehow had no board either.
        abort_unless($event->board !== null && $tile->board_id === $event->board->id, 404);

        if ($refusal = $this->endedRefusal($request, $event)) {
            return $refusal;
        }

        $tile->delete();

        return back()->with('board-save', trans('admin.tile_cleared'));
    }

    /** Random tasks this event does not use yet, to pick from without searching. */
    public function suggestTasks(Request $request, Event $event, RandomTaskPicker $picker, bool $asAdmin = false): JsonResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $inUse = $event->board?->tiles()->pluck('task_id')
            ?? $event->bingoCard?->squares()->pluck('task_id')
            ?? $event->battleSea?->squares()->pluck('task_id')
            ?? collect();

        $ids = $picker->pickUnused(24, $inUse);

        return response()->json([
            'tasks' => Task::whereIn('id', $ids)
                ->whereNotNull('icon_url')
                ->get(['id', 'title', 'icon_url', 'wiki_url', 'wiki_kind', 'default_count'])
                ->shuffle()
                ->values(),
        ]);
    }

    /**
     * Lightweight task search, still used by Admin > Tasks.
     *
     * No longer offered in the tile and bingo-square pickers: those search
     * the OSRS Wiki only now, and the task table behind them is a cache of
     * it rather than a second place to look. Fourteen seeded rows presented
     * as a peer of the whole wiki was a choice with an obvious answer, and
     * making people make it was the cost.
     *
     * Deliberately NOT gated by canCreateTiles like Admin\TaskController:
     * assigning an existing task is a different action from creating one.
     */
    public function searchTasks(Request $request): JsonResponse
    {
        $search = $request->string('search')->toString();

        $tasks = Task::when($search, fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->orderBy('title')
            ->limit(20)
            ->get(['id', 'title', 'icon_url', 'description']);

        return response()->json($tasks);
    }
}
