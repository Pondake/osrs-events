<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The seeder planted the home subtitle once and never updates it, so the
    // row kept the original sentence after en.json moved on. Only a subtitle
    // nobody edited is cleared; the page then falls back to home.description.
    private const SEEDED = [
        'The Old School RuneScape events platform for your clan. Run a Snakes & Ladders board or a Skill of the Month race, and follow everyone’s progress in one place — log in with Discord to get started.',
        'The Old School RuneScape events platform for your clan. Run a Snakes & Ladders board or a Skill of the Month race, and follow everyone’s progress in one place. Log in with Discord to get started.',
    ];

    public function up(): void
    {
        DB::table('pages')
            ->where('slug', 'home')
            ->whereIn('subtitle', self::SEEDED)
            ->update(['subtitle' => null]);
    }

    public function down(): void
    {
    }
};
