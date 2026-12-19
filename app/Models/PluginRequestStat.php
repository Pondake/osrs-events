<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Plugin API traffic, counted per hour, account, endpoint, status and version.
 *
 * Counted rather than logged per request: an open client asks for its events
 * every 15 seconds, which is thousands of rows a day per player for nothing
 * but "it worked".
 *
 * `source` is `server` for what this app answered, `client` for failures the
 * plugin reported afterwards that never reached it (timeouts, 502/503/504).
 */
class PluginRequestStat extends Model
{
    use HasUuids;
    use MassPrunable;

    public const RETENTION_DAYS = 30;

    public const ENDPOINTS = ['events', 'completions', 'identity'];

    /** What a client may report: statuses that come from in front of the app, or no answer at all (-1). */
    public const CLIENT_STATUSES = [-1, 502, 503, 504];

    public $timestamps = false;

    protected $fillable = ['bucket', 'hour', 'user_id', 'endpoint', 'status', 'source', 'plugin_version', 'requests', 'duration_ms_total', 'duration_ms_max', 'last_error', 'last_seen_at'];

    protected $casts = [
        'hour' => 'datetime',
        'last_seen_at' => 'datetime',
        'status' => 'integer',
        'requests' => 'integer',
        'duration_ms_total' => 'integer',
        'duration_ms_max' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('hour', '<', now()->subDays(self::RETENTION_DAYS));
    }

    public static function record(?string $userId, string $endpoint, int $status, string $source, ?string $version, int $durationMs = 0, ?string $error = null, int $requests = 1): void
    {
        $hour = now()->startOfHour();
        $durationMs = max(0, $durationMs);
        $bucket = sha1(implode('|', [$hour->timestamp, $userId, $endpoint, $status, $source, $version]));

        $bump = fn () => static::where('bucket', $bucket)->update(array_filter([
            'requests' => DB::raw('requests + '.$requests),
            'duration_ms_total' => DB::raw('duration_ms_total + '.$durationMs),
            'duration_ms_max' => DB::raw("CASE WHEN duration_ms_max < {$durationMs} THEN {$durationMs} ELSE duration_ms_max END"),
            'last_error' => $error,
            'last_seen_at' => now(),
        ], fn ($value) => $value !== null));

        if ($bump() > 0) {
            return;
        }

        try {
            static::create([
                'bucket' => $bucket,
                'hour' => $hour,
                'user_id' => $userId,
                'endpoint' => $endpoint,
                'status' => $status,
                'source' => $source,
                'plugin_version' => $version,
                'requests' => $requests,
                'duration_ms_total' => $durationMs,
                'duration_ms_max' => $durationMs,
                'last_error' => $error,
                'last_seen_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $bump();
        }
    }
}
