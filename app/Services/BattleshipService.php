<?php

namespace App\Services;

use App\Models\BattleSea;
use App\Models\BattleShip;
use App\Models\BattleShot;
use App\Models\BattleSquare;
use App\Models\Event;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\RuneliteName;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The rules of a Battleship event.
 *
 * Both teams play the same grid of tasks. Finishing the task on a square
 * fires at that square in the other team's waters. A floating ship is a
 * secret: state() is the only thing that turns ships into something a
 * browser gets, and it hands out sunk ones until the battle is over.
 */
class BattleshipService
{
    public function __construct(private readonly RandomTaskPicker $picker) {}

    /** One row per square of the sea, so there is a task list to fill. */
    public function ensureSquares(BattleSea $sea): void
    {
        $missing = array_diff(range(0, $sea->squareCount() - 1), $sea->squares()->pluck('position')->all());
        $now = now();

        BattleSquare::insert(array_map(fn (int $position) => [
            'id' => (string) str()->uuid(),
            'battle_sea_id' => $sea->id,
            'position' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values($missing)));
    }

    /**
     * @param  array<int, int>|null  $positions  only these squares, or every empty one
     * @return array{filled: int, left: int}
     */
    public function fill(BattleSea $sea, ?array $positions = null): array
    {
        return DB::transaction(function () use ($sea, $positions) {
            $squares = $sea->squares()->orderBy('position')->get();
            $targets = $squares->filter(fn (BattleSquare $square) => $positions === null
                ? $square->task_id === null && blank($square->title_override)
                : in_array($square->position, $positions, true))->values();
            $taskIds = $this->picker->pickUnused($targets->count(), $squares->pluck('task_id'));
            $counts = $this->picker->counts($taskIds);

            foreach ($taskIds as $i => $taskId) {
                $targets[$i]->update(['task_id' => $taskId, 'title_override' => null, 'min_quantity' => 1, 'required_count' => $counts[$taskId]]);
            }

            return ['filled' => count($taskIds), 'left' => $targets->count() - count($taskIds)];
        });
    }

    /** @return Collection<int, Team> the teams in this battle, in a fixed order */
    public function teams(Event $event): Collection
    {
        return Team::query()
            ->whereIn('id', $event->eventTeams()->select('team_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function teamFor(Event $event, ?User $user): ?Team
    {
        return $user === null ? null : Team::query()
            ->whereIn('id', $event->eventTeams()->select('team_id'))
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('name')
            ->orderBy('id')
            ->first();
    }

    /**
     * Not Team::isManagedBy(): that lets a site admin in, and a fleet stays secret from them, apart from the logged look in BattleshipController::fleets().
     * A team made for the event has no owner, so there every member may do it.
     */
    public function isCaptain(Team $team, ?User $user): bool
    {
        $role = $team->roleFor($user);

        return in_array($role, TeamMember::MANAGING_ROLES, true) || ($team->event_id !== null && $role !== null);
    }

    public function opponentId(Event $event, string $teamId): ?string
    {
        return $event->eventTeams()->where('team_id', '!=', $teamId)->value('team_id');
    }

    /** @return array<int, int> the positions a ship covers, stern to bow */
    public static function cells(int $size, int $position, int $length, bool $vertical): array
    {
        return array_map(fn (int $i) => $position + $i * ($vertical ? $size : 1), range(0, $length - 1));
    }

    /** "C5": the letter is the column, the number the row. */
    public static function coordinate(int $size, int $position): string
    {
        return chr(65 + $position % $size).(intdiv($position, $size) + 1);
    }

    /** @return array<int, int> */
    private static function shipCells(BattleSea $sea, BattleShip $ship): array
    {
        return $ship->position === null ? [] : self::cells($sea->size, $ship->position, $ship->length, $ship->vertical);
    }

    private static function fits(int $size, int $position, int $length, bool $vertical): bool
    {
        $along = $vertical ? intdiv($position, $size) : $position % $size;

        return $position >= 0 && $position < $size * $size && $along + $length <= $size;
    }

    /**
     * Save where a team's ships lie.
     *
     * @param  array<string, array{position: ?int, vertical: bool}>  $placement  by ship name
     * @return string|null a translation key saying why not
     */
    public function placeFleet(Event $event, BattleSea $sea, Team $team, array $placement, bool $lock): ?string
    {
        return DB::transaction(function () use ($event, $sea, $team, $placement, $lock) {
            $sea = BattleSea::whereKey($sea->id)->lockForUpdate()->first();

            if ($sea->isDealt() || $event->isEnded()) {
                return 'battleship.fleet_closed';
            }

            $taken = [];

            foreach ($sea->fleet() as $name => $length) {
                $position = $placement[$name]['position'] ?? null;

                if ($position === null) {
                    if ($lock) {
                        return 'battleship.fleet_incomplete';
                    }

                    continue;
                }

                $vertical = (bool) ($placement[$name]['vertical'] ?? false);

                if (! self::fits($sea->size, $position, $length, $vertical)) {
                    return 'battleship.ship_out_of_bounds';
                }

                $cells = self::cells($sea->size, $position, $length, $vertical);

                if (array_intersect($cells, $taken) !== []) {
                    return 'battleship.ship_overlap';
                }

                $taken = [...$taken, ...$cells];
            }

            foreach ($sea->fleet() as $name => $length) {
                BattleShip::updateOrCreate(
                    ['battle_sea_id' => $sea->id, 'team_id' => $team->id, 'name' => $name],
                    [
                        'length' => $length,
                        'position' => $placement[$name]['position'] ?? null,
                        'vertical' => (bool) ($placement[$name]['vertical'] ?? false),
                        'locked_at' => $lock ? now() : null,
                    ],
                );
            }

            return null;
        });
    }

    /** Why this battle's teams cannot change, as a translation key: two of them, fixed once it runs. */
    public function teamChangeRefusal(Event $event, ?string $adding = null): ?string
    {
        if ($event->type !== 'BATTLESHIP') {
            return null;
        }

        if ($event->battleSea?->isDealt()) {
            return 'battleship.teams_locked';
        }

        return $adding !== null && $event->eventTeams()->where('team_id', '!=', $adding)->count() >= 2
            ? 'battleship.two_teams_only'
            : null;
    }

    /** What still stops the battle from starting, or null when nothing does. */
    public function blocker(Event $event, BattleSea $sea): ?string
    {
        if ($event->eventTeams()->count() !== 2) {
            return 'teams';
        }

        $ready = $sea->squares()
            ->where(fn ($q) => $q->whereNotNull('task_id')->orWhere(fn ($t) => $t->whereNotNull('title_override')->where('title_override', '!=', '')))
            ->count();

        return $ready < $sea->squareCount() ? 'tasks' : null;
    }

    /**
     * Start the battle once its time has come: spread the tasks over the sea
     * and finish any fleet its captain did not. Done here and only now, so
     * that nobody, host included, can place ships around the tasks.
     */
    public function dealIfDue(Event $event, BattleSea $sea): bool
    {
        if ($sea->isDealt() || $event->start_date === null || $event->isUpcoming() || $event->isEnded() || $event->isPaused()) {
            return false;
        }

        return DB::transaction(function () use ($event, $sea) {
            $locked = BattleSea::whereKey($sea->id)->lockForUpdate()->first();

            if ($locked === null || $locked->isDealt() || $this->blocker($event, $locked) !== null) {
                return false;
            }

            $this->shuffleSquares($locked);

            foreach ($event->eventTeams()->pluck('team_id') as $teamId) {
                $this->completeFleet($locked, $teamId);
            }

            $locked->ships()->whereNotIn('team_id', $event->eventTeams()->select('team_id'))->delete();
            $locked->update(['dealt_at' => now()]);
            $sea->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** Bring the start forward to this moment. Returns a translation key saying why not, or null. */
    public function startNow(Event $event, BattleSea $sea): ?string
    {
        if ($event->isEnded()) {
            return 'battleship.ended';
        }

        if ($sea->isDealt() || ! $event->isUpcoming()) {
            return 'battleship.already_started';
        }

        if ($event->isPaused()) {
            return 'events.paused_notice';
        }

        if ($blocker = $this->blocker($event, $sea)) {
            return "battleship.blocked_{$blocker}";
        }

        $event->update(['start_date' => now()]);
        $this->dealIfDue($event, $sea);

        return null;
    }

    private function shuffleSquares(BattleSea $sea): void
    {
        $ids = $sea->squares()->pluck('id')->all();
        $positions = range(0, count($ids) - 1);

        for ($i = count($positions) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$positions[$i], $positions[$j]] = [$positions[$j], $positions[$i]];
        }

        // Moved out of the way first: (sea, position) is unique.
        $sea->squares()->increment('position', $sea->squareCount());

        foreach ($ids as $i => $id) {
            BattleSquare::whereKey($id)->update(['position' => $positions[$i]]);
        }
    }

    private function completeFleet(BattleSea $sea, string $teamId): void
    {
        $ships = $sea->ships()->where('team_id', $teamId)->get()->keyBy('name');
        $taken = $ships->flatMap(fn (BattleShip $ship) => self::shipCells($sea, $ship))->all();

        foreach ($sea->fleet() as $name => $length) {
            $ship = $ships->get($name) ?? new BattleShip(['battle_sea_id' => $sea->id, 'team_id' => $teamId, 'name' => $name, 'length' => $length]);

            if ($ship->position === null) {
                $spots = [];

                foreach ([false, true] as $vertical) {
                    for ($position = 0; $position < $sea->squareCount(); $position++) {
                        if (! self::fits($sea->size, $position, $length, $vertical)) {
                            continue;
                        }

                        $cells = self::cells($sea->size, $position, $length, $vertical);

                        if (array_intersect($cells, $taken) === []) {
                            foreach ($cells as $cell) {
                                $spots[$cell][] = [$position, $vertical];
                            }
                        }
                    }
                }

                // A square first, then a ship over it: more placements cross the middle,
                // so picking among those would make the middle the best first shot.
                $over = $spots[array_keys($spots)[random_int(0, count($spots) - 1)]];
                [$ship->position, $ship->vertical] = $over[random_int(0, count($over) - 1)];
                $ship->placed_at_random = true;
                $taken = [...$taken, ...self::shipCells($sea, $ship)];
            }

            $ship->locked_at ??= now();
            $ship->save();
        }
    }

    /** Why nobody can fire right now, as a translation key, or null. */
    public function closedReason(Event $event, BattleSea $sea): ?string
    {
        return match (true) {
            $event->isEnded() => 'battleship.ended',
            $event->isUpcoming() => 'battleship.not_started',
            $event->isPaused() => 'events.paused_notice',
            ! $sea->isDealt() => 'battleship.not_dealt',
            default => null,
        };
    }

    /**
     * Take a shot for a team, or null when that square was already fired at.
     * A rejected claim does not count: the square is open again.
     */
    public function fire(BattleSquare $square, string $teamId, array $attributes): ?BattleShot
    {
        try {
            return DB::transaction(function () use ($square, $teamId, $attributes) {
                BattleShot::where(['battle_square_id' => $square->id, 'team_id' => $teamId, 'status' => 'REJECTED'])->delete();

                return BattleShot::create([...$attributes, 'battle_square_id' => $square->id, 'team_id' => $teamId]);
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** Fire one of the team's free shots, or null when it has none or the square is taken. */
    public function fireFree(BattleSea $sea, BattleSquare $square, string $teamId, User $captain): ?BattleShot
    {
        return DB::transaction(function () use ($sea, $square, $teamId, $captain) {
            BattleSea::whereKey($sea->id)->lockForUpdate()->first();

            if ($this->freeShotsLeft($sea, $this->shots($sea), $teamId) < 1) {
                return null;
            }

            return $this->fire($square, $teamId, [
                'marked_by' => $captain->id,
                'completed_via' => 'FREE',
                'is_free' => true,
                'status' => 'APPROVED',
            ]);
        });
    }

    /** @return Collection<int, BattleShot> every shot on this sea, with its position */
    public function shots(BattleSea $sea): Collection
    {
        return BattleShot::query()
            ->join('battle_squares', 'battle_squares.id', '=', 'battle_shots.battle_square_id')
            ->where('battle_squares.battle_sea_id', $sea->id)
            ->orderBy('battle_shots.claimed_at')
            ->orderBy('battle_shots.id')
            ->get(['battle_shots.*', 'battle_squares.position as square_position']);
    }

    /** @param  Collection<int, BattleShot>  $shots */
    public function freeShotsLeft(BattleSea $sea, Collection $shots, string $teamId): int
    {
        if (! $sea->free_shot_every) {
            return 0;
        }

        $mine = $shots->where('team_id', $teamId)->where('status', 'APPROVED');

        return max(0, intdiv($mine->where('is_free', false)->count(), $sea->free_shot_every) - $mine->where('is_free', true)->count());
    }

    /** @return array{result: string, sunk: ?string} what a team's shot at this square did, and the ship it finished off */
    public function resultAt(Event $event, BattleSea $sea, string $teamId, int $position): array
    {
        $ship = $sea->ships()->where('team_id', $this->opponentId($event, $teamId))->get()
            ->first(fn (BattleShip $ship) => in_array($position, self::shipCells($sea, $ship), true));

        if ($ship === null) {
            return ['result' => 'MISS', 'sunk' => null];
        }

        $fired = $this->shots($sea)->where('team_id', $teamId)->where('status', 'APPROVED')
            ->pluck('square_position')->map(fn ($p) => (int) $p)->all();

        return ['result' => 'HIT', 'sunk' => array_diff(self::shipCells($sea, $ship), $fired) === [] ? $ship->name : null];
    }

    /**
     * When a team sank the whole enemy fleet, or null while something floats.
     *
     * @param  array<int, string>  $statuses  which shots to count
     */
    public function sankFleetAt(Event $event, BattleSea $sea, string $teamId, array $statuses = ['APPROVED']): ?Carbon
    {
        $enemy = $sea->isDealt() ? $this->opponentId($event, $teamId) : null;

        if ($enemy === null) {
            return null;
        }

        $firedAt = $this->shots($sea)
            ->where('team_id', $teamId)
            ->whereIn('status', $statuses)
            ->mapWithKeys(fn (BattleShot $shot) => [(int) $shot->square_position => $shot->claimed_at]);
        $cells = $sea->ships()->where('team_id', $enemy)->get()->flatMap(fn (BattleShip $ship) => self::shipCells($sea, $ship));

        return $cells->isNotEmpty() && $cells->every(fn (int $cell) => $firedAt->has($cell))
            ? $cells->map(fn (int $cell) => $firedAt[$cell])->max()
            : null;
    }

    /** What this account's team has fired so far, for the preview in a list of events. */
    public function enemyWaters(Event $event, BattleSea $sea, User $user): array
    {
        $team = $sea->isDealt() ? $this->teamFor($event, $user) : null;
        $state = $team === null ? null : $this->state($event, $sea);

        return [
            'size' => $sea->size,
            'shots' => $state === null ? [] : array_values(array_filter($state['shots'], fn (array $shot) => $shot['teamId'] === $team->id)),
            'ships' => $state === null ? [] : (collect($state['teams'])->firstWhere('id', '!=', $team->id)['ships'] ?? []),
        ];
    }

    /**
     * The battle as anyone may see it.
     *
     * Enemy ships are in here only once sunk, and all of them once the event
     * is over. Which ship a hit landed on is not said before it sinks.
     */
    public function state(Event $event, BattleSea $sea, bool $namesArePublic = true): array
    {
        $teams = $this->teams($event);
        $shots = $this->shots($sea)->whereIn('status', ['PENDING', 'APPROVED'])->values()->load('markedBy:id,discord_username,nickname');
        $ships = $sea->ships()->get()->groupBy('team_id');
        $revealed = $sea->isDealt() && $event->isEnded();
        $occupied = $ships->map(fn (Collection $fleet) => $fleet->flatMap(fn (BattleShip $ship) => self::shipCells($sea, $ship))->flip());
        $hitsOn = fn (string $teamId) => $shots->where('status', 'APPROVED')->where('team_id', '!=', $teamId)
            ->pluck('square_position')->map(fn ($p) => (int) $p)->all();

        $rows = $teams->map(function (Team $team, int $index) use ($sea, $shots, $ships, $revealed, $occupied, $hitsOn, $namesArePublic, $teams) {
            $incoming = $hitsOn($team->id);
            $enemy = $teams->firstWhere('id', '!=', $team->id);
            $fired = $shots->where('team_id', $team->id)->where('status', 'APPROVED');
            $fleet = $ships->get($team->id, collect())->keyBy('name');

            return [
                'id' => $team->id,
                'name' => $namesArePublic ? $team->name : trans('battleship.team_number', ['n' => $index + 1]),
                'avatarUrl' => $namesArePublic ? ($team->icon_url ?? $team->guild_icon_url) : null,
                'ready' => $fleet->isNotEmpty() && $fleet->every(fn (BattleShip $ship) => $ship->locked_at !== null),
                'shots' => $fired->count(),
                'hits' => $enemy === null ? 0 : $fired->filter(fn (BattleShot $shot) => $occupied->get($enemy->id)?->has((int) $shot->square_position))->count(),
                'freeShots' => $this->freeShotsLeft($sea, $shots, $team->id),
                'ships' => collect($sea->fleet())->map(function (int $length, string $name) use ($sea, $fleet, $incoming, $revealed) {
                    $ship = $fleet->get($name);
                    $cells = $ship === null ? [] : self::shipCells($sea, $ship);
                    $sunk = $sea->isDealt() && $cells !== [] && array_diff($cells, $incoming) === [];

                    return [
                        'name' => $name,
                        'length' => $length,
                        'sunk' => $sunk,
                        'position' => $sunk || $revealed ? $ship?->position : null,
                        'vertical' => $sunk || $revealed ? (bool) $ship?->vertical : null,
                    ];
                })->values()->all(),
            ];
        })->values();

        return [
            'size' => $sea->size,
            'dealtAt' => $sea->dealt_at?->toIso8601String(),
            'blocker' => $sea->isDealt() ? null : $this->blocker($event, $sea),
            'requiresApproval' => $sea->requires_approval,
            'freeShotEvery' => $sea->free_shot_every,
            'revealed' => $revealed,
            'teams' => $rows->all(),
            'shots' => $shots->map(function (BattleShot $shot) use ($teams, $occupied, $namesArePublic) {
                $enemy = $teams->firstWhere('id', '!=', $shot->team_id);
                $position = (int) $shot->square_position;

                return [
                    'position' => $position,
                    'teamId' => $shot->team_id,
                    'status' => $shot->status,
                    'result' => $shot->status !== 'APPROVED' ? null : ($enemy !== null && $occupied->get($enemy->id)?->has($position) ? 'HIT' : 'MISS'),
                    'free' => $shot->is_free,
                    'by' => $namesArePublic ? $shot->markedBy?->displayName() : null,
                    'at' => $shot->claimed_at->toIso8601String(),
                ];
            })->values()->all(),
        ];
    }

    /** The tasks on the sea. Empty until the battle starts, except for a host. */
    public function squares(BattleSea $sea, bool $canEdit = false): array
    {
        if (! $sea->isDealt() && ! $canEdit) {
            return [];
        }

        return $sea->squares()
            ->with('task:id,title,icon_url,description,wiki_url,wiki_kind')
            ->orderBy('position')
            ->get()
            ->map(fn (BattleSquare $square) => [
                'id' => $square->id,
                'position' => $square->position,
                'label' => $square->label(),
                'iconUrl' => $square->task?->icon_url,
                'minQuantity' => $square->min_quantity,
                'requiredCount' => $square->required_count,
                'titleOverride' => $square->title_override,
                'task' => $square->task,
            ])
            ->all();
    }

    /**
     * What is in play before the start, for the players. Sorted, so the order
     * says nothing about the squares; empty once the tasks are on the sea.
     *
     * @return array<int, string>
     */
    public function taskIcons(BattleSea $sea): array
    {
        if ($sea->isDealt()) {
            return [];
        }

        return $sea->squares()->with('task:id,icon_url')->get()
            ->map(fn (BattleSquare $square) => $square->task?->icon_url)
            ->filter()->sort()->values()->all();
    }

    /** A team's own ships, for its own members only. */
    public function fleetFor(BattleSea $sea, Team $team): array
    {
        $ships = $sea->ships()->where('team_id', $team->id)->get()->keyBy('name');

        return collect($sea->fleet())->map(fn (int $length, string $name) => [
            'name' => $name,
            'length' => $length,
            'position' => $ships->get($name)?->position,
            'vertical' => (bool) $ships->get($name)?->vertical,
            'random' => (bool) $ships->get($name)?->placed_at_random,
        ])->values()->all();
    }

    /** What a team claimed, by position: the proof, the note and what the host said. */
    public function claimsFor(BattleSea $sea, Team $team, ?User $viewer): array
    {
        return $this->shots($sea)
            ->where('team_id', $team->id)
            ->load(['pluginCompletion', 'reviewedBy:id,discord_username,nickname'])
            ->mapWithKeys(fn (BattleShot $shot) => [(int) $shot->square_position => [
                'id' => $shot->id,
                'status' => $shot->status,
                'completedVia' => $shot->completed_via,
                'rsn' => $shot->marked_by === $viewer?->id ? $shot->rsn : null,
                'proofUrl' => $shot->proof_url,
                'note' => $shot->note,
                'reviewNote' => $shot->review_note,
                'reviewedAt' => $shot->reviewed_at?->toIso8601String(),
                'reviewedByName' => $shot->reviewedBy?->displayName(),
                'runeliteContext' => $shot->pluginCompletion?->reviewContext(),
            ]])
            ->all();
    }

    /** Claims waiting for a host. Says nothing about whether one would hit. */
    public function pendingQueue(BattleSea $sea): array
    {
        return $this->reviewRows($sea, ['PENDING']);
    }

    /** Claims a host has judged, or the site did for them, so a verdict can still change. */
    public function settledClaims(BattleSea $sea): array
    {
        return $this->reviewRows($sea, ['APPROVED', 'REJECTED']);
    }

    private function reviewRows(BattleSea $sea, array $statuses): array
    {
        return BattleShot::query()
            ->whereIn('battle_square_id', $sea->squares()->select('id'))
            ->whereIn('status', $statuses)
            ->where('is_free', false)
            ->with(['team', 'markedBy:id,discord_username,nickname,avatar_url,osrs_username', 'reviewedBy:id,discord_username,nickname', 'square.task:id,title,icon_url', 'square.sea:id,size', 'pluginCompletion'])
            ->orderBy('claimed_at')
            ->get()
            ->map(fn (BattleShot $shot) => $this->reviewRow($shot))
            ->all();
    }

    private function reviewRow(BattleShot $shot): array
    {
        return [
            'id' => $shot->id,
            'position' => $shot->square->position,
            'coordinate' => self::coordinate($shot->square->sea->size, $shot->square->position),
            'label' => $shot->square->label(),
            'minQuantity' => $shot->square->min_quantity,
            'requiredCount' => $shot->square->required_count,
            'iconUrl' => $shot->square->task?->icon_url,
            'competitor' => $shot->team->name,
            'competitorAvatar' => $shot->team->icon_url ?? $shot->team->guild_icon_url,
            'submittedBy' => $shot->markedBy?->displayName(),
            'submittedByAvatar' => $shot->markedBy?->avatar_url,
            'submittedByOsrs' => $shot->rsn ?? $shot->markedBy?->osrs_username,
            'submittedByAlt' => filled($shot->rsn) && ! RuneliteName::sameRsn($shot->rsn, $shot->markedBy?->osrs_username),
            'completedVia' => $shot->completed_via,
            'proofUrl' => $shot->proof_url,
            'note' => $shot->note,
            'runeliteContext' => $shot->pluginCompletion?->reviewContext(),
            'submittedAt' => $shot->claimed_at->toIso8601String(),
            'status' => $shot->status,
            'reviewNote' => $shot->review_note,
            'reviewedAt' => $shot->reviewed_at?->toIso8601String(),
            'reviewedByName' => $shot->reviewedBy?->displayName(),
        ];
    }

    /**
     * Who is ahead once the clock has run out: ships sunk, then hits. Null for
     * a draw, and while the battle never started.
     */
    public function leaderId(Event $event, BattleSea $sea): ?string
    {
        $teams = collect($this->state($event, $sea)['teams']);

        if (! $sea->isDealt() || $teams->count() !== 2) {
            return null;
        }

        $score = fn (int $i) => [collect($teams[1 - $i]['ships'])->where('sunk', true)->count(), $teams[$i]['hits']];

        return match ($score(0) <=> $score(1)) {
            1 => $teams[0]['id'],
            -1 => $teams[1]['id'],
            default => null,
        };
    }
}
