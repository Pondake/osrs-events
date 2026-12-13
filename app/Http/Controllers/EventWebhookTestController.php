<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Setting;
use App\Services\DiscordAnnouncer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Saves a webhook from the event page's launchpad and posts one test line,
 * so a host knows straight away whether the channel hears the event.
 */
class EventWebhookTestController extends Controller
{
    public function __invoke(Request $request, Event $event, DiscordAnnouncer $announcer): RedirectResponse
    {
        $this->assertCanEditEvent($request->user(), $event);

        abort_unless(Setting::get('discord_webhooks_enabled'), 404);

        $data = $request->validate([
            'discord_webhook_url' => ['required', 'string', 'max:500', function ($attribute, $value, $fail) {
                if (! DiscordAnnouncer::isValidUrl($value)) {
                    $fail(trans('validation.discord_webhook_invalid'));
                }
            }],
        ]);

        // Kept only if the test lands, so a URL that Discord refuses never
        // shows the step as done.
        $event->discord_webhook_url = $data['discord_webhook_url'];

        $sent = $announcer->sendTest($event, trans('launchpad.webhook_test_message', [
            'title' => $event->title,
            'url' => route('events.show', $event),
        ]));

        if (! $sent) {
            return back()->withErrors(['discord_webhook_url' => trans('launchpad.webhook_test_failed')]);
        }

        $event->save();

        return back()->with('board-save', trans('launchpad.webhook_test_sent'));
    }
}
