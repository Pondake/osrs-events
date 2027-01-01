<?php

namespace Database\Seeders;

use App\Models\BattleSea;
use App\Models\BattleShot;
use App\Models\BingoCard;
use App\Models\BingoCompletion;
use App\Models\Board;
use App\Models\BoardAuthor;
use App\Models\BoardMove;
use App\Models\BoardTeam;
use App\Models\CompletedTile;
use App\Models\Event;
use App\Models\EventFinish;
use App\Models\EventParticipant;
use App\Models\LostTile;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Models\UserGuild;
use App\Services\BattleshipService;
use App\Services\BingoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A simulated clan with finished events to look at: Snakes & Ladders solo and
 * in teams with every roll recorded, a team bingo and a Battleship, each with
 * a winner. Re-running replaces them.
 *
 *   php artisan db:seed --class=ClanRouteHistorySeeder
 */
class ClanRouteHistorySeeder extends Seeder
{
    private const GUILD_ID = '900000000000000042';

    private const GUILD_NAME = 'Varrock Vanguard';

    private const MEMBERS = [
        'Zezima Jr', 'Ironbeard', 'Lumby Lad', 'Gnome Child', 'Barrows Bob', 'Kree Slayer',
        'Pure Mage', 'Fally Knight', 'Sara Brew', 'Rune Rock', 'Duck Hunter', 'Wise Owl',
    ];

    private const SOLO = [
        'title' => 'Vanguard Solo Sprint',
        'size' => 'SIZE_7X7',
        'jumps' => [3 => 15, 9 => 30, 20 => 37, 27 => 44, 17 => 6, 33 => 12, 40 => 25, 46 => 29],
    ];

    private const TEAMS = [
        'title' => 'Vanguard Team Clash',
        'size' => 'SIZE_9X9',
        'jumps' => [4 => 22, 12 => 33, 26 => 48, 39 => 60, 51 => 70, 30 => 10, 44 => 23, 57 => 36, 66 => 47, 72 => 52, 78 => 55],
    ];

    private const TEAM_NAMES = ['Vanguard Blue', 'Vanguard Red', 'Vanguard Green'];

    private const BINGO_TITLE = 'Vanguard Bingo Bash';

    private const BATTLE_TITLE = 'Vanguard Sea Battle';

    public function run(): void
    {
        mt_srand(20261220);

        $members = $this->seedMembers();
        $teams = $this->seedTeams($members);
        $tasks = (new TaskSeeder)->sync()->shuffle()->values();

        Event::whereIn('title', [self::SOLO['title'], self::TEAMS['title'], self::BINGO_TITLE, self::BATTLE_TITLE])->get()->each->delete();

        $solo = $this->seedEvent(self::SOLO, 'SOLO', now()->subDays(30), now()->subDays(16), $members->first(), $tasks);
        foreach ($members->take(8) as $member) {
            $this->play($solo, $member, null, collect([$member]), minGap: 14, maxGap: 44);
        }
        $this->recordFinishes($solo);

        $clash = $this->seedEvent(self::TEAMS, 'TEAM', now()->subDays(12), now()->subDays(2), $members->first(), $tasks);
        foreach ($teams as $team) {
            BoardTeam::create(['event_id' => $clash->id, 'team_id' => $team->id]);
            $this->play($clash, $team->members->first()->user, $team, $team->members->pluck('user'), minGap: 2, maxGap: 9);
        }
        $this->recordFinishes($clash);

        $this->seedBingo($teams, $members->first(), $tasks, self::BINGO_TITLE, now()->subDays(9), now()->subDays(1));
        $this->seedBattle($teams->take(2)->values(), $members->first(), $tasks, self::BATTLE_TITLE, now()->subDays(8), now()->subHours(6));

        $this->command?->info('Seeded "'.self::SOLO['title'].'", "'.self::TEAMS['title'].'", "'.self::BINGO_TITLE.'" and "'.self::BATTLE_TITLE.'" for the '.self::GUILD_NAME.' clan.');
    }

    /** @return Collection<int, User> */
    protected function seedMembers(): Collection
    {
        return collect(self::MEMBERS)->values()->map(function (string $name, int $i) {
            $user = User::firstOrCreate(
                ['discord_id' => 'clan-route-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT)],
                [
                    'discord_username' => strtolower(str_replace(' ', '_', $name)),
                    'nickname' => $name,
                    'osrs_username' => $name,
                    'avatar_url' => null,
                ],
            );

            UserGuild::firstOrCreate(
                ['user_id' => $user->id, 'guild_id' => self::GUILD_ID],
                ['guild_name' => self::GUILD_NAME, 'synced_at' => now()],
            );

            return $user;
        });
    }

    /** @return Collection<int, Team> */
    protected function seedTeams(Collection $members): Collection
    {
        return collect(self::TEAM_NAMES)->values()->map(function (string $name, int $i) use ($members) {
            $team = Team::firstOrCreate(['name' => $name], ['guild_id' => self::GUILD_ID, 'guild_name' => self::GUILD_NAME]);

            foreach ($members->slice($i * 4, 4) as $member) {
                TeamMember::firstOrCreate(['team_id' => $team->id, 'user_id' => $member->id]);
            }

            return $team->load('members.user');
        });
    }

    protected function seedEvent(array $spec, string $mode, Carbon $start, Carbon $end, User $owner, Collection $tasks): Event
    {
        $event = Event::create([
            'title' => $spec['title'],
            'type' => 'SNAKES_LADDERS',
            'description' => 'A '.strtolower($mode).' event of the '.self::GUILD_NAME.' clan, with every roll recorded.',
            'mode' => $mode,
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => $start,
            'end_date' => $end,
            'finish_rule' => 'CONTINUE',
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $board = Board::create(['event_id' => $event->id, 'size' => $spec['size'], 'requires_approval' => false]);
        $total = $board->tileCount();
        $rows = [];

        foreach (range(0, $total - 1) as $position) {
            $target = $spec['jumps'][$position] ?? null;
            $rows[] = [
                'id' => (string) str()->uuid(),
                'board_id' => $board->id,
                'position' => $position,
                'task_id' => $target === null ? $tasks[$position % $tasks->count()]->id : null,
                'required_count' => $target === null ? $tasks[$position % $tasks->count()]->default_count : 1,
                'type' => $target === null ? 'NORMAL' : ($target > $position ? 'LADDER' : 'SNAKE'),
                'target_position' => $target,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        Tile::insert($rows);

        return $event->load('board.tiles');
    }

    /**
     * One competitor's whole event: do the tile you stand on, roll, repeat,
     * until home or out of time.
     *
     * @param  Collection<int, User>  $rollers  who may throw the die
     */
    protected function play(Event $event, User $player, ?Team $team, Collection $rollers, int $minGap, int $maxGap): void
    {
        $tiles = $event->board->tiles->keyBy('position');
        $last = $event->board->tileCount() - 1;

        $playerBoard = PlayerBoard::create([
            'user_id' => $player->id,
            'board_id' => $event->board->id,
            'team_id' => $team?->id,
            'current_position' => 0,
        ]);

        foreach ($rollers as $roller) {
            EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $roller->id]);
        }

        $at = $event->start_date->copy()->addMinutes(mt_rand(10, 600));
        $position = 0;
        $seq = 0;
        $move = null;

        while ($at->lt($event->end_date) && $at->isPast()) {
            $this->complete($playerBoard, $tiles[$position] ?? null, $at, $team ? $rollers->random() : $player);

            if ($position === $last) {
                break;
            }

            $at = $at->copy()->addMinutes(mt_rand(5, 40));
            $rolled = mt_rand(1, 6);
            $landed = min($position + $rolled, $last);
            $tile = $tiles[$landed] ?? null;
            $jump = $tile?->target_position === null ? null : strtolower($tile->type);
            $to = $jump === null ? $landed : $tile->target_position;

            $lost = null;

            if ($jump === 'snake') {
                $swallowed = $tiles->filter(fn ($t) => $t->position >= $to)->pluck('id');
                $lost = LostTile::keep($playerBoard, $swallowed);
                CompletedTile::where('player_board_id', $playerBoard->id)->whereIn('tile_id', $swallowed)->delete();
            }

            $move = BoardMove::create([
                'player_board_id' => $playerBoard->id,
                'user_id' => ($team ? $rollers->random() : $player)->id,
                'seq' => ++$seq,
                'rolled' => $rolled,
                'from_position' => $position,
                'landed_position' => $landed,
                'to_position' => $to,
                'jump' => $jump,
                'tiles_lost' => $lost,
                'created_at' => $at,
            ]);

            $position = $to;
            $at = $at->copy()->addMinutes(mt_rand($minGap * 60, $maxGap * 60));
        }

        $playerBoard->update([
            'current_position' => $position,
            'last_roll_date' => $move?->created_at,
            'move_seq' => $seq,
            'last_move_from' => $move?->from_position,
            'last_move_landed' => $move?->landed_position,
            'last_move_jump' => $move?->jump,
        ]);
    }

    private function complete(PlayerBoard $playerBoard, ?Tile $tile, Carbon $at, User $by): void
    {
        if ($tile === null || $tile->task_id === null || $at->gt(now())) {
            return;
        }

        CompletedTile::create([
            'player_board_id' => $playerBoard->id,
            'tile_id' => $tile->id,
            'completed_at' => $at,
            'completed_via' => mt_rand(0, 2) === 0 ? 'RUNELITE' : 'MANUAL',
            'status' => 'APPROVED',
            'marked_by' => $by->id,
        ]);
    }

    /** A 5x5 team card, each team claiming squares at its own pace. */
    protected function seedBingo(Collection $teams, User $owner, Collection $tasks, string $title, Carbon $start, Carbon $end, string $win = 'LINE'): Event
    {
        $event = Event::create([
            'title' => $title,
            'type' => 'BINGO',
            'description' => 'A team bingo of the '.self::GUILD_NAME.' clan.',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => $start,
            'end_date' => $end,
            'finish_rule' => 'CONTINUE',
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $card = BingoCard::create([
            'event_id' => $event->id,
            'size' => 5,
            'win_condition' => $win,
            'win_lines' => BingoCard::LINE_KINDS,
            'line_bonus' => 2,
            'requires_approval' => false,
        ]);
        app(BingoService::class)->ensureSquares($card);

        $squares = $card->squares()->orderBy('position')->get();
        foreach ($squares as $i => $square) {
            $square->update(['task_id' => $tasks[($i + 7) % $tasks->count()]->id, 'required_count' => $tasks[($i + 7) % $tasks->count()]->default_count, 'points' => mt_rand(1, 3)]);
        }

        foreach ($teams as $i => $team) {
            BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);
            $members = $team->members->pluck('user');
            foreach ($members as $member) {
                EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $member->id]);
            }

            // The first team is sure of the middle row, so the card always has a winner.
            $picks = $squares->shuffle()->take(mt_rand(9, 16));
            if ($i === 0) {
                $picks = $squares->slice(10, 5)->concat($picks)->unique('id')->shuffle();
            }

            $at = $event->start_date->copy();
            $claimed = [];
            $won = false;
            foreach ($picks as $square) {
                $at = $at->copy()->addMinutes(mt_rand(90, 700));
                if ($at->gte($event->end_date) || $at->isFuture()) {
                    break;
                }

                $by = $members->random();
                BingoCompletion::create([
                    'bingo_square_id' => $square->id,
                    'team_id' => $team->id,
                    'marked_by' => $by->id,
                    'completed_via' => mt_rand(0, 2) === 0 ? 'RUNELITE' : 'MANUAL',
                    'status' => 'APPROVED',
                    'claimed_at' => $at,
                    'rsn' => $by->osrs_username,
                ]);

                $claimed[] = $square->position;
                if (! $won && app(BingoService::class)->hasWon($card, $claimed)) {
                    $won = true;
                    $this->finish($event, $team, null, $at);
                }
            }
        }

        return $event;
    }

    /** A sea battle the first team wins by sinking everything if there was time, with one free shot each. */
    protected function seedBattle(Collection $teams, User $owner, Collection $tasks, string $title, Carbon $start, Carbon $end): Event
    {
        $battleship = app(BattleshipService::class);

        $event = Event::create([
            'title' => $title,
            'type' => 'BATTLESHIP',
            'description' => 'A sea battle of the '.self::GUILD_NAME.' clan.',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => $start,
            'end_date' => $end,
            'finish_rule' => 'STOP',
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $sea = BattleSea::create(['event_id' => $event->id, 'size' => 8, 'requires_approval' => false, 'free_shot_every' => 10, 'dealt_at' => $start->isPast() ? $start : null]);
        $battleship->ensureSquares($sea);
        $squares = $sea->squares()->orderBy('position')->get()->keyBy('position');
        $squares->each(fn ($square, int $i) => $square->update(['task_id' => $tasks[$i % $tasks->count()]->id, 'required_count' => $tasks[$i % $tasks->count()]->default_count]));

        // name => [bow, vertical], per team
        $fleets = [
            ['SLOOP' => [9, false], 'SKIFF' => [23, true], 'LONGBOAT' => [33, true], 'RAFT' => [60, false]],
            ['SLOOP' => [14, true], 'SKIFF' => [16, false], 'LONGBOAT' => [50, false], 'RAFT' => [3, false]],
        ];
        $cells = [];

        foreach ($teams as $i => $team) {
            BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);
            foreach ($team->members as $member) {
                EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $member->user_id]);
            }

            $cells[$i] = [];
            foreach ($fleets[$i] as $name => [$position, $vertical]) {
                $length = $sea->fleet()[$name];
                $sea->ships()->create(['team_id' => $team->id, 'name' => $name, 'length' => $length, 'position' => $position, 'vertical' => $vertical, 'locked_at' => $start]);
                array_push($cells[$i], ...BattleshipService::cells(8, $position, $length, $vertical));
            }
        }

        // The first team hits every enemy cell, the second leaves a few afloat.
        foreach ($teams as $i => $team) {
            $enemy = collect($cells[1 - $i]);
            $hits = $i === 0 ? $enemy : $enemy->take(8);
            $misses = $squares->keys()->diff($enemy)->shuffle()->take(12);
            $shots = $hits->concat($misses)->shuffle()->values();
            $members = $team->members->pluck('user');
            $at = $start->copy();

            foreach ($shots as $n => $position) {
                $at = $at->copy()->addMinutes(mt_rand(60, 420));
                if ($at->isFuture()) {
                    break;
                }

                $free = $n === 10;
                $by = $free ? $members->first() : $members->random();
                BattleShot::create([
                    'battle_square_id' => $squares[$position]->id,
                    'team_id' => $team->id,
                    'marked_by' => $by->id,
                    'completed_via' => $free ? 'FREE' : (mt_rand(0, 2) === 0 ? 'RUNELITE' : 'MANUAL'),
                    'is_free' => $free,
                    'status' => 'APPROVED',
                    'claimed_at' => $at,
                    'rsn' => $by->osrs_username,
                ]);
            }
        }

        $sankAt = $battleship->sankFleetAt($event, $sea, $teams[0]->id);
        if ($sankAt === null) {
            return $event;
        }

        $this->finish($event, $teams[0], null, $sankAt);
        $event->forceFill(['closed_at' => $sankAt])->save();
        BattleShot::whereIn('battle_square_id', $squares->pluck('id'))->where('claimed_at', '>', $sankAt)->delete();

        return $event;
    }

    /** Straight into the table: these places were settled long ago, nobody needs telling now. */
    private function recordFinishes(Event $event): void
    {
        $last = $event->board->tiles->firstWhere('position', $event->board->tileCount() - 1);

        CompletedTile::where('tile_id', $last->id)
            ->with('playerBoard.team', 'playerBoard.user')
            ->orderBy('completed_at')
            ->get()
            ->each(function (CompletedTile $claim) use ($event) {
                $pb = $claim->playerBoard;
                $this->finish($event, $pb->team, $event->mode === 'TEAM' ? null : $pb->user, $claim->completed_at);
            });
    }

    private function finish(Event $event, ?Team $team, ?User $user, Carbon $at): void
    {
        $finish = EventFinish::create([
            'event_id' => $event->id,
            'user_id' => $user?->id,
            'team_id' => $team?->id,
            'display_name' => $team?->name ?? $user?->displayName(),
            'finished_at' => $at,
        ]);
        $finish->forceFill(['announced_at' => $at])->save();
    }
}
