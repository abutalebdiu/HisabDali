<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.05 What a garage stands for after a bill: for the whole job or for one
 * line of work, until a day, a number of km, or the first of the two. Said by
 * a person at the bill, never by the software. garage_free_lines: the lines
 * of a later job that a person took under warranty after looking (the bill
 * then proposes 0 for them). Written only by GarageWarranties\Support\Cover
 * and Comebacks. Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_warranties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained('garage_vehicles')->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('garage_bills')->cascadeOnDelete();
            // The line of work; null = the whole job. The name of the work stays, whatever becomes of the line.
            $table->foreignUuid('job_line_id')->nullable()->constrained('garage_job_lines')->nullOnDelete();
            $table->boolean('whole')->default(true);
            $table->string('name', 160)->nullable();
            $table->date('starts_on');
            $table->unsignedInteger('start_km')->nullable();
            $table->date('until_on')->nullable();
            $table->unsignedInteger('until_km')->nullable();
            // labour | labour_parts
            $table->string('covers', 20);
            $table->string('words', 200)->nullable();
            // stands | gone (the bill was taken back)
            $table->string('state', 10)->default('stands');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state', 'until_on']);
            $table->index(['vehicle_id', 'state']);
            $table->index('job_id');
            $table->index('bill_id');
            $table->index('job_line_id');
        });

        DB::statement("ALTER TABLE garage_warranties ADD CONSTRAINT garage_warranties_check CHECK (covers IN ('labour', 'labour_parts') AND state IN ('stands', 'gone') AND (until_on IS NOT NULL OR until_km IS NOT NULL) AND (whole = (name IS NULL)))");
        // Said once for a job, and once for a line of it.
        DB::statement('CREATE UNIQUE INDEX garage_warranties_one ON garage_warranties (bill_id, job_line_id) WHERE whole = false');
        DB::statement('CREATE UNIQUE INDEX garage_warranties_whole ON garage_warranties (bill_id) WHERE whole = true');

        Schema::create('garage_free_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('job_line_id')->unique()->constrained('garage_job_lines')->cascadeOnDelete();
            // Under which warranty; null when the garage does it free although none runs.
            $table->foreignUuid('warranty_id')->nullable()->constrained('garage_warranties')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('job_id');
            $table->index('warranty_id');
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_free_lines');
        Schema::dropIfExists('garage_warranties');
    }
};
