<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.07, M80.08 ad_decisions: every time an ad went live, was sent back,
 * refused or taken down, by whom (or by the machine) and why; what an ad is
 * now stands in ads. ad_reports: what people told us about an ad, one of
 * each person; the number of the ad and whose it was stay when the poster
 * deletes it. Added by hand (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            // The poster.
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('what', 10);
            $table->boolean('by_machine')->default(false);
            $table->foreignUuid('admin_id')->nullable()->constrained('users')->nullOnDelete();
            // A key of ad_reject_reasons, and the admin's own words.
            $table->string('reason_key', 40)->nullable();
            $table->string('words', 500)->nullable();
            // What the server had found when it was decided.
            $table->jsonb('flags')->default('[]');
            // An admin looked afterwards at what the machine let through.
            $table->timestamp('looked_at')->nullable();
            $table->foreignUuid('looked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['user_id', 'what', 'created_at']);
            $table->index(['ad_id', 'created_at']);
            $table->index('reason_key');
        });

        Schema::create('ad_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->string('ad_number', 20);
            $table->foreignUuid('poster_id')->nullable()->constrained('users')->nullOnDelete();
            // Who told it; the poster never learns this.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('open');
            // fine: nothing wrong; down: the ad was sent back, refused or taken down; person: also hidden or shut out.
            $table->string('result', 10)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['ad_id', 'user_id']);
            $table->index(['state', 'ad_number', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('poster_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ad_decisions ADD CONSTRAINT ad_decisions_what_check CHECK (what IN ('live', 'fix', 'rejected', 'down'))");
            DB::statement("ALTER TABLE ad_decisions ADD CONSTRAINT ad_decisions_flags_check CHECK (jsonb_typeof(flags) = 'array')");
            // The machine only ever lets something through.
            DB::statement("ALTER TABLE ad_decisions ADD CONSTRAINT ad_decisions_machine_check CHECK (NOT by_machine OR (what = 'live' AND admin_id IS NULL))");
            DB::statement('CREATE INDEX ad_decisions_to_look_index ON ad_decisions (created_at) WHERE by_machine AND looked_at IS NULL');
            DB::statement("ALTER TABLE ad_reports ADD CONSTRAINT ad_reports_state_check CHECK ((state = 'open' AND result IS NULL) OR (state = 'closed' AND result IN ('fine', 'down', 'person') AND closed_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_reports');
        Schema::dropIfExists('ad_decisions');
    }
};
