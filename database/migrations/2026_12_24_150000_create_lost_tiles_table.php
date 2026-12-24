<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_tiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_board_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('lost_at')->nullable();
        });

        // Null on a snake from before the tiles it swallowed were kept.
        Schema::table('board_moves', function (Blueprint $table) {
            $table->unsignedInteger('tiles_lost')->nullable()->after('jump');
        });
    }

    public function down(): void
    {
        Schema::table('board_moves', fn (Blueprint $table) => $table->dropColumn('tiles_lost'));
        Schema::dropIfExists('lost_tiles');
    }
};
