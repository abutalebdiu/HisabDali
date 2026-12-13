<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M41.03 Schedule occurrences: one row per dated task or reminder made from
 * a schedule's rule (SRS R1 Part 3a M41.03). Written by hand.
 *
 * UNIQUE (schedule_id, due_on) makes generation idempotent
 * (FR-M41.03-01). Status: pending → done (by an activity, or "হয়ে গেছে"
 * for a reminder) / skipped / missed (3 days after the date, by the nightly
 * job). One activity fulfils at most one occurrence and the other way
 * round (FR-M41.02-07). Also adds the foreign key of
 * activities.schedule_occurrence_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_occurrences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->date('due_on');
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('done_activity_id')->nullable()->constrained('activities')->nullOnDelete();
            $table->date('done_on')->nullable();
            $table->string('skip_reason', 250)->nullable();
            // Stand-in for the M22.02 reminder: set when the morning job has taken it.
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'due_on']);
            $table->index(['business_id', 'due_on', 'status']);
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->foreign('schedule_occurrence_id')->references('id')->on('schedule_occurrences')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE schedule_occurrences ADD CONSTRAINT schedule_occurrences_status_check CHECK (status IN ('pending', 'done', 'skipped', 'missed'))");
            // FR-M41.02-07: an activity fulfils at most one occurrence.
            DB::statement("CREATE UNIQUE INDEX schedule_occurrences_activity_once ON schedule_occurrences (done_activity_id) WHERE status = 'done' AND done_activity_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign(['schedule_occurrence_id']);
        });

        Schema::dropIfExists('schedule_occurrences');
    }
};
