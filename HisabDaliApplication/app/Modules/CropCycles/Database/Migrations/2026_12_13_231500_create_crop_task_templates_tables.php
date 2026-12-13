<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M06.04 Crop task lists (কাজের তালিকা): a list of tasks per crop or
 * variety and season, each with an expected activity type and a day counted
 * from the cycle's start, sowing or transplanting (SRS R1 Part 3b M06.04,
 * tables crop_task_templates and crop_task_template_lines). Written by hand.
 *
 * business_id NULL = a platform list (master data, seeded; the admin pages
 * with draft and approve are not built in this batch). A business list is
 * saved from one of its own cycles. Lines of an approved list never change;
 * a change is a new version in the same family (family_id).
 *
 * Also adds the foreign key of schedules.template_line_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crop_task_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->nullable()->constrained()->cascadeOnDelete();
            // The first version's id; every later version keeps it.
            $table->uuid('family_id')->nullable();
            $table->smallInteger('version')->default(1);
            $table->foreignUuid('crop_id')->constrained('crops')->restrictOnDelete();
            $table->foreignUuid('crop_variety_id')->nullable()->constrained('crop_varieties')->restrictOnDelete();
            // Empty = any season.
            $table->string('season_key', 10)->nullable();
            $table->string('name', 120);
            $table->smallInteger('sowing_estimate_days')->default(0);
            $table->smallInteger('transplant_estimate_days')->nullable();
            $table->string('source_note', 250)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['crop_id', 'status']);
            $table->index(['business_id', 'status']);
        });

        Schema::create('crop_task_template_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('template_id')->constrained('crop_task_templates')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->string('title', 120);
            $table->string('activity_type', 40)->nullable();
            $table->string('anchor', 20)->default('sowing');
            $table->smallInteger('offset_days');
            $table->smallInteger('repeat_every_days')->nullable();
            $table->smallInteger('repeat_count')->nullable();
            $table->smallInteger('remind_before_days')->default(0);
            $table->string('note', 250)->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'line_no']);
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->foreign('template_line_id')->references('id')->on('crop_task_template_lines')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE crop_task_templates ADD CONSTRAINT crop_task_templates_status_check CHECK (status IN ('draft', 'approved', 'archived'))");
            DB::statement("ALTER TABLE crop_task_templates ADD CONSTRAINT crop_task_templates_season_check CHECK (season_key IS NULL OR season_key IN ('rabi', 'kharif1', 'kharif2'))");
            DB::statement('ALTER TABLE crop_task_templates ADD CONSTRAINT crop_task_templates_days_check CHECK (sowing_estimate_days BETWEEN 0 AND 120 AND (transplant_estimate_days IS NULL OR transplant_estimate_days BETWEEN 0 AND 150))');
            DB::statement("ALTER TABLE crop_task_template_lines ADD CONSTRAINT crop_task_template_lines_anchor_check CHECK (anchor IN ('start', 'sowing', 'transplanting'))");
            DB::statement('ALTER TABLE crop_task_template_lines ADD CONSTRAINT crop_task_template_lines_days_check CHECK (offset_days BETWEEN 0 AND 400 AND remind_before_days BETWEEN 0 AND 30)');
            DB::statement('ALTER TABLE crop_task_template_lines ADD CONSTRAINT crop_task_template_lines_repeat_check CHECK ((repeat_every_days IS NULL) = (repeat_count IS NULL) AND (repeat_every_days IS NULL OR (repeat_every_days BETWEEN 1 AND 60 AND repeat_count BETWEEN 2 AND 100)))');
        }
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropForeign(['template_line_id']);
        });

        Schema::dropIfExists('crop_task_template_lines');
        Schema::dropIfExists('crop_task_templates');
    }
};
