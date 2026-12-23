<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.15 What HisabDali's people did with a booking of a service and why, and their own notes. Added by hand (batch 23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_board_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // cancel, open (the buyer chooses again), prolong (more time to answer): the buyer and the provider read why. note, look (address and numbers were opened): only HisabDali.
            $table->string('kind', 10);
            $table->string('body', 500);
            // The provider that had the booking at that moment.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['service_booking_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_board_notes ADD CONSTRAINT service_board_notes_kind_check CHECK (kind IN ('cancel', 'open', 'prolong', 'note', 'look'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_board_notes');
    }
};
