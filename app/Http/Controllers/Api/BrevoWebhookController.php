<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\UndeliverableMailService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Brevo's delivery reports: https://developers.brevo.com/docs/transactional-webhooks */
class BrevoWebhookController extends Controller
{
    public function __invoke(Request $request, UndeliverableMailService $undeliverable): Response
    {
        $secret = (string) config('services.brevo.webhook_token');

        abort_if($secret === '', 404);

        // Brevo sends a bearer token, or the password from https://user:password@ in the webhook URL.
        $given = $request->bearerToken() ?? $request->getPassword() ?? '';

        abort_unless(hash_equals($secret, $given), 401);

        $payload = $request->json()->all();

        // A batched webhook posts a list of the same objects.
        foreach (array_is_list($payload) ? $payload : [$payload] as $report) {
            if (is_string($report['event'] ?? null) && is_string($report['email'] ?? null)) {
                $undeliverable->report($report['event'], $report['email']);
            }
        }

        return response()->noContent();
    }
}
