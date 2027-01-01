<?php

namespace Database\Seeders;

use App\Models\BoardAuthor;
use App\Models\BoardTeam;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventStanding;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every event type in three states to look at: well under way, just started
 * and not started yet. Re-running replaces them.
 *
 *   SEED_VIEWER=<discord username> php artisan db:seed --class=ClanRunningEventsSeeder
 *
 * The viewer hosts some, plays in some and only reads the rest.
 */
class ClanRunningEventsSeeder extends ClanRouteHistorySeeder
{
    private const TITLES = [
        'Vanguard Winter Climb', 'Vanguard New Year Bingo', 'Vanguard Zulrah Rush', 'Vanguard Harbour Battle',
        'Vanguard Friday Dash', 'Vanguard Pet Bingo', 'Vanguard Vorkath Week', 'Vanguard Pirate Battle',
        'Vanguard Inferno Climb', 'Vanguard Clue Bingo', 'Vanguard Fishing Month', 'Vanguard Kraken Battle',
    ];

    private const JUMPS = [4 => 16, 11 => 25, 20 => 34, 30 => 41, 15 => 5, 27 => 13, 38 => 22, 45 => 31];

    public function run(): void
    {
        mt_srand(20270101);

        $members = $this->seedMembers();
        $teams = $this->seedTeams($members);
        $tasks = (new TaskSeeder)->sync()->shuffle()->values();
        $host = $members->first();
        $viewer = User::where('discord_username', (string) getenv('SEED_VIEWER'))->first();

        Event::whereIn('title', self::TITLES)->get()->each->delete();

        // Well under way.
        $climb = $this->seedClimb('Vanguard Winter Climb', 'TEAM', now()->subDays(6), now()->addDays(8), $host, $tasks);
        foreach ($teams as $team) {
            BoardTeam::create(['event_id' => $climb->id, 'team_id' => $team->id]);
            $this->play($climb, $team->members->first()->user, $team, $team->members->pluck('user'), minGap: 10, maxGap: 20);
        }
        $this->addHost($climb, $viewer);

        $this->seedBingo($teams, $host, $tasks, 'Vanguard New Year Bingo', now()->subDays(5), now()->addDays(4), 'FULL_HOUSE');
        $this->seedRace('Vanguard Zulrah Rush', 'DROP_RACE', 'zulrah', now()->subDays(4), now()->addDays(3), $host, $members->take(7)->push($viewer)->filter(), 60);
        $this->seedBattle($teams->take(2)->values(), $host, $tasks, 'Vanguard Harbour Battle', now()->subDays(3), now()->addDays(5));

        // Just started.
        $dash = $this->seedClimb('Vanguard Friday Dash', 'SOLO', now()->subHour(), now()->addDays(7), $host, $tasks);
        foreach ($members->take(6)->push($viewer)->filter() as $player) {
            $this->play($dash, $player, null, collect([$player]), minGap: 10, maxGap: 20);
        }

        $this->seedBingo($teams, $host, $tasks, 'Vanguard Pet Bingo', now()->subHours(2), now()->addDays(10), 'FULL_HOUSE');
        $vorkath = $this->seedRace('Vanguard Vorkath Week', 'DROP_RACE', 'vorkath', now()->subMinutes(90), now()->addDays(7), $host, $members->take(5), 9);
        $this->addHost($vorkath, $viewer);
        $this->seedBattle($teams->take(2)->values(), $host, $tasks, 'Vanguard Pirate Battle', now()->subHours(3), now()->addDays(7));

        // Not started yet.
        $inferno = $this->seedClimb('Vanguard Inferno Climb', 'SOLO', now()->addDays(2), now()->addDays(9), $host, $tasks);
        $members->take(4)->each(fn (User $member) => EventParticipant::create(['event_id' => $inferno->id, 'user_id' => $member->id]));
        $clues = $this->seedBingo($teams, $host, $tasks, 'Vanguard Clue Bingo', now()->addDays(3), now()->addDays(10), 'FULL_HOUSE');
        $this->addHost($clues, $viewer);
        $this->seedRace('Vanguard Fishing Month', 'SKILL_RACE', 'fishing', now()->addDays(4), now()->addDays(34), $host, $members->take(6)->push($viewer)->filter());
        $this->seedBattle($teams->take(2)->values(), $host, $tasks, 'Vanguard Kraken Battle', now()->addDays(2), now()->addDays(9));

        Event::whereIn('title', self::TITLES)->orderBy('start_date')->get()
            ->each(fn (Event $event) => $this->command?->line("{$event->title}: /events/{$event->id}"));
    }

    private function seedClimb(string $title, string $mode, Carbon $start, Carbon $end, User $host, Collection $tasks): Event
    {
        return $this->seedEvent(['title' => $title, 'size' => 'SIZE_7X7', 'jumps' => self::JUMPS], $mode, $start, $end, $host, $tasks);
    }

    private function addHost(Event $event, ?User $user): void
    {
        if ($user !== null) {
            BoardAuthor::create(['event_id' => $event->id, 'user_id' => $user->id, 'is_owner' => false]);
        }
    }

    /**
     * Kills count as reported by the plugin: a sync with Wise Old Man, which
     * knows none of these names, leaves those standing.
     *
     * @param  Collection<int, User>  $racers
     */
    private function seedRace(string $title, string $type, string $metric, Carbon $start, Carbon $end, User $host, Collection $racers, int $kills = 0): Event
    {
        $event = Event::create([
            'title' => $title,
            'type' => $type,
            'metric' => $metric,
            'description' => 'A race of the Varrock Vanguard clan.',
            'mode' => 'SOLO',
            'access_mode' => 'OPEN',
            'is_listed' => true,
            'start_date' => $start,
            'end_date' => $end,
        ]);

        BoardAuthor::create(['event_id' => $event->id, 'user_id' => $host->id, 'is_owner' => true]);

        foreach ($racers->values() as $i => $racer) {
            EventParticipant::create(['event_id' => $event->id, 'user_id' => $racer->id]);
            $count = $kills === 0 ? 0 : max(1, (int) round($kills * (1 - $i * 0.12)) + mt_rand(0, 2));
            EventStanding::create([
                'event_id' => $event->id,
                'user_id' => $racer->id,
                'username' => $racer->osrs_username ?? $racer->nickname ?? $racer->discord_username,
                'gained' => $count,
                'live_gained' => $count,
            ]);
        }

        return $event;
    }
}
