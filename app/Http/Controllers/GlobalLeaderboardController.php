<?php

namespace App\Http\Controllers;

use App\Services\GlobalLeaderboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GlobalLeaderboardController extends Controller
{
    public function index(Request $request, GlobalLeaderboardService $leaderboards): Response
    {
        $years = $leaderboards->years();
        $year = in_array((int) $request->query('year'), $years, true) ? (int) $request->query('year') : null;
        $user = $request->user();

        return Inertia::render('Leaderboards/Index', [
            ...$leaderboards->for($year, $user),
            'years' => $years,
            'year' => $year,
            'viewerHidden' => $user?->leaderboard_opt_out_at !== null,
        ]);
    }
}
