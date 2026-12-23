<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('battle_seas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('size')->default(8);
            $table->boolean('requires_approval')->default(true);
            $table->boolean('trust_runelite_completions')->default(true);
            $table->unsignedSmallInteger('free_shot_every')->nullable()->default(10);
            $table->dateTime('dealt_at')->nullable();
            $table->timestamps();
        });

        Schema::create('battle_squares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('battle_sea_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignUuid('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title_override')->nullable();
            $table->unsignedInteger('min_quantity')->default(1);
            $table->unsignedInteger('required_count')->default(1);
            $table->timestamps();

            $table->unique(['battle_sea_id', 'position']);
        });

        Schema::create('battle_ships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('battle_sea_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->unsignedTinyInteger('length');
            $table->unsignedSmallInteger('position')->nullable();
            $table->boolean('vertical')->default(false);
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['battle_sea_id', 'team_id', 'name']);
        });

        Schema::create('battle_shots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('battle_square_id')->constrained()->cascadeOnDelete();
            // The team that fired; the shot lands on the other team's fleet.
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('completed_via')->default('MANUAL');
            $table->foreignUuid('plugin_completion_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_free')->default(false);
            $table->string('status')->default('PENDING')->index();
            $table->dateTime('claimed_at');
            $table->string('proof_url', 2048)->nullable();
            $table->string('note')->nullable();
            $table->string('rsn', 12)->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();

            $table->unique(['battle_square_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battle_shots');
        Schema::dropIfExists('battle_ships');
        Schema::dropIfExists('battle_squares');
        Schema::dropIfExists('battle_seas');
    }
};
