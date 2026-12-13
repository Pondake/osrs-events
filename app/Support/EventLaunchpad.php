<?php

namespace App\Support;

use App\Models\Event;
use App\Models\PluginToken;
use App\Models\Setting;
use App\Models\User;
use App\Services\DiscordAnnouncer;

/**
 * What the host's "Get ready" strip on a new event needs to know.
 *
 * Null once the event is over, and for an event that started more than a
 * week after it was made: by then the strip has had its chance.
 */
final class EventLaunchpad
{
    private const SHOWN_FOR_DAYS = 7;

    public static function for(Event $event, ?User $user, bool $canEdit): ?array
    {
        if (! $canEdit || $user === null || $event->isEnded()) {
            return null;
        }

        if (! $event->isUpcoming() && $event->created_at?->lt(now()->subDays(self::SHOWN_FOR_DAYS))) {
            return null;
        }

        // The plugin only claims tiles and squares; a race is read from Wise Old Man.
        $offersPlugin = Setting::get('runelite_plugin_mode') !== 'off' && ! $event->needsMetric();

        return [
            'webhooksEnabled' => (bool) Setting::get('discord_webhooks_enabled'),
            'hasWebhook' => DiscordAnnouncer::isValidUrl($event->discord_webhook_url),
            'plugin' => $offersPlugin ? [
                'connected' => PluginToken::where('user_id', $user->id)->whereNotNull('last_used_at')->exists(),
            ] : null,
        ];
    }
}
