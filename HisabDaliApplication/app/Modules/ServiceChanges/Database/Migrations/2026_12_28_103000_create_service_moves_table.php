<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.08 Another day or slot for a booking of a service: who asked, from when to when, and what came of it. Added by hand (batch 23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // The provider of that moment; while the question waits, the new slot is held there as well (Availability).
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            // Who asked: buyer or provider. The other one answers.
            $table->string('side', 8);
            // waiting, agreed (the time changed), refused, late (no answer in time), taken_back, dropped (the booking went on without it).
            $table->string('state', 10)->default('waiting');
            $table->date('from_day');
            $table->string('from_slot', 5);
            $table->date('to_day');
            $table->string('to_slot', 5);
            // Why the provider asks, one of a short list.
            $table->string('reason', 20)->nullable();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('asked_at');
            $table->timestamp('answer_by')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['service_booking_id', 'asked_at']);
            $table->index(['business_id', 'asked_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_moves ADD CONSTRAINT service_moves_check CHECK (side IN ('buyer', 'provider') AND state IN ('waiting', 'agreed', 'refused', 'late', 'taken_back', 'dropped') AND (from_day <> to_day OR from_slot <> to_slot) AND (state <> 'waiting' OR answer_by IS NOT NULL))");
            // One question at a time; and the few that wait are found quickly by their slot and by the clock.
            DB::statement("CREATE UNIQUE INDEX service_moves_one_open ON service_moves (service_booking_id) WHERE state = 'waiting'");
            DB::statement("CREATE INDEX service_moves_held ON service_moves (service_provider_id, to_day) WHERE state = 'waiting'");
            DB::statement("CREATE INDEX service_moves_due ON service_moves (answer_by) WHERE state = 'waiting'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_moves');
    }
};
