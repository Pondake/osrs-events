<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BattleshipController;
use App\Http\Controllers\BingoController;
use App\Http\Controllers\BoardController as EventController;
use App\Http\Controllers\BoardInviteController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\TileController;
use App\Http\Controllers\WikiController;
use App\Models\AuditLog;
use App\Models\BattleSquare;
use App\Models\BingoSquare;
use App\Models\BoardInvite;
use App\Models\Event;
use App\Models\Team;
use App\Models\Tile;
use App\Services\BoardAccessService;
use App\Services\EventFinishService;
use App\Services\EventNotificationService;
use App\Services\OsrsWikiService;
use App\Services\RandomTaskPicker;
use App\Support\AnnouncementTrigger;
use App\Support\EventCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every event, and the power to change any of them.
 *
 * This is the only place a site admin can edit an event they did not author.
 * On the public side of the app `User::canEditEvent()` answers on authorship
 * alone, so an admin browsing the site is an ordinary user there. The one
 * exception is what a tile or square asks for: they can change that on the
 * board itself, after a warning. Those saves come here too.
 *
 * The work itself is not duplicated: each method asserts admin and then hands
 * off to the same controller the public routes use, passing `asAdmin: true`.
 * One implementation, one set of validation rules, one audit trail — the only
 * thing that differs is who is allowed to arrive.
 */
class BoardController extends Controller
{
    /** Statuses the list can be narrowed to — anything else falls back to 'all'. */
    private const STATUSES = ['active', 'paused', 'deleted'];

    public function index(Request $request): Response
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $search = $request->string('search')->toString();
        $status = in_array($request->query('status'), self::STATUSES, true)
            ? $request->query('status')
            : 'all';

        // By column — see EventController::EVENT_WITH. The admin list
        // renders the same author names and nothing more.
        // withTrashed, because this page is where a deleted event is put
        // back — see restore(). They are listed dimmed and last rather than
        // in place, so the list still reads as "the events" at a glance.
        $boards = Event::withTrashed()
            ->with(['authors.user:id,discord_username,nickname,avatar_url', 'eventTeams.team', 'board', 'bingoCard', 'battleSea'])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
            // Paused/active only make sense among events still standing —
            // 'deleted' is its own branch below, via onlyTrashed().
            ->when($status === 'active', fn ($q) => $q->whereNull('deleted_at')->whereNull('paused_at'))
            ->when($status === 'paused', fn ($q) => $q->whereNull('deleted_at')->whereNotNull('paused_at'))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->orderByRaw('deleted_at is null desc')
            ->orderByDesc('start_date')
            ->get();

        return Inertia::render('Admin/Boards', [
            // The card goes along, or the modal fills its fields with defaults
            // and a save of the title alone writes them to the card.
            'boards' => $boards->map(fn (Event $event) => [
                ...$event->toArray(),
                'share_visits' => $event->share_visits,
                'card' => EventCard::cardSettings($event->bingoCard),
                'sea' => EventCard::seaSettings($event->battleSea),
            ]),
            // Keyed by event id, because this page edits whichever row was
            // clicked. Built from the same catalogue the event page uses, so
            // the two forms cannot disagree about what an event can announce.
            'announcements' => $boards->mapWithKeys(
                fn (Event $event) => [$event->id => AnnouncementTrigger::settingsFor($event)],
            ),
            // Echoed back rather than read straight off the request client
            // side, so the search box and status select reflect what the
            // server actually filtered on — including the fallback to 'all'
            // for a query string nobody meant to type by hand.
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function update(Request $request, Event $event, EventController $events): RedirectResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->update($request, $event, asAdmin: true);
    }

    public function pause(
        Request $request,
        Event $event,
        EventController $events,
        EventNotificationService $notifier,
    ): RedirectResponse {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->pause($request, $event, $notifier, asAdmin: true);
    }

    public function close(
        Request $request,
        Event $event,
        EventController $events,
        EventNotificationService $notifier,
        EventFinishService $finishes,
    ): RedirectResponse {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->close($request, $event, $notifier, $finishes, asAdmin: true);
    }

    public function destroy(
        Request $request,
        Event $event,
        EventController $events,
        EventNotificationService $notifier,
    ): RedirectResponse {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->destroy($request, $event, $notifier, asAdmin: true);
    }

    public function restore(
        Event $event,
        BoardAccessService $access,
        EventController $events,
        EventNotificationService $notifier,
    ): RedirectResponse {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->restore($event, $access, $notifier);
    }

    // ------------------------------------------------------------ the tiles

    public function upsertTile(Request $request, Event $event, TileController $tiles): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $position = $request->integer('position');
        $tile = fn () => $event->board?->tiles()->with('task')->firstWhere('position', $position);

        $before = $this->asksFor($tile());
        $response = $tiles->upsert($request, $event, asAdmin: true);
        $this->logEdit('board.tile_edited', $event, ['tile' => $position + 1], $before, $this->asksFor($tile()));

        return $response;
    }

    public function updateSquare(Request $request, Event $event, BingoSquare $square, BingoController $bingo): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);
        // Not drawn yet: the page never sent what is on it, so a save would wipe it unseen.
        abort_if($event->bingoCard?->hides($square) ?? false, 403);

        $before = $this->asksFor($square);
        $response = $bingo->updateSquare($request, $event, $square, asAdmin: true);
        $this->logEdit('bingo.square_edited', $event, ['square' => $square->position + 1], $before, $this->asksFor($square->fresh()));

        return $response;
    }

    public function updateBattleSquare(Request $request, Event $event, BattleSquare $square, BattleshipController $battleship): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $before = $this->asksFor($square);
        $response = $battleship->updateSquare($request, $event, $square, asAdmin: true);
        $this->logEdit('battleship.square_edited', $event, ['square' => $square->position + 1], $before, $this->asksFor($square->fresh()));

        return $response;
    }

    /** Logged because the host sees it change without having done it. A refused save changed nothing. */
    private function logEdit(string $action, Event $event, array $where, ?string $before, ?string $after): void
    {
        if ($before !== $after) {
            AuditLog::record($action, $event, [...$where, 'task' => ['from' => $before, 'to' => $after]]);
        }
    }

    /** Everything an edit can change about a tile or square, in one line for the log. */
    private function asksFor(Tile|BingoSquare|BattleSquare|null $square): ?string
    {
        if ($square === null) {
            return null;
        }

        $parts = array_filter([
            match (true) {
                in_array($square->type, ['SNAKE', 'LADDER'], true) => ucfirst(strtolower($square->type)).' to '.($square->target_position + 1),
                $square->type === 'REROLL' => 'Reroll',
                (bool) $square->is_wildcard => $square->title_override ?: 'Free square',
                default => $square->title_override ?: $square->task?->title,
            },
            $square->required_count > 1 ? $square->required_count.'x' : null,
            $square->min_quantity > 1 ? 'at least '.$square->min_quantity : null,
            match ($square->obtain) {
                'drop' => 'only as a drop',
                'gather' => 'gathered',
                default => null,
            },
            $square instanceof BingoSquare && $square->points !== 1 ? $square->points.' points' : null,
        ]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    public function suggestTasks(Request $request, Event $event, TileController $tiles, RandomTaskPicker $picker): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $tiles->suggestTasks($request, $event, $picker, asAdmin: true);
    }

    public function searchWiki(Request $request, Event $event, WikiController $controller, OsrsWikiService $wiki): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $controller->search($request, $event, $wiki, asAdmin: true);
    }

    public function importTask(Request $request, Event $event, WikiController $controller, OsrsWikiService $wiki): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $controller->importTask($request, $event, $wiki, asAdmin: true);
    }

    // ------------------------------------------------------------ the teams

    public function teamsIndex(Request $request, Event $event, EventController $events): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->teamsIndex($request, $event, asAdmin: true);
    }

    public function addTeam(Request $request, Event $event, EventController $events): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->addTeam($request, $event, asAdmin: true);
    }

    public function removeTeam(Request $request, Event $event, Team $team, EventController $events): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $events->removeTeam($request, $event, $team, asAdmin: true);
    }

    // ---------------------------------------------------------- the invites

    public function invitesIndex(Event $event, BoardInviteController $invites): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $invites->index($event, asAdmin: true);
    }

    public function storeInvite(
        Request $request,
        Event $event,
        BoardAccessService $access,
        BoardInviteController $invites,
    ): JsonResponse {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $invites->store($request, $event, $access, asAdmin: true);
    }

    public function destroyInvite(Event $event, BoardInvite $invite, BoardInviteController $invites): JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        return $invites->destroy($event, $invite, asAdmin: true);
    }
}
