<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.03 Bookings of a travel agency (batch 27).
 *
 * travel_bookings: a customer in a group; its operation (type
 * travel_booking, TV-…) holds its number and state. travel_booking_lines:
 * one row for each person who travels, with the price as it was on the day it
 * was written. travel_dues: the instalments that were agreed. Whether one is
 * paid, what is held and what is still to come is read from the ledger lines
 * that carry the operation of the booking, never stored. Written only by
 * App\Modules\TravelBookings\Support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('travel_groups');
            $table->foreignUuid('party_id')->constrained('parties');
            // As operations.status: waiting (holds no seat), active (seats held), completed (travelled), cancelled.
            $table->string('state', 10)->default('waiting');
            // The sum of the lines that count, what is let off, and what is to be paid.
            $table->bigInteger('goods_paisa')->default(0);
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('total_paisa')->default(0);
            $table->string('note', 500)->nullable();
            // The voucher that made the journey income (travel_income) while it stands.
            $table->foreignUuid('income_voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            // The days of the instalments in the calendar (M41.03).
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->string('cancel_reason', 250)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['group_id', 'state', 'created_at']);
            $table->index(['business_id', 'state', 'created_at']);
            $table->index('party_id');
        });

        Schema::create('travel_booking_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('booking_id')->constrained('travel_bookings')->cascadeOnDelete();
            // Null while nobody is named yet, and after the traveller's papers were deleted.
            $table->foreignUuid('traveller_id')->nullable()->constrained('travellers')->nullOnDelete();
            $table->foreignUuid('price_id')->nullable()->constrained('travel_prices')->nullOnDelete();
            // A name typed in for now, only while no traveller is chosen.
            $table->string('name', 100)->nullable();
            // The price as it was agreed: its words, for whom, with a seat or not.
            $table->string('price_name', 80)->nullable();
            $table->string('for_whom', 10)->default('adult');
            $table->boolean('takes_seat')->default(true);
            $table->bigInteger('price_paisa');
            // out: this person does not travel after all.
            $table->string('state', 3)->default('in');
            $table->smallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['booking_id', 'state', 'sort']);
            $table->index('traveller_id');
        });

        Schema::create('travel_dues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('booking_id')->constrained('travel_bookings')->cascadeOnDelete();
            $table->smallInteger('no');
            $table->date('due_on');
            $table->bigInteger('amount_paisa');
            $table->timestamps();

            $table->unique(['booking_id', 'no']);
            $table->unique(['booking_id', 'due_on']);
            $table->index(['business_id', 'due_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE travel_bookings ADD CONSTRAINT travel_bookings_state_check CHECK (state IN ('waiting', 'active', 'completed', 'cancelled'))");
            DB::statement('ALTER TABLE travel_bookings ADD CONSTRAINT travel_bookings_money_check CHECK (goods_paisa >= 0 AND discount_paisa BETWEEN 0 AND goods_paisa AND total_paisa = goods_paisa - discount_paisa)');
            DB::statement("ALTER TABLE travel_booking_lines ADD CONSTRAINT travel_booking_lines_check CHECK (state IN ('in', 'out') AND price_paisa >= 0)");
            DB::statement('ALTER TABLE travel_dues ADD CONSTRAINT travel_dues_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_dues');
        Schema::dropIfExists('travel_booking_lines');
        Schema::dropIfExists('travel_bookings');
    }
};
