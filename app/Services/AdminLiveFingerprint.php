<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BoardInvite;
use App\Models\Event;
use App\Models\PluginCompletion;
use App\Models\PluginRequestStat;
use App\Models\PluginToken;
use App\Models\Setting;
use App\Models\Supporter;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\SupportersDemo;

/**
 * What the live admin pages compare every few seconds to decide whether to
 * reload. Cheap aggregates only; the page fetches its real props itself.
 *
 * The first two include the current minute: "seen 3 min ago", the online dot and the
 * timeline's last bar move with the clock even when no row changed.
 */
class AdminLiveFingerprint
{
    public const PAGES = ['dashboard', 'plugin', 'supporters'];

    public function for(string $page): string
    {
        return match ($page) {
            'dashboard' => $this->dashboard(),
            'plugin' => $this->plugin(),
            'supporters' => $this->supporters(),
        };
    }

    public function dashboard(): string
    {
        return md5(implode('|', [
            now()->format('YmdHi'),
            User::count(),
            User::max('created_at'),
            // Any visit sets last_seen_at to now, so the newest value moves
            // whenever the recently-active list could have changed.
            User::max('last_seen_at'),
            Event::count(),
            Team::count(),
            Task::count(),
            BoardInvite::open()->count(),
            AuditLog::count(),
            AuditLog::max('created_at'),
        ]));
    }

    public function supporters(): string
    {
        return md5(implode('|', [
            Supporter::count(),
            Supporter::max('updated_at'),
            ...SupportersDemo::kinds(),
        ]));
    }

    public function plugin(): string
    {
        $stats = PluginRequestStat::query()
            ->selectRaw('COUNT(*) AS rows_count, COALESCE(SUM(requests), 0) AS total, MAX(last_seen_at) AS seen')
            ->first();

        return md5(implode('|', [
            now()->format('YmdHi'),
            Setting::get('runelite_plugin_mode'),
            $stats->rows_count,
            $stats->total,
            $stats->seen,
            PluginCompletion::count(),
            PluginCompletion::max('updated_at'),
            PluginToken::count(),
            PluginToken::max('last_used_at'),
        ]));
    }
}
