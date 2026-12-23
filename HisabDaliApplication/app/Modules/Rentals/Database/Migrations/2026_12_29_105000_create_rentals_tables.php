<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M39.01, M39.03 A vehicle rented out. The booking itself is an operation of
 * the type rental_booking (code RB-…, vehicle, customer, status), so what it
 * earned and cost is read from the ledger by operation_id; this row keeps what
 * needs a column of its own: hours, the agreed rates and what was asked for.
 * What is taken, billed and given back is never stored here, only which
 * voucher the bill is. Written only by App\Modules\Rentals\Support. Added by
 * hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table) {
            $table->foreignUuid('operation_id')->primary()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->foreignUuid('party_id')->constrained('parties');
            // As operations.status, kept in step by Rentals: a vehicle is held while it is planned or active.
            $table->string('state', 10)->default('planned');
            // The agreed time; the vehicle is free again so many minutes after to_at (setting gap_minutes).
            $table->timestampTz('from_at');
            $table->timestampTz('to_at');
            // The rent: units x rate (unit hour, half = half a day, or day), or one sum agreed for the whole (unit whole, units 1).
            $table->string('unit', 5);
            $table->decimal('units', 8, 2);
            $table->bigInteger('rate_paisa');
            $table->bigInteger('rent_paisa');
            // What costs extra, as agreed: null = nothing extra for it. km_included is for the whole rental, not for a day.
            $table->integer('km_included')->nullable();
            $table->bigInteger('extra_km_paisa')->nullable();
            $table->bigInteger('extra_hour_paisa')->nullable();
            $table->boolean('with_driver')->default(false);
            $table->foreignUuid('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            // Self-drive: somebody looked at licence and NID of the customer. Neither is kept here.
            $table->timestampTz('papers_seen_at')->nullable();
            $table->foreignUuid('papers_seen_by')->nullable()->constrained('users')->nullOnDelete();
            // Who pays the fuel: customer (gives it back as full as it was) or owner.
            $table->string('fuel_by', 8)->default('customer');
            // What was asked for; what came in is in the ledger.
            $table->bigInteger('advance_asked_paisa')->default(0);
            $table->bigInteger('deposit_asked_paisa')->default(0);
            $table->string('pickup', 200)->nullable();
            $table->string('destination', 200)->nullable();
            $table->string('note', 500)->nullable();
            // The real hours, written by the handover (M39.02).
            $table->timestampTz('out_at')->nullable();
            $table->timestampTz('back_at')->nullable();
            $table->foreignUuid('invoice_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // Told in the app: it goes out tomorrow; it is late.
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('late_told_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['asset_id', 'from_at', 'to_at']);
            $table->index(['business_id', 'state', 'from_at']);
            $table->index('party_id');
        });

        // What is added to the rent, or taken off: extra hours, extra km, fuel, damage, toll, driver, other, discount.
        Schema::create('rental_charges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->constrained('rentals', 'operation_id')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('kind', 12);
            // handover: worked out when the vehicle came back; hand: written by somebody.
            $table->string('source', 8)->default('hand');
            $table->string('label', 120)->nullable();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->bigInteger('rate_paisa')->nullable();
            // Always above zero; a discount is taken off.
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['operation_id', 'kind']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rentals ADD CONSTRAINT rentals_state_check CHECK (state IN ('planned', 'active', 'returned', 'completed', 'cancelled'))");
            DB::statement("ALTER TABLE rentals ADD CONSTRAINT rentals_unit_check CHECK (unit IN ('hour', 'half', 'day', 'whole'))");
            DB::statement("ALTER TABLE rentals ADD CONSTRAINT rentals_fuel_check CHECK (fuel_by IN ('customer', 'owner'))");
            DB::statement('ALTER TABLE rentals ADD CONSTRAINT rentals_time_check CHECK (to_at > from_at AND units > 0 AND rate_paisa >= 0 AND rent_paisa >= 0 AND advance_asked_paisa >= 0 AND deposit_asked_paisa >= 0)');
            DB::statement("ALTER TABLE rental_charges ADD CONSTRAINT rental_charges_check CHECK (amount_paisa > 0 AND kind IN ('extra_hours', 'extra_km', 'fuel', 'damage', 'toll', 'driver', 'other', 'discount') AND source IN ('handover', 'hand'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_charges');
        Schema::dropIfExists('rentals');
    }
};
