<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M76.01 The serials of a doctor's chamber: day, sitting, number, the kind of
 * visit (new, old, showing a report) and how far it is. No name and no word
 * on why somebody comes; the patient is a link to chamber_patients that is
 * empty while names may not be kept. A number is never given twice, also not
 * after it was cancelled. Written by ChamberSerials\Support\Serials only.
 * Added by hand (batch 44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamber_serials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            // "17:00"; empty on a day without hours.
            $table->string('from_time', 5)->default('');
            $table->integer('number');
            $table->string('kind', 10);
            $table->string('state', 10);
            // The state before the last step, for taking that step back.
            $table->string('before', 10)->nullable();
            $table->string('why', 10)->nullable();
            $table->foreignUuid('patient_id')->nullable()->constrained('chamber_patients')->nullOnDelete();
            $table->uuid('follows_id')->nullable();
            $table->boolean('by_phone')->default(false);
            $table->timestamp('came_at')->nullable();
            $table->timestamp('in_at')->nullable();
            $table->timestamp('done_at')->nullable();
            // Absent or cancelled.
            $table->timestamp('ended_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'day', 'from_time', 'number'], 'chamber_serials_number_unique');
            $table->unique(['business_id', 'form_key']);
            $table->index(['patient_id', 'day']);
            $table->index('schedule_id');
        });

        Schema::table('chamber_serials', function (Blueprint $table) {
            $table->foreign('follows_id')->references('id')->on('chamber_serials')->nullOnDelete();
            $table->index('follows_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE chamber_serials ADD CONSTRAINT chamber_serials_words_check CHECK (kind IN ('new', 'old', 'report') AND state IN ('booked', 'waiting', 'in', 'done', 'absent', 'cancelled') AND (why IS NULL OR why IN ('patient', 'doctor', 'other')) AND number >= 1)");
            DB::statement("ALTER TABLE chamber_serials ADD CONSTRAINT chamber_serials_why_check CHECK (why IS NULL OR state = 'cancelled')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chamber_serials');
    }
};
