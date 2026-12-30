<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.05 The next service of a customer's vehicle: what for, on a day, at so
 * many km, or both. likely_on is worked out from the readings when km are
 * known: a guess (অনুমান), null while there are too few readings. look_on is
 * the first of the two days, the one the lists and the schedule
 * (garage_service, M41.03) go by. Written only by
 * GarageReminders\Support\Reminders. Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained('garage_vehicles')->cascadeOnDelete();
            // The job and the bill it was written with; null when it was written on the page of the vehicle.
            $table->foreignUuid('job_id')->nullable()->constrained('garage_jobs')->nullOnDelete();
            $table->foreignUuid('bill_id')->nullable()->constrained('garage_bills')->nullOnDelete();
            $table->string('work', 120);
            $table->date('due_on')->nullable();
            $table->unsignedInteger('due_km')->nullable();
            $table->date('likely_on')->nullable();
            $table->date('look_on')->nullable();
            // open | done | dropped
            $table->string('state', 10)->default('open');
            $table->date('done_on')->nullable();
            // The bill that closed it.
            $table->foreignUuid('done_bill_id')->nullable()->constrained('garage_bills')->nullOnDelete();
            $table->timestampTz('told_at')->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'look_on']);
            $table->index(['vehicle_id', 'state']);
            $table->index('job_id');
            $table->index('bill_id');
            $table->index('done_bill_id');
        });

        DB::statement("ALTER TABLE garage_reminders ADD CONSTRAINT garage_reminders_check CHECK (state IN ('open', 'done', 'dropped') AND (due_on IS NOT NULL OR due_km IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_reminders');
    }
};
