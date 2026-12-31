<?php

namespace App\Services;

use App\Models\BattleShot;
use App\Models\BattleSquare;
use App\Models\BingoCompletion;
use App\Models\BingoSquare;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventFinish;
use App\Models\EventParticipant;
use App\Models\EventStanding;
use App\Models\PluginCompletion;
use App\Models\PluginToken;
use App\Models\Tile;
use App\Models\User;
use App\Support\RuneliteName;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the RuneLite plugin can complete, and completing it.
 *
 * Only a square or tile whose task links a wiki page is a target, unless the
 * host asked for an item to be gathered. Everything else stays manual-only, and the manual routes keep working for targets too:
 * the plugin is never the only way to a tile.
 */
class RunelitePluginService
{
    public function __construct(
        private BoardAccessService $access,
        private BingoService $bingo,
        private PlayerBoardService $playerBoards,
        private BingoNotifier $notifier,
        private EventFinishService $finishes,
        private TargetProgressService $progress,
        private EventStandingsService $standings,
        private BoardLeaderboardService $leaderboard,
        private BattleshipService $battleship,
        private BattleshipNotifier $battleNotifier,
    ) {}

    /**
     * Where this account stands on a race's leaderboard: its line is its
     * best character, as on the race page.
     *
     * @return array{rank: ?int, entrants: int, gained: int, live: int, leader: ?int}
     */
    private function raceStanding(Event $event, User $user): array
    {
        $ids = EventStanding::where(['event_id' => $event->id, 'user_id' => $user->id])->pluck('id');
        $lines = $this->standings->forEvent($event);
        $ranked = $lines->whereNotNull('rank');
        $line = $lines->first(fn (array $line) => $ids->contains($line['id'])
            || collect($line['characters'])->pluck('id')->intersect($ids)->isNotEmpty());

        return [
            'rank' => $line['rank'] ?? null,
            'entrants' => $ranked->count(),
            'gained' => $line['gained'] ?? 0,
            'live' => $line['live'] ?? 0,
            'leader' => $ranked->first()['gained'] ?? null,
        ];
    }

    /**
     * This account's (or its team's) finish on a bingo card or a board, in
     * the order the podium shows it. Null when it has not finished.
     *
     * @return array{place: int, provisional: bool, team: ?string}|null
     */
    public function finish(Event $event, User $user): ?array
    {
        $finish = $this->finishes->finishFor($event, $user);

        return $finish === null ? null : $this->finishShape($event, $finish);
    }

    /**
     * Set once the tile this account (or its team) stands on is done: the dice
     * may be rolled, or only the daily limit is in the way (`allowed` false).
     * Null otherwise. Only asked for running events, see openTargets().
     *
     * @return array{turn: int, team: bool, allowed: bool}|null
     */
    public function roll(Event $event, User $user): ?array
    {
        if ($event->type !== 'SNAKES_LADDERS' || $event->board === null || ! $this->playerBoards->hasTeam($event, $user)) {
            return null;
        }

        $playerBoard = $this->playerBoards->find($event, $user);
        $onLastTile = ($playerBoard?->current_position ?? 0) >= $event->board->tileCount() - 1;

        $refusal = $this->playerBoards->rollRefusal($event, $playerBoard)[0] ?? null;

        if ($onLastTile || ! in_array($refusal, [null, 'board.roll_limit_reached'], true)
            || $this->finishes->finishFor($event, $user) !== null) {
            return null;
        }

        return ['turn' => (int) $playerBoard?->move_seq, 'team' => $event->mode === 'TEAM', 'allowed' => $refusal === null];
    }

    /**
     * How this account (or its team) is doing on a bingo card or a board, as
     * the event page ranks it. Null without a team on a team event.
     *
     * `at` of `of` is approved squares on a card, and the tile number on a
     * board. `rank` is null while there is nothing to rank yet.
     *
     * @return array{at: int, of: int, pending: int, rank: ?int, entrants: int}|null
     */
    public function standing(Event $event, User $user): ?array
    {
        if ($event->type === 'BINGO') {
            $card = $event->bingoCard;
            $competitor = $card === null ? null : $this->bingo->competitorFor($event, $user);

            if ($competitor === null) {
                return null;
            }

            $column = $competitor['team_id'] !== null ? 'team_id' : 'user_id';
            $rows = $this->bingo->standings($event, $card);
            $index = $rows->search(fn (array $row) => $row['id'] === $competitor[$column]);

            return [
                'at' => $index === false ? 0 : $rows[$index]['squares'],
                'of' => $card->squares()->count(),
                'pending' => BingoCompletion::query()
                    ->whereIn('bingo_square_id', $card->squares()->select('id'))
                    ->where($column, $competitor[$column])
                    ->where('status', 'PENDING')
                    ->count(),
                'rank' => $index === false ? null : $index + 1,
                'entrants' => $rows->count(),
            ];
        }

        if ($event->type === 'BATTLESHIP') {
            return $this->battleStanding($event, $user);
        }

        if ($event->board === null || ! $this->playerBoards->hasTeam($event, $user)) {
            return null;
        }

        $playerBoard = $this->playerBoards->find($event, $user);
        $entries = collect($this->leaderboard->for($event, false)['entries']);

        return [
            'at' => ($playerBoard?->current_position ?? 0) + 1,
            'of' => $event->board->tileCount(),
            'pending' => (int) ($this->tile($event, $user)['state'] === 'pending'),
            'rank' => $playerBoard === null ? null : $entries->firstWhere('playerId', $playerBoard->id)['rank'] ?? null,
            'entrants' => $entries->count(),
        ];
    }

    /** Squares fired at, as the panel's "at of" counter; the enemy fleet decides the rank. */
    private function battleStanding(Event $event, User $user): ?array
    {
        $sea = $event->battleSea;
        $team = $sea === null ? null : $this->battleship->teamFor($event, $user);

        if ($team === null) {
            return null;
        }

        $state = $this->battleship->state($event, $sea);
        $leader = $this->battleship->leaderId($event, $sea);

        return [
            'at' => collect($state['teams'])->firstWhere('id', $team->id)['shots'],
            'of' => $sea->squareCount(),
            'pending' => collect($state['shots'])->where('teamId', $team->id)->where('status', 'PENDING')->count(),
            'rank' => $leader === null ? null : ($leader === $team->id ? 1 : 2),
            'entrants' => count($state['teams']),
        ];
    }

    /**
     * The tile this account (or its team) stands on, done or not, whether or
     * not the plugin can complete it. Null for anything but a board.
     *
     * @return array{label: ?string, state: string, progress: int, required: int, automatic: bool}|null
     */
    public function tile(Event $event, User $user): ?array
    {
        if ($event->type !== 'SNAKES_LADDERS' || $event->board === null || ! $this->playerBoards->hasTeam($event, $user)) {
            return null;
        }

        $playerBoard = $this->playerBoards->find($event, $user);
        $tile = $event->board->tiles()->with('task')->where('position', $playerBoard?->current_position ?? 0)->first();
        $label = $tile?->title_override ?: $tile?->task?->title;

        // A tile nobody gave a task asks for nothing.
        if ($label === null) {
            return ['label' => null, 'state' => 'done', 'progress' => 0, 'required' => 1, 'automatic' => false];
        }

        $claim = $playerBoard === null ? null : CompletedTile::where('player_board_id', $playerBoard->id)->where('tile_id', $tile->id)->first();

        return [
            'label' => $label,
            'state' => match ($claim?->status) {
                null => 'open',
                'APPROVED' => 'done',
                'PENDING' => 'pending',
                default => 'rejected',
            },
            'progress' => $playerBoard === null ? 0 : $this->progress->count('tile', $tile->id, TargetProgressService::boardKey($playerBoard)),
            'required' => $tile->required_count,
            'automatic' => $tile->isFollowedByPlugin(),
        ];
    }

    private function finishShape(Event $event, EventFinish $finish): array
    {
        return [
            'place' => $this->finishes->finishers($event)->search(fn (EventFinish $row) => $row->is($finish)) + 1,
            'provisional' => $this->finishes->isProvisional($event, $finish->finished_at),
            'team' => $finish->team?->name,
        ];
    }

    /**
     * The events this player is in that are not running: upcoming, paused,
     * or ended in the last week. For the panel only — nothing here claims,
     * so nothing here goes into `watch`.
     *
     * @return list<array<string, mixed>>
     */
    public function otherEvents(User $user): array
    {
        return Event::query()
            ->playedBy($user)
            ->with(['board', 'bingoCard', 'battleSea'])
            ->orderBy('title')
            ->get()
            ->filter(fn (Event $event) => $this->access->hasAccess($user, $event))
            ->map(function (Event $event) use ($user) {
                $status = match (true) {
                    $event->isPaused() => 'paused',
                    $event->isUpcoming() => 'upcoming',
                    $event->isEnded() || $event->isClosed() => 'ended',
                    default => null,
                };

                if ($status === null || ($status === 'ended' && $this->endedAt($event)?->lt(now()->subDays(7)))) {
                    return null;
                }

                $race = in_array($event->type, ['SKILL_RACE', 'DROP_RACE'], true);
                $standing = $race ? $this->raceStanding($event, $user) : null;

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'type' => $event->type,
                    'url' => url("/events/{$event->id}"),
                    'status' => $status,
                    'starts_at' => $event->start_date?->toIso8601String(),
                    'ends_at' => $event->end_date?->toIso8601String(),
                    'finish' => $race ? null : $this->finish($event, $user),
                    'rank' => $standing['rank'] ?? null,
                    'entrants' => $standing['entrants'] ?? null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /** When an event stopped: closed by a finish, or its end date passed. */
    private function endedAt(Event $event): ?Carbon
    {
        return $event->closed_at ?? $event->end_date;
    }

    /**
     * The running races this player is in, as their leaderboard stands — for
     * the plugin's panel, beside the squares and tiles of openTargets().
     *
     * The same rows the race page ranks (EventStandingsService::forEvent), so
     * the panel and the page cannot disagree: one line per account, carried
     * by its best character.
     *
     * @return list<array<string, mixed>>
     */
    public function races(User $user): array
    {
        return Event::query()
            ->whereIn('id', EventStanding::where('user_id', $user->id)->select('event_id'))
            ->whereIn('type', ['SKILL_RACE', 'DROP_RACE'])
            ->whereNull('paused_at')
            ->orderBy('title')
            ->get()
            ->reject(fn (Event $event) => $event->isEnded() || $event->isUpcoming() || ! $this->access->hasAccess($user, $event))
            ->map(function (Event $event) use ($user) {
                $boss = $event->metricKind() === 'boss';
                $label = trans(($boss ? 'bosses.' : 'skills.').$event->metric);

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'type' => $event->type,
                    'url' => url("/events/{$event->id}"),
                    'metric' => str_contains($label, '.') ? $event->metric : $label,
                    'unit' => $boss ? 'kills' : 'xp',
                    ...$this->raceStanding($event, $user),
                    'ends_at' => $event->end_date?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /** @return Collection<int, array{event: Event, targets: Collection<int, array>}> */
    public function openTargets(User $user): Collection
    {
        return Event::query()
            ->playedBy($user)
            ->whereIn('type', ['BINGO', 'SNAKES_LADDERS', 'BATTLESHIP'])
            ->whereNull('paused_at')
            ->with(['board', 'bingoCard', 'battleSea'])
            ->orderBy('title')
            ->get()
            ->reject(fn (Event $event) => $event->isEnded() || $event->isUpcoming() || ! $this->access->hasAccess($user, $event))
            ->map(fn (Event $event) => [
                'event' => $event,
                'targets' => match ($event->type) {
                    'BINGO' => $this->squareTargets($event, $user),
                    'BATTLESHIP' => $this->seaTargets($event, $user),
                    default => $this->tileTargets($event, $user),
                },
            ])
            ->values();
    }

    /** What the settings page shows, and what its live stream pushes. */
    public function status(User $user): array
    {
        $token = PluginToken::where('user_id', $user->id)->first();
        $watch = $this->watchSummary($user);

        return [
            'connection' => $this->connectionStatus($token),
            // Whether a client has ever reported this account playing the
            // name on it. Shown here because this page is where somebody
            // goes to fix it, and the fix is "connect once".
            'proven' => [
                'at' => $user->osrs_proven_at?->toIso8601String(),
                'via' => $user->osrs_proven_via,
            ],
            'watching' => $watch,
            'reports' => PluginCompletion::where('user_id', $user->id)
                ->latest('created_at')
                ->limit(5)
                ->get()
                ->map(fn (PluginCompletion $completion) => [
                    'id' => $completion->id,
                    'name' => $completion->name,
                    'createdAt' => $completion->created_at->toIso8601String(),
                    'claims' => collect($completion->claims ?? [])->map(fn (array $claim) => [
                        'label' => $claim['label'] ?? $claim['name'] ?? null,
                        'eventTitle' => $claim['event_title'] ?? null,
                        'status' => $claim['status'] ?? null,
                    ])->all(),
                ])
                ->all(),
        ];
    }

    /** Cheap enough to poll every few seconds: no claim details, just what would change the display. */
    public function statusFingerprint(User $user): string
    {
        $token = PluginToken::where('user_id', $user->id)->first();
        $latest = PluginCompletion::where('user_id', $user->id)->latest('updated_at')->first();
        $watch = $this->watchSummary($user);

        return implode('|', [
            $token?->last_used_at?->timestamp ?? 'none',
            $user->osrs_proven_at?->timestamp ?? 'none',
            $latest?->id ?? 'none',
            $latest?->updated_at?->timestamp ?? 0,
            $watch['count'],
            $watch['events'],
        ]);
    }

    private function connectionStatus(?PluginToken $token): array
    {
        if ($token === null) {
            return ['state' => 'none', 'lastUsedAt' => null];
        }

        if ($token->last_used_at === null) {
            return ['state' => 'never', 'lastUsedAt' => null];
        }

        $state = $token->last_used_at->gt(now()->subMinutes(10)) ? 'connected' : 'stale';

        return ['state' => $state, 'lastUsedAt' => $token->last_used_at->toIso8601String()];
    }

    /** The distinct names the plugin watches for, and in how many events. */
    private function watchSummary(User $user): array
    {
        $matches = collect();
        $eventsWithTargets = 0;

        foreach ($this->openTargets($user) as ['targets' => $targets]) {
            if ($targets->isNotEmpty()) {
                $eventsWithTargets++;
            }

            $matches = $matches->merge($targets->pluck('match'));
        }

        return ['count' => $matches->unique()->count(), 'events' => $eventsWithTargets];
    }

    /**
     * Verdicts on this player's own plugin claims, newest first.
     *
     * The plugin announces the ones it has not seen before, so a host
     * approving a square shows up in game without the player refreshing a page.
     *
     * @return list<array>
     */
    public function recentVerdicts(User $user, int $limit = 10): array
    {
        $squares = BingoCompletion::query()
            ->where('marked_by', $user->id)
            ->where('completed_via', 'RUNELITE')
            ->whereNotNull('reviewed_at')
            ->with('square.card.event')
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->map(fn (BingoCompletion $completion) => [
                'id' => $completion->id,
                'label' => $completion->square?->label(),
                'event_title' => $completion->square?->card?->event?->title,
                'status' => $completion->status,
                'reviewed_at' => $completion->reviewed_at->toIso8601String(),
            ]);

        $tiles = CompletedTile::query()
            ->where('marked_by', $user->id)
            ->where('completed_via', 'RUNELITE')
            ->whereNotNull('reviewed_at')
            ->with('tile.task', 'tile.board.event')
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->map(fn (CompletedTile $completed) => [
                'id' => $completed->id,
                'label' => $completed->tile?->title_override ?: $completed->tile?->task?->title,
                'event_title' => $completed->tile?->board?->event?->title,
                'status' => $completed->status,
                'reviewed_at' => $completed->reviewed_at->toIso8601String(),
            ]);

        $shots = BattleShot::query()
            ->where('marked_by', $user->id)
            ->where('completed_via', 'RUNELITE')
            ->whereNotNull('reviewed_at')
            ->with('square.task', 'square.sea.event')
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->map(fn (BattleShot $shot) => [
                'id' => $shot->id,
                'label' => $shot->square?->label(),
                'event_title' => $shot->square?->sea?->event?->title,
                'status' => $shot->status,
                'reviewed_at' => $shot->reviewed_at->toIso8601String(),
            ]);

        return $squares->merge($tiles)->merge($shots)
            ->sortByDesc('reviewed_at')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * What this name did: the claims it made, and the counted targets it
     * moved forward without claiming.
     *
     * Both are answered, because a "do this N times" square that goes from
     * one to two is news even though it claimed nothing. The plugin says
     * "2 / 5" in game instead of sitting silent until the fifth kill.
     *
     * @return array{claims: list<array>, progress: list<array>, finishes: list<array>}
     */
    public function complete(User $user, string $name, PluginCompletion $pluginCompletion): array
    {
        $match = RuneliteName::normalize($name);
        $claims = [];
        $progress = [];
        $finishes = [];

        foreach ($this->openTargets($user) as ['event' => $event, 'targets' => $targets]) {
            // Reported from an alt in an event whose host counts only mains.
            if ($user->characterFor($event, $pluginCompletion->rsn) === null) {
                continue;
            }

            // Only a finish this report caused is news; one that was already
            // there is not.
            $before = $this->finishes->finishFor($event, $user)?->id;

            foreach ($targets->filter(fn (array $target) => in_array($match, $target['matches'], true)) as $target) {
                // One report of at least N, not N reports adding up: a clan
                // that agreed only the 25-stack Soaked page counts did not
                // agree that twenty-five single pages count. A report under
                // the bar claims nothing and is not an error — the plugin
                // reports every drop, most of which are not the one.
                if ($pluginCompletion->quantity < $target['min_quantity']) {
                    continue;
                }

                // Something done before the event opened is not something
                // done in the event. The plugin reports what it sees, and a
                // client that was offline sends its backlog on reconnect.
                if ($event->start_date !== null && $pluginCompletion->occurred_at?->lt($event->start_date)) {
                    continue;
                }

                // A STOP-rule finish from the previous claim closes the event.
                if ($event->refresh()->isEnded()) {
                    break;
                }

                // "Do this N times": count this report and stop unless it was
                // the last one. The two modes stack — min_quantity above
                // decides whether a report qualifies at all, this decides how
                // many qualifying ones it takes, so "3 drops of at least 20"
                // is the two numbers together and neither can stand in for
                // the other.
                if ($target['required_count'] > 1) {
                    $done = $this->advance($event, $target, $user, $pluginCompletion);

                    // Null is a report that counted for nothing: a kill
                    // already counted, or no competitor to count it for.
                    if ($done === null) {
                        continue;
                    }

                    if ($done < $target['required_count']) {
                        $progress[] = [
                            'event_id' => $event->id,
                            'event_title' => $event->title,
                            ...self::describe($target),
                            'done' => $done,
                        ];

                        if ($target['kind'] === 'battle_square') {
                            break;
                        }

                        continue;
                    }
                }

                $status = match ($target['kind']) {
                    'bingo_square' => $this->claimSquare($event, $target['model'], $user, $pluginCompletion),
                    'battle_square' => $this->fireAt($event, $target['model'], $user, $pluginCompletion),
                    default => $this->claimTile($event, $target['model'], $user, $pluginCompletion),
                };

                if ($status !== null) {
                    $claims[] = [
                        'event_id' => $event->id,
                        'event_title' => $event->title,
                        ...self::describe($target),
                        'status' => $status,
                    ];

                    // One kill is one shot, however many squares ask for it.
                    if ($target['kind'] === 'battle_square') {
                        break;
                    }
                }
            }

            $after = $this->finishes->finishFor($event, $user);

            if ($after !== null && $after->id !== $before) {
                $finishes[] = ['event_id' => $event->id, 'event_title' => $event->title, ...$this->finishShape($event, $after)];
            }
        }

        return ['claims' => $claims, 'progress' => $progress, 'finishes' => $finishes];
    }

    public static function describe(array $target): array
    {
        return [
            'kind' => $target['kind'],
            'id' => $target['model']->id,
            'position' => $target['model']->position,
            'label' => $target['label'],
            'name' => $target['name'],
            'match' => $target['match'],
            // Sent to the plugin as well as used here, so it can say what a
            // target is still waiting for instead of reporting a drop that
            // silently claims nothing.
            'min_quantity' => $target['min_quantity'],
            // How many qualifying reports it takes. 1 is "claim it on the
            // first one", which is every target set before this existed.
            'required_count' => $target['required_count'],
        ];
    }

    private function squareTargets(Event $event, User $user): Collection
    {
        $card = $event->bingoCard;
        $competitor = $card === null ? null : $this->bingo->competitorFor($event, $user);

        if ($competitor === null) {
            return collect();
        }

        $claimed = BingoCompletion::query()
            ->whereIn('bingo_square_id', $card->squares()->select('id'))
            ->where($competitor['team_id'] !== null ? 'team_id' : 'user_id', $competitor['team_id'] ?? $competitor['user_id'])
            ->pluck('bingo_square_id')
            // Lockout: a square another team holds is not a target, the same
            // as it is not claimable by hand.
            ->merge($this->bingo->lockedSquareIds($card, $competitor));

        return $card->squares()
            ->with('task')
            ->where('is_wildcard', false)
            // Reveal: a square not drawn yet is not a target, or the plugin
            // would tell a player what to farm before anyone may know.
            ->when($card->reveal, fn ($q) => $q->whereNotNull('revealed_at'))
            ->whereNotIn('id', $claimed)
            ->orderBy('position')
            ->get()
            ->filter(fn (BingoSquare $square) => $square->isFollowedByPlugin())
            ->map(fn (BingoSquare $square) => $this->target('bingo_square', $square, $square->label()))
            ->values();
    }

    /** Every square this team can still fire at, the quickest to finish first. */
    private function seaTargets(Event $event, User $user): Collection
    {
        $sea = $event->battleSea;
        $team = $sea?->isDealt() ? $this->battleship->teamFor($event, $user) : null;

        if ($team === null) {
            return collect();
        }

        return $sea->squares()
            ->with('task')
            ->whereDoesntHave('shots', fn ($q) => $q->where('team_id', $team->id)->whereIn('status', ['PENDING', 'APPROVED']))
            ->orderBy('required_count')
            ->orderBy('position')
            ->get()
            ->filter(fn (BattleSquare $square) => $square->isFollowedByPlugin())
            ->map(fn (BattleSquare $square) => $this->target('battle_square', $square, $square->label()))
            ->values();
    }

    private function tileTargets(Event $event, User $user): Collection
    {
        $board = $event->board;

        if ($board === null || ! $this->playerBoards->hasTeam($event, $user)) {
            return collect();
        }

        $playerBoard = $this->playerBoards->find($event, $user);

        $tile = Tile::query()
            ->with('task')
            ->where('board_id', $board->id)
            ->where('position', $playerBoard?->current_position ?? 0)
            ->where('type', 'NORMAL')
            ->first();

        if (! $tile?->isFollowedByPlugin()) {
            return collect();
        }

        if ($playerBoard !== null && CompletedTile::where('player_board_id', $playerBoard->id)->where('tile_id', $tile->id)->exists()) {
            return collect();
        }

        return collect([$this->target('tile', $tile, $tile->title_override ?: $tile->task->title)]);
    }

    private function target(string $kind, BingoSquare|BattleSquare|Tile $model, ?string $label): array
    {
        $title = $model->task->title;
        $page = $model->task->wikiPageName() ?? $title;

        return [
            'kind' => $kind,
            'model' => $model,
            'label' => $label,
            'name' => $title,
            'match' => RuneliteName::normalize($page),
            // The page as well as the title: a task may be worded as an
            // instruction, or carry the exact name of a counter that has no
            // page of its own ("Hallowed Sepulchre Floor 1").
            'matches' => array_values(array_unique([...RuneliteName::dropNames($page), ...RuneliteName::dropNames($title)])),
            // The bar this target sets. 1 means any amount counts, which is
            // every target configured before the column existed.
            'min_quantity' => $model->min_quantity,
            'required_count' => $model->required_count,
        ];
    }

    /**
     * Count this report toward a repetition target and answer how far the
     * competitor now is, or null when it counted for nothing.
     *
     * The competitor is resolved here rather than in the target, because it
     * is the same competitor the claim is written against — a team bingo
     * counts kills for the team, a board counts them for the player board.
     */
    private function advance(Event $event, array $target, User $user, PluginCompletion $pluginCompletion): ?int
    {
        if ($target['kind'] === 'battle_square') {
            $team = $this->battleship->teamFor($event, $user);

            if ($team === null) {
                return null;
            }

            $key = TargetProgressService::teamKey($team->id);
        } elseif ($target['kind'] === 'bingo_square') {
            $competitor = $this->bingo->competitorFor($event, $user);

            if ($competitor === null) {
                return null;
            }

            $key = TargetProgressService::bingoKey($competitor);
        } else {
            $key = TargetProgressService::boardKey($this->playerBoards->getOrCreate($event, $user));
        }

        return $this->progress->record($target['kind'], $target['model']->id, $key, $pluginCompletion);
    }

    private function claimSquare(Event $event, BingoSquare $square, User $user, PluginCompletion $pluginCompletion): ?string
    {
        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);

        $competitor = $this->bingo->competitorFor($event, $user);

        try {
            $completion = DB::transaction(fn () => $this->bingo->createClaim($event->bingoCard, $square, [
                ...$competitor,
                'bingo_square_id' => $square->id,
                'marked_by' => $user->id,
                'completed_via' => 'RUNELITE',
                'plugin_completion_id' => $pluginCompletion->id,
                'rsn' => $user->characterFor($event, $pluginCompletion->rsn)?->username,
                'status' => $event->bingoCard->initialClaimStatus('RUNELITE', $user, filled($pluginCompletion->doubts), $pluginCompletion->rsn),
                // When it happened in game, which is what a lockout line is
                // ordered by: a client that sent its report late still got
                // the drop first. Never later than now, so a clock running
                // fast cannot put a report ahead of one already made.
                'claimed_at' => $pluginCompletion->occurred_at?->min(now()) ?? now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        // Lockout: another team took the square first.
        if ($completion === null) {
            return null;
        }

        $this->notifier->teamScored($event, $completion->load('square', 'markedBy'));
        $this->finishes->evaluateBingo($event, $competitor);

        return $completion->status;
    }

    private function fireAt(Event $event, BattleSquare $square, User $user, PluginCompletion $pluginCompletion): ?string
    {
        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);

        $sea = $event->battleSea;
        $team = $this->battleship->teamFor($event, $user);
        $shot = $team === null ? null : $this->battleship->fire($square, $team->id, [
            'marked_by' => $user->id,
            'completed_via' => 'RUNELITE',
            'plugin_completion_id' => $pluginCompletion->id,
            'rsn' => $user->characterFor($event, $pluginCompletion->rsn)?->username,
            'status' => $sea->initialClaimStatus('RUNELITE', $user, filled($pluginCompletion->doubts), $pluginCompletion->rsn),
            'claimed_at' => $pluginCompletion->occurred_at?->min(now()) ?? now(),
        ]);

        if ($shot === null) {
            return null;
        }

        if ($shot->status === 'APPROVED') {
            $this->battleNotifier->landed($event, $shot->load('square.task', 'markedBy'), $this->battleship->resultAt($event, $sea, $team->id, $square->position));
            $this->finishes->evaluateBattleship($event, $team->id);
        }

        return $shot->status;
    }

    private function claimTile(Event $event, Tile $tile, User $user, PluginCompletion $pluginCompletion): ?string
    {
        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);

        $playerBoard = $this->playerBoards->getOrCreate($event, $user);

        try {
            $completed = DB::transaction(fn () => CompletedTile::create([
                'id' => (string) str()->uuid(),
                'player_board_id' => $playerBoard->id,
                'tile_id' => $tile->id,
                'completed_at' => now(),
                'completed_via' => 'RUNELITE',
                'plugin_completion_id' => $pluginCompletion->id,
                'marked_by' => $user->id,
                'rsn' => $user->characterFor($event, $pluginCompletion->rsn)?->username,
                'status' => $event->board->initialClaimStatus('RUNELITE', $user, filled($pluginCompletion->doubts), $pluginCompletion->rsn),
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->finishes->evaluateSnakesLadders($event, $playerBoard);

        return $completed->status;
    }
}
