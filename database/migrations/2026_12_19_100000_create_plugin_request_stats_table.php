<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_request_stats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Every dimension below, joined. Unique instead of a composite
            // key because user_id and plugin_version are nullable, and two
            // NULLs never collide in a unique index.
            $table->string('bucket', 64)->unique();
            $table->timestamp('hour')->index();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('endpoint', 16);
            $table->smallInteger('status');
            $table->string('source', 8);
            $table->string('plugin_version', 32)->nullable();
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedBigInteger('duration_ms_total')->default(0);
            $table->unsignedInteger('duration_ms_max')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamp('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_request_stats');
    }
};
