<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('purge_at')->nullable()->index();
        });

        // Events deleted before there was a term get the whole term from here,
        // so the first run of the prune takes nothing.
        DB::table('events')->whereNotNull('deleted_at')->update(['purge_at' => now()->addDays(90)]);
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['purge_at']);
            $table->dropColumn('purge_at');
        });
    }
};
