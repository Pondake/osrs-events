<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** What came in through /feedback. Admin-only: people write here in confidence. */
class FeedbackController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $status = $request->string('status')->toString();

        if (! in_array($status, Feedback::STATUSES, true)) {
            $status = Feedback::STATUSES[0];
        }

        return Inertia::render('Admin/Feedback', [
            'feedback' => Feedback::query()
                ->status($status)
                ->with('user')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(fn (Feedback $feedback) => [
                    'id' => $feedback->id,
                    'kind' => $feedback->kind,
                    'message' => $feedback->message,
                    'sender' => $feedback->user ? [
                        'id' => $feedback->user->id,
                        'name' => $feedback->user->displayName(),
                    ] : null,
                    'is_spam' => $feedback->is_spam,
                    'handled' => $feedback->handled_at !== null,
                    'created_at' => $feedback->created_at->toIso8601String(),
                ]),
            'status' => $status,
            'counts' => collect(Feedback::STATUSES)
                ->mapWithKeys(fn (string $key) => [$key => Feedback::query()->status($key)->count()]),
        ]);
    }

    public function update(Request $request, Feedback $feedback): RedirectResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $data = $request->validate([
            'handled' => ['sometimes', 'boolean'],
            'is_spam' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['handled'])) {
            $feedback->handled_at = $data['handled'] ? now() : null;
        }

        if (isset($data['is_spam'])) {
            $feedback->is_spam = $data['is_spam'];
        }

        $feedback->save();

        return back()->with('board-save', trans('admin.feedback_updated'));
    }

    public function destroy(Feedback $feedback): RedirectResponse
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        AuditLog::record('feedback.deleted', $feedback);

        $feedback->delete();

        return back()->with('board-save', trans('admin.feedback_deleted'));
    }
}
