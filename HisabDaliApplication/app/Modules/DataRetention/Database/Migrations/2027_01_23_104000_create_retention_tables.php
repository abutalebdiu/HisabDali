<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.06 (batch 49) The nightly job that obeys the keeping periods.
 *
 *  - retention_holds: data of a business, a person or a whole class that no nightly job may delete. From
 *    "php artisan hisab:crud data_holds", then hand-edited: who it is about by id, who placed it and who let it go.
 *    Never deleted; one open hold per subject.
 *  - retention_runs: every run of the job, "rehearsal" (counts only) or "real".
 *  - retention_run_lines: what a run found in each table, and what it removed there. The SRS calls this job_runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject_type', 10);
            // A business or a person; empty for a class. No foreign key: a hold outlives what it is about.
            $table->uuid('subject_id')->nullable();
            $table->string('class_key', 40)->nullable();
            $table->string('subject_name', 120);
            $table->text('reason');
            $table->date('from_on');
            // The day somebody looks again; the hold does not end by itself.
            $table->date('until_on');
            $table->foreignUuid('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('placed_by_name', 100)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->foreignUuid('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('released_by_name', 100)->nullable();
            $table->text('release_reason')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('retention_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('mode', 10);
            $table->string('state', 10)->default('running');
            // Who pressed "count now"; empty for the job of the night.
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->bigInteger('due')->default(0);
            $table->bigInteger('removed')->default(0);
            $table->integer('errors')->default(0);
            $table->index('started_at');
        });

        Schema::create('retention_run_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('retention_run_id')->constrained('retention_runs')->cascadeOnDelete();
            $table->string('class_key', 40);
            $table->string('table_name', 63);
            $table->string('kind', 10);
            $table->timestamp('cutoff')->nullable();
            // Past their day and free to go; past their day but on hold; past it in the next days.
            $table->bigInteger('due')->nullable();
            $table->bigInteger('held')->nullable();
            $table->bigInteger('soon')->nullable();
            $table->date('oldest')->nullable();
            $table->bigInteger('removed')->default(0);
            $table->string('error', 120)->nullable();
            $table->unique(['retention_run_id', 'class_key', 'table_name']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE retention_holds ADD CONSTRAINT retention_holds_type_check CHECK (subject_type IN ('business', 'user', 'class'))");
            DB::statement("ALTER TABLE retention_holds ADD CONSTRAINT retention_holds_subject_check CHECK ((subject_type = 'class') = (class_key IS NOT NULL) AND (subject_type = 'class') = (subject_id IS NULL))");
            DB::statement('ALTER TABLE retention_holds ADD CONSTRAINT retention_holds_days_check CHECK (until_on >= from_on)');
            DB::statement('ALTER TABLE retention_holds ADD CONSTRAINT retention_holds_released_check CHECK ((released_at IS NULL) = (release_reason IS NULL))');
            DB::statement('CREATE UNIQUE INDEX retention_holds_one_open ON retention_holds (subject_type, coalesce(subject_id::text, class_key)) WHERE released_at IS NULL');
            DB::statement("ALTER TABLE retention_runs ADD CONSTRAINT retention_runs_mode_check CHECK (mode IN ('rehearsal', 'real'))");
            DB::statement("ALTER TABLE retention_runs ADD CONSTRAINT retention_runs_state_check CHECK (state IN ('running', 'done', 'partial', 'failed'))");
            // A rehearsal removes nothing.
            DB::statement("ALTER TABLE retention_runs ADD CONSTRAINT retention_runs_rehearsal_check CHECK (mode = 'real' OR removed = 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_run_lines');
        Schema::dropIfExists('retention_runs');
        Schema::dropIfExists('retention_holds');
    }
};
