<?php

use App\Support\Sync\ClientId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M08.02 lot splits and M09.03 / M09.04 stock alerts. Added by hand.
 *
 * lot_splits: stand-in for the stock_adjustment voucher of kind lot_split
 * (FR-M08.02-10) until stock adjustments move onto vouchers; numbered
 * SA-YY-SRV0-NNNN like the batch-3 stock papers. Its two movements
 * (transfer_out from the old lot, transfer_in into the new one, one
 * transfer group) point to it. Reversed only as a whole (FR-M08.02-12).
 *
 * stock_alerts: one row per alert the daily check or a stock movement
 * raised: NTF-21 (lot expiring / expired) and NTF-22 (low stock). The
 * unique dedupe key ({lot}:{expiry}:{kind}, {item}:{low_since}) makes a
 * rerun send nothing twice (FR-M09.03-16, FR-M09.04-04). Shown on the
 * alerts page until in-app notifications (M22.02) carry them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lot_splits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignUuid('lot_id')->constrained('lots')->restrictOnDelete();
            $table->foreignUuid('to_lot_id')->constrained('lots')->restrictOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->foreignUuid('unit_id')->constrained('units');
            $table->decimal('factor', 18, 6)->default(1);
            $table->decimal('qty_base', 14, 3);
            $table->date('split_on');
            $table->string('notes', 500)->nullable();
            $table->string('status', 12)->default('posted');
            $table->date('reversed_on')->nullable();
            $table->string('reversal_reason', 250)->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            ClientId::addColumns($table);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'lot_id']);
        });

        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // lot_expiring, lot_expired, low_stock
            $table->string('kind', 20);
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->cascadeOnDelete();
            $table->string('dedupe_key', 160);
            // Figures at the time: days left, expiry date, quantities (thousandths as text), level.
            $table->jsonb('data')->default('{}');
            // Handed to App\Modules\Notifications when it exists (else shown only on the alerts page).
            $table->boolean('notified')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['business_id', 'dedupe_key']);
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE lot_splits ADD CONSTRAINT lot_splits_status_check CHECK (status IN ('posted', 'reversed'))");
            DB::statement('ALTER TABLE lot_splits ADD CONSTRAINT lot_splits_qty_check CHECK (qty > 0 AND qty_base > 0 AND factor > 0)');
            DB::statement("ALTER TABLE stock_alerts ADD CONSTRAINT stock_alerts_kind_check CHECK (kind IN ('lot_expiring', 'lot_expired', 'low_stock'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('lot_splits');
    }
};
