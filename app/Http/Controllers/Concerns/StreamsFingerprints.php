<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The short-lived SSE loop of EventStreamController for streams that are not
 * an EventChannel: poll a cheap fingerprint, send the payload only when it
 * changed, end after ~45s and let EventSource reconnect.
 */
trait StreamsFingerprints
{
    private const STREAM_SECONDS = 45;

    private const POLL_SECONDS = 3;

    /**
     * @param  callable(): string  $fingerprint
     * @param  callable(string): array  $payload  receives the fingerprint it belongs to
     */
    protected function streamFingerprints(Request $request, string $event, callable $fingerprint, callable $payload): StreamedResponse
    {
        $lastSeen = $request->header('Last-Event-ID');

        // Saved now: the session is otherwise written when the stream ends,
        // over whatever another tab wrote in the meantime.
        $request->session()->save();

        $response = new StreamedResponse(function () use ($event, $fingerprint, $payload, $lastSeen) {
            set_time_limit(self::STREAM_SECONDS + 15);
            ignore_user_abort(true);

            $deadline = Carbon::now()->addSeconds(self::STREAM_SECONDS);
            $last = $fingerprint();

            if ($last !== $lastSeen) {
                $this->sendStreamEvent($event, $payload($last), $last);
            }

            while (Carbon::now()->lessThan($deadline)) {
                if (connection_aborted()) {
                    return;
                }

                sleep(self::POLL_SECONDS);

                $current = $fingerprint();

                if ($current === $last) {
                    echo ": keep-alive\n\n";
                    $this->flushStream();

                    continue;
                }

                $last = $current;
                $this->sendStreamEvent($event, $payload($current), $current);
            }

            echo "retry: 2000\n\n";
            $this->flushStream();
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    private function sendStreamEvent(string $event, array $payload, string $id): void
    {
        echo 'id: '.$id."\n";
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($payload)."\n\n";

        $this->flushStream();
    }

    private function flushStream(): void
    {
        if (ob_get_level() > 0) {
            @ob_flush();
        }

        flush();
    }
}
