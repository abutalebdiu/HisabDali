<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M09.02 Stock movements: every change of stock is one row, and rows are
 * never changed or deleted (FR-M09.02-01; a mistake is undone by a
 * "reversal" row at the original unit cost, BR-M13.07-10). Written only by
 * App\Modules\Stock\Support\StockService (FR-M09.02-13).
 *
 * qty_base is signed and in the item's base unit; unit_id, qty and factor
 * keep what was entered. unit_cost is per base unit (4 decimals, taka);
 * total_cost_paisa is signed like qty_base and is the amount the calling
 * entry posts (FR-M13.07-02). balance_after / store_balance_after are the
 * item's quantity after this row (all stores / this store), for the stock
 * card's running balance (FR-M09.02-11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id');
            // Before the self foreign key: PostgreSQL needs the primary key first.
            $table->primary('id');
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->restrictOnDelete();
            // opening, harvest_in, transfer_in, transfer_out, adjust_in, adjust_out, damage_out, reversal,
            // and the types other modules use through StockService (BR-M09.02-02).
            $table->string('movement_type', 30);
            $table->decimal('qty_base', 14, 3);
            $table->decimal('qty', 14, 3)->nullable();
            $table->foreignUuid('unit_id')->nullable()->constrained('units');
            $table->decimal('factor', 18, 6)->default(1);
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->bigInteger('total_cost_paisa')->default(0);
            $table->decimal('balance_after', 14, 3)->default(0);
            $table->decimal('store_balance_after', 14, 3)->default(0);
            // The record that moved the stock: an opening or adjustment entry, a harvest, a sale ... (morph, uuid as text).
            $table->string('source_type', 120);
            $table->string('source_id', 64);
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->restrictOnDelete();
            // The two rows of one transfer share this id (FR-M09.02-05).
            $table->uuid('transfer_group_id')->nullable();
            // The row a reversal row undoes.
            $table->foreignUuid('reverses_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            // Made the balance negative (FR-M09.02-04, only where the business allows it).
            $table->boolean('shortage')->default(false);
            $table->string('reason', 250)->nullable();
            // The day it happened (voucher date) and when the server wrote it (FR-M09.02-12).
            $table->date('occurred_on');
            $table->timestamp('device_time')->nullable();
            // Rows are final, so the links never change: restrict, as the ledger does.
            $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['business_id', 'item_id', 'created_at']);
            $table->index(['business_id', 'stock_location_id', 'item_id']);
            $table->index(['source_type', 'source_id']);
            $table->index(['business_id', 'operation_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_check CHECK (qty_base <> 0)');
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_cost_check CHECK (unit_cost >= 0)');
            // Insert-only, like the ledger (FR-M09.02-01).
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION stock_movements_are_final() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'stock movements cannot be changed or deleted; add a reversal instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER stock_movements_final BEFORE UPDATE OR DELETE ON stock_movements
                    FOR EACH ROW EXECUTE FUNCTION stock_movements_are_final();
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_movements_final ON stock_movements; DROP FUNCTION IF EXISTS stock_movements_are_final();');
        }

        Schema::dropIfExists('stock_movements');
    }
};
