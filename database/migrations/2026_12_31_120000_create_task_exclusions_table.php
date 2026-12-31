<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Two tasks that look alike, but an admin said they are not the same. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_exclusions', function (Blueprint $table) {
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('other_id')->constrained('tasks')->cascadeOnDelete();
            $table->primary(['task_id', 'other_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_exclusions');
    }
};
