<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M56.03 The to-do list of a personal assistant. A task done once has its day
 * and reminder here; regular work has a rule and a schedule of M41.03, whose
 * dates (schedule_occurrences) are ticked. The words are encrypted. Added by
 * hand (batch 34).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('my_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The day to do it; for regular work the first day of the rule. Null = no day.
            $table->date('day')->nullable();
            // "17:30", time of Dhaka.
            $table->string('time', 5)->nullable();
            // at, hour (one hour before), evening (the evening before)
            $table->string('remind', 8)->nullable();
            // Of a task done once: when to tell, and when it was told.
            $table->timestamp('remind_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            // Of regular work: no reminder for a moment before this one.
            $table->timestamp('remind_from')->nullable();
            // plain, important
            $table->string('priority', 10)->default('plain');
            // open, done, dropped (regular work that was stopped, or a task nobody needs any more)
            $table->string('state', 8)->default('open');
            $table->timestamp('closed_at')->nullable();
            // Rule of ScheduleRules; null = done once.
            $table->jsonb('rule')->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            // Encrypted: title, words, list, steps.
            $table->text('data_enc')->nullable();
            // A form sent twice makes one task.
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'day']);
            $table->unique(['business_id', 'form_key']);
            $table->unique('schedule_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX my_tasks_remind_index ON my_tasks (remind_at) WHERE remind_at IS NOT NULL AND notified_at IS NULL');
            DB::statement("ALTER TABLE my_tasks ADD CONSTRAINT my_tasks_check CHECK (state IN ('open', 'done', 'dropped') AND priority IN ('plain', 'important') AND (remind IS NULL OR remind IN ('at', 'hour', 'evening')) AND (rule IS NULL OR day IS NOT NULL) AND (remind_at IS NULL OR rule IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('my_tasks');
    }
};
