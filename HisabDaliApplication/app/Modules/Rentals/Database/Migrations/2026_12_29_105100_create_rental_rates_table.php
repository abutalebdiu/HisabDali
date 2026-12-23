<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M39.01 What renting a vehicle usually costs: one row for the whole
 * business (asset_id empty) and one per vehicle that differs from it. Only
 * proposals: what was agreed stands on the rental itself, so a new rate
 * changes no booking. Written only by App\Modules\Rentals\Support\Rates.
 * Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->bigInteger('hour_paisa')->nullable();
            $table->bigInteger('half_paisa')->nullable();
            $table->bigInteger('day_paisa')->nullable();
            // Km in the price of one day; null = no limit.
            $table->integer('day_km')->nullable();
            $table->bigInteger('extra_km_paisa')->nullable();
            $table->bigInteger('extra_hour_paisa')->nullable();
            $table->bigInteger('deposit_paisa')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'asset_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX rental_rates_usual_once ON rental_rates (business_id) WHERE asset_id IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_rates');
    }
};
