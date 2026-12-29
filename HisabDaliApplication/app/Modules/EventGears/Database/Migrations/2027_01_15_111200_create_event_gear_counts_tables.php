<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M68.05 The log of how many of a thing there are, never typed over, and what goes along to an own event (batch 41). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_gear_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('gear_id')->constrained('event_gears')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->date('day');
            // More or fewer.
            $table->integer('change');
            $table->string('reason', 10); // start, bought, found, broken, lost, sold
            $table->string('words', 200)->nullable();
            // Broken or missing on a hire or at an own event.
            $table->foreignUuid('hire_id')->nullable()->constrained('gear_hires')->nullOnDelete();
            $table->foreignUuid('booking_id')->nullable()->constrained('event_bookings')->nullOnDelete();
            // A form sent twice counts once.
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['gear_id', 'day']);
            $table->index(['business_id', 'day']);
            $table->unique(['gear_id', 'form_key']);
        });

        Schema::create('event_gear_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('event_bookings')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('gear_id')->constrained('event_gears');
            $table->unsignedInteger('qty');
            $table->string('note', 200)->nullable();
            // Why more goes along than is free.
            $table->string('short_words', 200)->nullable();
            $table->timestampTz('out_at')->nullable();
            $table->timestampTz('back_at')->nullable();
            $table->unsignedInteger('came')->default(0);
            $table->unsignedInteger('broken')->default(0);
            $table->unsignedInteger('missing')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['booking_id', 'gear_id']);
            $table->index('gear_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE event_gear_counts ADD CONSTRAINT event_gear_counts_check CHECK (change <> 0 AND reason IN ('start', 'bought', 'found', 'broken', 'lost', 'sold'))");
            DB::statement('ALTER TABLE event_gear_uses ADD CONSTRAINT event_gear_uses_check CHECK (qty > 0 AND ((back_at IS NULL AND came + broken + missing = 0) OR (back_at IS NOT NULL AND out_at IS NOT NULL AND came + broken + missing = qty)))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_gear_uses');
        Schema::dropIfExists('event_gear_counts');
    }
};
