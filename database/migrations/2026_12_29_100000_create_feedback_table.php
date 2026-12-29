<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Cascades: the privacy page promises that closing an account removes everything tied to it.
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            // One of Feedback::KINDS.
            $table->string('kind');
            $table->text('message');
            $table->boolean('is_spam')->default(false);
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['is_spam', 'handled_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');
    }
};
