<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An item to gather or make yourself, instead of getting it as a drop. */
return new class extends Migration
{
    private const TABLES = ['bingo_squares', 'tiles', 'battle_squares'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('gathered')->default(false)->after('min_quantity'));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('gathered'));
        }
    }
};
