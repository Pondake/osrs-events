<?php

namespace App\Http\Middleware;

use App\Models\PluginRequestStat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts every plugin API answer for /admin/plugin, including the 401s, 404s
 * and 429s the middleware after this one gives. Outermost on purpose.
 *
 * Written in terminate(), after the answer has gone out, and never allowed to
 * fail the request: a broken counter must not break the plugin.
 */
class RecordPluginRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $response = $next($request);
        $request->attributes->set('plugin_duration_ms', (int) ((hrtime(true) - $started) / 1_000_000));

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $userId = $request->attributes->get('plugin_user_id');
            $version = AuthenticatePluginToken::version($request);
            $status = $response->getStatusCode();

            PluginRequestStat::record(
                $userId,
                self::endpoint($request),
                $status,
                'server',
                $version,
                (int) $request->attributes->get('plugin_duration_ms', 0),
                $status >= 400 ? self::error($response) : null,
            );

            // Only from a known account: anyone could send this header.
            if ($userId !== null) {
                foreach (self::clientFailures($request) as [$endpoint, $failed, $count]) {
                    PluginRequestStat::record($userId, $endpoint, $failed, 'client', $version, requests: $count);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function endpoint(Request $request): string
    {
        $last = Str::afterLast(rtrim($request->path(), '/'), '/');

        return in_array($last, PluginRequestStat::ENDPOINTS, true) ? $last : 'other';
    }

    private static function error(Response $response): ?string
    {
        $exception = $response->exception ?? null;
        if ($exception instanceof Throwable && $response->getStatusCode() >= 500) {
            return Str::limit(class_basename($exception).': '.$exception->getMessage(), 250);
        }

        $message = json_decode((string) $response->getContent(), true)['message'] ?? null;

        return is_string($message) && $message !== '' ? Str::limit($message, 250) : null;
    }

    /**
     * `X-Plugin-Failures: completions:504:2,events:-1:1` — what the client saw
     * since its last answered request. Anything malformed is ignored.
     *
     * @return list<array{string, int, int}>
     */
    private static function clientFailures(Request $request): array
    {
        $header = (string) $request->header('X-Plugin-Failures');
        $failures = [];

        foreach (array_slice(explode(',', $header), 0, 12) as $entry) {
            if (preg_match('/^\s*([a-z]+):(-?\d{1,3}):(\d{1,4})\s*$/', $entry, $match) !== 1) {
                continue;
            }

            [, $endpoint, $status, $count] = $match;
            if (in_array($endpoint, PluginRequestStat::ENDPOINTS, true)
                && in_array((int) $status, PluginRequestStat::CLIENT_STATUSES, true)
                && (int) $count > 0) {
                $failures[] = [$endpoint, (int) $status, min((int) $count, 1000)];
            }
        }

        return $failures;
    }
}
