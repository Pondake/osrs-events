<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The signed "stop these emails" link in every event mail. Works signed out. */
class EventEmailsController extends Controller
{
    // A GET never switches anything off: mail scanners open every link.
    public function show(User $user): Response
    {
        return Inertia::render('EventEmails', ['subscribed' => $user->wantsEventEmails()]);
    }

    public function stop(User $user): RedirectResponse
    {
        $user->update(['event_emails' => false]);

        return back(fallback: '/');
    }
}
