<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Filling tiles on the board is out of beta. A site that turned it off keeps it off. */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'quick_fill_mode');

        // Read in PHP: comparing a json column to a string differs per database.
        if (json_decode((string) $row->value('value')) !== 'admins') {
            return;
        }

        $row->delete();

        Cache::forget('settings.all');
    }

    public function down(): void
    {
        //
    }
};
