<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Fletch 200 arrows" becomes "Fletch arrows" with a count of 200, and every
 * tile, square and template using it keeps asking for the same thing.
 */
return new class extends Migration
{
    private const RENAMED = [
        'Kill 50 cows' => ['Kill cows', 50],
        'Fish 100 shrimp' => ['Fish shrimp', 100],
        'Chop 300 logs' => ['Chop logs', 300],
        'Mine 200 iron ore' => ['Mine iron ore', 200],
        'Cook 100 trout' => ['Cook trout', 100],
        'Craft 30 gold rings' => ['Craft gold rings', 30],
        'Fletch 200 arrows' => ['Fletch arrows', 200],
        'Smith 50 bronze bars' => ['Smith bronze bars', 50],
        'Catch 50 lobsters' => ['Catch lobsters', 50],
        'Enchant 20 sapphire rings' => ['Enchant sapphire rings', 20],
        'Kill Vorkath once' => ['Kill Vorkath', 1],
        'Kill 5 Zulrah' => ['Kill Zulrah', 5],
        'Kill Cerberus once' => ['Kill Cerberus', 1],
        'Kill 50 monsters on a single Slayer task' => ['Kill monsters on a single Slayer task', 50],
        'Make 50 prayer potions' => ['Make prayer potions', 50],
        'Cast High Level Alchemy 100 times' => ['Cast High Level Alchemy', 100],
        'Craft 50 nature runes' => ['Craft nature runes', 50],
        'Complete 20 laps of a rooftop agility course' => ['Run laps of a rooftop agility course', 20],
        'Catch 30 implings' => ['Catch implings', 30],
        'Bake 50 chocolate cakes' => ['Bake chocolate cakes', 50],
        'Spin 100 bow strings' => ['Spin bow strings', 100],
        'Kill 20 Hill Giants' => ['Kill Hill Giants', 20],
        'Kill 50 goblins' => ['Kill goblins', 50],
        'Kill 25 moss giants' => ['Kill moss giants', 25],
        'Kill 20 green dragons' => ['Kill green dragons', 20],
        'Kill 25 fire giants' => ['Kill fire giants', 25],
        'Kill 25 lesser demons' => ['Kill lesser demons', 25],
        'Kill 25 ankou' => ['Kill ankou', 25],
        'Mine 100 coal' => ['Mine coal', 100],
        'Catch 50 swordfish' => ['Catch swordfish', 50],
        'Catch 50 karambwan' => ['Catch karambwan', 50],
        'Catch 30 sharks' => ['Catch sharks', 30],
        'Chop 100 yew logs' => ['Chop yew logs', 100],
        'Burn 100 oak logs' => ['Burn oak logs', 100],
        'Pick 200 flax' => ['Pick flax', 200],
        'Smelt 50 steel bars' => ['Smelt steel bars', 50],
        'Bake 30 apple pies' => ['Bake apple pies', 30],
        'Fletch 50 willow longbows' => ['Fletch willow longbows', 50],
        'Make 10 amulets of strength' => ['Make amulets of strength', 10],
        'Craft 500 air runes' => ['Craft air runes', 500],
        'Bury 50 dragon bones' => ['Bury dragon bones', 50],
        'Catch 30 red chinchompas' => ['Catch red chinchompas', 30],
        'Harvest 5 herbiboars' => ['Harvest herbiboars', 5],
        'Empty 4 bird houses' => ['Empty bird houses', 4],
        'Pickpocket 50 Master Farmers' => ['Pickpocket Master Farmers', 50],
        'Complete 5 Mahogany Homes contracts' => ['Complete Mahogany Homes contracts', 5],
        'Clean 100 pay-dirt' => ['Clean pay-dirt', 100],
        'Complete 10 orders at Mastering Mixology' => ['Complete orders at Mastering Mixology', 10],
    ];

    private const REWORDED = [
        'Head to Lumbridge or Falador and rack up 50 cow kills.' => 'Head to Lumbridge or Falador and work through the cow fields.',
        "Doesn't need to finish the task: 50 kills against the assigned monster is enough." => "Doesn't need to finish the task. Every kill of the assigned monster counts.",
    ];

    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('default_count')->default(1);
        });

        $renamed = [];

        foreach (DB::table('tasks')->whereIn('title', array_keys(self::RENAMED))->get(['id', 'title', 'description']) as $task) {
            // MySQL compares titles without looking at case.
            if (! isset(self::RENAMED[$task->title])) {
                continue;
            }

            [$title, $count] = self::RENAMED[$task->title];
            $renamed[$task->id] = [$task->title, $title, $count];

            DB::table('tasks')->where('id', $task->id)->update([
                'title' => $title,
                'default_count' => $count,
                'description' => self::REWORDED[$task->description] ?? $task->description,
            ]);

            foreach (['tiles', 'bingo_squares', 'battle_squares'] as $table) {
                $unnamed = fn () => DB::table($table)
                    ->where('task_id', $task->id)
                    ->where(fn ($q) => $q->whereNull('title_override')->orWhere('title_override', ''));

                // Asked for several times over ("Kill 5 Zulrah", twice): the old name still says it best.
                $unnamed()->where('required_count', '>', 1)->update(['title_override' => $task->title]);
                $unnamed()->where('required_count', 1)->update(['required_count' => $count]);
            }
        }

        if ($renamed !== []) {
            $this->updateTemplates($renamed);
        }
    }

    /** @param  array<string, array{0: string, 1: string, 2: int}>  $renamed */
    private function updateTemplates(array $renamed): void
    {
        foreach (DB::table('event_blueprints')->whereNotNull('layout')->get(['id', 'layout']) as $blueprint) {
            $layout = json_decode($blueprint->layout, true);

            if (! is_array($layout)) {
                continue;
            }

            $changed = array_map(function ($entry) use ($renamed) {
                [$old, $new, $count] = $renamed[$entry['task_id'] ?? ''] ?? [null, null, null];

                if ($old === null || ($entry['title'] ?? $old) !== $old) {
                    return $entry;
                }

                return [...$entry, 'title' => $new, 'required_count' => min(1000, ($entry['required_count'] ?? 1) * $count)];
            }, $layout);

            if ($changed !== $layout) {
                DB::table('event_blueprints')->where('id', $blueprint->id)->update(['layout' => json_encode($changed)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('default_count');
        });
    }
};
