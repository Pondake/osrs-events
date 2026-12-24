<?php

namespace Database\Seeders;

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
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Models\UserGuild;
use App\Services\BingoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A simulated clan that has played two finished Snakes & Ladders events, one
 * solo and one in teams, with every roll recorded, so the route a piece took
 * can be looked at locally. Played through the same rules as
 * PlayerBoardController::roll(). Re-running replaces both events.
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

    public function run(): void
    {
        mt_srand(20261220);

        $members = $this->seedMembers();
        $teams = $this->seedTeams($members);
        $tasks = (new TaskSeeder)->sync()->shuffle()->values();

        Event::whereIn('title', [self::SOLO['title'], self::TEAMS['title'], self::BINGO_TITLE])->get()->each->delete();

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

        $this->seedBingo($teams, $members->first(), $tasks);

        $this->command?->info('Seeded "'.self::SOLO['title'].'", "'.self::TEAMS['title'].'" and "'.self::BINGO_TITLE.'" for the '.self::GUILD_NAME.' clan.');
    }

    /** @return Collection<int, User> */
    private function seedMembers(): Collection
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
    private function seedTeams(Collection $members): Collection
    {
        return collect(self::TEAM_NAMES)->values()->map(function (string $name, int $i) use ($members) {
            $team = Team::firstOrCreate(['name' => $name], ['guild_id' => self::GUILD_ID, 'guild_name' => self::GUILD_NAME]);

            foreach ($members->slice($i * 4, 4) as $member) {
                TeamMember::firstOrCreate(['team_id' => $team->id, 'user_id' => $member->id]);
            }

            return $team->load('members.user');
        });
    }

    private function seedEvent(array $spec, string $mode, Carbon $start, Carbon $end, User $owner, Collection $tasks): Event
    {
        $event = Event::create([
            'title' => $spec['title'],
            'type' => 'SNAKES_LADDERS',
            'description' => 'A finished '.strtolower($mode).' event of the '.self::GUILD_NAME.' clan, with every roll recorded.',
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
    private function play(Event $event, User $player, ?Team $team, Collection $rollers, int $minGap, int $maxGap): void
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

        while ($at->lt($event->end_date)) {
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

    /** A finished 5x5 team card, each team claiming squares at its own pace. */
    private function seedBingo(Collection $teams, User $owner, Collection $tasks): void
    {
        $event = Event::create([
            'title' => self::BINGO_TITLE,
            'type' => 'BINGO',
            'description' => 'A finished team bingo of the '.self::GUILD_NAME.' clan.',
            'mode' => 'TEAM',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => now()->subDays(9),
            'end_date' => now()->subDays(1),
            'finish_rule' => 'CONTINUE',
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $card = BingoCard::create([
            'event_id' => $event->id,
            'size' => 5,
            'win_condition' => 'LINE',
            'win_lines' => BingoCard::LINE_KINDS,
            'line_bonus' => 2,
            'requires_approval' => false,
        ]);
        app(BingoService::class)->ensureSquares($card);

        $squares = $card->squares()->orderBy('position')->get();
        foreach ($squares as $i => $square) {
            $square->update(['task_id' => $tasks[($i + 7) % $tasks->count()]->id, 'required_count' => $tasks[($i + 7) % $tasks->count()]->default_count, 'points' => mt_rand(1, 3)]);
        }

        foreach ($teams as $team) {
            BoardTeam::create(['event_id' => $event->id, 'team_id' => $team->id]);
            $members = $team->members->pluck('user');
            foreach ($members as $member) {
                EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $member->id]);
            }

            $at = $event->start_date->copy();
            foreach ($squares->shuffle()->take(mt_rand(9, 16)) as $square) {
                $at = $at->copy()->addMinutes(mt_rand(90, 900));
                if ($at->gte($event->end_date)) {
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
            }
        }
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
                $finish = EventFinish::create([
                    'event_id' => $event->id,
                    'user_id' => $event->mode === 'TEAM' ? null : $pb->user_id,
                    'team_id' => $event->mode === 'TEAM' ? $pb->team_id : null,
                    'display_name' => $pb->team?->name ?? $pb->user?->displayName(),
                    'finished_at' => $claim->completed_at,
                ]);
                $finish->forceFill(['announced_at' => $claim->completed_at])->save();
            });
    }
}
