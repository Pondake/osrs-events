<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('battle_ships', function (Blueprint $table) {
            $table->boolean('placed_at_random')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('battle_ships', function (Blueprint $table) {
            $table->dropColumn('placed_at_random');
        });
    }
};
