<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\StreamsFingerprints;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\RunelitePluginService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The RuneLite plugin's live status, for one signed-in account only. Cannot be
 * an EventChannel: this data is per-user, where every EventChannel is a public
 * stream shared by every viewer.
 */
class RunelitePluginStreamController extends Controller
{
    use StreamsFingerprints;

    public function __invoke(Request $request, RunelitePluginService $plugin): StreamedResponse
    {
        abort_if(Setting::get('runelite_plugin_mode') === 'off', 404);

        $user = $request->user();

        return $this->streamFingerprints(
            $request,
            'status',
            fn () => $plugin->statusFingerprint($user),
            fn () => $plugin->status($user),
        );
    }
}
