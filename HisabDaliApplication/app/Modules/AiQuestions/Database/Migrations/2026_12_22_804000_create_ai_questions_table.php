<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.04 What a person asked about the books of one business: their words,
 * the one work of the fixed list the AI picked (tool, null = not
 * understood) and with which name and days (args). No figure of an answer is
 * kept: an answer is worked out from the books each time it is opened, with
 * what the person may see then. Old rows go after ai_questions.history_days.
 * Added by hand (batch 16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();
            $table->uuid('client_request_id')->nullable();
            $table->string('question', 500);
            $table->string('tool', 30)->nullable();
            $table->jsonb('args')->default('{}');
            $table->string('prompt_version', 60)->nullable();
            // Was the answer what they asked for: good or bad, and what was not right.
            $table->string('rating', 10)->nullable();
            $table->string('rating_note', 300)->nullable();
            $table->timestamp('rated_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_request_id']);
            $table->index(['business_id', 'user_id', 'created_at']);
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_questions ADD CONSTRAINT ai_questions_rating_check CHECK ((rating IS NULL OR rating IN ('good', 'bad')) AND (rating IS NULL) = (rated_at IS NULL) AND (rating_note IS NULL OR rating = 'bad'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_questions');
    }
};
