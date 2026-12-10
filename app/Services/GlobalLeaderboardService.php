<?php

namespace App\Services;

use App\Models\BingoCompletion;
use App\Models\BoardAuthor;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventStanding;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Site-wide rankings, added up over every event that counts.
 *
 * Only listed OPEN events that have ended count: those are the ones whose
 * participants anybody can already see (BoardAccessService::canSeeParticipants),
 * so adding them up discloses nothing new. A running event keeps its standing
 * on its own page.
 *
 * The totals are cached as plain arrays (the cache refuses objects) without
 * names or opt-outs applied; both are read fresh on every request, so
 * switching the opt-out takes effect at once.
 */
class GlobalLeaderboardService
{
    public const BOARDS = ['tiles', 'played', 'hosted'];

    private const LIMIT = 50;

    private const CACHE_SECONDS = 600;

    private const FAME_CANDIDATES = 20;

    /** @return array<int, int> Years that have at least one counted event, newest first. */
    public function years(): array
    {
        return $this->events()
            ->map(fn (Event $event) => $this->endedAt($event)->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return array{boards: array<string, array<string, mixed>>, fame: array<int, array<string, mixed>>}
     */
    public function for(?int $year, ?User $viewer): array
    {
        $raw = Cache::remember('leaderboards.global.'.($year ?? 'all'), self::CACHE_SECONDS, fn () => $this->compute($year));

        $userIds = collect($raw['boards'])->flatMap(fn ($totals) => array_keys($totals))
            ->merge(collect($raw['fame'])->pluck('user_id')->filter())
            ->unique()
            ->values();

        $users = User::whereIn('id', $userIds)
            ->whereNull('leaderboard_opt_out_at')
            ->whereNotNull('osrs_username')
            ->get(['id', 'osrs_username'])
            ->keyBy('id');

        $boards = [];
        foreach (self::BOARDS as $board) {
            $boards[$board] = $this->rank($raw['boards'][$board], $raw['details'][$board] ?? [], $users, $viewer);
        }

        $fame = collect($raw['fame'])
            ->filter(fn ($record) => $record['user_id'] === null || $users->has($record['user_id']))
            ->unique('metric')
            ->sortBy(fn ($record) => [$record['kind'] === 'skill' ? 0 : 1, $this->metricOrder($record['metric'])])
            ->map(fn ($record) => [
                ...collect($record)->except('user_id')->all(),
                'name' => $record['user_id'] === null ? null : $record['name'],
                'isViewer' => $viewer !== null && $record['user_id'] === $viewer->id,
            ])
            ->values()
            ->all();

        return ['boards' => $boards, 'fame' => $fame];
    }

    /** @return Collection<int, Event> */
    private function events(): Collection
    {
        return Event::query()
            ->where('is_listed', true)
            ->where('access_mode', 'OPEN')
            ->where(fn ($q) => $q
                ->whereNotNull('closed_at')
                ->orWhere('end_date', '<', now()->startOfDay()))
            ->get(['id', 'title', 'type', 'metric', 'end_date', 'closed_at']);
    }

    private function endedAt(Event $event): CarbonInterface
    {
        return $event->closed_at ?? $event->end_date;
    }

    private function metricOrder(string $metric): int|string
    {
        $index = array_search($metric, Event::SKILL_METRICS, true);

        return $index === false ? $metric : $index;
    }

    private function compute(?int $year): array
    {
        $events = $this->events()
            ->filter(fn (Event $event) => $year === null || $this->endedAt($event)->year === $year)
            ->keyBy('id');

        $ids = $events->keys()->all();

        // On a solo board the row's owner is who it counts for; on a team
        // board it is whoever completed the tile. marked_by alone would credit
        // a host who ticked a tile off for a solo player.
        $snakes = CompletedTile::query()
            ->join('player_boards', 'player_boards.id', '=', 'completed_tiles.player_board_id')
            ->join('boards', 'boards.id', '=', 'player_boards.board_id')
            ->whereIn('boards.event_id', $ids)
            ->where('completed_tiles.status', 'APPROVED')
            ->selectRaw('case when player_boards.team_id is null then player_boards.user_id else completed_tiles.marked_by end as credited, count(*) as total')
            ->groupBy('credited')
            ->pluck('total', 'credited');

        $bingo = BingoCompletion::query()
            ->join('bingo_squares', 'bingo_squares.id', '=', 'bingo_completions.bingo_square_id')
            ->join('bingo_cards', 'bingo_cards.id', '=', 'bingo_squares.bingo_card_id')
            ->whereIn('bingo_cards.event_id', $ids)
            ->where('bingo_completions.status', 'APPROVED')
            ->selectRaw('coalesce(bingo_completions.user_id, bingo_completions.marked_by) as credited, count(*) as total')
            ->groupBy('credited')
            ->pluck('total', 'credited');

        $tiles = [];
        $tileDetails = [];
        foreach ($snakes->keys()->merge($bingo->keys())->unique()->filter() as $userId) {
            $s = (int) ($snakes[$userId] ?? 0);
            $b = (int) ($bingo[$userId] ?? 0);
            $tiles[$userId] = $s + $b;
            $tileDetails[$userId] = ['snakes' => $s, 'bingo' => $b];
        }

        $played = EventParticipant::whereIn('event_id', $ids)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, count(distinct event_id) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();

        $hosted = BoardAuthor::whereIn('event_id', $ids)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, count(distinct event_id) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();

        return [
            'boards' => ['tiles' => $tiles, 'played' => $played, 'hosted' => $hosted],
            'details' => ['tiles' => $tileDetails],
            'fame' => $this->fame($events),
        ];
    }

    /**
     * The biggest single gain per metric. The runners-up are kept too, so an
     * opted-out record holder hands the spot to the next one instead of
     * leaving a gap.
     */
    private function fame(Collection $events): array
    {
        $raced = $events->filter(fn (Event $event) => $event->metric !== null);

        $records = EventStanding::whereIn('event_id', $raced->keys())
            ->where('gained', '>', 0)
            ->orderByDesc('gained')
            ->get(['event_id', 'user_id', 'username', 'gained']);

        return $records
            ->groupBy(fn (EventStanding $row) => $raced[$row->event_id]->metric)
            ->flatMap(fn (Collection $rows, string $metric) => $rows->take(self::FAME_CANDIDATES)->map(fn (EventStanding $row) => [
                'metric' => $metric,
                'kind' => $raced[$row->event_id]->metricKind(),
                'gained' => $row->gained,
                'user_id' => $row->user_id,
                'name' => $row->username,
                'eventId' => $row->event_id,
                'eventTitle' => $raced[$row->event_id]->title,
                'endedAt' => $this->endedAt($raced[$row->event_id])->toDateString(),
            ]))
            ->values()
            ->all();
    }

    /**
     * Competition ranking (1, 2, 2, 4) over the people who may be shown.
     *
     * @param  array<string, int>  $totals
     * @param  Collection<string, User>  $users
     */
    private function rank(array $totals, array $details, Collection $users, ?User $viewer): array
    {
        $ranked = collect($totals)
            ->filter(fn ($total, $userId) => $total > 0 && $users->has($userId))
            ->map(fn ($total, $userId) => ['userId' => $userId, 'value' => $total])
            ->sortBy([['value', 'desc'], fn ($a, $b) => strcasecmp($users[$a['userId']]->osrs_username, $users[$b['userId']]->osrs_username)])
            ->values();

        $previous = null;
        $rank = 0;
        $entries = $ranked->map(function ($entry, $index) use (&$previous, &$rank, $details, $users, $viewer) {
            if ($entry['value'] !== $previous) {
                $rank = $index + 1;
                $previous = $entry['value'];
            }

            return [
                'rank' => $rank,
                'name' => $users[$entry['userId']]->osrs_username,
                'value' => $entry['value'],
                'detail' => $details[$entry['userId']] ?? null,
                'isViewer' => $viewer !== null && $entry['userId'] === $viewer->id,
            ];
        });

        $mine = $entries->firstWhere('isViewer', true);
        $me = null;
        if ($mine !== null) {
            $ahead = $entries->filter(fn ($entry) => $entry['value'] > $mine['value'])->last();
            $me = [
                'rank' => $mine['rank'],
                'value' => $mine['value'],
                'behind' => $ahead === null ? null : $ahead['value'] - $mine['value'],
                'inList' => $mine['rank'] <= self::LIMIT,
            ];
        }

        return [
            'entries' => $entries->take(self::LIMIT)->values()->all(),
            'total' => $entries->count(),
            'me' => $me,
        ];
    }
}
