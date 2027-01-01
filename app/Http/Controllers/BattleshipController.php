<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BattleSea;
use App\Models\BattleShot;
use App\Models\BattleSquare;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Task;
use App\Models\Team;
use App\Models\Tile;
use App\Services\BattleshipNotifier;
use App\Services\BattleshipService;
use App\Services\BoardAccessService;
use App\Services\EventFinishService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Placing a fleet, firing by finishing tasks, and the host's side of both. */
class BattleshipController extends Controller
{
    public function __construct(
        private readonly BattleshipService $battleship,
        private readonly EventFinishService $finishes,
    ) {}

    /** Save a team's fleet; `lock` says the captain is done with it. */
    public function placeFleet(Request $request, Event $event, BoardAccessService $access): RedirectResponse
    {
        $sea = $this->sea($event);
        abort_unless($access->hasAccess($request->user(), $event), 403);

        $team = $this->battleship->teamFor($event, $request->user());
        abort_unless($team !== null && $this->battleship->isCaptain($team, $request->user()), 403);

        $data = $request->validate([
            'lock' => ['required', 'boolean'],
            'ships' => ['present', 'array'],
            'ships.*.name' => ['required', 'distinct', Rule::in(array_keys($sea->fleet()))],
            'ships.*.position' => ['nullable', 'integer', 'min:0', 'max:'.($sea->squareCount() - 1)],
            'ships.*.vertical' => ['required', 'boolean'],
        ]);

        $refusal = $this->battleship->placeFleet(
            $event,
            $sea,
            $team,
            collect($data['ships'])->keyBy('name')->map(fn (array $ship) => [
                'position' => isset($ship['position']) ? (int) $ship['position'] : null,
                'vertical' => (bool) $ship['vertical'],
            ])->all(),
            (bool) $data['lock'],
        );

        if ($refusal !== null) {
            throw ValidationException::withMessages(['ships' => trans($refusal)]);
        }

        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $request->user()->id]);

        // Drafts are saved while a captain is still moving ships, so only the lock speaks up.
        return $data['lock'] ? back()->with('board-save', trans('battleship.fleet_locked')) : back();
    }

    /** Claim the task on a square, or take a claim back while it is still waiting. */
    public function claim(Request $request, Event $event, BattleSquare $square, BoardAccessService $access, BattleshipNotifier $notifier): RedirectResponse
    {
        $sea = $this->sea($event, $square);
        $team = $this->playingTeam($request, $event, $sea, $access);

        if ($team instanceof RedirectResponse) {
            return $team;
        }

        if ($request->boolean('withdraw')) {
            return BattleShot::where(['battle_square_id' => $square->id, 'team_id' => $team->id, 'status' => 'PENDING'])->delete() > 0
                ? back()->with('board-save', trans('battleship.claim_withdrawn'))
                : back()->with('board-save-error', trans('battleship.claim_settled'));
        }

        $data = $request->validate([
            'proof_url' => [$sea->requires_approval ? 'required' : 'nullable', 'url', 'max:2048'],
            'note' => ['nullable', 'string', 'max:255'],
            'rsn' => ['nullable', 'string', 'max:12'],
        ]);

        $character = $request->user()->characterFor($event, $data['rsn'] ?? null);

        if ($character === null && filled($data['rsn'] ?? null)) {
            throw ValidationException::withMessages(['rsn' => trans('validation.osrs_character_not_allowed')]);
        }

        $shot = $this->battleship->fire($square, $team->id, [
            'marked_by' => $request->user()->id,
            'completed_via' => 'MANUAL',
            'status' => $sea->initialClaimStatus('MANUAL', $request->user(), rsn: $character?->username),
            'rsn' => $character?->username,
            'proof_url' => $data['proof_url'] ?? null,
            'note' => $data['note'] ?? null,
        ]);

        if ($shot === null) {
            return back()->with('board-save-error', trans('battleship.already_fired'));
        }

        return $this->fired($event, $sea, $shot, $notifier);
    }

    /** A free shot needs no task, only the captain's word. */
    public function freeShot(Request $request, Event $event, BattleSquare $square, BoardAccessService $access, BattleshipNotifier $notifier): RedirectResponse
    {
        $sea = $this->sea($event, $square);
        $team = $this->playingTeam($request, $event, $sea, $access);

        if ($team instanceof RedirectResponse) {
            return $team;
        }

        abort_unless($this->battleship->isCaptain($team, $request->user()), 403);

        $shot = $this->battleship->fireFree($sea, $square, $team->id, $request->user());

        return $shot === null
            ? back()->with('board-save-error', trans('battleship.no_free_shot'))
            : $this->fired($event, $sea, $shot, $notifier);
    }

    /** Approve or reject a claim. Rejecting an approved one takes the shot back. */
    public function review(Request $request, Event $event, BattleShot $shot, BattleshipNotifier $notifier): RedirectResponse
    {
        $sea = $this->sea($event, $shot->square);
        $this->assertCanEditEvent($request->user(), $event);

        $data = $request->validate([
            'status' => ['required', Rule::in(['APPROVED', 'REJECTED'])],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        $shot->update([
            'status' => $data['status'],
            'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $notifier->reviewed($event, $shot->load('square.task', 'markedBy'), $this->resultOf($event, $sea, $shot), $request->user());
        $this->finishes->evaluateBattleship($event, $shot->team_id);

        return back()->with('board-save', $data['status'] === 'APPROVED'
            ? $this->resultLine($this->resultOf($event, $sea, $shot))
            : trans('bingo.claim_rejected'));
    }

    /** What a square asks for. Both teams play it, so it is fixed once either has fired at it. */
    public function updateSquare(Request $request, Event $event, BattleSquare $square, bool $asAdmin = false): RedirectResponse|JsonResponse
    {
        $this->sea($event, $square);
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        if ($refusal = $this->endedRefusal($request, $event)) {
            return $refusal;
        }

        $data = $request->validate([
            'task_id' => ['nullable', 'uuid', 'exists:tasks,id'],
            'title_override' => ['nullable', 'string', 'max:255'],
            'min_quantity' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'obtain' => ['nullable', Rule::in(Tile::OBTAIN)],
            'required_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        if ($square->shots()->whereIn('status', ['PENDING', 'APPROVED'])->exists()) {
            return $request->expectsJson()
                ? response()->json(['message' => trans('battleship.square_in_play')], 409)
                : back()->with('board-save-error', trans('battleship.square_in_play'));
        }

        $square->update([
            'task_id' => $data['task_id'] ?? null,
            'title_override' => ($data['title_override'] ?? null) ?: null,
            'min_quantity' => $data['min_quantity'] ?? 1,
            'obtain' => $data['obtain'] ?? 'any',
            'required_count' => $data['required_count'] ?? 1,
        ]);

        return $request->expectsJson()
            ? response()->json(['id' => $square->id])
            : back()->with('board-save', trans('bingo.square_saved'));
    }

    public function fill(Request $request, Event $event): RedirectResponse
    {
        $sea = $this->sea($event);
        $this->assertCanEditEvent($request->user(), $event);

        if ($refusal = $this->endedRefusal($request, $event)) {
            return $refusal;
        }

        $data = $request->validate([
            'positions' => ['sometimes', 'array', 'min:1'],
            'positions.*' => ['integer', 'min:0'],
        ]);

        if ($sea->isDealt()) {
            return back()->with('board-save-error', trans('battleship.tasks_dealt'));
        }

        if (! Task::query()->exists()) {
            return back()->with('board-save-error', trans('tile_list.fill_random_no_tasks'));
        }

        $positions = isset($data['positions']) ? array_map('intval', $data['positions']) : null;
        ['filled' => $filled, 'left' => $left] = $this->battleship->fill($sea, $positions);

        if ($filled > 0) {
            AuditLog::record('battleship.auto_filled', $event, ['squares' => $filled, 'reroll' => $positions !== null]);
        }

        return match (true) {
            $filled === 0 && $left > 0 => back()->with('board-save-error', trans('tile_list.fill_library_used_up')),
            $filled === 0 => back()->with('board-save', trans('tile_list.fill_nothing_left')),
            $left > 0 => back()->with('board-save-error', trans('tile_list.fill_random_partial', ['count' => $filled, 'left' => $left])),
            default => back()->with('board-save', trans('tile_list.fill_random_done', ['count' => $filled])),
        };
    }

    /** Both fleets, for a site admin who has to look into a problem. Every look is logged. */
    public function fleets(Request $request, Event $event): JsonResponse
    {
        $sea = $this->sea($event);
        abort_unless($request->user()->isAdmin(), 403);

        AuditLog::record('battleship.fleets_viewed', $event, ['playing' => $this->battleship->teamFor($event, $request->user()) !== null]);

        return response()->json(['teams' => Team::whereIn('id', $event->eventTeams()->select('team_id'))->orderBy('name')->get()->map(fn (Team $team) => [
            'id' => $team->id,
            'name' => $team->name,
            'ships' => $this->battleship->fleetFor($sea, $team),
        ])->all()]);
    }

    /** The host does not wait for the start time. */
    public function start(Request $request, Event $event): RedirectResponse
    {
        $sea = $this->sea($event);
        $this->assertCanEditEvent($request->user(), $event);

        if ($refusal = $this->battleship->startNow($event, $sea)) {
            return back()->with('board-save-error', trans($refusal));
        }

        AuditLog::record('battleship.started', $event);

        return back()->with('board-save', trans('battleship.started'));
    }

    private function sea(Event $event, ?BattleSquare $square = null): BattleSea
    {
        abort_unless($event->type === 'BATTLESHIP' && $event->battleSea !== null, 404);
        abort_unless($square === null || $square->battle_sea_id === $event->battleSea->id, 404);

        return $event->battleSea;
    }

    private function playingTeam(Request $request, Event $event, BattleSea $sea, BoardAccessService $access): Team|RedirectResponse
    {
        abort_unless($access->hasAccess($request->user(), $event), 403);

        $this->battleship->dealIfDue($event, $sea);

        if ($reason = $this->battleship->closedReason($event, $sea)) {
            return back()->with('board-save-error', trans($reason));
        }

        $team = $this->battleship->teamFor($event, $request->user());

        if ($team === null) {
            return back()->with('board-save-error', trans('battleship.no_team'));
        }

        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $request->user()->id]);

        return $team;
    }

    private function fired(Event $event, BattleSea $sea, BattleShot $shot, BattleshipNotifier $notifier): RedirectResponse
    {
        if ($shot->status !== 'APPROVED') {
            return back()->with('board-save', trans('battleship.claim_submitted'));
        }

        $result = $this->resultOf($event, $sea, $shot);
        $notifier->landed($event, $shot->load('square.task', 'markedBy'), $result);
        $this->finishes->evaluateBattleship($event, $shot->team_id);

        return back()->with('board-save', $this->resultLine($result));
    }

    /** @return array{result: ?string, sunk: ?string} what an approved shot did */
    private function resultOf(Event $event, BattleSea $sea, BattleShot $shot): array
    {
        return $shot->status === 'APPROVED'
            ? $this->battleship->resultAt($event, $sea, $shot->team_id, $shot->square->position)
            : ['result' => null, 'sunk' => null];
    }

    private function resultLine(array $result): string
    {
        return match (true) {
            $result['sunk'] !== null => trans('battleship.result_sunk', ['ship' => trans('battleship.ship_'.strtolower($result['sunk']))]),
            $result['result'] === 'HIT' => trans('battleship.result_hit'),
            default => trans('battleship.result_miss'),
        };
    }
}
