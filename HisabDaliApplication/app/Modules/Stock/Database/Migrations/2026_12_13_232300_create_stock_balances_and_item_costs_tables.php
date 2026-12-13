<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M09.02 stock_balances (quantity per item and store) and M13.07
 * item_costs (moving weighted average per item and business), SRS R1
 * Part 1 §5 step 4 and BR-STK-01. Both are kept in step with
 * stock_movements by StockService in the same transaction, under row locks
 * (FR-M09.02-02), and can be rebuilt from the movements.
 *
 * Money is paisa (bigint), as in the ledger; the average is per base unit
 * with 4 decimals and is always value ÷ quantity while the quantity is
 * above zero (FR-M13.07-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->cascadeOnDelete();
            // May be below zero only where the business allows it, or after an offline entry (shortage).
            $table->decimal('qty_base', 14, 3)->default(0);
            $table->timestamp('last_in_at')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'stock_location_id']);
            $table->index(['business_id', 'stock_location_id']);
        });

        Schema::create('item_costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            $table->decimal('qty_on_hand', 14, 3)->default(0);
            $table->bigInteger('value_paisa')->default(0);
            // Per base unit, 4 decimals; kept when the quantity is zero or below (the last known cost).
            $table->decimal('avg_unit_cost', 14, 4)->nullable();
            $table->timestamps();
            $table->index(['business_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE item_costs ADD CONSTRAINT item_costs_avg_check CHECK (avg_unit_cost IS NULL OR avg_unit_cost >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('item_costs');
        Schema::dropIfExists('stock_balances');
    }
};
