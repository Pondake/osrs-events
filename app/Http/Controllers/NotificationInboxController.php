<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use App\Services\NotificationInbox;
use App\Support\NotificationCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The bell in the header. JSON rather than Inertia: it is opened over
 * whatever page you are on, and a redirect would reload that page.
 */
class NotificationInboxController extends Controller
{
    /** Everything the last 90 days kept, a page at a time. A pure read: the page clears the count itself. */
    public function page(Request $request, NotificationInbox $inbox): Response
    {
        $filters = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', Rule::in(NotificationCategory::keys())],
            'per_page' => ['nullable', 'integer', Rule::in(UserNotification::PAGE_SIZES)],
        ]);

        return Inertia::render('Notifications/Index', [
            'items' => $inbox->paginate($request->user(), $filters),
            'filters' => [
                'unread' => (bool) ($filters['unread'] ?? false),
                'q' => $filters['q'] ?? '',
                'category' => $filters['category'] ?? null,
                'perPage' => (int) ($filters['per_page'] ?? UserNotification::PAGE_SIZES[0]),
            ],
            'categories' => collect(NotificationCategory::forDisplay($request->user()))->map(fn ($c) => ['value' => $c['key'], 'label' => $c['label']])->all(),
            'pageSizes' => UserNotification::PAGE_SIZES,
            'retentionDays' => UserNotification::RETENTION_DAYS,
        ]);
    }

    public function latest(Request $request, NotificationInbox $inbox): JsonResponse
    {
        return response()->json([
            'items' => $inbox->latest($request->user(), $request->boolean('unread')),
            'unseen' => $inbox->unseenCount($request->user()),
        ]);
    }

    /** Opening the bell: the count goes, every line keeps its dot. */
    public function seen(Request $request): JsonResponse
    {
        UserNotification::where('user_id', $request->user()->id)->unseen()->update(['seen_at' => now()]);

        return response()->json(['unseen' => 0]);
    }

    public function read(Request $request, UserNotification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->update([
            'read_at' => $notification->read_at ?? now(),
            'seen_at' => $notification->seen_at ?? now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /**
     * A push was tapped on a device: the matching line counts as clicked.
     *
     * Called by the service worker, which has the session cookie but cannot
     * read the CSRF token, hence the exemption in bootstrap/app.php. The
     * session cookie is SameSite=Lax, so another site cannot post here as
     * the user, and the most this can do is mark your own lines read.
     */
    public function opened(Request $request): JsonResponse
    {
        $data = $request->validate(['tag' => ['required', 'string', 'max:255']]);

        UserNotification::where('user_id', $request->user()->id)
            ->where('tag', $data['tag'])
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'seen_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
