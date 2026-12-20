<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supporters', function (Blueprint $table) {
            // One of Supporter::KINDS.
            $table->string('kind', 16)->default('person')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('supporters', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
