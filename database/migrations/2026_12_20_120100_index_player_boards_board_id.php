<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every query that reads a board's pieces filters on board_id, and the unique
 * (user_id, board_id) index cannot serve it with board_id second. MySQL adds
 * one for the foreign key by itself; PostgreSQL and SQLite do not.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('player_boards', ['board_id'])) {
            Schema::table('player_boards', fn (Blueprint $table) => $table->index('board_id'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('player_boards', 'player_boards_board_id_index')) {
            Schema::table('player_boards', fn (Blueprint $table) => $table->dropIndex(['board_id']));
        }
    }
};
