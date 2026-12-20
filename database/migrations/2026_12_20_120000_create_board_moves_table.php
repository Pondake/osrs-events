<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_board_id')->constrained()->cascadeOnDelete();
            // Who threw the die. On a team board that is one member of many.
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('seq');
            $table->smallInteger('rolled');
            $table->unsignedInteger('from_position');
            $table->unsignedInteger('landed_position');
            $table->unsignedInteger('to_position');
            $table->string('jump', 16)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['player_board_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_moves');
    }
};
