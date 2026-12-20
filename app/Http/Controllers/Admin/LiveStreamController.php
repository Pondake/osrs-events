<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\StreamsFingerprints;
use App\Http\Controllers\Controller;
use App\Services\AdminLiveFingerprint;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tells an open admin page that its data changed. Carries only a version, never
 * the data: the page reloads its own props, so the sort, period and search in
 * its URL keep applying.
 */
class LiveStreamController extends Controller
{
    use StreamsFingerprints;

    public function __invoke(Request $request, string $page, AdminLiveFingerprint $fingerprints): StreamedResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless(in_array($page, AdminLiveFingerprint::PAGES, true), 404);

        return $this->streamFingerprints(
            $request,
            'changed',
            fn () => $fingerprints->for($page),
            fn (string $version) => ['version' => $version],
        );
    }
}
