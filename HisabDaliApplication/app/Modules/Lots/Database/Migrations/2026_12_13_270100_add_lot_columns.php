<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M09.03 / M08.02 / M09.04 columns other tables get for lots and alerts
 * (SRS R1 Part 4a "Changed columns"). Added by hand. All nullable or with a
 * default, so every existing row and every caller keeps working:
 *
 *  - stock_movements.lot_id: the lot of the movement when it took from or
 *    put into exactly one lot (the full split is in lot_allocations).
 *    Adding a column is not an UPDATE, so the insert-only trigger is not hit.
 *  - items.track_lots: null = by kind (produce keeps lots, everything else
 *    not, FR-M09.03-01), true/false = the owner's choice; items.track_expiry.
 *  - item_costs.low_since / low_notified_at: low-stock state (FR-M09.04-03, -04).
 *  - harvests.lot_id: the lot a harvest line made or kept (FR-M08.02-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->restrictOnDelete();
            $table->index(['lot_id']);
        });

        Schema::table('items', function (Blueprint $table) {
            $table->boolean('track_lots')->nullable();
            $table->boolean('track_expiry')->default(false);
        });

        Schema::table('item_costs', function (Blueprint $table) {
            $table->timestamp('low_since')->nullable();
            $table->timestamp('low_notified_at')->nullable();
        });

        Schema::table('harvests', function (Blueprint $table) {
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('harvests', fn (Blueprint $t) => $t->dropConstrainedForeignId('lot_id'));
        Schema::table('item_costs', fn (Blueprint $t) => $t->dropColumn(['low_since', 'low_notified_at']));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn(['track_lots', 'track_expiry']));
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->dropIndex(['lot_id']);
            $t->dropConstrainedForeignId('lot_id');
        });
    }
};
