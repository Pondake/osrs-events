<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignUuid('event_id')->nullable()->constrained('events')->cascadeOnDelete();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->boolean('players_pick_team')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_id');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('players_pick_team');
        });
    }
};
