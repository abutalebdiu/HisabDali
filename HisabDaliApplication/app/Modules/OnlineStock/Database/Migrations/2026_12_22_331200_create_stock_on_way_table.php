<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M09.05 Goods on the way: handed over for delivery, not yet received by
 * the buyer. Written by hand (batch 11).
 *
 * The goods themselves are in one store of kind "transit" per business
 * (Support\Transit), moved there and back with the ordinary transfer
 * movements, so quantity and cost stay in the books the whole time. One row
 * here = one order line in one delivery. The store kind "transit" is added
 * to the list the database allows.
 */
return new class extends Migration
{
    private const KINDS = "'home', 'own_store', 'rented_store', 'cold_storage', 'field'";

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_locations DROP CONSTRAINT IF EXISTS stock_locations_kind_check');
            DB::statement('ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_kind_check CHECK (kind IN ('.self::KINDS.", 'transit'))");
            DB::statement("CREATE UNIQUE INDEX stock_locations_one_transit ON stock_locations (business_id) WHERE kind = 'transit'");
        }

        Schema::create('stock_on_way', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('stock_reservation_id')->unique()->constrained('stock_reservations')->restrictOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            // The store the goods left and go back to.
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->restrictOnDelete();
            $table->decimal('qty_base', 14, 3);
            $table->string('source_type', 60);
            $table->string('source_id', 64);
            $table->string('source_label', 60)->nullable();
            $table->string('status', 20)->default('on_way');
            $table->decimal('delivered_qty', 14, 3)->default(0);
            $table->decimal('returned_qty', 14, 3)->default(0);
            $table->decimal('damaged_qty', 14, 3)->default(0);
            // The damage paper of goods that came back spoiled (M09.02).
            $table->foreignUuid('damage_entry_id')->nullable()->constrained('stock_entries')->nullOnDelete();
            $table->date('sent_on');
            $table->timestamp('sent_at');
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('close_reason', 250)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status', 'sent_at']);
            $table->index(['business_id', 'source_type', 'source_id']);
            $table->index(['item_id', 'stock_location_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stock_on_way ADD CONSTRAINT stock_on_way_status_check CHECK (status IN ('on_way', 'delivered', 'returned'))");
            DB::statement('ALTER TABLE stock_on_way ADD CONSTRAINT stock_on_way_qty_check CHECK (qty_base > 0 AND delivered_qty >= 0 AND returned_qty >= 0 AND damaged_qty >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_on_way');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS stock_locations_one_transit');

            // A transit store has movements, which are final: with one in use the wider list stays.
            if (! DB::table('stock_locations')->where('kind', 'transit')->exists()) {
                DB::statement('ALTER TABLE stock_locations DROP CONSTRAINT IF EXISTS stock_locations_kind_check');
                DB::statement('ALTER TABLE stock_locations ADD CONSTRAINT stock_locations_kind_check CHECK (kind IN ('.self::KINDS.'))');
            }
        }
    }
};
