<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\BoardProgressService;
use App\Services\BoardReviewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every competitor on a Snakes & Ladders event at once, for its hosts. Admins may look, but not review claims. */
class BoardProgressController extends Controller
{
    public function __invoke(Request $request, Event $event, BoardProgressService $progress, BoardReviewService $reviews): Response
    {
        $canEdit = $request->user()->canEditEvent($event);
        abort_unless($canEdit || $request->user()->isAdmin(), 403);
        abort_if($event->board === null, 404);

        return Inertia::render('Events/Progress', [
            'event' => $event->only(['id', 'title', 'mode']),
            'tileCount' => $event->board->tileCount(),
            'rows' => fn () => $progress->for($event),
            'pending' => fn () => $canEdit && $event->board->requires_approval ? $reviews->pendingQueue($event->board) : [],
        ]);
    }
}
