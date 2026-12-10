<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacyController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Settings/Privacy', [
            'showOnLeaderboards' => $request->user()->leaderboard_opt_out_at === null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['show_on_leaderboards' => ['required', 'boolean']]);

        $request->user()->update([
            'leaderboard_opt_out_at' => $data['show_on_leaderboards'] ? null : now(),
        ]);

        return back()->with('board-save', trans('settings.privacy_saved'));
    }
}
