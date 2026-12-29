<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M68.01, M68.03 Bookings of events (batch 40): an operation event_booking
 * with the same id, what was agreed line by line (copied, so that a later
 * price touches nothing), and what was changed. The customer is always a
 * party: no mobile here; the place of an event elsewhere is encrypted. Money
 * is read from the vouchers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_bookings', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // held, booked, done, cancelled = the operation planned, active, completed, cancelled.
            $table->string('state', 10)->default('held');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('title', 120);
            $table->string('occasion', 20);
            // What is wanted: hall, food, decor.
            $table->jsonb('wants')->default('[]');
            // Null = at the customer's place, told in words (encrypted).
            $table->foreignUuid('hall_id')->nullable()->constrained('event_halls');
            $table->text('place')->nullable();
            // Day in Dhaka.
            $table->date('event_on');
            $table->foreignUuid('shift_id')->nullable()->constrained('event_shifts');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            // Who comes, and who is charged (null = the same).
            $table->unsignedInteger('guests')->default(0);
            $table->unsignedInteger('charged_guests')->nullable();
            // Last day the date is held; empty for a booked one.
            $table->date('held_until')->nullable();
            $table->timestampTz('booked_at')->nullable();
            // Before VAT: lines, discount, what is left.
            $table->bigInteger('goods_paisa')->default(0);
            $table->string('discount_type', 10)->default('amount');
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('total_paisa')->default(0);
            // Rules of the business on advance, dues and calling off as they stood when it was booked.
            $table->jsonb('rules')->nullable();
            // The bill: a sale; null while there is none, or when there was nothing to pay.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->date('billed_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'event_on', 'state']);
            $table->index(['business_id', 'state', 'held_until']);
            $table->index(['party_id', 'event_on']);
        });

        Schema::create('event_booking_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('event_bookings')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            // hall: rent of the hall; package: a menu or decoration; extra: in words.
            $table->string('kind', 10);
            $table->foreignUuid('package_id')->nullable()->constrained('event_packages')->nullOnDelete();
            $table->string('name', 120);
            // What is in the package, as it stood that day.
            $table->jsonb('contents')->default('[]');
            $table->string('unit', 10)->default('fixed'); // per_guest, fixed
            // Least guests that are charged, of the package.
            $table->unsignedInteger('least')->nullable();
            $table->unsignedInteger('qty')->default(1);
            // Of the list on that day (null = none), and what was agreed, for one.
            $table->bigInteger('list_paisa')->nullable();
            $table->bigInteger('rate_paisa')->default(0);
            $table->bigInteger('paisa')->default(0);
            $table->timestamps();
            $table->index(['booking_id', 'position']);
        });

        Schema::create('event_booking_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('event_bookings')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // From and to: day, shift, hall, guests, total (paisa).
            $table->jsonb('before');
            $table->jsonb('after');
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['booking_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE event_bookings ADD CONSTRAINT event_bookings_check CHECK (state IN ('held', 'booked', 'done', 'cancelled') AND id = operation_id AND discount_type IN ('amount', 'percent') AND goods_paisa >= 0 AND discount_paisa >= 0 AND total_paisa = goods_paisa - discount_paisa AND total_paisa >= 0)");
            DB::statement("ALTER TABLE event_booking_lines ADD CONSTRAINT event_booking_lines_check CHECK (kind IN ('hall', 'package', 'extra') AND unit IN ('per_guest', 'fixed') AND rate_paisa >= 0 AND paisa = rate_paisa * qty)");
            // One hall, one day, one shift: once. Shifts that overlap are checked under a lock (EventBookings\Support\Bookings).
            DB::statement("CREATE UNIQUE INDEX event_bookings_place ON event_bookings (hall_id, event_on, shift_id) WHERE hall_id IS NOT NULL AND state <> 'cancelled'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_booking_changes');
        Schema::dropIfExists('event_booking_lines');
        Schema::dropIfExists('event_bookings');
    }
};
