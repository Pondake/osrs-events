<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FISH = ['Fish shrimp' => 'Shrimps', 'Catch lobsters' => 'Lobster', 'Catch swordfish' => 'Swordfish'];

    public function up(): void
    {
        foreach (self::FISH as $title => $page) {
            $raw = 'Raw_'.strtolower($page);

            DB::table('tasks')
                ->where('title', $title)
                ->whereNull('wiki_page_id')
                ->where('wiki_url', "https://oldschool.runescape.wiki/w/$page")
                ->update([
                    'wiki_url' => "https://oldschool.runescape.wiki/w/$raw",
                    'icon_url' => "https://oldschool.runescape.wiki/images/thumb/{$raw}_detail.png/100px-{$raw}_detail.png",
                ]);
        }
    }

    public function down(): void {}
};
