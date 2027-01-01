<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BingoCard;
use App\Models\BingoCompletion;
use App\Models\Board;
use App\Models\BoardAuthor;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventBlueprint;
use App\Models\EventDraft;
use App\Models\EventStanding;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\User;
use App\Models\UserGuild;
use App\Notifications\EventStatusChanged;
use App\Services\BattleshipService;
use App\Services\BingoService;
use App\Services\BoardAccessService;
use App\Services\BoardLeaderboardService;
use App\Services\BoardReviewService;
use App\Services\BoardRouteService;
use App\Services\DiscordAnnouncer;
use App\Services\EventFinishService;
use App\Services\EventNotificationService;
use App\Services\EventParticipationService;
use App\Services\EventStandingsService;
use App\Services\EventSummaryService;
use App\Services\PlayerBoardService;
use App\Services\RaceAnnouncer;
use App\Services\TargetDetailService;
use App\Services\TargetProgressService;
use App\Support\AnnouncementTrigger;
use App\Support\DiscordCdn;
use App\Support\EventArtTitles;
use App\Support\EventCard;
use App\Support\EventLaunchpad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BoardController extends Controller
{
    /** How many of your own events the hub shows before "view all". */
    private const HUB_SLICE = 3;

    private const EVENT_FIELDS = ['title', 'type', 'metric', 'description', 'mode', 'access_mode', 'required_guild_id', 'is_listed', 'start_date', 'end_date', 'finish_rule', 'discord_webhook_url', 'discord_announcements', 'allow_alts', 'players_pick_team'];

    private const BOARD_FIELDS = ['size', 'dice_roll_limit', 'requires_approval', 'trust_runelite_completions'];

    /**
     * The author's user is loaded by column, not whole.
     *
     * `authors` goes to the browser as-is from EventCard, and `User` marks
     * only password and remember_token hidden — so a bare `authors.user`
     * published every host's email address on every event page and every
     * board card. Naming the columns here fixes it for every caller at once;
     * the pages only ever read the name and the avatar.
     */
    private const EVENT_WITH = ['authors.user:id,discord_username,nickname,avatar_url', 'eventTeams.team', 'board', 'bingoCard', 'battleSea'];

    /**
     * Public event list. Deliberately reachable without auth: it's the page
     * search engines index, so it can't sit behind a login.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();
        $type = $request->query('type');
        $type = is_string($type) ? Str::upper(str_replace('-', '_', $type)) : '';
        $type = isset(Event::EVENT_TYPES[$type]) ? $type : null;
        $this->shareEventListJsonLd();

        $guilds = $user
            ? $user->userGuilds()->get(['guild_id', 'guild_name', 'guild_icon'])->keyBy('guild_id')
            : collect();
        $mineIds = $user ? Event::involving($user)->pluck('id')->all() : [];

        // Your own events sit in the band above, so the community list leaves
        // them out: the same card twice on one page reads as a bug.
        $community = function () use ($mineIds, $guilds) {
            $events = Event::where('is_listed', true)
                ->whereNotIn('id', $mineIds)
                ->with(self::EVENT_WITH)
                ->withCount('participants')
                ->orderByDesc('start_date')
                ->get();
            $artTitles = EventArtTitles::for($events);

            return $events->map(fn (Event $event) => [
                ...EventCard::for($event),
                'art_title' => $artTitles[$event->id] ?? null,
                'participants' => $event->participants_count,
                'active_at' => ($event->updated_at ?? $event->created_at)?->toIso8601String(),
                'my_guild' => $event->access_mode === 'GUILD' && ($g = $guilds->get($event->required_guild_id))
                    ? ['id' => $g->guild_id, 'name' => $g->guild_name, 'icon' => DiscordCdn::guildIcon($g->guild_id, $g->guild_icon)]
                    : null,
            ])->values();
        };

        return Inertia::render('Boards/Index', [
            'type' => $type,
            'runsOwnOfType' => $type && $mineIds
                && Event::whereIn('id', $mineIds)->where('type', $type)->get()->contains(fn (Event $e) => ! $e->isEnded()),
            'yours' => fn () => $this->yourEvents($user, $mineIds, $type),
            'yoursTotal' => count($mineIds),
            'community' => $community,
        ]);
    }

    /**
     * The band at the top of the hub: what you host or play in, live first,
     * each with the one thing it needs from you next. Events of `$typeFirst` lead.
     */
    private function yourEvents(?User $user, array $ids, ?string $typeFirst): Collection
    {
        if (! $user || ! $ids) {
            return collect();
        }

        $events = Event::whereIn('id', $ids)
            ->with(self::EVENT_WITH)
            ->get()
            ->sortByDesc(fn (Event $e) => $e->start_date?->getTimestamp() ?? 0)
            ->sortBy(fn (Event $e) => $typeFirst && $e->type !== $typeFirst ? 1 : 0)
            ->sortBy(fn (Event $e) => $e->isEnded() ? 1 : 0)
            ->take(self::HUB_SLICE);

        $playerBoards = $user->playerBoards()
            ->whereIn('board_id', $events->pluck('board.id')->filter())
            ->get()
            ->keyBy('board_id');

        $artTitles = EventArtTitles::for($events);

        return $events->map(function (Event $event) use ($user, $playerBoards, $artTitles) {
            $isHost = $event->authors->contains(fn ($a) => $a->user_id === $user->id);
            $pb = $event->board ? $playerBoards->get($event->board->id) : null;

            $progress = null;
            if ($pb) {
                $total = $event->board->tileCount();
                $progress = $total <= 1 ? 0 : min(100, (int) floor(max(0, $pb->current_position) / ($total - 1) * 100));
            }

            return [
                ...EventCard::for($event),
                'art_title' => $artTitles[$event->id] ?? null,
                'role' => $isHost ? 'host' : 'player',
                'progress' => $progress,
                'next' => $this->nextStep($event, $isHost, $pb),
            ];
        })->values();
    }

    /** @return array{key: string, count?: int} */
    private function nextStep(Event $event, bool $isHost, ?PlayerBoard $pb): array
    {
        if ($event->isEnded()) {
            return ['key' => 'results'];
        }

        if ($event->isUpcoming()) {
            return ['key' => 'starts'];
        }

        if ($isHost) {
            $pending = CompletedTile::where('status', 'PENDING')
                ->whereHas('playerBoard.board', fn ($b) => $b->where('event_id', $event->id))
                ->count()
                + BingoCompletion::where('status', 'PENDING')
                    ->whereHas('square.card', fn ($c) => $c->where('event_id', $event->id))
                    ->count();

            if ($pending > 0) {
                return ['key' => 'review', 'count' => $pending];
            }
        }

        if ($pb && ! $event->paused_at) {
            $limit = $event->board->dice_roll_limit;

            if ($limit === null) {
                return ['key' => 'roll'];
            }

            $left = max(0, $limit - $pb->rollsToday());

            if ($left === 0 && $event->board->tiles()->where('position', $pb->current_position)->where('type', 'REROLL')->exists()) {
                $left = 1;
            }

            return $left > 0 ? ['key' => 'rolls_left', 'count' => $left] : ['key' => 'rolled_out'];
        }

        if ($isHost) {
            return ['key' => $event->needsMetric() ? 'standings' : 'nothing_to_review'];
        }

        return ['key' => 'open'];
    }

    /** JSON-LD goes through Blade, not <Head>: see docs/ssr-gotchas.md #2. */
    private function shareEventListJsonLd(): void
    {
        $events = Event::where('is_listed', true)
            ->orderByDesc('start_date')
            ->get(['id', 'title', 'description', 'start_date', 'end_date', 'paused_at']);

        View::share('jsonLd', [json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => 'OSRS clan events',
            'numberOfItems' => $events->count(),
            'itemListElement' => $events->values()->map(fn (Event $event, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'url' => url("/events/{$event->id}"),
                'item' => array_filter([
                    '@type' => 'Event',
                    'name' => $event->title,
                    'url' => url("/events/{$event->id}"),
                    'description' => $event->description ? Str::limit(strip_tags($event->description), 300) : null,
                    'startDate' => $event->start_date?->toIso8601String(),
                    'endDate' => $event->end_date?->toIso8601String(),
                    'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
                    'eventStatus' => 'https://schema.org/EventScheduled',
                    'location' => ['@type' => 'VirtualLocation', 'url' => url("/events/{$event->id}")],
                ]),
            ])->all(),
        ])]);
    }

    /**
     * The boards this user is actually playing — everything they hold a
     * PlayerBoard for, including unlisted and invite-only ones they've been
     * let into, which the public index above deliberately never shows.
     *
     * Progress is computed here rather than client-side because the tile
     * count comes from the board's size enum, and duplicating that mapping
     * into JS is how it drifts.
     */
    public function mine(Request $request, EventStandingsService $standings): Response
    {
        $tileCounts = Board::TILE_COUNTS;
        $user = Auth::user();

        // The hub shows three rows of three; this is where each one's "view
        // all" lands, so it has to be able to show that row on its own rather
        // than dumping everything and making the reader find it again.
        $filter = in_array($request->query('filter'), ['hosted', 'playing'], true)
            ? $request->query('filter')
            : 'all';

        // Driven by involvement, not by the rows one event type happens to
        // create. This was two queries — PlayerBoard for boards, EventStanding
        // for races — which meant bingo never appeared at all, and neither did
        // an event you host without playing in it. On a page called "my
        // events", anything missing is the bug.
        $query = match ($filter) {
            'hosted' => Event::hostedBy($user),
            'playing' => Event::playedBy($user)
                ->whereDoesntHave('authors', fn ($a) => $a->where('user_id', $user?->id)),
            default => Event::involving($user),
        };

        $events = $query
            ->with(self::EVENT_WITH)
            // One count per event via a subquery rather than N calls to
            // participants()->count() in the map() below — the difference
            // between one query and one-per-row on a page that can list
            // dozens of events.
            ->withCount('participants')
            ->orderByDesc('start_date')
            ->get();

        // Fetched once and matched in memory rather than per event, so the
        // page costs the same whether you are in three events or thirty.
        $playerBoards = $user->playerBoards()->get()->keyBy('board_id');
        // An account with alts has a row per character; the best one speaks
        // for it, as on the leaderboard.
        $standingRows = EventStanding::where('user_id', $user->id)->orderBy('gained')->get()->keyBy('event_id');

        $bingoService = app(BingoService::class);

        $artTitles = EventArtTitles::for($events);

        $entries = $events->map(function (Event $event) use ($artTitles, $tileCounts, $playerBoards, $standingRows, $standings, $user, $bingoService) {
            $entry = [
                // What the row IS, for the icon and the meta line. The detail
                // block below is keyed on what data exists instead, so an
                // event you only host renders as itself rather than as a
                // half-filled participant row.
                'kind' => match ($event->type) {
                    'SNAKES_LADDERS' => 'board',
                    'BINGO' => 'bingo',
                    'BATTLESHIP' => 'battle',
                    default => 'race',
                },
                'board' => [...EventCard::for($event), 'art_title' => $artTitles[$event->id] ?? null],
                'isHost' => $event->authors->contains(fn ($a) => $a->user_id === $user->id),
                // From withCount('participants') above — a fact every kind
                // has, unlike progress/standing which only exist once you've
                // actually played, so it's the one number this row can
                // always show.
                'participants' => $event->participants_count,
                'progress' => null,
                'standing' => null,
            ];

            if ($event->type === 'BINGO' && $event->bingoCard) {
                $card = $event->bingoCard;

                $entry['card'] = [
                    'size' => $card->size,
                    'completed' => $bingoService->approvedPositions(
                        $card,
                        $bingoService->competitorFor($event, $user) ?? ['team_id' => null, 'user_id' => $user->id],
                    ),
                ];
            }

            if ($event->board && ($pb = $playerBoards->get($event->board->id))) {
                $total = $tileCounts[$event->board->size] ?? 49;
                $position = max(0, $pb->current_position);

                $entry['progress'] = [
                    'current' => $position + 1,
                    'total' => $total,
                    'pct' => $total <= 1 ? 0 : min(99, (int) floor(($position / ($total - 1)) * 100)),
                ];
            }

            if ($standing = $standingRows->get($event->id)) {
                // Rank comes from the whole field, not the row — it is a
                // position among others. Bounded by how many races one person
                // has entered, which is a handful.
                $field = $standings->forEvent($event);

                $entry['standing'] = [
                    'rank' => $field->first(fn (array $line) => $line['id'] === $standing->id
                        || collect($line['characters'])->contains('id', $standing->id))['rank'] ?? null,
                    'gained' => $standing->gained,
                    'syncedAt' => $standing->synced_at?->toIso8601String(),
                    'error' => $standing->sync_error,
                    'participants' => $field->count(),
                ];
            }

            return $entry;
        })->values();

        return Inertia::render('Boards/Mine', [
            'boards' => $entries,
            // Only the owner's own, and not among what they play in.
            'deleted' => $filter === 'playing' ? [] : Event::onlyTrashed()
                ->whereHas('authors', fn ($a) => $a->where(['user_id' => $user->id, 'is_owner' => true]))
                ->orderByDesc('deleted_at')
                ->get(['id', 'title', 'deleted_at', 'purge_at']),
            'filter' => $filter,
            'counts' => [
                'all' => Event::involving($user)->count(),
                'hosted' => Event::hostedBy($user)->count(),
                'playing' => Event::playedBy($user)
                    ->whereDoesntHave('authors', fn ($a) => $a->where('user_id', $user?->id))
                    ->count(),
            ],
        ]);
    }

    /**
     * Ported from AccessService::hasAccess() — the enforcement that was
     * missing entirely from the first migration pass (BoardAccessMode
     * existed as a column but nothing checked it; any logged-in user could
     * view any board). GUILD/INVITE boards the user hasn't joined render
     * Boards/AccessGate instead of the board itself.
     */
    public function show(Event $event, BoardAccessService $access, PlayerBoardService $playerBoards, EventFinishService $finishes): Response|RedirectResponse
    {
        $user = Auth::user();

        abort_if($event->trashed() && ! $access->canSeeDeleted($user, $event), 404);

        // Reading, not taking part — see BoardAccessService::canView(). A
        // listed event opens for anyone, including signed-out visitors, which
        // is what `/events` has been promising strangers all along.
        if (! $access->canView($user, $event)) {
            // Not a refusal, a question: an unlisted event may well be theirs
            // to see once they are signed in, and the login page sends them
            // back here afterwards.
            if ($user === null) {
                return redirect()->guest(route('login'));
            }

            $canJoin = $access->canJoin($user, $event);

            return Inertia::render('Boards/AccessGate', [
                'board' => $event->only(['id', 'title', 'access_mode']),
                'reason' => $canJoin['reason'] ?? null,
                'canRequestInvite' => $event->access_mode === 'INVITE',
            ]);
        }

        $event->load([...self::EVENT_WITH, 'board.tiles.task']);

        // Each event type renders its own thing. A skill race has no grid, so
        // sending it to BoardShow would draw an empty board — the split exists
        // precisely so the page can differ with the type.
        // Every metric event renders the same standings page — a drop race is
        // a boss killcount race, so it differs from a skill race only in which
        // number is being counted.
        if ($event->needsMetric()) {
            return $this->showMetricRace($event, app(EventStandingsService::class));
        }

        if ($event->type === 'BINGO') {
            return $this->showBingo($event, app(BingoService::class), $finishes);
        }

        if ($event->type === 'BATTLESHIP') {
            return $this->showBattleship($event, app(BattleshipService::class), $finishes);
        }

        // A read, not a get-or-create. This used to hand a player board to
        // anyone who opened the page, which made looking at a board the same
        // thing as playing it: every passer-by turned up in the player list
        // and on the leaderboard at square one. Joining is an explicit action
        // now and it is what creates the row — see EventParticipationService.
        // Null for a signed-out visitor, who has no progress to load and
        // is here to look. PlayerBoardService::find() types a real User,
        // so the guard is here rather than inside it — reading an event is
        // the only path that reaches these services without one.
        // Null on a deleted event too: it is read as a spectator, even by
        // somebody who used to play in it.
        $playerBoard = $user === null || $event->trashed() ? null : $playerBoards->find($event, $user)?->load([
            'completedTiles:id,player_board_id,tile_id,completed_via,plugin_completion_id,status,proof_url,note,review_note,reviewed_at,reviewed_by',
            'completedTiles.pluginCompletion',
            'completedTiles.reviewedBy:id,discord_username,nickname',
        ]);

        $canEdit = $user?->canEditEvent($event) ?? false;

        // Every player/team on the board with their current position — feeds
        // BoardShow.vue's "show other players" avatar stacks on tiles and the
        // sidebar's mini leaderboard preview.
        $tiles = $event->board?->tiles ?? collect();
        // From the board size, not the tile rows: only configured tiles have a row.
        $maxPosition = max(($event->board?->tileCount() ?? 1) - 1, 0);
        $namesArePublic = $access->canSeeParticipants($user, $event);
        $players = $event->playerBoards()
            ->with(['user:id,discord_username,nickname,avatar_url', 'team:id,name,icon_url,guild_id,guild_icon'])
            ->orderByDesc('player_boards.current_position')
            // Qualified: playerBoards() is a hasManyThrough, so the join
            // brings boards' own id into scope and bare names are ambiguous.
            ->get([
                'player_boards.id',
                'player_boards.user_id',
                'player_boards.team_id',
                'player_boards.current_position',
                // Sent on the first load too, not only on the stream: without
                // a baseline sequence the first update after opening the page
                // looks like a brand new move and replays one that happened
                // before anyone was watching.
                'player_boards.move_seq',
                'player_boards.last_move_from',
                'player_boards.last_move_landed',
                'player_boards.last_move_jump',
            ])
            ->map(function ($pb) use ($tiles, $maxPosition, $namesArePublic) {
                return [
                    ...$pb->only(['id', 'current_position', 'move_seq', 'last_move_from', 'last_move_landed', 'last_move_jump']),
                    // Identity only where it is public — see
                    // BoardAccessService::canSeeParticipants(). On a listed
                    // invite-only event a stranger sees the pieces move and
                    // not whose they are, so user_id and team_id are dropped
                    // too: an id is an identity to anyone who can look it up.
                    'user_id' => $namesArePublic ? $pb->user_id : null,
                    'team_id' => $namesArePublic ? $pb->team_id : null,
                    'user' => $namesArePublic ? $pb->user : null,
                    'team' => $namesArePublic ? $pb->team : null,
                    ...BoardLeaderboardService::pathAhead($pb->current_position, $tiles, $maxPosition),
                ];
            });

        return Inertia::render('BoardShow', [
            // Flattened for the same reason the cards are — see EventCard.
            'board' => $this->eventHeader($event),
            'canForceRoll' => (bool) $user?->canForceRoll(),
            'tiles' => $tiles,
            'playerBoard' => $playerBoard === null ? null : [
                // `team_id` as well as the rest: the sidebar decides which
                // row is yours by comparing it, and without it the
                // comparison was against `undefined` — so on a TEAM event
                // nothing was ever highlighted as your own. Reported as "you
                // cannot see which team is yours". Your own team on your own
                // board is not a disclosure: it is the one identity on that
                // list you already know.
                ...$playerBoard->only(['id', 'team_id', 'current_position']),
                'dice_rolls_today' => $playerBoard->rollsToday(),
                // Only APPROVED counts toward progress — a pending claim
                // does not yet unlock the next roll. Same "only approved
                // scores" rule bingo's standings enforce.
                'completedTileIds' => $playerBoard->completedTiles->filter->isApproved()->pluck('tile_id')->values(),
                // How far this player is toward each repeating tile, keyed
                // by tile id. Inside playerBoard because it is theirs — the
                // same reason `claims` is.
                'progress' => app(TargetProgressService::class)->forPlayerBoard($playerBoard),
                // Every claim this player made, whatever its state, keyed
                // by tile — they need to see their own pending or rejected
                // claim, or they will submit it again. Same shape bingo's
                // 'claims' prop uses.
                'claims' => $playerBoard->completedTiles->mapWithKeys(fn ($c) => [$c->tile_id => [
                    'id' => $c->id,
                    'status' => $c->status,
                    'completedVia' => $c->completed_via,
                    // Which character did it — the player's own board.
                    'rsn' => $c->rsn,
                    'proofUrl' => $c->proof_url,
                    'note' => $c->note,
                    'reviewNote' => $c->review_note,
                    'reviewedAt' => $c->reviewed_at?->toIso8601String(),
                    // Same reasoning as bingo's 'claims' prop — see
                    // PlayerBoardController::toggleTile()'s withdrawal refusal.
                    'reviewedByName' => $c->reviewedBy?->nickname ?: $c->reviewedBy?->discord_username,
                    'runeliteContext' => $c->pluginCompletion?->reviewContext(),
                ]]),
            ],
            'players' => $players,
            // Every roll of every piece. Optional: it grows with the event, and
            // the page only needs it once somebody picks a player.
            'routes' => Inertia::optional(fn () => app(BoardRouteService::class)->forEvent($event, $namesArePublic)),
            'summary' => Inertia::optional(fn () => app(EventSummaryService::class)->for($event, $namesArePublic)),
            // Who has the one tile the detail dialog is open on, and who is
            // on the way to it. Optional, so it costs a normal render
            // nothing — see TargetDetailService and squareDetail() above.
            'tileDetail' => Inertia::optional(fn () => $this->tileDetail($tiles, $namesArePublic, $playerBoard)),
            // The podium, in the order it was earned. Sent to everyone, not
            // only to the person who finished: "somebody got home" is a fact
            // about the board, and the browser-side guess this replaces
            // reached exactly one person and did not survive their refresh.
            'finishes' => $finishes->places($event, $namesArePublic),
            // This viewer's own finish, if any — what turns the dice block
            // into a result card. Read separately from the list above
            // because on a private event that list is anonymised, and being
            // told your own name is not a leak.
            'myFinish' => ($mine = $finishes->finishFor($event, $user)) === null ? null : [
                'rank' => $event->finishes()->where('finished_at', '<=', $mine->finished_at)->count(),
                'finishedAt' => $mine->finished_at?->toIso8601String(),
                // While an earlier claim is still waiting on a host, this
                // place can still move down — so the page says the run is in
                // rather than which place it took, and holds the
                // celebration. See EventFinishService::settleAnnouncements().
                'provisional' => $finishes->isProvisional($event, $mine->finished_at),
            ],
            // Said explicitly rather than inferred from a null user: a row
            // with no user is otherwise indistinguishable from a deleted
            // account, and the page would label anonymous players as gone.
            'namesArePublic' => $namesArePublic,
            // A listed invite-only event opens for everyone now, so the
            // code field moved onto the page — see InviteCodeCard.
            'needsInvite' => $access->needsInvite($user, $event),
            // EventStreamController refuses everybody else.
            'canStream' => $namesArePublic && ! $event->trashed(),
            // TEAM boards where the user isn't on any assigned team can't
            // play at all — BoardShow.vue renders a dedicated "no team on
            // this board" empty state instead of the grid for this case.
            'hasTeam' => $user !== null && $playerBoards->hasTeam($event, $user),
            // Teams this reader runs that are not in the event yet — what the
            // join dialog offers when a team event has no team of theirs in
            // it. Empty for everyone else, including a plain member, who is
            // pointed at their team's owner instead.
            'teamOptions' => $user === null ? [] : app(EventParticipationService::class)->enterableTeams($user, $event),
            'teamEntry' => app(EventParticipationService::class)->teamEntry($user, $event),
            'joined' => $user !== null && ! $event->trashed() && app(EventParticipationService::class)->has($user, $event),
            'canEdit' => $canEdit,
            'quickFill' => $canEdit && $user->hasQuickFill(),
            'adminQuickFill' => $this->adminQuickFill($user, $event),
            'shareVisits' => $canEdit ? $event->share_visits : null,
            // Only to somebody who may edit the event. A webhook URL is a
            // capability, not a setting: anyone holding it can post into that
            // Discord channel, so it must never ride along in EventCard,
            // which every viewer of a public event receives — and which the
            // live channel pushes to all of them every few seconds.
            'webhookUrl' => $canEdit ? $event->discord_webhook_url : null,
            // Withheld the same way, for a plainer reason than the URL: this
            // is a warning about a settings field, so it only means anything
            // to somebody who can open that field.
            'webhookFailedAt' => $canEdit ? $event->discord_webhook_failed_at : null,
            'announcements' => $this->announcementSettings($event, $canEdit),
            'launchpad' => EventLaunchpad::for($event, $user, $canEdit),
            'viewingAsAdmin' => $user !== null && app(BoardAccessService::class)->isAdminOnlyView($user, $event),
            'adminEditUrl' => $user === null ? null : $this->adminEditUrl($user, $event),
            // Hosts get the review queue on the same page as the board —
            // same reasoning as bingo's 'pending': leaving the thing you are
            // judging to judge it is the wrong shape.
            'pending' => $canEdit && $event->board
                ? app(BoardReviewService::class)->pendingQueue($event->board)
                : [],
        ]);
    }

    /**
     * Strip identities out of a payload while keeping the progress in it.
     *
     * The rule these two serve, decided 2026-08-31: a listed event's progress
     * is public — a board with no pieces on it is not the event anyone came
     * to look at — but its roster is not, unless the event is OPEN or the
     * reader is in it. See BoardAccessService::canSeeParticipants().
     *
     * Names are dropped rather than replaced with a placeholder here; the
     * pages render their own anonymous label, because "Player" is copy and
     * belongs in lang/en.json rather than in a controller.
     */
    private static function withoutHolderNames(array $bySquare): array
    {
        return array_map(fn (array $square) => [
            ...$square,
            'holders' => array_map(fn (array $holder) => [
                ...$holder,
                'name' => null,
                'avatarUrl' => null,
            ], $square['holders']),
        ], $bySquare);
    }

    /**
     * Same rule, for a standings table: keep the score, drop the who.
     *
     * Every identity key the row happens to carry, not the three one caller
     * has. Two different row shapes come through here — bingo's standings and
     * a metric race's — and the race's carries a *second* name: `name` is the
     * RSN and `displayName` is the Discord one, rendered underneath it. Only
     * the first was dropped, so a listed invite-only drop race printed
     * "Anonymous player" in italics with the player's real name directly
     * below it. Keyed off what is actually in the row, so a third shape
     * cannot quietly keep a field back.
     */
    private static function withoutCompetitorNames(Collection $rows): Collection
    {
        // The id goes too — it identifies a user or team to anyone who can
        // look one up, which is the thing being withheld.
        $identity = ['id', 'name', 'displayName', 'avatarUrl'];

        $scrub = function (array $row) use ($identity) {
            foreach ($identity as $key) {
                if (array_key_exists($key, $row)) {
                    $row[$key] = null;
                }
            }

            return $row;
        };

        // A race line carries the account's other characters, each with a
        // name of its own.
        return $rows->map(fn (array $row) => array_key_exists('characters', $row)
            ? [...$scrub($row), 'characters' => array_map($scrub, $row['characters'])]
            : $scrub($row))->values();
    }

    /**
     * The skill race screen: a standings table over XP gained in one skill.
     *
     * Modelled on Wise Old Man's competition view, which is the reference
     * implementation for this in the OSRS community — see the credit in the
     * README. Standings come from our own snapshot store rather than being
     * fetched per request, so the page is cheap and the live channel has one
     * source to push from.
     */
    /**
     * The bingo card, plus this viewer's own progress on it.
     *
     * `competitor` is null for a TEAM event where the viewer is on no
     * assigned team — they can look but not tick, and the page says so
     * rather than offering squares that would silently score against nobody.
     */
    private function showBingo(Event $event, BingoService $bingo, EventFinishService $finishes): Response
    {
        $card = $event->bingoCard;

        // A BINGO event with no card is only reachable through direct data
        // manipulation, but rendering a hole is worse than making one.
        if ($card === null) {
            // Every column named, not left to the table's defaults: a
            // freshly created model carries what was passed to it and
            // nothing else, so `$card->size` came back null and the page
            // died on it a few lines further down. A database default only
            // reaches PHP on a re-read.
            $card = $event->bingoCard()->create([
                'id' => (string) str()->uuid(),
                'size' => 5,
                'win_condition' => 'LINE',
                'win_lines' => BingoCard::LINE_KINDS,
                'line_bonus' => 0,
                'requires_approval' => true,
            ]);
            $bingo->ensureSquares($card);
        }

        $card->load('squares.task:id,title,icon_url,description,wiki_url,wiki_kind');

        $user = Auth::user();
        $canEdit = $user?->canEditEvent($event) ?? false;
        // Same guard as BoardShow's player board: a signed-out reader is
        // not a competitor, and competitorFor() types a real User.
        $competitor = $user === null || $event->trashed() ? null : $bingo->competitorFor($event, $user);

        // Progress is public on any listed event; who made it is not,
        // unless the event is OPEN or this reader is in it. See
        // BoardAccessService::canSeeParticipants().
        $bingoNamesArePublic = app(BoardAccessService::class)->canSeeParticipants($user, $event);

        // Every claim this viewer has made, whatever its state — they need to
        // see their own pending square sitting in the queue, or they will
        // claim it again.
        $claims = $competitor === null ? collect() : $bingo->claimsFor($card, $competitor);
        $approved = $claims->filter->isApproved()->keys()->map(fn ($p) => (int) $p)->all();

        return Inertia::render('Events/Bingo', [
            'event' => $this->eventHeader($event),
            // Same two props BoardShow carries, for the same reasons — the
            // podium is public, your own place in it is yours. `hasWon`
            // below is still computed live because it drives the card's own
            // highlighting; this is the recorded, ordered version of it.
            'finishes' => $finishes->places($event, $bingoNamesArePublic),
            'myFinish' => ($mine = $finishes->finishFor($event, $user)) === null ? null : [
                'rank' => $event->finishes()->where('finished_at', '<=', $mine->finished_at)->count(),
                'finishedAt' => $mine->finished_at?->toIso8601String(),
                'provisional' => $finishes->isProvisional($event, $mine->finished_at),
            ],
            'card' => [
                'size' => $card->size,
                'winCondition' => $card->win_condition,
                'lineBonus' => $card->line_bonus,
                'requiresApproval' => $card->requires_approval,
                'trustRuneliteCompletions' => $card->trust_runelite_completions,
                // First team to a square keeps it: the page draws a square
                // another team holds as taken instead of offering a claim.
                'lockout' => $card->usesLockout(),
                // Reveal: squares are drawn one at a time. Where the draw
                // stands; the squares themselves say which are still hidden.
                'revealState' => $bingo->revealState($event, $card),
                // Which shapes count, so the page can draw the same lines the
                // server scores — a hint pointing at a diagonal on a
                // rows-only card would be a lie the grid tells.
                'winLines' => $card->winLines(),
                // A square not drawn yet is a blank to everyone but a host,
                // so nobody can farm it ahead of the draw. A host sees it in
                // full, marked hidden.
                'squares' => $card->squares->sortBy('position')->values()->map(fn ($square) => $card->hides($square) && ! $canEdit ? BingoService::hiddenSquare($square) : [
                    'id' => $square->id,
                    'position' => $square->position,
                    'hidden' => $card->hides($square),
                    'label' => $square->label(),
                    'iconUrl' => $square->task?->icon_url,
                    'points' => $square->points,
                    // "Only counts from N." On the square itself and in the
                    // claim dialog, so a manual claim is held to the bar the
                    // plugin is held to rather than to a rule in a Discord
                    // message somewhere.
                    'minQuantity' => $square->min_quantity,
                    'obtain' => $square->obtain,
                    // "Do this N times." The count is here and the running
                    // total is in `progress` below — the requirement is the
                    // same for everybody, how far along you are is not.
                    'requiredCount' => $square->required_count,
                    // For the editor: what is currently set, so opening a
                    // square shows its state rather than a blank form.
                    'titleOverride' => $square->title_override,
                    'isWildcard' => $square->is_wildcard,
                    'task' => $square->task,
                ]),
            ],
            // Keyed by position so the grid can colour a square by its state
            // without searching a list per cell.
            // The whole claim, not just its verdict. The square's dialog shows
            // what was submitted and what the host said back — a rejection
            // that explains nothing is the thing players complain about, and
            // a note left on an APPROVAL was being written and then thrown
            // away entirely.
            'claims' => $claims->map(fn ($claim) => [
                'id' => $claim->id,
                'status' => $claim->status,
                'completedVia' => $claim->completed_via,
                // Which character did it, for whoever submitted it. A team's
                // card is shared; the character is not the team's business.
                'rsn' => $claim->marked_by === Auth::id() ? $claim->rsn : null,
                'reviewNote' => $claim->review_note,
                'proofUrl' => $claim->proof_url,
                'note' => $claim->note,
                'reviewedAt' => $claim->reviewed_at?->toIso8601String(),
                // Who judged it, when it was a human rather than an
                // auto-approved RuneLite completion — see the withdrawal
                // refusal wording in BingoController::claim().
                'reviewedByName' => $claim->reviewedBy?->nickname ?: $claim->reviewedBy?->discord_username,
                'runeliteContext' => $claim->pluginCompletion?->reviewContext(),
            ]),
            'completed' => $approved,
            'competitorId' => $competitor['team_id'] ?? $competitor['user_id'] ?? null,
            // How far this viewer is toward each repeating square, keyed by
            // position. Per competitor, so it cannot ride the live channel
            // (see BingoChannel) — the page reloads this prop when the
            // stream says something moved.
            'progress' => app(TargetProgressService::class)->forCard($card, $competitor),
            // Who has this one square and who is on the way to it, fetched
            // when the dialog opens rather than shipped with the page — see
            // TargetDetailService. Optional, so a normal render and every
            // other partial reload never touch it.
            'squareDetail' => Inertia::optional(fn () => $this->squareDetail($card, $bingoNamesArePublic, $competitor, $canEdit)),
            // Who holds each square, for the faces on the grid. Same source
            // the live channel pushes, so a card that updates mid-event does
            // not disagree with the one that was rendered.
            // Every approved claim in order. Optional: only the claim order
            // and the replay need it.
            'timeline' => Inertia::optional(fn () => $bingo->timeline($card, $bingoNamesArePublic)),
            'summary' => Inertia::optional(fn () => app(EventSummaryService::class)->for($event, $bingoNamesArePublic)),
            'needsInvite' => app(BoardAccessService::class)->needsInvite($user, $event),
            'canStream' => ! $event->trashed() && app(BoardAccessService::class)->canSeeParticipants($user, $event),
            'approvedBy' => $bingoNamesArePublic
                ? $bingo->approvedBy($card)
                : self::withoutHolderNames($bingo->approvedBy($card)),
            'completedLines' => $bingo->completedLines($card->size, $approved, $card->winLines()),
            'hasWon' => $bingo->hasWon($card, $approved),
            'canPlay' => $competitor !== null,
            // Same pair the board page carries — a team bingo card is played
            // per team too, so joining one needs a team the same way.
            'needsTeam' => $user !== null && app(EventParticipationService::class)->needsTeam($user, $event),
            'teamOptions' => $user === null ? [] : app(EventParticipationService::class)->enterableTeams($user, $event),
            'teamEntry' => app(EventParticipationService::class)->teamEntry($user, $event),
            'joined' => ! $event->trashed() && app(EventParticipationService::class)->has($user, $event),
            'standings' => $bingoNamesArePublic
                ? $bingo->standings($event, $card)
                : self::withoutCompetitorNames($bingo->standings($event, $card)),
            // Hosts get the review queue on the same page as the card — a
            // separate screen for it would mean leaving the thing you are
            // judging to judge it.
            'pending' => $canEdit ? $bingo->pendingQueue($card) : [],
            'canEdit' => $canEdit,
            'quickFill' => $canEdit && $user->hasQuickFill(),
            'adminQuickFill' => $this->adminQuickFill($user, $event),
            'shareVisits' => $canEdit ? $event->share_visits : null,
            'webhookUrl' => $canEdit ? $event->discord_webhook_url : null,
            // Withheld the same way, for a plainer reason than the URL: this
            // is a warning about a settings field, so it only means anything
            // to somebody who can open that field.
            'webhookFailedAt' => $canEdit ? $event->discord_webhook_failed_at : null,
            'announcements' => $this->announcementSettings($event, $canEdit),
            'launchpad' => EventLaunchpad::for($event, $user, $canEdit),
            'viewingAsAdmin' => $user !== null && app(BoardAccessService::class)->isAdminOnlyView($user, $event),
            'adminEditUrl' => $user === null ? null : $this->adminEditUrl($user, $event),
        ]);
    }

    /**
     * The same, for a Snakes & Ladders tile.
     *
     * Keyed by position like its bingo twin, because that is what a tile is
     * called everywhere on the page — "tile 14", not a uuid.
     */
    private function tileDetail(Collection $tiles, bool $namesArePublic, ?PlayerBoard $playerBoard): ?array
    {
        $position = request()->integer('tile', -1);
        $tile = $tiles->firstWhere('position', $position);

        if ($tile === null) {
            return null;
        }

        return [
            'position' => $tile->position,
            ...app(TargetDetailService::class)->forTile(
                $tile,
                $namesArePublic,
                $playerBoard === null ? null : TargetProgressService::boardKey($playerBoard),
            ),
        ];
    }

    /**
     * The one square the detail dialog is open on, or null.
     *
     * Position rather than id: that is what the grid, the claims map and the
     * progress map are all keyed by, so the page asks for a square the same
     * way it talks about one everywhere else.
     */
    private function squareDetail(BingoCard $card, bool $namesArePublic, ?array $competitor, bool $canEdit): ?array
    {
        $position = request()->integer('square', -1);
        $square = $card->squares->firstWhere('position', $position);

        if ($square === null || ($card->hides($square) && ! $canEdit)) {
            return null;
        }

        return [
            'position' => $square->position,
            ...app(TargetDetailService::class)->forSquare(
                $square,
                $namesArePublic,
                $competitor === null ? null : TargetProgressService::bingoKey($competitor),
            ),
        ];
    }

    /**
     * The battle, plus what only this viewer's team may know: its own fleet
     * and its own claims.
     */
    private function showBattleship(Event $event, BattleshipService $battleship, EventFinishService $finishes): Response
    {
        $sea = $event->battleSea;
        $user = Auth::user();
        $access = app(BoardAccessService::class);
        $participation = app(EventParticipationService::class);
        $canEdit = $user?->canEditEvent($event) ?? false;
        $namesArePublic = $access->canSeeParticipants($user, $event);
        $team = $user !== null && $access->hasAccess($user, $event) ? $battleship->teamFor($event, $user) : null;
        $adminQuickFill = $this->adminQuickFill($user, $event);

        return Inertia::render('Events/Battleship', [
            'event' => $this->eventHeader($event),
            'battle' => $battleship->state($event, $sea, $namesArePublic),
            'squares' => $battleship->squares($sea, $canEdit || $adminQuickFill),
            'adminQuickFill' => $adminQuickFill,
            'myTeamId' => $team?->id,
            'isCaptain' => $team !== null && $battleship->isCaptain($team, $user),
            'fleet' => $team === null ? null : $battleship->fleetFor($sea, $team),
            'taskIcons' => $team === null ? [] : $battleship->taskIcons($sea),
            'claims' => (object) ($team === null ? [] : $battleship->claimsFor($sea, $team, $user)),
            'progress' => (object) app(TargetProgressService::class)->forSea($sea, $team),
            'finishes' => $finishes->places($event, $namesArePublic),
            'summary' => Inertia::optional(fn () => app(EventSummaryService::class)->for($event, $namesArePublic)),
            'pending' => $canEdit ? $battleship->pendingQueue($sea) : [],
            'settled' => $canEdit ? $battleship->settledClaims($sea) : [],
            'needsInvite' => $access->needsInvite($user, $event),
            'canStream' => $namesArePublic,
            'needsTeam' => $user !== null && $participation->needsTeam($user, $event),
            'teamOptions' => $user === null ? [] : $participation->enterableTeams($user, $event),
            'teamEntry' => app(EventParticipationService::class)->teamEntry($user, $event),
            'joined' => $participation->has($user, $event),
            'canEdit' => $canEdit,
            'shareVisits' => $canEdit ? $event->share_visits : null,
            'webhookUrl' => $canEdit ? $event->discord_webhook_url : null,
            'webhookFailedAt' => $canEdit ? $event->discord_webhook_failed_at : null,
            'announcements' => $this->announcementSettings($event, $canEdit),
            'launchpad' => EventLaunchpad::for($event, $user, $canEdit),
            'viewingAsAdmin' => $user !== null && $access->isAdminOnlyView($user, $event),
            'adminEditUrl' => $user === null ? null : $this->adminEditUrl($user, $event),
        ]);
    }

    /** The event as its own page shows it: the card, plus what the header says about it. */
    private function eventHeader(Event $event): array
    {
        return [
            ...EventCard::for($event),
            'art_title' => EventArtTitles::for(collect([$event]))[$event->id] ?? null,
            'participants' => $event->participants()->count(),
            'teams' => $event->eventTeams->count(),
        ];
    }

    private function showMetricRace(Event $event, EventStandingsService $standings): Response
    {
        $user = Auth::user();

        return Inertia::render('Events/SkillRace', [
            'event' => $this->eventHeader($event),
            // The initial paint. From here the SSE stream owns the table, so
            // this is a snapshot rather than the only delivery — and it means
            // the page is complete before any JavaScript runs, which matters
            // for SSR and for anyone the stream never reaches.
            'needsInvite' => app(BoardAccessService::class)->needsInvite($user, $event),
            'canStream' => ! $event->trashed() && app(BoardAccessService::class)->canSeeParticipants($user, $event),
            'standings' => app(BoardAccessService::class)->canSeeParticipants($user, $event)
                ? $standings->forEvent($event)
                : self::withoutCompetitorNames($standings->forEvent($event)),
            // Nothing to rank without an RSN — the hiscores are keyed by it.
            // The page prompts for one instead of silently leaving someone off
            // a leaderboard they think they entered.
            'osrsUsername' => $user?->osrs_username,
            'isParticipant' => ! $event->trashed() && (app(EventParticipationService::class)->has($user, $event)
                || $event->standings()->where('user_id', $user?->id)->exists()),
            'canEdit' => $user?->canEditEvent($event) ?? false,
            'shareVisits' => $user?->canEditEvent($event) ? $event->share_visits : null,
            'webhookUrl' => $user?->canEditEvent($event) ? $event->discord_webhook_url : null,
            'webhookFailedAt' => $user?->canEditEvent($event) ? $event->discord_webhook_failed_at : null,
            'announcements' => $this->announcementSettings($event, $user?->canEditEvent($event) ?? false),
            'launchpad' => EventLaunchpad::for($event, $user, $user?->canEditEvent($event) ?? false),
            'viewingAsAdmin' => $user !== null && app(BoardAccessService::class)->isAdminOnlyView($user, $event),
            'adminEditUrl' => $user === null ? null : $this->adminEditUrl($user, $event),
        ]);
    }

    /**
     * Direct invite-link join (GET /boards/{board}/join/{token}) — ported
     * from the old join/[token].vue. Unauthenticated visitors log in first —
     * on the login page, which offers Discord and email/password both; this
     * used to go straight to Discord, which an email account could not get
     * past. redirect()->intended() (Laravel's own mechanism, not a
     * hand-rolled localStorage flag like the old client-side version needed)
     * brings them right back here afterward.
     */
    public function joinByLink(Request $request, Event $event, string $token, EventParticipationService $participation): RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('login'));
        }

        try {
            // The full join, not just the access row. Somebody who followed an
            // invite link has said what they want plainly enough — asking them
            // to press Join on arrival would be asking twice.
            $participation->join($request->user(), $event, $token);
        } catch (ValidationException $e) {
            if ($participation->awaitsTeamChoice($request->user(), $event)) {
                return redirect()->route('events.show', [$event, 'join' => 1]);
            }

            return redirect()->route('events.show', $event)->with('board-save-error', collect($e->errors())->flatten()->first() ?? trans('events.join_failed'));
        }

        return redirect()->route('events.show', $event)
            ->with('board-save', trans('board.joined'));
    }

    /**
     * Ported from BoardsService::create() — the creator is always the owner
     * (isOwner: true); any other author IDs submitted become co-editors.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateBoards'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Required on create, unlike update. An event without a window
            // is not an event — the whole model (standings read over a
            // period, late bingo claims refused, upcoming/live/ended badges)
            // assumes one, and every path that reads a null date has to
            // invent a fallback. The form pre-fills today and a fortnight
            // out, so requiring them costs nobody a keystroke.
            //
            // update() keeps them nullable on purpose: events created before
            // this rule exist with null dates, and a required field on edit
            // would make those uneditable until someone guessed a window for
            // them. It enforces the pairing instead — see there.
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            // Only creatable types — a planned one is advertised in the UI
            // as coming soon, which is not the same as being selectable.
            'type' => ['nullable', Rule::in(Event::availableTo($request->user()))],
            // Required only for the types that race on one, and rejected
            // for the ones that don't — a Snakes & Ladders event carrying a
            // metric would be a value nothing ever reads.
            // Required for the types that race on one, and checked against
            // that type's own list: a boss name is not a valid skill race and
            // vice versa.
            'metric' => ['nullable', 'required_if:type,SKILL_RACE,DROP_RACE', Rule::in(Event::allMetrics())],
            'size' => ['required_if:type,SNAKES_LADDERS', 'in:SIZE_5X5,SIZE_7X7,SIZE_9X9'],
            'bingo_size' => ['nullable', 'integer', Rule::in(BingoCard::SIZES)],
            'win_condition' => ['nullable', Rule::in(BingoCard::WIN_CONDITIONS)],
            'line_bonus' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'requires_approval' => ['nullable', 'boolean'],
            'trust_runelite_completions' => ['nullable', 'boolean'],
            'lockout' => ['nullable', 'boolean'],
            'reveal' => ['nullable', 'boolean'],
            'reveal_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'reveal_every_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            // At least one shape, or "first line wins" is a condition no card
            // can ever meet.
            'win_lines' => ['nullable', 'array', 'min:1'],
            'win_lines.*' => [Rule::in(BingoCard::LINE_KINDS)],
            'free_shot_every' => ['nullable', 'integer', 'min:1', 'max:64'],
            'mode' => ['nullable', 'in:SOLO,TEAM'],
            // What happens when the first competitor gets home. Nullable
            // rather than defaulted here: the column's own default is
            // CONTINUE, and a create form that never showed the field for a
            // metric race should not have to send one.
            'finish_rule' => ['nullable', Rule::in(Event::FINISH_RULES)],
            'allow_alts' => ['sometimes', 'boolean'],
            'dice_roll_limit' => ['nullable', 'integer', 'min:1'],
            'is_listed' => ['nullable', 'boolean'],
            'access_mode' => ['nullable', 'in:OPEN,GUILD,INVITE'],
            // Conditionally required, because GUILD access with no guild is
            // not a restriction — it is an event nobody can join, saved
            // without complaint. The form labelled this "required" and the
            // server accepted it empty, which is the worst of both.
            'required_guild_id' => ['nullable', 'string', 'required_if:access_mode,GUILD'],
            'author_ids' => ['nullable', 'array'],
            'author_ids.*' => ['uuid', 'exists:users,id'],
            // Staged by BoardSettingsModal's Teams tab while the event is
            // still being created — there is no event id to POST them
            // against yet, so they ride along with the form that creates it.
            'team_ids' => ['nullable', 'array'],
            'team_ids.*' => ['uuid', 'exists:teams,id'],
            'new_teams' => ['nullable', 'array', 'max:50'],
            'new_teams.*.name' => ['required', 'string', 'max:255'],
            'new_teams.*.icon_url' => ['nullable', 'string'],
            'players_pick_team' => ['sometimes', 'boolean'],
            // Which template this started from, if any. Only its BOARD is
            // read here — the settings the form shows were applied in the
            // browser and arrive as ordinary fields, already validated above.
            // The layout cannot work that way: it is up to 81 rows written
            // after the event exists.
            'blueprint_id' => ['nullable', 'uuid', 'exists:event_blueprints,id'],
            'draft_id' => ['nullable', 'uuid'],
        ]);

        $teamIds = collect($data['team_ids'] ?? [])->unique();
        if (($data['mode'] ?? 'SOLO') === 'TEAM' && Team::visibleTo($request->user())->whereKey($teamIds)->count() !== $teamIds->count()) {
            throw ValidationException::withMessages(['team_ids' => trans('admin.team_not_available')]);
        }

        // One submission, two rows: the competition and its Snakes &
        // Ladders payload. EVENT_FIELDS / BOARD_FIELDS decide which half each
        // key belongs to, so the form stays one form.
        // Two teams, and the first to sink the other wins: neither is a choice.
        if (($data['type'] ?? null) === 'BATTLESHIP') {
            $data['mode'] = 'TEAM';
            $data['finish_rule'] = 'STOP';

            if ($teamIds->count() + count($data['new_teams'] ?? []) > 2) {
                throw ValidationException::withMessages(['team_ids' => trans('battleship.two_teams_only')]);
            }
        }

        $event = DB::transaction(function () use ($data, $request) {
            $event = Event::create([
                'id' => (string) str()->uuid(),
                ...collect($data)->only(self::EVENT_FIELDS)->toArray(),
                'type' => $data['type'] ?? 'SNAKES_LADDERS',
                'mode' => $data['mode'] ?? 'SOLO',
                'is_listed' => $data['is_listed'] ?? true,
                'access_mode' => $data['access_mode'] ?? 'OPEN',
                // Named rather than left to the column default, for the same
                // reason showBingo() names every card column: a freshly
                // created model carries what was passed to it and nothing
                // else, so a database default does not reach the instance
                // this request goes on to render from.
                'finish_rule' => $data['finish_rule'] ?? 'CONTINUE',
            ]);

            // Each type creates its own payload, or none. This is the seam
            // the event/board split exists for: a race has no grid, and a
            // bingo card is a different grid from a Snakes & Ladders board.
            if ($event->type === 'SNAKES_LADDERS') {
                $event->board()->create([
                    'id' => (string) str()->uuid(),
                    ...collect($data)->only(self::BOARD_FIELDS)->toArray(),
                ]);
            }

            if ($event->type === 'BINGO') {
                $card = $event->bingoCard()->create([
                    'id' => (string) str()->uuid(),
                    'size' => $data['bingo_size'] ?? 5,
                    'win_condition' => $data['win_condition'] ?? 'LINE',
                    'win_lines' => $data['win_lines'] ?? BingoCard::LINE_KINDS,
                    'line_bonus' => $data['line_bonus'] ?? 0,
                    // Defaults to on, matching the column default: a card
                    // nobody checks is a shared checklist, not a competition.
                    'requires_approval' => $data['requires_approval'] ?? true,
                    // Owner's call 2026-09-17: new cards trust RuneLite
                    // completions by default, matching the column default —
                    // named rather than left to it for the same reason
                    // every other field here is.
                    'trust_runelite_completions' => $data['trust_runelite_completions'] ?? true,
                    'lockout' => $data['lockout'] ?? false,
                    // Limit and timer only mean something with reveal on.
                    'reveal' => $data['reveal'] ?? false,
                    'reveal_limit' => ($data['reveal'] ?? false) ? ($data['reveal_limit'] ?? null) : null,
                    'reveal_every_minutes' => ($data['reveal'] ?? false) ? ($data['reveal_every_minutes'] ?? null) : null,
                ]);

                // Filled out immediately, unlike S&L tiles which appear on
                // first edit: a bingo card has to be clickable the moment it
                // exists, and a missing row renders as a hole in the grid.
                app(BingoService::class)->ensureSquares($card);
            }

            if ($event->type === 'BATTLESHIP') {
                app(BattleshipService::class)->ensureSquares($event->battleSea()->create([
                    'size' => 8,
                    'requires_approval' => $data['requires_approval'] ?? true,
                    'trust_runelite_completions' => $data['trust_runelite_completions'] ?? true,
                    'free_shot_every' => array_key_exists('free_shot_every', $data) ? $data['free_shot_every'] : 10,
                ]));
            }

            $extraAuthorIds = collect($data['author_ids'] ?? [])
                ->reject(fn ($id) => $id === $request->user()->id)
                ->unique();

            BoardAuthor::insert([
                ['id' => (string) str()->uuid(), 'event_id' => $event->id, 'user_id' => $request->user()->id, 'is_owner' => true],
                ...$extraAuthorIds->map(fn ($id) => [
                    'id' => (string) str()->uuid(), 'event_id' => $event->id, 'user_id' => $id, 'is_owner' => false,
                ])->all(),
            ]);

            // Same rows addTeam() would write one at a time afterwards, and
            // only for a TEAM event — a solo event carrying team assignments
            // would be rows nothing ever reads. unique() because the form
            // could submit the same id twice and the pivot has no constraint
            // stopping it.
            $teamIds = collect($data['team_ids'] ?? [])->unique();
            if ($event->mode === 'TEAM' && $teamIds->isNotEmpty()) {
                BoardTeam::insert($teamIds->map(fn ($id) => [
                    'id' => (string) str()->uuid(), 'event_id' => $event->id, 'team_id' => $id,
                ])->all());
            }

            if ($event->mode === 'TEAM') {
                foreach ($data['new_teams'] ?? [] as $team) {
                    $this->createEventTeam($event, $team);
                }
            }

            // The board the template brought with it, if it brought one.
            // After the payload rows exist, because a tile needs a board and
            // a square needs a card — and scoped to what this person may
            // actually start from, or a guessed id would be a way to read
            // another clan's layout.
            $blueprint = $data['blueprint_id'] ?? null
                ? EventBlueprint::whereKey($data['blueprint_id'])->visibleTo($request->user())->first()
                : null;

            $blueprint?->applyLayoutTo($event->fresh());

            if ($data['draft_id'] ?? null) {
                EventDraft::where('user_id', $request->user()->id)->whereKey($data['draft_id'])->delete();
            }

            return $event;
        });

        app(EventNotificationService::class)->hostsAdded($event, $data['author_ids'] ?? [], $request->user());

        // ?setup=tiles opens the tile list editor on arrival. A board is
        // created empty, and "now go and turn on edit mode and click 49
        // squares" is not a next step anybody guesses — so the step that
        // actually finishes the job is offered rather than waited for. It is
        // a query parameter rather than a flash so a reload keeps it, and
        // dismissing the dialog clears it. A race has nothing to fill in.
        return redirect()
            ->route('events.show', $event->needsMetric() ? ['event' => $event] : ['event' => $event, 'setup' => 'tiles'])
            ->with('board-save', trans('admin.board_created'));
    }

    /**
     * Ported from BoardsService::update() — author sync preserves existing
     * owners (they can't be replaced via this bulk update), same as the
     * original transaction: delete all non-owner authors, recreate the
     * submitted set minus anyone who's already an owner.
     */
    public function update(Request $request, Event $event, bool $asAdmin = false): RedirectResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Nullable, unlike create — see the note there. What IS enforced
            // is the pairing: a start with no end is the one combination
            // that reads as a mistake rather than as "no dates set", since
            // every date-aware rule in the app keys off the end.
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'required_with:start_date', 'after_or_equal:start_date'],
            // Immutable after creation. The type decides which payload table
            // holds the event, and neither direction survives a swap: turning
            // a board event into a race orphans its board, its tiles and
            // everyone's progress, and turning a race into a board event
            // leaves it with no board at all — an empty grid nobody can play.
            // Rebuilding the payload silently is worse than refusing, because
            // one of those directions destroys data.
            'type' => [
                'sometimes',
                Rule::in(Event::availableTypes()),
                fn ($attribute, $value, $fail) => $value === $event->type
                    ? null
                    : $fail(trans('validation.event_type_immutable')),
            ],
            'metric' => ['nullable', Rule::in(Event::allMetrics())],
            'size' => ['sometimes', 'nullable', 'in:SIZE_5X5,SIZE_7X7,SIZE_9X9'],
            // A bingo event's card settings ride the same form as the rest
            // of its settings, so the edit modal holds the whole event
            // rather than sending people to a second place for the half of
            // it that decides how the card is won.
            //
            // `nullable` as well as `sometimes`, which is the difference
            // between working and not: one form carries every type's fields,
            // so editing a Snakes & Ladders event submits bingo_size as
            // null. `sometimes` only skips a key that is ABSENT — a present
            // null is validated, so every non-bingo save failed with "the
            // card size field must be an integer" about a card the event
            // does not have. The client drops them too; this is the half
            // that has to hold.
            'bingo_size' => ['sometimes', 'nullable', 'integer', Rule::in(BingoCard::SIZES)],
            'win_condition' => ['sometimes', 'nullable', Rule::in(BingoCard::WIN_CONDITIONS)],
            'line_bonus' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
            'requires_approval' => ['sometimes', 'nullable', 'boolean'],
            'trust_runelite_completions' => ['sometimes', 'nullable', 'boolean'],
            'lockout' => ['sometimes', 'nullable', 'boolean'],
            'reveal' => ['sometimes', 'nullable', 'boolean'],
            'reveal_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'reveal_every_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10080'],
            'win_lines' => ['sometimes', 'nullable', 'array', 'min:1'],
            'win_lines.*' => [Rule::in(BingoCard::LINE_KINDS)],
            'free_shot_every' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:64'],
            'mode' => ['sometimes', 'in:SOLO,TEAM'],
            'players_pick_team' => ['sometimes', 'boolean'],
            // Editable mid-event on purpose: a host who set out to run a
            // race and finds half the clan still playing can let it run on,
            // and one who wants to call it can say so. Changing the rule
            // does NOT reopen an event that a finish already closed — see
            // EventFinishService.
            'finish_rule' => ['sometimes', 'nullable', Rule::in(Event::FINISH_RULES)],
            // Fixed from the start date on: switching it mid-event would add
            // characters to a race, or take some away, that nobody agreed to.
            'allow_alts' => ['sometimes', 'boolean', fn ($attribute, $value, $fail) => $event->altsLocked() && (bool) $value !== $event->allow_alts
                ? $fail(trans('validation.allow_alts_locked'))
                : null],
            'dice_roll_limit' => ['nullable', 'integer', 'min:1'],
            'is_listed' => ['sometimes', 'boolean'],
            'access_mode' => ['sometimes', 'in:OPEN,GUILD,INVITE'],
            'required_guild_id' => ['nullable', 'string', 'required_if:access_mode,GUILD'],
            'author_ids' => ['nullable', 'array'],
            'author_ids.*' => ['uuid', 'exists:users,id'],
            // Not a plain `url` rule: the app POSTs to whatever this says, so
            // anything accepted here is a request the server will make on a
            // host's say-so. Only Discord's own webhook endpoints — the same
            // check the announcer repeats before every post.
            'discord_webhook_url' => ['sometimes', 'nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                if (filled($value) && ! DiscordAnnouncer::isValidUrl($value)) {
                    $fail(trans('validation.discord_webhook_invalid'));
                }
            }],
            // Whitelisted against the catalogue for THIS event's type, so a
            // request cannot store a bingo trigger on a skill race — the
            // announcer would refuse it anyway, but a stored value nothing
            // will ever read is a lie the settings tab would render back.
            'discord_announcements' => ['sometimes', 'array'],
            'discord_announcements.*' => [Rule::in(AnnouncementTrigger::forType($event->type))],
        ]);

        // Outside the transaction and before it, because it can refuse: a
        // shrink that would delete somebody's completions is rejected as a
        // validation error rather than half-applied alongside the rest.
        if ($event->type === 'BINGO' && $event->bingoCard) {
            if ($refusal = app(BingoService::class)->lockoutChangeRefusal($event->bingoCard, $data['lockout'] ?? null)) {
                throw ValidationException::withMessages(['lockout' => $refusal]);
            }

            if ($refusal = app(BingoService::class)->revealChangeRefusal($event->bingoCard, $data['reveal'] ?? null)) {
                throw ValidationException::withMessages(['reveal' => $refusal]);
            }

            $cardChanges = collect($data)
                ->only(['bingo_size', 'win_condition', 'line_bonus', 'requires_approval', 'trust_runelite_completions', 'lockout', 'reveal', 'reveal_limit', 'reveal_every_minutes', 'win_lines'])
                // Nulls are "not submitted for this type", not "clear it" —
                // see the nullable note on the rules above. Except the reveal
                // limit and timer, where null is "none" and sent on purpose.
                ->reject(fn ($value, $key) => $value === null && ! in_array($key, ['reveal_limit', 'reveal_every_minutes'], true))
                ->mapWithKeys(fn ($value, $key) => [$key === 'bingo_size' ? 'size' : $key => $value])
                ->all();

            if ($cardChanges !== [] && ! app(BingoService::class)->applyCardSettings($event->bingoCard, $cardChanges)) {
                throw ValidationException::withMessages(['bingo_size' => trans('bingo.cannot_shrink')]);
            }
        }

        // The form always sends the editor list, so a co-host saving other
        // settings resubmits it unchanged; only an actual change is refused.
        if ($event->type === 'BATTLESHIP' && $event->battleSea) {
            $data = $this->battleshipChanges($event, $data);
        }

        if (array_key_exists('author_ids', $data) && ! $asAdmin && ! $request->user()->isEventOwner($event)) {
            $ownerIds = $event->authors()->where('is_owner', true)->pluck('user_id');
            $current = $event->authors()->where('is_owner', false)->pluck('user_id')->sort()->values();
            $submitted = collect($data['author_ids'])->diff($ownerIds)->unique()->sort()->values();

            if ($current->all() !== $submitted->all()) {
                throw ValidationException::withMessages(['author_ids' => trans('admin.editors_owner_only')]);
            }

            unset($data['author_ids']);
        }

        $hostsBefore = $event->authors()->pluck('user_id');

        DB::transaction(function () use ($data, $event) {
            if (array_key_exists('author_ids', $data)) {
                $ownerIds = $event->authors()->where('is_owner', true)->pluck('user_id');

                $event->authors()->where('is_owner', false)->delete();

                $newNonOwnerIds = collect($data['author_ids'])->diff($ownerIds);
                if ($newNonOwnerIds->isNotEmpty()) {
                    BoardAuthor::insertOrIgnore($newNonOwnerIds->map(fn ($id) => [
                        'id' => (string) str()->uuid(), 'event_id' => $event->id, 'user_id' => $id, 'is_owner' => false,
                    ])->all());
                }
            }

            // Before the write, so `isDirty` compares against what is
            // currently stored rather than against what we just saved.
            $event->fill(collect($data)->only(self::EVENT_FIELDS)
                // Same null-means-absent rule the card and board fields use
                // below: one form carries every type's fields, so editing a
                // skill race submits `finish_rule` as null — and a null
                // written here would blank a column whose whole job is to
                // always hold one of two words.
                ->reject(fn ($value, $key) => $value === null && $key === 'finish_rule')
                ->toArray());

            // A standing is a measurement over a window. Move a date or the
            // metric and every row is still displayed, still ranked, and no
            // longer true — so the event is marked stale and the race page
            // says so until somebody pulls fresh numbers. Not re-synced here:
            // a forty-entrant race is forty outbound requests to somebody
            // else's API, which a form submit does not get to decide.
            //
            // Only once something has actually been read, though. The banner
            // says "these numbers are out of date", and a race nobody has
            // entered has no numbers to be out of date — a host setting the
            // dates on an event they just created was warned about stale
            // standings while the table beside it still read "Numbers not
            // read yet". Rows that exist but were never synced count as
            // nothing read: they hold no measurement either.
            if ($event->needsMetric()
                && $event->isDirty(Event::MEASUREMENT_FIELDS)
                && $event->hasReadStandings()
            ) {
                $event->standings_stale_since = now();
            }

            $event->save();

            // Same null-means-absent rule as the card fields above: a bingo
            // event's form submits `size` (the S&L enum) as null.
            $boardChanges = collect($data)->only(self::BOARD_FIELDS)
                ->reject(fn ($value, $key) => $value === null && $key === 'size')
                ->toArray();
            if ($boardChanges !== [] && $event->board) {
                $event->board->update($boardChanges);
            }
        });

        if (array_key_exists('author_ids', $data)) {
            app(EventNotificationService::class)->hostsAdded(
                $event,
                $event->authors()->pluck('user_id')->diff($hostsBefore),
                $request->user(),
            );
        }

        return back()->with('board-save', trans('admin.board_updated'));
    }

    /**
     * The sea's share of a settings save. The rules both captains agreed to
     * play by hold still once the tasks are on the sea, and once the fleets
     * have been shown the battle cannot be stretched open again.
     */
    private function battleshipChanges(Event $event, array $data): array
    {
        $sea = $event->battleSea;
        $data = collect($data)->except(['mode', 'finish_rule'])->all();

        if (array_key_exists('start_date', $data) && blank($data['start_date'])) {
            throw ValidationException::withMessages(['start_date' => trans('validation.start_date_required')]);
        }

        if ($sea->isDealt()) {
            if (isset($data['start_date']) && ! $event->start_date->equalTo($data['start_date'])) {
                throw ValidationException::withMessages(['start_date' => trans('battleship.start_locked')]);
            }

            if (array_key_exists('end_date', $data) && $event->isEnded() && ! $event->end_date?->equalTo($data['end_date'] ?? '')) {
                throw ValidationException::withMessages(['end_date' => trans('battleship.no_reopen')]);
            }

            if (array_key_exists('free_shot_every', $data) && (int) $data['free_shot_every'] !== (int) $sea->free_shot_every) {
                throw ValidationException::withMessages(['free_shot_every' => trans('battleship.free_shots_locked')]);
            }
        }

        $sea->update(collect($data)
            ->only(['requires_approval', 'trust_runelite_completions', 'free_shot_every'])
            ->reject(fn ($value, $key) => $value === null && $key !== 'free_shot_every')
            ->all());

        return $data;
    }

    /**
     * Put the event on hold, or take it off hold again.
     *
     * Its own endpoint rather than a field on update(), for the same reason
     * `paused_at` is not fillable: this is an announcement, not a setting. It
     * mails everybody who joined, it writes an audit entry, and it is the one
     * button in the settings modal whose effect is felt by other people
     * immediately — none of which belongs riding along inside a save that
     * also renamed the event.
     *
     * A host action, not an owner one: anyone trusted to edit the event is
     * trusted to stop it, and the person who notices the problem at 2am is
     * rarely the person whose name is on it.
     */
    public function pause(
        Request $request,
        Event $event,
        EventNotificationService $notifier,
        bool $asAdmin = false,
    ): RedirectResponse {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $data = $request->validate([
            'paused' => ['required', 'boolean'],
            // Opt-out, not opt-in. The default is the behaviour that serves
            // the players — being told the event they are in has stopped —
            // and a host who is only flipping this to fix a typo in the
            // rules can uncheck it.
            'notify' => ['sometimes', 'boolean'],
            // One line, and only on the way in. "Paused" says a claim will
            // not be accepted; it does not say "we are waiting on a
            // screenshot from team B", which is the thing the clan is
            // actually asking in Discord. Capped at a sentence because it
            // renders on a banner and inside an email.
            'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        $paused = (bool) $data['paused'];

        // Idempotent, and quietly so: a double-click must not send a second
        // round of mail to everyone.
        if ($paused === $event->isPaused()) {
            return back();
        }

        $event->forceFill([
            'paused_at' => $paused ? now() : null,
            // Cleared on resume rather than kept as history: it describes why
            // the event is stopped right now, and a stale reason on a running
            // event would be worse than none.
            'pause_reason' => $paused ? ($data['reason'] ?? null) : null,
        ])->save();

        // Left out by the Resume button on the event page, which has no
        // checkbox: nobody hears of a resume whose pause was kept quiet.
        $notify = $data['notify'] ?? ($paused || $this->wasAnnounced($event, 'event.paused'));

        AuditLog::record($paused ? 'event.paused' : 'event.resumed', $event, ['notified' => (bool) $notify]);

        $message = trans($paused ? 'events.paused_confirmed' : 'events.resumed_confirmed');

        if ($notify) {
            $counts = $notifier->announce(
                $event,
                $paused ? EventStatusChanged::PAUSED : EventStatusChanged::RESUMED,
                $request->user(),
            );

            $message .= ' '.$this->notifiedSummary($counts);
        } else {
            $notifier->silence($event);
        }

        return back()->with('board-save', $message);
    }

    /** Whether the last time this happened to the event, the people who joined were told. */
    private function wasAnnounced(Event $event, string $action): bool
    {
        $last = AuditLog::where(['action' => $action, 'target_id' => $event->id])
            ->latest()
            ->orderByDesc('id')
            ->first();

        return $last?->metadata['notified'] ?? true;
    }

    /**
     * Call it: results final, nothing more counts.
     *
     * The manual twin of what the first finish does on its own under the
     * STOP rule — same `closed_at` column, same audit action, same
     * announcement — which is exactly why it is a button rather than a
     * feature. An event that has been closed reads as ended everywhere:
     * `Event::isEnded()` folds the column in, so rolling, claiming, ticking
     * a tile and joining all refuse without a single new check, and
     * `eventStatus()` in board.js shuts the matching controls.
     *
     * Reversible, and therefore a host action rather than an owner one —
     * the same line pause() draws. Deleting is the irreversible one and
     * stays with the owner.
     */
    public function close(
        Request $request,
        Event $event,
        EventNotificationService $notifier,
        EventFinishService $finishes,
        bool $asAdmin = false,
    ): RedirectResponse {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $data = $request->validate([
            'closed' => ['required', 'boolean'],
            // Opt-out, same as pause: "the event is over" is the single
            // thing participants most need to hear, and a host correcting a
            // misclick thirty seconds later can uncheck it.
            'notify' => ['sometimes', 'boolean'],
        ]);

        $closed = (bool) $data['closed'];

        // Idempotent and quiet, same as pause: a double-click must not send
        // a second round of "it is over" to everybody.
        if ($closed === $event->isClosed()) {
            return back();
        }

        if (! $closed && $event->battleSea?->isDealt()) {
            return back()->with('board-save-error', trans('battleship.no_reopen'));
        }

        $finishes->close($event, $closed);

        $message = trans($closed ? 'events.closed_confirmed' : 'events.reopened_confirmed');

        if ($data['notify'] ?? true) {
            $counts = $notifier->announce(
                $event,
                $closed ? EventStatusChanged::ENDED : EventStatusChanged::REOPENED,
                $request->user(),
            );

            // A race has no finishers to announce, so "it ended" was the last
            // thing its channel ever heard — and never who won. Separate from
            // the status post rather than folded into it: they are two
            // sentences, and a host can want one without the other.
            if ($closed && $event->needsMetric()) {
                app(RaceAnnouncer::class)->final($event);
            }

            $message .= ' '.$this->notifiedSummary($counts);
        } else {
            $notifier->silence($event);
        }

        return back()->with('board-save', $message);
    }

    /**
     * Soft-deleted, and announced first.
     *
     * The announcement has to happen before the delete: it reads the
     * participant list and the title off a row that is about to disappear
     * from every default query, and the mail is queued, so by the time it
     * sends there is nothing to look up. Same reason the audit entry goes
     * first — AuditLog::record() resolves the label from the live model.
     */
    /**
     * The way in for an admin who has no other one.
     *
     * On the public side an admin is an ordinary user, so on an event they
     * do not host there are no host controls at all — correct, and until now
     * silent: nothing on the page said the power exists elsewhere, so it
     * read as missing buttons. Reported exactly that way.
     *
     * Null for everybody else, including an admin who DOES host the event —
     * they already have the ordinary controls and do not need to reach for
     * the admin ones.
     */
    private function adminEditUrl(?User $user, Event $event): ?string
    {
        if ($user === null || ! $user->isAdmin() || $event->trashed() || $user->canEditEvent($event)) {
            return null;
        }

        return route('admin.events').'?event='.$event->id;
    }

    /** Whether this admin may change what a tile asks for on somebody else's event, from the page itself. */
    private function adminQuickFill(?User $user, Event $event): bool
    {
        return $this->adminEditUrl($user, $event) !== null && $user->hasQuickFill();
    }

    /**
     * Null for a non-editor, same as the webhook URL beside it: it describes
     * a form only a host can open.
     *
     * @return array{chosen: list<string>, available: list<array{key: string, icon: string}>}|null
     */
    private function announcementSettings(Event $event, bool $canEdit): ?array
    {
        return $canEdit ? AnnouncementTrigger::settingsFor($event) : null;
    }

    public function destroy(
        Request $request,
        Event $event,
        EventNotificationService $notifier,
        bool $asAdmin = false,
    ): RedirectResponse {
        $this->assertOwnsEvent($request->user(), $event, $asAdmin);

        $notify = $request->boolean('notify', true);

        $counts = $notify
            ? $notifier->announce($event, EventStatusChanged::CANCELLED, $request->user())
            : null;

        if (! $notify) {
            $notifier->silence($event);
        }

        AuditLog::record('event.deleted', $event, ['participants' => $event->participants()->count(), 'notified' => $notify]);

        $event->delete();

        $message = trans('admin.board_deleted');

        if ($counts !== null) {
            $message .= ' '.$this->notifiedSummary($counts);
        }

        // A host goes back to the events hub, because the page they were on
        // no longer exists. An admin stays in the admin list — that is where
        // they were working, it is the only place the deleted event is still
        // visible, and it is where they would go to put it back.
        return $asAdmin
            ? back()->with('board-save', $message)
            : redirect()->route('events.index')->with('board-save', $message);
    }

    /**
     * Put a deleted event back, for its owner or an admin.
     *
     * Announced to everybody who was told it was cancelled, which would
     * otherwise stay the last word. A quiet delete is undone quietly.
     */
    public function restore(Event $event, BoardAccessService $access, EventNotificationService $notifier): RedirectResponse
    {
        abort_unless($event->trashed() && $access->canSeeDeleted(Auth::user(), $event), 404);

        $event->restore();

        AuditLog::record('event.restored', $event);

        if ($this->wasAnnounced($event, 'event.deleted')) {
            $notifier->announce($event, EventStatusChanged::RESTORED, Auth::user());
        }

        return back()->with('board-save', trans('admin.event_restored'));
    }

    /**
     * How many of the people who joined could actually be reached.
     *
     * Said out loud rather than left to be assumed, because the answer is
     * usually "about half": Discord login never asks for an email address
     * (see EventNotificationService), so a host announcing a cancellation to
     * thirty players is often announcing it to fourteen.
     *
     * @param  array{sent: int, total: int, skipped: string|null}  $counts
     */
    private function notifiedSummary(array $counts): string
    {
        // Said first when it happened, because it is the line that reaches
        // everybody: a clan's Discord channel has the players the mail does
        // not. Only mentioned when a webhook is actually configured, so an
        // event without one does not read as having failed to post.
        $discord = ($counts['discord'] ?? false) ? ' '.trans('events.notified_discord') : '';

        if ($counts['total'] === 0) {
            return trans('events.notified_nobody_joined').$discord;
        }

        if ($counts['skipped'] !== null) {
            return trans('events.notified_'.$counts['skipped']).$discord;
        }

        if ($counts['sent'] === 0) {
            return trans('events.notified_none', ['total' => $counts['total']]).$discord;
        }

        return trans('events.notified_some', ['sent' => $counts['sent'], 'total' => $counts['total']]).$discord;
    }

    /**
     * JSON, for BoardSettingsModal's Teams tab (same fetch()-not-Inertia
     * pattern as invites — the modal isn't a page component). Returns both
     * the board's currently-assigned teams and the set of other teams the
     * current user could add, using the same guild-based visibility rule as
     * TeamController::index().
     */
    public function teamsIndex(Request $request, Event $event, bool $asAdmin = false): JsonResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $assignedTeamIds = $event->eventTeams()->pluck('team_id');

        return response()->json([
            // Already assigned, so already this event's business — listed
            // whether or not the viewer could otherwise see them, or a host
            // could not remove a team somebody else attached.
            'assigned' => $event->eventTeams()->with(['team' => fn ($q) => $q->withCount('members')])->get()->pluck('team'),
            'available' => Team::query()
                ->where(fn ($q) => $q->where(fn ($visible) => $visible->visibleTo($request->user()))->orWhere('event_id', $event->id))
                ->whereNotIn('id', $assignedTeamIds)
                ->orderBy('name')
                ->get(['id', 'name', 'guild_name', 'event_id']),
        ]);
    }

    /** Ported from BoardsService::addTeamToBoard() — idempotent (upsert). */
    public function addTeam(Request $request, Event $event, bool $asAdmin = false): RedirectResponse|JsonResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        $data = $request->validate([
            'team_id' => ['required_without:name', 'uuid', 'exists:teams,id'],
            'name' => ['required_without:team_id', 'string', 'max:255'],
            'icon_url' => ['nullable', 'string'],
        ]);

        if (! isset($data['team_id'])) {
            if ($refusal = app(BattleshipService::class)->teamChangeRefusal($event, '')) {
                throw ValidationException::withMessages(['name' => trans($refusal)]);
            }

            $team = DB::transaction(fn () => $this->createEventTeam($event, $data));

            return $request->expectsJson()
                ? response()->json(['added' => true, 'id' => $team->id])
                : back()->with('board-save', trans('admin.team_added'));
        }

        abort_unless(
            Team::whereKey($data['team_id'])->where('event_id', $event->id)->exists()
                || Team::visibleTo($request->user())->whereKey($data['team_id'])->exists()
                || ($asAdmin && Team::whereKey($data['team_id'])->whereNull('event_id')->exists()),
            403,
        );

        if ($refusal = app(BattleshipService::class)->teamChangeRefusal($event, $data['team_id'])) {
            throw ValidationException::withMessages(['team_id' => trans($refusal)]);
        }

        BoardTeam::firstOrCreate(
            ['event_id' => $event->id, 'team_id' => $data['team_id']],
            ['id' => (string) str()->uuid()],
        );

        // Target is the board, scope is the team — so this shows up both
        // under the board and when filtering the team's own clan.
        AuditLog::record('board.team_added', $event, [], Team::find($data['team_id']));

        if ($request->expectsJson()) {
            return response()->json(['added' => true]);
        }

        return back()->with('board-save', trans('admin.team_added'));
    }

    /**
     * A team that exists for this event only. Its hosts run it, nobody is in it yet.
     *
     * @param  array{name: string, icon_url?: ?string}  $data
     */
    private function createEventTeam(Event $event, array $data): Team
    {
        $team = Team::create(['name' => $data['name'], 'icon_url' => $data['icon_url'] ?? null, 'event_id' => $event->id]);
        BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);

        AuditLog::record('board.team_added', $event, [], $team);

        return $team;
    }

    /** Ported from BoardsService::removeTeamFromBoard(). */
    public function removeTeam(Request $request, Event $event, Team $team, bool $asAdmin = false): RedirectResponse|JsonResponse
    {
        $this->assertCanEditEvent($request->user(), $event, $asAdmin);

        if ($refusal = app(BattleshipService::class)->teamChangeRefusal($event)) {
            throw ValidationException::withMessages(['team_id' => trans($refusal)]);
        }

        BoardTeam::where('event_id', $event->id)->where('team_id', $team->id)->delete();
        $event->battleSea?->ships()->where('team_id', $team->id)->delete();

        AuditLog::record('board.team_removed', $event, [], $team);

        // One somebody is in, or has played with, stays around to be put back.
        if ($team->event_id === $event->id && ! $team->members()->exists() && ! $team->hasPlayed()) {
            $team->delete();
        }

        // Never a redirect to fetch(): it follows a 302 with the same method,
        // so back() turned this DELETE into DELETE /events/{event} and the
        // owner's whole event was deleted.
        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        return back()->with('board-save', trans('admin.team_removed'));
    }

    /**
     * The Discord servers this account is in, for the GUILD access picker.
     *
     * The form used to ask for the server id as free text — an 18-digit
     * snowflake nobody knows by heart, for a value already synced on every
     * Discord login. JSON over fetch() rather than an Inertia prop because
     * only one tab of one modal ever needs it.
     *
     * Ordered by what this account has actually used, most recent first, then
     * alphabetically for the rest — a Discord account in thirty servers gets
     * an alphabetical list where the two servers they run events in are
     * wherever the alphabet put them. See guildRecency().
     *
     * `icon_url` is built here rather than in the three components that render
     * this list, because the CDN path is a fact about Discord and not about
     * any one picker. `guild_icon` stores the hash Discord's guild payload
     * carries, not a URL — an animated icon is prefixed `a_` and served as a
     * gif, everything else as a png.
     */
    public function myGuilds(Request $request): JsonResponse
    {
        $recency = $this->guildRecency($request->user()->id);

        // Used servers first, most recent at the top; the untouched remainder
        // keeps the alphabetical order the query already gave it.
        [$used, $untouched] = UserGuild::where('user_id', $request->user()->id)
            ->orderBy('guild_name')
            ->get(['guild_id', 'guild_name', 'guild_icon'])
            ->partition(fn (UserGuild $guild) => isset($recency[$guild->guild_id]));

        $guilds = $used
            ->sortByDesc(fn (UserGuild $guild) => $recency[$guild->guild_id])
            ->concat($untouched)
            ->values()
            ->map(fn (UserGuild $guild) => [
                'id' => $guild->guild_id,
                'name' => $guild->guild_name,
                'icon' => $guild->guild_icon,
                'icon_url' => DiscordCdn::guildIcon($guild->guild_id, $guild->guild_icon),
                'used_at' => $recency[$guild->guild_id] ?? null,
            ]);

        return response()->json(['guilds' => $guilds]);
    }

    /**
     * When this account last did something with each Discord server, as a
     * timestamp string per guild id.
     *
     * Three separate signals rather than one, because "used" has three
     * shapes here and no single table holds them: a team you are in, an event
     * you author, and a blueprint you saved for a server. Kept as three cheap
     * keyed lookups merged in PHP instead of a union query — the row counts
     * are per-user and small, and the merge rule (take the latest) is clearer
     * written out than expressed in SQL.
     *
     * @return array<string, string>
     */
    private function guildRecency(string $userId): array
    {
        $sources = [
            // Teams this account belongs to, dated from when it joined.
            DB::table('team_members')
                ->join('teams', 'teams.id', '=', 'team_members.team_id')
                ->where('team_members.user_id', $userId)
                ->whereNotNull('teams.guild_id')
                ->pluck('team_members.created_at', 'teams.guild_id'),

            // Events this account authors, dated from when they were created.
            DB::table('board_authors')
                ->join('events', 'events.id', '=', 'board_authors.event_id')
                ->where('board_authors.user_id', $userId)
                ->whereNotNull('events.required_guild_id')
                ->pluck('events.created_at', 'events.required_guild_id'),

            // Blueprints this account saved for a specific server.
            DB::table('event_blueprints')
                ->where('created_by', $userId)
                ->whereNotNull('guild_id')
                ->pluck('created_at', 'guild_id'),
        ];

        $recency = [];

        foreach ($sources as $source) {
            foreach ($source as $guildId => $usedAt) {
                // pluck() keyed by a column keeps only the last row per key,
                // so each source has already collapsed itself; this only has
                // to pick a winner across the three.
                if ($usedAt !== null && (! isset($recency[$guildId]) || $usedAt > $recency[$guildId])) {
                    $recency[$guildId] = (string) $usedAt;
                }
            }
        }

        return $recency;
    }
}
