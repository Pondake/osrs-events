<?php

namespace App\Services;

use App\Models\OsrsAccount;
use App\Models\PluginCompletion;
use App\Models\PluginRequestStat;
use App\Models\PluginToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** What /admin/plugin shows: who uses the plugin, how much, and what goes wrong. */
class PluginActivityReport
{
    /** Period key => hours. */
    public const PERIODS = ['24h' => 24, '7d' => 168, '30d' => 720];

    public const ACCOUNTS_PER_PAGE = 20;

    public const ACCOUNT_SORTS = ['name', 'version', 'requests', 'failed', 'reports', 'claims', 'lastSeen'];

    public function build(string $period): array
    {
        $hours = self::PERIODS[$period] ?? self::PERIODS['7d'];
        $since = $this->since($period);
        $stats = PluginRequestStat::query()->where('hour', '>=', $since);

        $ok = 'CASE WHEN status BETWEEN 200 AND 299 THEN requests ELSE 0 END';
        $failed = 'CASE WHEN status BETWEEN 200 AND 299 THEN 0 ELSE requests END';

        $totals = (clone $stats)->selectRaw("COALESCE(SUM(requests), 0) AS total, COALESCE(SUM({$ok}), 0) AS ok, COALESCE(SUM({$failed}), 0) AS failed")->first();
        $activeAccounts = (clone $stats)->whereBetween('status', [200, 299])->whereNotNull('user_id')->distinct()->count('user_id');

        $claimsByUser = $this->claimsByUser($since);

        return [
            'since' => $since->toIso8601String(),
            'summary' => [
                'connected' => PluginToken::count(),
                'activeAccounts' => $activeAccounts,
                'requests' => (int) $totals->total,
                'ok' => (int) $totals->ok,
                'failed' => (int) $totals->failed,
                'reports' => $claimsByUser->sum('reports'),
                'claims' => $claimsByUser->sum('claims'),
                'doubted' => $claimsByUser->sum('doubted'),
            ],
            'timeline' => $this->timeline(clone $stats, $since, $hours, $ok, $failed),
            'endpoints' => $this->endpoints(clone $stats),
            'failures' => $this->failures(clone $stats),
            'versions' => $this->versions(clone $stats, $ok, $failed),
        ];
    }

    private function since(string $period): CarbonImmutable
    {
        $hours = self::PERIODS[$period] ?? self::PERIODS['7d'];

        return CarbonImmutable::now()->startOfHour()->subHours($hours - 1);
    }

    /** @return Collection<string, array{reports: int, claims: int, doubted: int}> */
    private function claimsByUser(CarbonImmutable $since): Collection
    {
        return PluginCompletion::query()->where('created_at', '>=', $since)->get(['user_id', 'claims', 'doubts'])
            ->groupBy('user_id')->map(fn (Collection $rows) => [
                'reports' => $rows->count(),
                'claims' => $rows->sum(fn (PluginCompletion $row) => count($row->claims ?? [])),
                'doubted' => $rows->filter(fn (PluginCompletion $row) => ! empty($row->doubts))->count(),
            ]);
    }

    /** Per hour for a day, per day beyond that. */
    private function timeline($stats, CarbonImmutable $since, int $hours, string $ok, string $failed): array
    {
        $daily = $hours > 24;
        $rows = $stats->selectRaw("hour, SUM({$ok}) AS ok, SUM({$failed}) AS failed")->groupBy('hour')->get();

        $slots = [];
        $step = $daily ? 24 : 1;
        for ($offset = 0; $offset < $hours; $offset += $step) {
            $start = $daily ? $since->addHours($offset)->startOfDay() : $since->addHours($offset);
            $slots[$start->toIso8601String()] = ['start' => $start->toIso8601String(), 'ok' => 0, 'failed' => 0];
        }
        if ($daily) {
            $today = CarbonImmutable::now()->startOfDay()->toIso8601String();
            $slots[$today] ??= ['start' => $today, 'ok' => 0, 'failed' => 0];
        }

        foreach ($rows as $row) {
            $hour = CarbonImmutable::parse($row->getRawOriginal('hour'));
            $key = ($daily ? $hour->startOfDay() : $hour)->toIso8601String();
            if (isset($slots[$key])) {
                $slots[$key]['ok'] += (int) $row->ok;
                $slots[$key]['failed'] += (int) $row->failed;
            }
        }

        return ['unit' => $daily ? 'day' : 'hour', 'slots' => array_values($slots)];
    }

    private function endpoints($stats): array
    {
        return $stats->where('source', 'server')->whereBetween('status', [200, 299])
            ->selectRaw('endpoint, SUM(requests) AS requests, SUM(duration_ms_total) AS duration_total, MAX(duration_ms_max) AS duration_max')
            ->groupBy('endpoint')->orderBy('endpoint')->get()
            ->map(fn ($row) => [
                'endpoint' => $row->endpoint,
                'requests' => (int) $row->requests,
                'averageMs' => (int) round($row->duration_total / max(1, $row->requests)),
                'maxMs' => (int) $row->duration_max,
            ])->all();
    }

    /** One account's plugin traffic over the whole retention window, for its admin page. */
    public function forUser(User $user): array
    {
        $stats = PluginRequestStat::query()->where('user_id', $user->id)
            ->where('hour', '>=', CarbonImmutable::now()->subDays(PluginRequestStat::RETENTION_DAYS));

        $ok = (clone $stats)->whereBetween('status', [200, 299])->sum('requests');
        $total = (clone $stats)->sum('requests');

        return [
            'ok' => (int) $ok,
            'failed' => (int) $total - (int) $ok,
            'days' => PluginRequestStat::RETENTION_DAYS,
            'failures' => $this->failures($stats),
        ];
    }

    /**
     * Failed requests per account since a moment, for the users list.
     *
     * @return Collection<string, int>
     */
    public static function failedSince(CarbonImmutable $since): Collection
    {
        return PluginRequestStat::query()
            ->where('hour', '>=', $since)->whereNotNull('user_id')
            ->where(fn ($q) => $q->where('status', '<', 200)->orWhere('status', '>', 299))
            ->selectRaw('user_id, SUM(requests) AS failed')->groupBy('user_id')
            ->pluck('failed', 'user_id')->map(fn ($failed) => (int) $failed);
    }

    private function failures($stats): array
    {
        $rows = $stats->where(fn ($q) => $q->where('status', '<', 200)->orWhere('status', '>', 299))
            ->orderByDesc('last_seen_at')
            ->get(['endpoint', 'status', 'source', 'user_id', 'requests', 'last_error', 'last_seen_at']);

        return $rows->groupBy(fn ($row) => "{$row->source}|{$row->status}|{$row->endpoint}")
            ->map(fn (Collection $group) => [
                'status' => $group->first()->status,
                'endpoint' => $group->first()->endpoint,
                'source' => $group->first()->source,
                'requests' => $group->sum('requests'),
                'accounts' => $group->pluck('user_id')->filter()->unique()->count(),
                'lastError' => $group->firstWhere('last_error', '!=', null)?->last_error,
                'lastSeenAt' => $group->first()->last_seen_at->toIso8601String(),
            ])
            ->sortByDesc('requests')->values()->all();
    }

    private function versions($stats, string $ok, string $failed): array
    {
        return $stats->selectRaw("plugin_version, COUNT(DISTINCT user_id) AS accounts, SUM({$ok}) AS ok, SUM({$failed}) AS failed")
            ->groupBy('plugin_version')->get()
            ->map(fn ($row) => [
                'version' => $row->plugin_version,
                'accounts' => (int) $row->accounts,
                'ok' => (int) $row->ok,
                'failed' => (int) $row->failed,
            ])
            ->sortByDesc(fn (array $row) => $row['ok'] + $row['failed'])->values()->all();
    }

    /**
     * One page of the accounts table, sorted and searched on the server.
     * Every plugin account is aggregated first: sorting by claims or name
     * needs the whole set, and it is one row per account.
     */
    public function accounts(string $period, string $sort, bool $desc, string $search, int $page): LengthAwarePaginator
    {
        $since = $this->since($period);
        $ok = 'CASE WHEN status BETWEEN 200 AND 299 THEN requests ELSE 0 END';
        $failed = 'CASE WHEN status BETWEEN 200 AND 299 THEN 0 ELSE requests END';

        $rows = PluginRequestStat::query()->where('hour', '>=', $since)->whereNotNull('user_id')
            ->selectRaw("user_id, SUM({$ok}) AS ok, SUM({$failed}) AS failed, MAX(last_seen_at) AS last_seen_at")
            ->groupBy('user_id')
            ->get();

        $users = User::whereIn('id', $rows->pluck('user_id'))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('nickname', 'like', "%{$search}%")
                ->orWhere('discord_username', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhereHas('osrsAccounts', fn ($a) => $a->where('username', 'like', "%{$search}%"))))
            ->get()->keyBy('id');
        $versions = PluginToken::whereIn('user_id', $users->keys())->pluck('last_plugin_version', 'user_id');
        $claimsByUser = $this->claimsByUser($since);

        $accounts = $rows->filter(fn ($row) => $users->has($row->user_id))->map(fn ($row) => [
            'user' => $users[$row->user_id],
            'name' => $users[$row->user_id]->displayName(),
            'version' => $versions[$row->user_id] ?? null,
            'ok' => (int) $row->ok,
            'failed' => (int) $row->failed,
            'requests' => (int) $row->ok + (int) $row->failed,
            'reports' => $claimsByUser[$row->user_id]['reports'] ?? 0,
            'claims' => $claimsByUser[$row->user_id]['claims'] ?? 0,
            'lastSeenAt' => CarbonImmutable::parse($row->last_seen_at)->toIso8601String(),
        ]);

        $key = match ($sort) {
            'name' => fn (array $a) => mb_strtolower($a['name']),
            'lastSeen' => 'lastSeenAt',
            default => $sort,
        };
        $sorted = $accounts->sortBy([[$key, $desc ? 'desc' : 'asc'], ['requests', 'desc']])->values();

        $slice = $sorted->forPage($page, self::ACCOUNTS_PER_PAGE)->values();
        $slice->pluck('user')->each->load('osrsAccounts');

        return new LengthAwarePaginator(
            $slice->map(fn (array $a) => [
                'id' => $a['user']->id,
                'name' => $a['name'],
                'nickname' => $a['user']->nickname,
                'discordUsername' => $a['user']->discord_username,
                'avatarUrl' => $a['user']->avatar_url,
                'characters' => $a['user']->osrsAccounts->map(fn (OsrsAccount $account) => [
                    'username' => $account->username,
                    'isMain' => $account->isMain(),
                    'proven' => $account->osrs_proven_at !== null,
                ])->values()->all(),
                ...collect($a)->only(['version', 'ok', 'failed', 'reports', 'claims', 'lastSeenAt'])->all(),
            ]),
            $sorted->count(),
            self::ACCOUNTS_PER_PAGE,
            $page,
        );
    }
}
