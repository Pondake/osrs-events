<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Services\FeedbackNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Feedback', [
            'kinds' => Feedback::KINDS,
            'maxLength' => Feedback::MAX_LENGTH,
        ]);
    }

    public function store(Request $request, FeedbackNotifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(Feedback::KINDS)],
            'message' => ['required', 'string', 'max:'.Feedback::MAX_LENGTH],
        ]);

        // `website` is the honeypot: people never see it. The answer is the
        // same either way, so a bot learns nothing and a person whose browser
        // filled it in can still be found in the admin's spam list.
        $feedback = Feedback::create([
            ...$data,
            'user_id' => $request->user()?->id,
            'is_spam' => $request->filled('website'),
        ]);

        if (! $feedback->is_spam) {
            $notifier->received($feedback);
        }

        return back();
    }
}
