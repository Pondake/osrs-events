<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BingoController;
use App\Http\Controllers\BoardController as EventController;
use App\Http\Controllers\BoardInviteController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\TileController;
use App\Http\Controllers\WikiController;
use App\Models\AuditLog;
use App\Models\BingoSquare;
use App\Models\BoardInvite;
use App\Models\Event;
use App\Models\Team;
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
 * exception is a bingo card, where they can edit a square in place. Those
 * saves come here too.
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

    // ------------------------------------------------------------ the teams

    /** A square on somebody else's card. Logged, because the host sees it change without having done it. */
    public function updateSquare(Request $request, Event $event, BingoSquare $square, BingoController $bingo): RedirectResponse|JsonResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);
        // Not drawn yet: the page never sent what is on it, so a save would wipe it unseen.
        abort_if($event->bingoCard?->hides($square) ?? false, 403);

        $before = $square->label();
        $response = $bingo->updateSquare($request, $event, $square, asAdmin: true);

        AuditLog::record('bingo.square_edited', $event, [
            'square' => $square->position + 1,
            'from' => $before,
            'to' => $square->fresh()->label(),
        ]);

        return $response;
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
