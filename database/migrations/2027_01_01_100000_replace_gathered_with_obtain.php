<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** How an item may be obtained: any way, only as a drop, or only gathered. */
return new class extends Migration
{
    private const TABLES = ['bingo_squares', 'tiles', 'battle_squares'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('obtain', 10)->default('any')->after('min_quantity'));
            DB::table($name)->where('gathered', true)->update(['obtain' => 'gather']);
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('gathered'));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('gathered')->default(false)->after('min_quantity'));
            DB::table($name)->where('obtain', 'gather')->update(['gathered' => true]);
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('obtain'));
        }
    }
};
