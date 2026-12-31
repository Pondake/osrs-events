<?php

namespace Database\Seeders;

use App\Models\BattleSquare;
use App\Models\BingoSquare;
use App\Models\EventBlueprint;
use App\Models\Task;
use App\Models\Tile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The task catalogue hosts pick from — reference data, not demo data.
 *
 * It lived inside DemoDataSeeder, which also invents users, events and played
 * boards, so the only way to get these rows was to fake a clan alongside them.
 * On production that left the picker empty until somebody imported a wiki page
 * by hand (WikiController::importTask writes the same table).
 *
 * Safe to re-run: titles are the key, and a row is filled rather than replaced,
 * so a description a host has edited comes back to what this file says while
 * the row keeps its id and every tile pointing at it.
 */
class TaskSeeder extends Seeder
{
    public function run(): void
    {
        $this->sync();
    }

    /**
     * Write the catalogue and hand it back, so DemoDataSeeder can hang its
     * boards off the same rows instead of keeping a second copy.
     *
     * @return Collection<int, Task>
     */
    public function sync(): Collection
    {
        $tasks = $this->catalogue();

        // firstOrNew + manual save (not updateOrCreate) so an existing row's
        // 'id' is never included in the update payload — updateOrCreate would
        // otherwise try to overwrite the primary key with a fresh uuid() on
        // every single re-run. Filling every re-run (not just on create) is
        // what backfills wiki_url onto rows seeded before that column was
        // read here — a plain firstOrCreate would leave those permanently
        // null.
        return collect($tasks)->map(function ($data, $title) {
            $task = Task::firstOrNew(['title' => $title]);
            if (! $task->exists) {
                $task->id = (string) str()->uuid();
            }
            $task->fill(Arr::except($data, 'wiki_page_id'));
            $task->save();

            return $task;
        })->values()->tap(fn () => $this->linkToWiki());
    }

    /**
     * Only the titles this site has never had, for a deploy: an edited task
     * keeps its text, a renamed one is known by its wiki page, and one an
     * admin deleted stays deleted.
     */
    public function addMissing(): int
    {
        $known = Task::withTrashed()->get(['title', 'wiki_page_id']);
        $titles = $known->pluck('title')->flip();
        $pages = $known->pluck('wiki_page_id')->filter()->flip();
        $missing = collect($this->catalogue())->reject(fn (array $data, string $title) => $titles->has($title)
            || $pages->has($data['wiki_page_id'] ?? 0));

        $missing->each(fn (array $data, string $title) => Task::create(['title' => $title, ...$data]));

        return $missing->count();
    }

    /**
     * Give the standard tasks the plugin can see their wiki page, which is
     * what makes the plugin follow them. A page belongs to one task, so a
     * task a host picked from the wiki for the same page is merged into the
     * standard one; its tiles keep the text they had.
     */
    public function linkToWiki(): int
    {
        $pages = collect($this->catalogue())->map(fn (array $data) => $data['wiki_page_id'] ?? null)->filter();
        $tasks = Task::whereIn('title', $pages->keys())->whereNull('wiki_page_id')->get()
            ->filter(fn (Task $task) => $pages->has($task->title));

        foreach ($tasks as $task) {
            DB::transaction(function () use ($task, $pages) {
                $picked = Task::withTrashed()->firstWhere('wiki_page_id', $pages[$task->title]);

                if ($picked !== null) {
                    $this->merge($picked, $task);
                }

                $task->update(['wiki_page_id' => $pages[$task->title], 'wiki_kind' => $picked?->wiki_kind]);
            });
        }

        return $tasks->count();
    }

    private function merge(Task $from, Task $into): void
    {
        foreach ([Tile::class, BingoSquare::class, BattleSquare::class] as $model) {
            $model::where('task_id', $from->id)
                ->where(fn ($q) => $q->whereNull('title_override')->orWhere('title_override', ''))
                ->update(['title_override' => $from->title]);
            $model::where('task_id', $from->id)->update(['task_id' => $into->id]);
        }

        foreach (EventBlueprint::where('layout', 'like', "%{$from->id}%")->get() as $blueprint) {
            $blueprint->update(['layout' => array_map(
                fn (array $entry) => ($entry['task_id'] ?? null) === $from->id ? [...$entry, 'task_id' => $into->id] : $entry,
                $blueprint->layout,
            )]);
        }

        $from->update(['wiki_page_id' => null]);
        $from->delete();
    }

    /** @return array<string, array{description: string, wiki_url: string, icon_url?: string, default_count?: int, wiki_page_id?: int}> */
    private function catalogue(): array
    {
        // icon_url points at real OSRS Wiki item/NPC thumbnails, looked up
        // once via the wiki's public MediaWiki API (action=query&prop=pageimages)
        // and hardcoded here — not a live fetch at seed time (no network call
        // happens when this runs), just a stable URL a real wiki-search feature
        // (TileEditModal, not yet built — see docs/backlog.md) would have
        // stored the same way. wiki_url is the plain /w/ page link — that's
        // what WikiController::importTask stores on a real wiki-sourced task,
        // and what the "your task" card and the bingo claim dialog link out
        // to (see docs/backlog.md, "Active bingo/S&L tasks need a wiki link").
        //
        // Deliberately more entries than any one board has NORMAL tiles for
        // (9x9 is the largest at ~73): seedTiles() assigns one to every
        // NORMAL tile now instead of ~30% of them, and a demo board with 73
        // tiles drawing from 14 tasks read as the same handful of cows and
        // shrimp repeated six times over.
        return [
            'Kill cows' => [
                'default_count' => 50,
                'description' => 'Head to Lumbridge or Falador and work through the cow fields.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Cow_%281%29.png/100px-Cow_%281%29.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Cow',
                'wiki_page_id' => 12398,
            ],
            'Fish shrimp' => [
                'default_count' => 100,
                'description' => 'Small net fishing at any beginner spot. Lumbridge Swamp works.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Raw_shrimps_detail.png/100px-Raw_shrimps_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Shrimps',
            ],
            'Chop logs' => [
                'default_count' => 300,
                'description' => 'Any tree counts. Bring an axe you can actually swing.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Logs_detail.png/100px-Logs_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Woodcutting',
            ],
            'Mine iron ore' => [
                'default_count' => 200,
                'description' => 'The Al Kharid mine is usually the least crowded.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Iron_ore_detail.png/100px-Iron_ore_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Iron_ore',
            ],
            'Cook trout' => [
                'default_count' => 100,
                'description' => "Don't forget a fire or range nearby, raw trout doesn't count.",
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Raw_trout_detail.png/100px-Raw_trout_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Trout',
            ],
            'Craft gold rings' => [
                'default_count' => 30,
                'description' => 'Needs a furnace and gold bars, and Crafting level 5.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Gold_ring_detail.png/100px-Gold_ring_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Gold_ring',
            ],
            'Fletch arrows' => [
                'default_count' => 200,
                'description' => 'Arrowtips on headless arrows, any metal.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Headless_arrow_detail.png/100px-Headless_arrow_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Headless_arrow',
            ],
            'Smith bronze bars' => [
                'default_count' => 50,
                'description' => 'Smithing 1: bronze bars from tin and copper ore.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Bronze_bar_detail.png/100px-Bronze_bar_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Bronze_bar',
            ],
            'Complete a clue scroll' => [
                'description' => 'Any difficulty counts. Screenshot the reward.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28easy%29_detail.png/100px-Clue_scroll_%28easy%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll',
            ],
            'Reach level 50 Woodcutting' => [
                'description' => 'Grinding maples is the usual mid-level route.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Maple_logs_detail.png/100px-Maple_logs_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Woodcutting',
            ],
            'Kill the Giant Mole' => [
                'description' => "Falador Park's secret entrance. Bring a spade to find it.",
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Giant_Mole.png/100px-Giant_Mole.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Giant_Mole',
                'wiki_page_id' => 12426,
            ],
            'Complete a Barbarian Assault wave' => [
                'description' => 'A team of five, any role. Any completed wave counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Barbarian_Assault_gameplay.png/100px-Barbarian_Assault_gameplay.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Barbarian_Assault',
            ],
            'Catch lobsters' => [
                'default_count' => 50,
                'description' => 'Lobster pot fishing, Fishing level 40 required.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Lobster_detail.png/100px-Lobster_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Lobster',
            ],
            'Enchant sapphire rings' => [
                'default_count' => 20,
                'description' => 'Lvl-1 Enchant, the cheapest jewelry enchant in the game.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Sapphire_ring_detail.png/100px-Sapphire_ring_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Lvl-1_Enchant',
            ],

            // Bossing.
            'Kill Vorkath' => [
                'description' => 'Dragon Slayer II required. Anti-fire and ranged gear recommended.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Vorkath.png/100px-Vorkath.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Vorkath',
                'wiki_page_id' => 108371,
            ],
            'Kill Zulrah' => [
                'default_count' => 5,
                'description' => 'Learn the rotation or bring a guide, because it changes phase on you.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Zulrah_%28serpentine%29.png/100px-Zulrah_%28serpentine%29.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Zulrah',
                'wiki_page_id' => 44127,
            ],
            'Kill the Kraken' => [
                'description' => 'Kraken Cove, on a Kraken or cave kraken task. Needs 87 Slayer and 50 Magic.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Kraken.png/100px-Kraken.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Kraken',
                'wiki_page_id' => 29357,
            ],
            'Kill General Graardor' => [
                'description' => 'Bandos, God Wars Dungeon. Bring a team or a lot of food.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/General_Graardor.png/100px-General_Graardor.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/General_Graardor',
                'wiki_page_id' => 23913,
            ],
            'Kill Cerberus' => [
                'description' => 'Taverley Dungeon. Watch the lava pools and the ghost phases.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Cerberus.png/100px-Cerberus.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Cerberus',
                'wiki_page_id' => 55174,
            ],
            'Defeat the Corporeal Beast' => [
                'description' => 'A team boss. Solo is possible but slow. Spectral spirit shield helps.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Corporeal_Beast.png/100px-Corporeal_Beast.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Corporeal_Beast',
                'wiki_page_id' => 41957,
            ],
            'Kill King Black Dragon' => [
                'description' => 'His lair is reached through the deep Wilderness. Bring anti-fire.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/King_Black_Dragon.png/100px-King_Black_Dragon.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/King_Black_Dragon',
                'wiki_page_id' => 11870,
            ],
            'Complete a Chambers of Xeric raid' => [
                'description' => 'Solo or with a team. Any completed raid counts, points aside.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Chambers_of_Xeric',
                'wiki_page_id' => 82089,
            ],
            'Kill TzTok-Jad' => [
                'description' => 'The Fight Cave. Fire cape is the proof.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/TzTok-Jad.png/100px-TzTok-Jad.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/TzTok-Jad',
                'wiki_page_id' => 12788,
            ],
            'Kill the Alchemical Hydra' => [
                'description' => 'Karuulm Slayer Dungeon, level 95 Slayer. Four phases, watch the attack switches.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Alchemical_Hydra_%28serpentine%29.png/100px-Alchemical_Hydra_%28serpentine%29.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Alchemical_Hydra',
                'wiki_page_id' => 199891,
            ],

            // Slayer.
            'Complete a Slayer task' => [
                'description' => 'Any assigned task, from any Slayer master, finished start to end.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Slayer',
            ],
            'Kill monsters on a single Slayer task' => [
                'default_count' => 50,
                'description' => "Doesn't need to finish the task. Every kill of the assigned monster counts.",
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Slayer',
            ],

            // Clues.
            'Complete a medium clue scroll' => [
                'description' => 'Screenshot the reward, same as the easy one.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28medium%29_detail.png/100px-Clue_scroll_%28medium%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll_(medium)',
            ],
            'Complete a hard clue scroll' => [
                'description' => 'Screenshot the reward, same as the easy one.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28hard%29_detail.png/100px-Clue_scroll_%28hard%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll_(hard)',
            ],
            'Complete an elite clue scroll' => [
                'description' => 'Screenshot the reward, same as the easy one.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28elite%29_detail.png/100px-Clue_scroll_%28elite%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll_(elite)',
            ],

            // Minigames.
            'Complete a game of Pest Control' => [
                'description' => 'Void Knight outpost. Win or lose, a completed game counts.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Pest_Control',
            ],
            'Win a game of Castle Wars' => [
                'description' => 'Either team, either flag captured or barricade defended to a win.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Castle_Wars',
            ],
            'Complete a Tempoross kill' => [
                'description' => 'Take the Spirit Anglers\' boat from the Ruins of Unkah. A subdued Tempoross counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Tempoross.png/100px-Tempoross.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Tempoross',
                'wiki_page_id' => 291284,
            ],
            'Complete a Wintertodt kill' => [
                'description' => 'Behind the Doors of Dinh in the Northern Tundras of Great Kourend. Any subdued Wintertodt counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Phoenix_%28follower%29.png/100px-Phoenix_%28follower%29.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Wintertodt',
                'wiki_page_id' => 69573,
            ],
            'Catch a Guardian at Zalcano' => [
                'description' => 'Song of the Elves required. A fight that ends in a kill counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Zalcano.png/100px-Zalcano.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Zalcano',
                'wiki_page_id' => 221996,
            ],
            'Complete a Nightmare Zone session' => [
                'description' => 'Any length session, any bosses picked, points spent or not.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Nightmare_Zone',
            ],
            'Win a game of Last Man Standing' => [
                'description' => 'Any map, any bracket. The win is the proof.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Last_Man_Standing',
            ],
            'Complete a Fishing Trawler trip' => [
                'description' => 'Port Khazard. The boat has to actually stay afloat.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Fishing_Trawler',
            ],
            'Complete a Barrows run' => [
                'description' => "All six brothers, chest opened. The reward roll doesn't matter.",
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Barrows',
                'wiki_page_id' => 10064,
            ],
            'Complete a game of Trouble Brewing' => [
                'description' => 'Mos Le\'Harmless, after Cabin Fever. Either crew, any finished round.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Trouble_Brewing',
            ],

            // Skilling, beyond the starter set above.
            'Reach level 40 Herblore' => [
                'description' => 'Prayer potions open up on the way, at level 38.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Herblore',
            ],
            'Make prayer potions' => [
                'default_count' => 50,
                'description' => 'Ranarr weed + snape grass, Herblore level 38.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Prayer_potion%284%29_detail.png/100px-Prayer_potion%284%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Prayer_potion',
            ],
            'Cast High Level Alchemy' => [
                'default_count' => 100,
                'description' => 'Level 55 Magic. An alchemy staff or a bank of nature runes helps.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/High_Level_Alchemy',
            ],
            'Craft nature runes' => [
                'default_count' => 50,
                'description' => 'The Nature Altar on Karamja or the Abyss, Runecraft level 44.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Nature_rune_detail.png/100px-Nature_rune_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Nature_rune',
            ],
            'Run laps of a rooftop agility course' => [
                'default_count' => 20,
                'description' => 'Any single rooftop course, any level. Draynor to Ardougne all count.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Agility',
            ],
            'Catch implings' => [
                'default_count' => 30,
                'description' => 'Puro-Puro or the open world, any impling jar counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Impling_jar_detail.png/100px-Impling_jar_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Hunter',
            ],
            'Build a room in a player-owned house' => [
                'description' => 'Any room, any furniture: a house with one more room than it started with.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Construction',
            ],
            'Grow a full patch of herbs' => [
                'description' => 'Plant, protect and harvest one herb patch start to finish.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Farming',
            ],
            'Bake chocolate cakes' => [
                'default_count' => 50,
                'description' => 'Cooking level 50. Add chocolate to a cake that is already baked.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Chocolate_cake_detail.png/100px-Chocolate_cake_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Chocolate_cake',
            ],
            'Spin bow strings' => [
                'default_count' => 100,
                'description' => 'Flax at a spinning wheel. Lumbridge or Seers\' Village both work.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Bow_string_detail.png/100px-Bow_string_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Bow_string',
            ],
            'Kill Hill Giants' => [
                'default_count' => 20,
                'description' => 'Edgeville Dungeon is the usual spot. Big bones are the tell.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Big_bones_detail.png/100px-Big_bones_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Hill_Giant',
                'wiki_page_id' => 20667,
            ],

            // Quests & diaries.
            'Complete Dragon Slayer I' => [
                'description' => 'The quest that unlocks rune platebody and green dragonhide.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Dragon_Slayer_I',
            ],
            'Complete an Achievement Diary tier' => [
                'description' => 'Any region, any tier. Easy through Elite all count.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Achievement_Diary',
            ],
            'Complete Monkey Madness II' => [
                'description' => 'One of the longest quests in the game, so budget a real session for it.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Monkey_Madness_II',
            ],
            'Complete Recipe for Disaster' => [
                'description' => 'Every subquest finished, Culinaromancer freed.',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Recipe_for_Disaster',
            ],

            // More bosses, from a first boss up to raids.
            'Kill Obor' => [
                'description' => 'The hill giant boss in Edgeville Dungeon. The first visit takes a giant key from Hill Giants.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Obor.png/100px-Obor.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Obor',
                'wiki_page_id' => 80432,
            ],
            'Kill Bryophyta' => [
                'description' => 'The moss giant boss in the Varrock Sewers. The first visit takes a mossy key from moss giants.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Bryophyta.png/100px-Bryophyta.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Bryophyta',
                'wiki_page_id' => 115742,
            ],
            'Kill Scurrius' => [
                'description' => 'The rat king in the Varrock Sewers, made for combat levels 60 to 90.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Scurrius.png/100px-Scurrius.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Scurrius',
                'wiki_page_id' => 404457,
            ],
            'Kill Sarachnis' => [
                'description' => 'Forthos Dungeon, south of the Spider Den. A good mid-level boss.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Sarachnis.png/100px-Sarachnis.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Sarachnis',
                'wiki_page_id' => 222974,
            ],
            'Kill Dagannoth Rex' => [
                'description' => 'The melee king in the depths of the Waterbirth Island Dungeon.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Dagannoth_Rex.png/100px-Dagannoth_Rex.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Dagannoth_Rex',
                'wiki_page_id' => 15743,
            ],
            'Kill the Kalphite Queen' => [
                'description' => 'She has two forms, and both have to go down.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Kalphite_Queen.png/100px-Kalphite_Queen.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Kalphite_Queen',
                'wiki_page_id' => 12838,
            ],
            'Kill Kree\'arra' => [
                'description' => 'Armadyl, God Wars Dungeon. Needs 70 Ranged, a crossbow and a mithril grapple.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Kree%27arra.png/100px-Kree%27arra.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Kree%27arra',
                'wiki_page_id' => 23911,
            ],
            'Kill Commander Zilyana' => [
                'description' => 'Saradomin, God Wars Dungeon. 40 kills or an ecumenical key opens her door.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Commander_Zilyana.png/100px-Commander_Zilyana.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Commander_Zilyana',
                'wiki_page_id' => 23823,
            ],
            'Kill K\'ril Tsutsaroth' => [
                'description' => 'Zamorak, God Wars Dungeon. Needs 70 Hitpoints to cross the river.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/K%27ril_Tsutsaroth.png/100px-K%27ril_Tsutsaroth.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/K%27ril_Tsutsaroth',
                'wiki_page_id' => 22758,
            ],
            'Kill the Grotesque Guardians' => [
                'description' => 'The Slayer Tower roof, on a gargoyle task. Needs 75 Slayer and a brittle key.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Fighting_Grotesque_Guardians.png/100px-Fighting_Grotesque_Guardians.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Grotesque_Guardians',
                'wiki_page_id' => 105430,
            ],
            'Kill the Chaos Elemental' => [
                'description' => 'West of the Rogues\' Castle, deep in the Wilderness. Only bring what you can lose.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Chaos_Elemental.png/100px-Chaos_Elemental.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Chaos_Elemental',
                'wiki_page_id' => 13099,
            ],
            'Kill the Phantom Muspah' => [
                'description' => 'Ghorrock Dungeon, after Secrets of the North.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Phantom_Muspah_%28ranged%29.png/100px-Phantom_Muspah_%28ranged%29.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Phantom_Muspah',
                'wiki_page_id' => 373603,
            ],
            'Defeat the Royal Titans' => [
                'description' => 'Eldric the Ice King and Branda the Fire Queen, in one fight.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Fighting_Royal_Titans.png/100px-Fighting_Royal_Titans.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Royal_Titans',
            ],
            'Defeat the Hueycoatl' => [
                'description' => 'On the Darkfrost in Varlamore, in a group of up to 20.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/The_Hueycoatl.png/100px-The_Hueycoatl.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/The_Hueycoatl',
                'wiki_page_id' => 490704,
            ],
            'Kill Amoxliatl' => [
                'description' => 'An entry-level boss in the Ruins of Tapoyauik, after The Heart of Darkness.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Amoxliatl.png/100px-Amoxliatl.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Amoxliatl',
                'wiki_page_id' => 537911,
            ],
            'Kill the Deranged archaeologist' => [
                'description' => 'The southern end of the Tar Swamp on Fossil Island.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Deranged_archaeologist.png/100px-Deranged_archaeologist.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Deranged_archaeologist',
                'wiki_page_id' => 103094,
            ],
            'Harvest a Hespori' => [
                'description' => 'The Farming Guild, 65 Farming. The seed takes 22 to 32 hours to grow, so plant it early.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Hespori.png/100px-Hespori.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Hespori',
                'wiki_page_id' => 199867,
            ],
            'Complete the Gauntlet' => [
                'description' => 'Prifddinas. Gather, gear up and beat the Crystalline Hunllef. Normal or Corrupted.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/The_Gauntlet.png/100px-The_Gauntlet.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/The_Gauntlet',
            ],
            'Open the chest at the Moons of Peril' => [
                'description' => 'Neypotzli, beneath Cam Torum, after Perilous Moons. Any moon defeated counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Neypotzli.png/100px-Neypotzli.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Moons_of_Peril',
            ],
            'Complete a Tombs of Amascut raid' => [
                'description' => 'Solo or with a team, any raid level. Needs Beneath Cursed Sands.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Tombs_of_Amascut.png/100px-Tombs_of_Amascut.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Tombs_of_Amascut',
                'wiki_page_id' => 326230,
            ],
            'Complete a Theatre of Blood raid' => [
                'description' => 'Ver Sinhaza. Any mode, any team size.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Theatre_of_Blood_logo.png/100px-Theatre_of_Blood_logo.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Theatre_of_Blood',
                'wiki_page_id' => 112226,
            ],

            // Monsters anybody can find.
            'Kill goblins' => [
                'default_count' => 50,
                'description' => 'Lumbridge has more of them than anybody needs.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Goblin.png/100px-Goblin.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Goblin',
                'wiki_page_id' => 11672,
            ],
            'Kill moss giants' => [
                'default_count' => 25,
                'description' => 'The Varrock Sewers have them. Fire spells hit them hardest.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Moss_giant.png/100px-Moss_giant.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Moss_giant',
                'wiki_page_id' => 12212,
            ],
            'Kill green dragons' => [
                'default_count' => 20,
                'description' => 'The Wilderness or the Corsair Cove Dungeon. Bring an anti-dragon shield.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Green_dragon.png/100px-Green_dragon.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Green_dragon',
                'wiki_page_id' => 11971,
            ],
            'Kill fire giants' => [
                'default_count' => 25,
                'description' => 'Popular for training, and they drop the rune scimitar.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Fire_giant.png/100px-Fire_giant.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Fire_giant',
                'wiki_page_id' => 12114,
            ],
            'Kill lesser demons' => [
                'default_count' => 25,
                'description' => 'The Chasm of Fire is one of the best spots.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Lesser_demon.png/100px-Lesser_demon.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Lesser_demon',
                'wiki_page_id' => 12372,
            ],
            'Kill ankou' => [
                'default_count' => 25,
                'description' => 'The fourth level of the Stronghold of Security has them.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Ankou.png/100px-Ankou.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Ankou',
                'wiki_page_id' => 13108,
            ],

            // Gathering and making things.
            'Mine coal' => [
                'default_count' => 100,
                'description' => 'Needs 30 Mining. A coal bag saves you half the walking.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Coal_detail.png/100px-Coal_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Coal',
            ],
            'Catch swordfish' => [
                'default_count' => 50,
                'description' => 'Harpoon fishing, level 50 Fishing.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Swordfish_detail.png/100px-Swordfish_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Swordfish',
            ],
            'Catch karambwan' => [
                'default_count' => 50,
                'description' => 'Needs 65 Fishing, a karambwan vessel and raw karambwanji as bait.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Raw_karambwan_detail.png/100px-Raw_karambwan_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Raw_karambwan',
            ],
            'Catch sharks' => [
                'default_count' => 30,
                'description' => 'Harpoon fishing, level 76 Fishing. Catherby and the Fishing Guild both work.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Raw_shark_detail.png/100px-Raw_shark_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Raw_shark',
            ],
            'Chop yew logs' => [
                'default_count' => 100,
                'description' => 'Needs 60 Woodcutting.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Yew_logs_detail.png/100px-Yew_logs_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Yew_logs',
            ],
            'Burn oak logs' => [
                'default_count' => 100,
                'description' => 'Needs 15 Firemaking.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Oak_logs_detail.png/100px-Oak_logs_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Oak_logs',
            ],
            'Pick flax' => [
                'default_count' => 200,
                'description' => 'One plant gives more than one, so stay at the same field.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Flax_detail.png/100px-Flax_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Flax',
            ],
            'Smelt steel bars' => [
                'default_count' => 50,
                'description' => 'One iron ore and two coal each, level 30 Smithing.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Steel_bar_detail.png/100px-Steel_bar_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Steel_bar',
            ],
            'Bake apple pies' => [
                'default_count' => 30,
                'description' => 'Needs 30 Cooking and a range.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Apple_pie_detail.png/100px-Apple_pie_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Apple_pie',
            ],
            'Fletch willow longbows' => [
                'default_count' => 50,
                'description' => 'Needs 40 Fletching. Strung, not just cut.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Willow_longbow_detail.png/100px-Willow_longbow_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Willow_longbow',
            ],
            'Make amulets of strength' => [
                'default_count' => 10,
                'description' => 'Ruby amulets with Lvl-3 Enchant: 50 Crafting and 49 Magic.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Amulet_of_strength_detail.png/100px-Amulet_of_strength_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Amulet_of_strength',
            ],
            'Craft air runes' => [
                'default_count' => 500,
                'description' => 'Any amount per trip. More runes per essence as your Runecraft goes up.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Air_rune_detail.png/100px-Air_rune_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Air_rune',
            ],
            'Bury dragon bones' => [
                'default_count' => 50,
                'description' => 'Offering them at an altar counts too.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Dragon_bones_detail.png/100px-Dragon_bones_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Dragon_bones',
            ],
            'Catch red chinchompas' => [
                'default_count' => 30,
                'description' => 'Box traps, 63 Hunter, after Eagles\' Peak.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Red_chinchompa_detail.png/100px-Red_chinchompa_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Red_chinchompa',
            ],
            'Harvest herbiboars' => [
                'default_count' => 5,
                'description' => 'Track them on Fossil Island. Needs 80 Hunter and 31 Herblore.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Herbiboar.png/100px-Herbiboar.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Herbiboar',
                'wiki_page_id' => 103100,
            ],
            'Empty bird houses' => [
                'default_count' => 4,
                'description' => 'Fossil Island. They fill in about 50 minutes.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Bird_house_trapping.png/100px-Bird_house_trapping.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Bird_house_trapping',
            ],
            'Pickpocket Master Farmers' => [
                'default_count' => 50,
                'description' => 'Needs 38 Thieving. Keep a free slot for the seeds.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Master_Farmer.png/100px-Master_Farmer.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Master_Farmer',
                'wiki_page_id' => 17438,
            ],
            'Complete a farming contract' => [
                'description' => 'From Guildmaster Jane in the Farming Guild. Easy to hard all count.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Farming_Guild.png/100px-Farming_Guild.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Farming_contracts',
            ],
            'Mine a shooting star' => [
                'description' => 'One lands about every 90 minutes on each world. Stardust in your bag is the proof.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Shooting_Stars.png/100px-Shooting_Stars.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Shooting_Stars',
            ],

            // Skilling activities.
            'Win a game of Guardians of the Rift' => [
                'description' => 'Temple of the Eye. The rift has to close.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Guardians_of_the_Rift.png/100px-Guardians_of_the_Rift.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Guardians_of_the_Rift',
                'wiki_page_id' => 347215,
            ],
            'Forge a sword at Giants\' Foundry' => [
                'description' => 'Needs the Sleeping Giants quest. Hand it in to Kovac.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Giants%27_Foundry.png/100px-Giants%27_Foundry.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Giants%27_Foundry',
            ],
            'Complete Mahogany Homes contracts' => [
                'default_count' => 5,
                'description' => 'Any tier. Bring planks and steel bars.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Mahogany_Homes_logo.png/100px-Mahogany_Homes_logo.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Mahogany_Homes',
            ],
            'Complete a round of Tithe Farm' => [
                'description' => 'Hosidius, 34 Farming. Fruit in the sack counts.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Tithe_Farm_entrance.png/100px-Tithe_Farm_entrance.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Tithe_Farm',
            ],
            'Loot a coffin in the Hallowed Sepulchre' => [
                'description' => 'Needs 52 Agility and Sins of the Father. Any floor.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Hallowed_Sepulchre_lobby.png/100px-Hallowed_Sepulchre_lobby.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Hallowed_Sepulchre',
            ],
            'Clean pay-dirt' => [
                'default_count' => 100,
                'description' => 'Motherlode Mine, 30 Mining.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Motherlode_Mine.png/100px-Motherlode_Mine.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Motherlode_Mine',
            ],
            'Complete a game of Volcanic Mine' => [
                'description' => 'Fossil Island, 50 Mining. The entry fee is paid in numulite.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Volcanic_Mine.png/100px-Volcanic_Mine.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Volcanic_Mine',
            ],
            'Complete orders at Mastering Mixology' => [
                'default_count' => 10,
                'description' => 'The Herblore minigame in Aldarin.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Mastering_Mixology_room.png/100px-Mastering_Mixology_room.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Mastering_Mixology',
            ],
            'Loot a room in Pyramid Plunder' => [
                'description' => 'Sophanem. Any room counts, you have five minutes.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Pyramid_Plunder.png/100px-Pyramid_Plunder.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Pyramid_Plunder',
            ],
            'Finish a game of Soul Wars' => [
                'description' => 'Isle of Souls. Win or lose, up to 15 minutes.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Isle_of_Souls_-_Soul_Wars_lobby.png/100px-Isle_of_Souls_-_Soul_Wars_lobby.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Soul_Wars',
            ],

            // The two clue tiers missing above.
            'Complete a beginner clue scroll' => [
                'description' => 'Screenshot the reward, same as the easy one.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28beginner%29_detail.png/100px-Clue_scroll_%28beginner%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll_(beginner)',
            ],
            'Complete a master clue scroll' => [
                'description' => 'Six to eight steps, and the hardest ones in the game.',
                'icon_url' => 'https://oldschool.runescape.wiki/images/thumb/Clue_scroll_%28master%29_detail.png/100px-Clue_scroll_%28master%29_detail.png',
                'wiki_url' => 'https://oldschool.runescape.wiki/w/Clue_scroll_(master)',
            ],
        ];
    }
}
