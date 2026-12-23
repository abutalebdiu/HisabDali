<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M40.04 The prices of the garage with the day each starts, what was done
 * for a vehicle in a night, the bills of customers who pay by the month, and
 * the electricity bill of a month as it was typed. Money stands in the
 * vouchers (charge_bill) named here. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charging_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // A charge, a unit, a month, or standing for a night.
            $table->string('what', 8);
            // For one kind of vehicle, for one vehicle, or (both empty) for all.
            $table->string('kind', 20)->nullable();
            $table->foreignUuid('charging_vehicle_id')->nullable()->constrained('charging_vehicles')->cascadeOnDelete();
            $table->date('from_on');
            // Empty: from this day there is no price of its own here.
            $table->bigInteger('price_paisa')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'from_on']);
        });

        Schema::create('charging_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Empty: a vehicle that came once and paid at once.
            $table->foreignUuid('charging_vehicle_id')->nullable()->constrained('charging_vehicles');
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            // As it was that night.
            $table->string('vehicle_name', 80);
            $table->string('kind', 20);
            // The evening it began; the second time in one night is turn 2.
            $table->date('night_on');
            $table->smallInteger('turn')->default(1);
            $table->string('state', 8);
            // charge, unit, month (in the bill of the month) or own (a vehicle of the business).
            $table->string('bill_by', 8);
            $table->string('time_in', 5)->nullable();
            $table->string('time_out', 5)->nullable();
            $table->decimal('meter_before', 12, 3)->nullable();
            $table->decimal('meter_after', 12, 3)->nullable();
            $table->decimal('units', 10, 3)->nullable();
            // What the prices of that day make: of one charge or unit, of the charging, of standing there; empty = no price then.
            $table->bigInteger('rate_paisa')->nullable();
            $table->bigInteger('charge_paisa')->nullable();
            $table->bigInteger('parking_paisa')->default(0);
            // What was asked, and why it is another sum than that.
            $table->bigInteger('amount_paisa')->default(0);
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // The same form sent twice is one row.
            $table->uuid('form_key');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique('voucher_id');
            $table->index(['business_id', 'night_on']);
            $table->index('party_id');
        });

        Schema::create('charging_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('charging_vehicle_id')->constrained('charging_vehicles');
            $table->foreignUuid('party_id')->constrained('parties');
            // The first day of the month.
            $table->date('month_on');
            $table->smallInteger('nights')->default(0);
            $table->bigInteger('price_paisa');
            // Taken off by hand, for days it did not come or as agreed.
            $table->bigInteger('less_paisa')->default(0);
            $table->string('reason', 200)->nullable();
            $table->bigInteger('amount_paisa');
            // Empty when nothing is left to pay.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();

            $table->unique('voucher_id');
            $table->index(['business_id', 'month_on']);
            $table->index('party_id');
        });

        Schema::create('charging_power_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('month_on');
            // As they stand on the paper of the electricity office.
            $table->decimal('units', 12, 3)->nullable();
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'month_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE charging_rates ADD CONSTRAINT charging_rates_check CHECK (what IN ('charge', 'unit', 'month', 'night') AND (price_paisa IS NULL OR price_paisa > 0) AND (kind IS NULL OR charging_vehicle_id IS NULL))");
            DB::statement("CREATE UNIQUE INDEX charging_rates_day_unique ON charging_rates (business_id, what, coalesce(kind, ''), coalesce(charging_vehicle_id::text, ''), from_on)");
            DB::statement("ALTER TABLE charging_logs ADD CONSTRAINT charging_logs_check CHECK (state IN ('charged', 'parked', 'absent') AND bill_by IN ('charge', 'unit', 'month', 'own') AND turn > 0 AND amount_paisa >= 0 AND parking_paisa >= 0 AND (charge_paisa IS NULL OR charge_paisa >= 0) AND (units IS NULL OR units > 0) AND (state = 'charged' OR units IS NULL) AND (amount_paisa = 0 OR bill_by IN ('charge', 'unit')))");
            // One row of a vehicle for each turn of a night, whoever presses first.
            DB::statement('CREATE UNIQUE INDEX charging_logs_night_unique ON charging_logs (charging_vehicle_id, night_on, turn) WHERE undone_at IS NULL');
            DB::statement('ALTER TABLE charging_bills ADD CONSTRAINT charging_bills_check CHECK (price_paisa >= 0 AND less_paisa >= 0 AND amount_paisa = price_paisa - less_paisa AND amount_paisa >= 0 AND nights >= 0)');
            // A month is billed once.
            DB::statement('CREATE UNIQUE INDEX charging_bills_month_unique ON charging_bills (charging_vehicle_id, month_on) WHERE undone_at IS NULL');
            DB::statement('ALTER TABLE charging_power_bills ADD CONSTRAINT charging_power_bills_check CHECK (amount_paisa >= 0 AND (units IS NULL OR units > 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('charging_power_bills');
        Schema::dropIfExists('charging_bills');
        Schema::dropIfExists('charging_logs');
        Schema::dropIfExists('charging_rates');
    }
};
