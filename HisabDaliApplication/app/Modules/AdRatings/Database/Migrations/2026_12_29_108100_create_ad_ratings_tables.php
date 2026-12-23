<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.15 Opinions about people who post ads. ad_ratings is what one person
 * thinks of the poster of one ad after they dealt with each other: one for
 * each ad and person, by the database too. Like the reviews of the shop it
 * is never deleted: HisabDali can hide one with a reason that stands in its
 * place. ad_rating_versions is what stood there before a change,
 * ad_rating_sums the added stars of a poster (written only by
 * AdRatingSums), ad_rating_asks who was named as the buyer when an ad was
 * marked as sold. Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('poster_id')->constrained('users')->cascadeOnDelete();
            // The ad and the talk may be deleted one day; the opinion stays.
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->foreignUuid('ad_chat_id')->nullable()->unique()->constrained('ad_chats')->nullOnDelete();
            $table->string('subject', 200);
            // Empty once the account of the writer is deleted.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shown_name', 60);
            $table->string('district', 40)->nullable();
            // Why this person may: they talked, a price was agreed, or the poster named them as the buyer.
            $table->string('basis', 10);
            $table->unsignedSmallInteger('stars');
            // came, as_written, price, polite => yes or no; only what was answered.
            $table->jsonb('words')->default('{}');
            $table->string('body', 300)->nullable();
            $table->timestamp('written_at');
            $table->timestamp('changed_at')->nullable();
            $table->string('answer', 300)->nullable();
            $table->timestamp('answered_at')->nullable();
            // The poster asked HisabDali to look at it, once: open, kept or hidden.
            $table->string('report_state', 10)->nullable();
            $table->string('report_reason', 20)->nullable();
            $table->string('report_note', 500)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 20)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['ad_id', 'user_id']);
            $table->index(['poster_id', 'written_at']);
            $table->index(['user_id', 'written_at']);
            $table->index(['report_state', 'reported_at']);
        });

        Schema::create('ad_rating_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_rating_id')->constrained('ad_ratings')->cascadeOnDelete();
            $table->unsignedSmallInteger('stars');
            $table->jsonb('words')->default('{}');
            $table->string('body', 300)->nullable();
            $table->timestamp('written_at');
            $table->timestamp('created_at');

            $table->index(['ad_rating_id', 'created_at']);
        });

        Schema::create('ad_rating_sums', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            // Opinions whose stars count, the sum of the stars, how many gave one to five, and how many are hidden.
            $table->unsignedInteger('ratings')->default(0);
            $table->unsignedInteger('stars')->default(0);
            foreach (range(1, 5) as $n) {
                $table->unsignedInteger('s'.$n)->default(0);
            }
            $table->unsignedInteger('hidden')->default(0);
            $table->timestamps();
        });

        Schema::create('ad_rating_asks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignUuid('ad_chat_id')->unique()->constrained('ad_chats')->cascadeOnDelete();
            $table->foreignUuid('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');

            $table->index(['ad_id', 'created_at']);
            $table->index(['buyer_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ad_ratings ADD CONSTRAINT ad_ratings_shape_check CHECK (stars BETWEEN 1 AND 5 AND jsonb_typeof(words) = 'object' AND basis IN ('chat', 'offer', 'sold'))");
            DB::statement('ALTER TABLE ad_ratings ADD CONSTRAINT ad_ratings_two_check CHECK (user_id IS NULL OR user_id <> poster_id)');
            DB::statement('ALTER TABLE ad_ratings ADD CONSTRAINT ad_ratings_answer_check CHECK ((answer IS NULL) = (answered_at IS NULL))');
            DB::statement("ALTER TABLE ad_ratings ADD CONSTRAINT ad_ratings_report_check CHECK (report_state IS NULL OR (report_state IN ('open', 'kept', 'hidden') AND report_reason IS NOT NULL AND reported_at IS NOT NULL))");
            // Never hidden without a reason.
            DB::statement('ALTER TABLE ad_ratings ADD CONSTRAINT ad_ratings_hidden_check CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL) AND (hidden_at IS NULL OR decision_note IS NOT NULL))');
        }
    }

    public function down(): void
    {
        foreach (['ad_rating_asks', 'ad_rating_sums', 'ad_rating_versions', 'ad_ratings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
