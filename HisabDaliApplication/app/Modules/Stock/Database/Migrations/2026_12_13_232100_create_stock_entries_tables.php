<?php

use App\Support\Sync\ClientId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M09.01 opening stock and M09.02 manual stock movements, as entries with
 * lines (SRS R1 Part 3a: vouchers of type opening_balance "OB" and
 * stock_adjustment "SA" with voucher_lines).
 *
 * Stand-in: the shared vouchers / voucher_lines tables arrive with M13.12
 * (MS3). Until then these two tables hold the same columns for the two
 * stock voucher types; when M13.12 lands, each row moves into vouchers with
 * the same id and number, and the movements' source follows it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // opening (OB, M09.01) or adjustment (SA, M09.02).
            $table->string('entry_type', 20);
            // OB-26-SRV0-0001 (§3.0.10); unique per business.
            $table->string('number', 30);
            $table->date('entry_date');
            // For adjustments: transfer, adjust_in, adjust_out, damage, count (voucher_lines.adjust_kind).
            $table->string('kind', 20)->nullable();
            // Reason (required except for a transfer) or the opening note.
            $table->string('notes', 500)->nullable();
            // A damage of produce from one crop cycle (M09.02 operation_id).
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->bigInteger('total_paisa')->default(0);
            // posted, reversed.
            $table->string('status', 20)->default('posted');
            // shortage, count_recomputed (vouchers.flags).
            $table->jsonb('flags')->default('[]');
            $table->uuid('journal_entry_id')->nullable();
            $table->date('reversed_on')->nullable();
            $table->string('reversal_reason', 250)->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            ClientId::addColumns($table);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'entry_type', 'entry_date']);
        });

        Schema::create('stock_entry_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('stock_entry_id')->constrained('stock_entries')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->restrictOnDelete();
            // Target store of a transfer; different from the from-store.
            $table->foreignUuid('to_stock_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            // As entered: quantity, unit and its factor to the base unit, then the base quantity (BR-NUM-02).
            $table->decimal('qty', 14, 3);
            $table->foreignUuid('unit_id')->constrained('units');
            $table->decimal('factor', 18, 6)->default(1);
            $table->decimal('qty_base', 14, 3);
            // Price per entered unit (opening) or cost per unit (adjust in); 4 decimals.
            $table->decimal('rate', 14, 4)->nullable();
            $table->bigInteger('amount_paisa')->default(0);
            // A count keeps what was counted and the balance it was counted against (FR-M09.02-08).
            $table->decimal('counted_qty_base', 14, 3)->nullable();
            $table->decimal('book_qty_base', 14, 3)->nullable();
            $table->timestamps();
            $table->unique(['stock_entry_id', 'line_no']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stock_entries ADD CONSTRAINT stock_entries_type_check CHECK (entry_type IN ('opening', 'adjustment'))");
            DB::statement("ALTER TABLE stock_entries ADD CONSTRAINT stock_entries_kind_check CHECK (kind IS NULL OR kind IN ('transfer', 'adjust_in', 'adjust_out', 'damage', 'count'))");
            DB::statement("ALTER TABLE stock_entries ADD CONSTRAINT stock_entries_status_check CHECK (status IN ('posted', 'reversed'))");
            DB::statement('ALTER TABLE stock_entry_lines ADD CONSTRAINT stock_entry_lines_qty_check CHECK (qty >= 0 AND qty_base >= 0)');
            DB::statement('ALTER TABLE stock_entry_lines ADD CONSTRAINT stock_entry_lines_other_store CHECK (to_stock_location_id IS NULL OR to_stock_location_id <> stock_location_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_entry_lines');
        Schema::dropIfExists('stock_entries');
    }
};
