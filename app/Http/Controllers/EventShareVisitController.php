<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\BoardAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Counts an event page opened from a link made by the share button.
 *
 * Only a number is kept. The once-a-day check per visitor lives in the cache
 * under a keyed hash of the address that expires after a day.
 * Always answers 204, so a caller cannot tell a counted visit from a skipped one.
 */
class EventShareVisitController extends Controller
{
    public function __invoke(Request $request, Event $event, BoardAccessService $access): Response
    {
        $user = $request->user();

        $own = $user !== null && ($user->isAdmin() || $user->canEditEvent($event));

        if (! $own && $access->canView($user, $event)) {
            $key = 'share-visit:'.hash_hmac('sha256', $event->id.'|'.$request->ip(), (string) config('app.key'));

            // Through the query builder so updated_at stays put.
            if (Cache::add($key, true, now()->addDay())) {
                DB::table('events')->where('id', $event->id)->increment('share_visits');
            }
        }

        return response()->noContent();
    }
}
