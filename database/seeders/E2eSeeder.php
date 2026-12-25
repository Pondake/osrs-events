<?php

namespace Database\Seeders;

use App\Models\BattleSea;
use App\Models\BingoCard;
use App\Models\Board;
use App\Models\BoardAuthor;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Page;
use App\Models\Permission;
use App\Models\PlayerBoard;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\Tile;
use App\Models\User;
use App\Services\BattleshipService;
use App\Services\BingoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

/**
 * What the browser suite (tests/e2e) walks, and nothing else.
 *
 * Its own seeder rather than DatabaseSeeder: that one draws ninety random
 * users and reads ADMIN_USER / ADMIN_PASS from .env, so two runs never see the
 * same site and a failure cannot be reproduced. Everything here is fixed, and
 * the suite looks it up by name.
 *
 * One account per seat instead of one account re-roled (which is what the
 * dev:persona command does for a manual pass): a fresh database has nobody to
 * protect, and separate accounts let the suite sign every seat in once and
 * keep the sessions.
 *
 * Runs against a throwaway database only — see tests/e2e/serve.js.
 */
class E2eSeeder extends Seeder
{
    /** Committed on purpose: the database is created and thrown away by the suite. */
    public const PASSWORD = 'E2e-Password-1';

    public function run(): void
    {
        Role::findOrCreate('PLAYER', 'web');
        Role::findOrCreate('ADMIN', 'web');
        Permission::findOrCreate('canCreateBoards', 'web');
        Permission::findOrCreate('canCreateTiles', 'web');

        foreach ($this->seats() as $key => $seat) {
            $this->seat($key, $seat);
        }

        User::where('discord_username', 'e2e_creator')->first()->givePermissionTo('canCreateBoards');
        User::where('discord_username', 'e2e_admin')->first()->assignRole('ADMIN');

        $this->call(PageSeeder::class);

        // The page the content specs edit and unpublish. Its own row, so the
        // legal pages the other specs read are never touched.
        Page::create([
            'slug' => 'e2e-notes',
            'title' => 'E2E Notes',
            'subtitle' => 'A page to edit.',
            'seo_title' => 'E2E Notes',
            'seo_description' => 'A page to edit.',
            'is_published' => true,
            'blocks' => [['type' => 'prose', 'props' => ['text' => 'The original paragraph.']]],
        ]);

        // The edge-case events the walkthrough skill asks for, owned by the
        // owner seat. Reused rather than repeated: it is the same list, and
        // two copies would drift.
        Artisan::call('dev:fixtures', ['--host' => 'e2e_owner']);

        $this->ladder();
        $this->emptyGrids();
        $this->bingo('E2E Bingo', requiresApproval: true);
        $this->bingo('E2E Bingo instant', requiresApproval: false);
        // Only stream.spec.js plays this one, so what it sees is its own.
        $this->bingo('E2E Stream', requiresApproval: false);
        $this->countedBoard();
        // The event the admin event list edits, pauses, deletes and restores. Its card
        // is set away from the defaults on purpose, so a save that resets it shows.
        $this->bingo('E2E Admin Event', requiresApproval: false, winCondition: 'FULL_HOUSE');
        $this->lockout();
        $this->reveal();
        $this->dropRace();
        $this->battles();
        $this->coHost('e2e_cohost', ['Teams of four', 'Invite only night', 'E2E Ladder']);
    }

    /**
     * Keyed by the seat's name in tests/e2e/support/seats.js.
     *
     * @return array<string, array<string, mixed>>
     */
    private function seats(): array
    {
        return [
            'member' => [],
            'creator' => [],
            'cohost' => [],
            'owner' => [],
            'admin' => [],
            // Signed up through Discord, has not been through setup: no OSRS
            // name, no email, intro pending. The seat the intro is written for.
            'newcomer' => ['osrs_username' => null, 'email' => null, 'password' => null, 'onboarding_completed_at' => null],
            // Same, but registered with an email and a password, so the
            // intro has no Discord to offer and a password to protect.
            'emailer' => ['osrs_username' => null, 'discord_username' => null, 'discord_id' => null, 'onboarding_completed_at' => null],
            // Finished setup, has no email: announcements skip this account.
            'unreachable' => ['email' => null, 'password' => null],
            // The accounts that specs change for good, so that no other spec
            // reads them afterwards. Discord logins have neither an email nor a
            // password to begin with.
            'settler' => ['email' => null, 'password' => null],
            'leaver' => ['email' => null, 'password' => null],
            // An ordinary member an admin promotes, and an email/password one
            // who changes its address.
            'promotee' => [],
            'changer' => [],
            // Saves its notification preferences.
            'notifier' => [],
            // An admin changes its roles and permissions.
            'roled' => [],
            // Has a standing that will not sync; the diagnostics page acts on it.
            'stranded' => [],
            // One player on each team of the lockout card.
            'red' => [],
            'blue' => [],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    private function seat(string $key, array $overrides): void
    {
        $attributes = array_merge([
            'discord_id' => 'e2e-'.str_pad($key, 14, '0', STR_PAD_LEFT),
            'discord_username' => 'e2e_'.$key,
            'nickname' => ucfirst($key),
            'osrs_username' => 'E2E '.ucfirst($key),
            'email' => $key.'@e2e.test',
            'password' => self::PASSWORD,
            // Confirmed against the hiscores, which is the ordinary state; an
            // unconfirmed name puts a banner on every page.
            'osrs_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ], $overrides);

        // An emailer is known by its email alone, so the lookup key differs.
        $lookup = $attributes['discord_username'] !== null
            ? ['discord_username' => $attributes['discord_username']]
            : ['email' => $attributes['email']];

        User::forceCreate(array_merge($lookup, $attributes));
    }

    /**
     * A plain, running, open Snakes & Ladders event with a full board — the
     * one the play-through specs join and roll on. The fixtures are all edges;
     * this is the middle.
     */
    private function ladder(): void
    {
        $owner = User::where('discord_username', 'e2e_owner')->firstOrFail();

        $event = Event::create([
            'title' => 'E2E Ladder',
            'type' => 'SNAKES_LADDERS',
            'description' => 'The ordinary case.',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $board = Board::create(['event_id' => $event->id, 'size' => 'SIZE_5X5']);

        foreach (range(0, 24) as $position) {
            Tile::create([
                'board_id' => $board->id,
                'position' => $position,
                'type' => match ($position) {
                    7 => 'SNAKE',
                    4 => 'LADDER',
                    default => 'NORMAL',
                },
                'target_position' => match ($position) {
                    7 => 2,
                    4 => 12,
                    default => null,
                },
                'title_override' => 'Tile '.($position + 1),
            ]);
        }
    }

    /** A board the member stands on, with a tile that takes five kills. Only stream.spec.js plays it. */
    private function countedBoard(): void
    {
        $member = User::where('discord_username', 'e2e_member')->firstOrFail();
        $owner = User::where('discord_username', 'e2e_owner')->firstOrFail();

        $event = Event::create([
            'title' => 'E2E Stream board',
            'type' => 'SNAKES_LADDERS',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $board = Board::create(['event_id' => $event->id, 'size' => 'SIZE_5X5']);

        foreach (range(0, 24) as $position) {
            Tile::create([
                'board_id' => $board->id,
                'position' => $position,
                'type' => 'NORMAL',
                'title_override' => 'Counted '.($position + 1),
                'required_count' => 5,
            ]);
        }

        EventParticipant::create(['event_id' => $event->id, 'user_id' => $member->id]);
        PlayerBoard::create(['board_id' => $board->id, 'user_id' => $member->id, 'current_position' => 1]);
    }

    /** Nothing filled in yet, for the specs that do the filling. */
    private function emptyGrids(): void
    {
        $admin = User::where('discord_username', 'e2e_admin')->firstOrFail();
        $cohost = User::where('discord_username', 'e2e_owner')->firstOrFail();

        foreach (['SNAKES_LADDERS' => 'E2E Empty board', 'BINGO' => 'E2E Empty card'] as $type => $title) {
            $event = Event::create([
                'title' => $title,
                'type' => $type,
                'mode' => 'SOLO',
                'access_mode' => 'OPEN',
                'is_listed' => false,
                'start_date' => Carbon::now()->subDay(),
                'end_date' => Carbon::now()->addDays(30),
            ]);

            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $admin->id, 'is_owner' => true]);
            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $cohost->id, 'is_owner' => false]);

            if ($type === 'BINGO') {
                app(BingoService::class)->ensureSquares(BingoCard::create(['event_id' => $event->id, 'size' => 3]));
            } else {
                Board::create(['event_id' => $event->id, 'size' => 'SIZE_5X5']);
            }
        }
    }

    /**
     * A running, open 3x3 card that wins on a line — small enough that a whole
     * line is three claims. With review, every claim waits for the owner; without,
     * every claim counts the moment it is made.
     */
    private function bingo(string $title, bool $requiresApproval, string $winCondition = 'LINE'): void
    {
        $owner = User::where('discord_username', 'e2e_owner')->firstOrFail();

        $event = Event::create([
            'title' => $title,
            'type' => 'BINGO',
            'description' => 'The ordinary case.',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

        $card = BingoCard::create([
            'event_id' => $event->id,
            'size' => 3,
            'win_condition' => $winCondition,
            'requires_approval' => $requiresApproval,
        ]);

        app(BingoService::class)->ensureSquares($card);

        foreach ($card->squares()->orderBy('position')->get() as $square) {
            $square->update(['title_override' => 'Square '.($square->position + 1)]);
        }
    }

    /**
     * A team card with lockout: the red seat plays for E2E Reds, the blue seat
     * for E2E Blues, and the owner reviews.
     */
    private function lockout(): void
    {
        $this->bingo('E2E Lockout', requiresApproval: true);

        $event = Event::where('title', 'E2E Lockout')->firstOrFail();
        $event->update(['mode' => 'TEAM']);
        $event->bingoCard->update(['lockout' => true]);

        foreach (['red' => 'E2E Reds', 'blue' => 'E2E Blues'] as $seat => $name) {
            $team = Team::create(['name' => $name]);
            TeamMember::create(['team_id' => $team->id, 'user_id' => User::where('discord_username', "e2e_{$seat}")->value('id')]);
            $event->eventTeams()->create(['team_id' => $team->id]);
        }
    }

    /**
     * A team card that reveals its squares one at a time, with lockout, and
     * stops after two: the Item Race format. Same two teams as the lockout
     * card; claims count at once, so the draw is the only thing a host does.
     */
    private function reveal(): void
    {
        $this->bingo('E2E Reveal', requiresApproval: false);

        $event = Event::where('title', 'E2E Reveal')->firstOrFail();
        $event->update(['mode' => 'TEAM']);
        $event->bingoCard->update(['lockout' => true, 'reveal' => true, 'reveal_limit' => 2]);

        foreach (['E2E Reds', 'E2E Blues'] as $name) {
            $event->eventTeams()->create(['team_id' => Team::where('name', $name)->value('id')]);
        }
    }

    /**
     * Two battles between the red and the blue seat, each captain of a team of
     * its own: one still to be set up, one under way with known fleets.
     */
    private function battles(): void
    {
        $owner = User::where('discord_username', 'e2e_owner')->firstOrFail();
        $battleship = app(BattleshipService::class);

        $teams = collect(['red' => 'E2E Red Tide', 'blue' => 'E2E Blue Anchor'])->map(function (string $name, string $seat) {
            $team = Team::create(['name' => $name]);
            TeamMember::create(['team_id' => $team->id, 'user_id' => User::where('discord_username', "e2e_{$seat}")->value('id'), 'role' => 'OWNER']);

            return $team;
        });

        foreach (['E2E Battle' => Carbon::now()->subDay(), 'E2E Battle setup' => Carbon::now()->addDays(2)] as $title => $start) {
            $event = Event::create([
                'title' => $title,
                'type' => 'BATTLESHIP',
                'description' => 'The ordinary case.',
                'mode' => 'TEAM',
                'finish_rule' => 'STOP',
                'access_mode' => 'OPEN',
                'is_listed' => true,
                'start_date' => $start,
                'end_date' => Carbon::now()->addDays(30),
            ]);

            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);

            $sea = $event->battleSea()->create(['size' => 8, 'requires_approval' => true]);
            $battleship->ensureSquares($sea);

            foreach ($sea->squares()->orderBy('position')->get() as $square) {
                $square->update(['title_override' => 'Task '.($square->position + 1)]);
            }

            $teams->each(fn (Team $team) => $event->eventTeams()->create(['team_id' => $team->id]));

            if ($start->isFuture()) {
                continue;
            }

            // Both fleets lie along the top rows: A1-D1, A2-C2, A3-C3 and A4-B4.
            foreach ($teams as $team) {
                foreach (['SLOOP' => 0, 'SKIFF' => 8, 'LONGBOAT' => 16, 'RAFT' => 24] as $name => $position) {
                    $sea->ships()->create(['team_id' => $team->id, 'name' => $name, 'length' => BattleSea::FLEETS[8][$name], 'position' => $position, 'vertical' => false, 'locked_at' => now()]);
                }
            }

            $sea->update(['dealt_at' => $start]);
        }
    }

    /**
     * A running, open race on a boss. Its numbers come from the Wise Old Man
     * stand-in in tests/e2e/serve.js, which the specs set per name.
     */
    private function dropRace(): void
    {
        $owner = User::where('discord_username', 'e2e_owner')->firstOrFail();

        $event = Event::create([
            'title' => 'E2E Drop Race',
            'type' => 'DROP_RACE',
            'metric' => 'vorkath',
            'description' => 'The ordinary case.',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $owner->id, 'is_owner' => true]);
    }

    /** @param  list<string>  $titles */
    private function coHost(string $username, array $titles): void
    {
        $user = User::where('discord_username', $username)->firstOrFail();

        foreach (Event::whereIn('title', $titles)->get() as $event) {
            BoardAuthor::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id], ['is_owner' => false]);
        }
    }
}
