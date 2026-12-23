<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M39.04 Trips of trucks and buses. A trip is an operation of the type trip
 * (code TR-…, status, days), so what it earned and cost is read from the
 * ledger by operation_id; trips keeps what needs a column of its own,
 * trip_loads whose goods it carries and at what rate, trip_entries which
 * voucher is the freight, a payment, a reduction or a fare of the trip. No
 * sum of money that is in the books is stored here. Written only by
 * App\Modules\Trips\Support. Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->foreignUuid('operation_id')->primary()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // As operations.status, kept in step by Trips.
            $table->string('state', 10)->default('planned');
            // load: goods of customers (truck); fare: tickets at a counter or by a conductor (bus).
            $table->string('kind', 5)->default('load');
            $table->foreignUuid('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->string('helper', 100)->nullable();
            $table->string('route_from', 80);
            $table->string('route_to', 80);
            // Both places in small letters, to compare trips of one route.
            $table->string('route_key', 170);
            // Planned until it goes and comes back, then the real days.
            $table->date('from_on');
            $table->date('to_on')->nullable();
            $table->decimal('odometer_out', 10, 1)->nullable();
            $table->decimal('odometer_in', 10, 1)->nullable();
            // Rows of asset_readings (M33.03); no foreign key, so that module's table does not hang on this one. A reading is never deleted.
            $table->uuid('out_reading_id')->nullable();
            $table->uuid('in_reading_id')->nullable();
            $table->decimal('fuel_litres', 8, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['asset_id', 'state', 'from_on']);
            $table->index(['business_id', 'from_on']);
            $table->index(['business_id', 'route_key']);
            $table->index('driver_id');
        });

        Schema::create('trip_loads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->constrained('trips', 'operation_id')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->smallInteger('position');
            $table->string('goods', 120)->nullable();
            $table->string('from_place', 80);
            $table->string('to_place', 80);
            $table->string('challan_no', 40);
            // Weights are kept in the unit they were written in.
            $table->string('weight_unit', 6)->nullable();
            $table->decimal('weight_loaded', 12, 3)->nullable();
            $table->decimal('weight_unloaded', 12, 3)->nullable();
            // Which of the two is paid for.
            $table->string('weigh_by', 8)->default('loaded');
            // The rate is for a ton, a kg, a maund, or one sum for the whole load (trip).
            $table->string('rate_unit', 6);
            $table->bigInteger('rate_paisa');
            $table->string('note', 300)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique(['operation_id', 'position']);
            $table->index('party_id');
        });

        Schema::create('trip_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->constrained('trips', 'operation_id')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('load_id')->nullable()->constrained('trip_loads')->cascadeOnDelete();
            // freight, receipt, refund, reduction: of one load; fare: tickets of a bus.
            $table->string('kind', 10);
            // The amount, the day and whether it still counts are the voucher's.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->string('label', 80)->nullable();
            $table->integer('tickets')->nullable();
            $table->bigInteger('fare_paisa')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['operation_id', 'kind']);
            $table->index('load_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_state_check CHECK (state IN ('planned', 'active', 'completed', 'cancelled'))");
            DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_kind_check CHECK (kind IN ('load', 'fare'))");
            DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_days_check CHECK (to_on IS NULL OR to_on >= from_on)');
            DB::statement("ALTER TABLE trip_loads ADD CONSTRAINT trip_loads_units_check CHECK ((weight_unit IS NULL OR weight_unit IN ('ton', 'kg', 'maund')) AND rate_unit IN ('trip', 'ton', 'kg', 'maund') AND weigh_by IN ('loaded', 'unloaded') AND rate_paisa > 0)");
            DB::statement("ALTER TABLE trip_entries ADD CONSTRAINT trip_entries_kind_check CHECK (kind IN ('freight', 'receipt', 'refund', 'reduction', 'fare') AND ((kind = 'fare') = (load_id IS NULL)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_entries');
        Schema::dropIfExists('trip_loads');
        Schema::dropIfExists('trips');
    }
};
