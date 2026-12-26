<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Privacy gets the same change from pages:sync-legal on deploy; terms can hold CMS edits, so only its separators go. */
return new class extends Migration
{
    public function up(): void
    {
        $page = DB::table('pages')->where('slug', 'terms')->first(['id', 'blocks']);
        $blocks = json_decode($page->blocks ?? '[]', true);

        if (! is_array($blocks) || $blocks === []) {
            return;
        }

        $kept = array_values(array_filter($blocks, fn ($block) => ($block['type'] ?? null) !== 'separator'));

        if (count($kept) !== count($blocks)) {
            DB::table('pages')->where('id', $page->id)->update(['blocks' => json_encode($kept), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        //
    }
};
