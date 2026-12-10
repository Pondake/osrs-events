<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\GlobalLeaderboardService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A dashboard for the Community nav group, same shape as the events hub
 * (BoardController::index) — a slice of each thing under it, not a flat
 * list. Asked for after the boards hub made the same complaint true of
 * Community: the nav advertises Teams/Leaderboards/Clans as one group and
 * none of them were discoverable from a shared landing spot.
 *
 * Clans is still "Soon" — see nav.clans — so it gets an explained
 * placeholder, same convention Boards/Index.vue uses for its Calendar row.
 */
class CommunityController extends Controller
{
    private const HUB_SLICE = 3;

    public function index(GlobalLeaderboardService $leaderboards): Response
    {
        $user = Auth::user();

        $query = Team::with('members.user')
            ->visibleTo($user)
            ->whereHas('members', fn ($m) => $m->where('user_id', $user->id))
            ->orderBy('name');

        $teams = (clone $query)->take(self::HUB_SLICE)->get()->map(fn (Team $team) => [
            ...$team->only(['id', 'name', 'icon_url', 'guild_icon_url', 'guild_name']),
            'memberCount' => $team->members->count(),
            'viewerRole' => $team->roleFor($user),
        ]);

        return Inertia::render('Community/Index', [
            'teams' => $teams,
            'teamsTotal' => (clone $query)->count(),
            'leaders' => array_slice($leaderboards->for(null, $user)['boards']['tiles']['entries'], 0, self::HUB_SLICE),
        ]);
    }
}
