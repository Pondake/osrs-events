<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\BoardProgressService;
use App\Services\BoardReviewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The host's view of a Snakes & Ladders event: every competitor at once, whether or not the host plays. */
class BoardProgressController extends Controller
{
    public function __invoke(Request $request, Event $event, BoardProgressService $progress, BoardReviewService $reviews): Response
    {
        abort_unless($request->user()->canEditEvent($event), 403);
        abort_if($event->board === null, 404);

        return Inertia::render('Events/Progress', [
            'event' => $event->only(['id', 'title', 'mode']),
            'tileCount' => $event->board->tileCount(),
            'rows' => fn () => $progress->for($event),
            'pending' => fn () => $event->board->requires_approval ? $reviews->pendingQueue($event->board) : [],
        ]);
    }
}
