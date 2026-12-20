<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Same as the subtitle reset before it: an untouched seeded title would
    // keep winning over home.title. Empty rather than null (the column is
    // required); the page falls back to the translation on an empty title.
    public function up(): void
    {
        DB::table('pages')
            ->where('slug', 'home')
            ->where('title', 'Free Clan Events for OSRS')
            ->update(['title' => '']);
    }

    public function down(): void
    {
    }
};
