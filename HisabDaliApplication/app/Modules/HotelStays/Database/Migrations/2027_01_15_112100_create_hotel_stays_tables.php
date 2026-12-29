<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M69.02 Bookings and stays of a hotel (batch 41): an operation hotel_stay
 * with the same id, one row for each room and night with the price that was
 * agreed (copied), and what was changed. The guest is always a party: no
 * mobile here. Money is read from the vouchers (HotelBills).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_stays', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // booked, in, out, cancelled, no_show = the operation planned, active, completed, cancelled, cancelled.
            $table->string('state', 10)->default('booked');
            $table->foreignUuid('party_id')->constrained('parties');
            // An online agent (hotel_agents, part of HotelAgents: its migration adds the key) and its own number of the booking.
            $table->uuid('agent_id')->nullable()->index();
            $table->string('agent_ref', 60)->nullable();
            // Days in Dhaka; the day of leaving has no night.
            $table->date('arrive_on');
            $table->date('leave_on');
            $table->unsignedSmallInteger('adults')->default(1);
            $table->unsignedSmallInteger('children')->default(0);
            $table->string('asked_by', 10)->default('phone'); // phone, desk, agent, office
            $table->string('note', 500)->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->timestampTz('checked_out_at')->nullable();
            // The day the guest really left; null while he has not.
            $table->date('left_on')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            // Rules on advance and calling off as they stood when it was booked (HotelBills\Support\StayRules).
            $table->jsonb('rules')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'arrive_on']);
            $table->index(['business_id', 'leave_on']);
            $table->index(['party_id', 'arrive_on']);
        });

        Schema::create('hotel_stay_nights', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('stay_id')->constrained('hotel_stays')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained('hotel_rooms');
            $table->date('night');
            // Of the list on the day it was booked (null = none was written), and what was agreed.
            $table->bigInteger('list_paisa')->nullable();
            $table->bigInteger('price_paisa')->default(0);
            // The sale it is billed with.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // Not kept any more: the room is free that night. Why: changed, moved, left, cancelled.
            $table->timestampTz('released_at')->nullable();
            $table->string('released_why', 10)->nullable();
            $table->timestamps();
            $table->index(['stay_id', 'night']);
            $table->index(['business_id', 'night']);
            $table->index('voucher_id');
        });

        Schema::create('hotel_stay_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('stay_id')->constrained('hotel_stays')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('what', 12); // changed, moved, in, in_undone, out, out_undone, cancelled, no_show
            $table->jsonb('before');
            $table->jsonb('after');
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stay_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hotel_stays ADD CONSTRAINT hotel_stays_check CHECK (id = operation_id AND state IN ('booked', 'in', 'out', 'cancelled', 'no_show') AND asked_by IN ('phone', 'desk', 'agent', 'office') AND arrive_on < leave_on AND (state = 'out') = (left_on IS NOT NULL))");
            DB::statement("ALTER TABLE hotel_stay_nights ADD CONSTRAINT hotel_stay_nights_check CHECK (price_paisa >= 0 AND (list_paisa IS NULL OR list_paisa >= 0) AND (released_at IS NULL) = (released_why IS NULL))");
            // One room, one night: once. The database itself lets nobody sell it twice.
            DB::statement('CREATE UNIQUE INDEX hotel_stay_nights_once ON hotel_stay_nights (room_id, night) WHERE released_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_stay_changes');
        Schema::dropIfExists('hotel_stay_nights');
        Schema::dropIfExists('hotel_stays');
    }
};
