<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An enum on PostgreSQL is a check constraint, which change() leaves behind.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tiles DROP CONSTRAINT IF EXISTS tiles_type_check');
        }

        Schema::table('tiles', function (Blueprint $table) {
            $table->string('type', 16)->default('NORMAL')->change();
        });
    }

    public function down(): void
    {
        DB::table('tiles')->whereNotIn('type', ['NORMAL', 'SNAKE', 'LADDER'])->update(['type' => 'NORMAL']);

        Schema::table('tiles', function (Blueprint $table) {
            $table->enum('type', ['NORMAL', 'SNAKE', 'LADDER'])->default('NORMAL')->change();
        });
    }
};
