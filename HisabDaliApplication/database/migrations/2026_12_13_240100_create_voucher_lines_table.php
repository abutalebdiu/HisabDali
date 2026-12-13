<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.12 Lines of a voucher (SRS R1 Part 1 "voucher_lines", Part 4b
 * M13.12 new columns paid_from_account_id and side). Model
 * App\Models\VoucherLine, written only with its voucher by
 * App\Modules\Vouchers\Support\Vouchers.
 *
 * line_kind: item (goods, moves stock), account (a heading or account the
 * type allows), payment (money paid or received, or a set-off), charge (a
 * cost on top, Dr account_id / Cr paid_from_account_id, outside the totals).
 * Money in paisa; quantities decimal(14,3); rate_paisa is per entered unit.
 * discount_paisa is the line's share of the header discount (SRS
 * discount_share, BR-M13.12-03). No lot_id yet (M09.03 lots not built).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('line_kind', 10);
            $table->foreignUuid('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->string('description', 200)->nullable();
            $table->decimal('qty', 14, 3)->nullable();
            $table->foreignUuid('unit_id')->nullable()->constrained('units');
            $table->decimal('factor', 18, 6)->nullable();
            $table->decimal('qty_base', 14, 3)->nullable();
            $table->bigInteger('rate_paisa')->nullable();
            $table->bigInteger('amount_paisa');
            $table->bigInteger('discount_paisa')->default(0);
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->restrictOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            $table->uuid('ref_line_id')->nullable();
            $table->foreignUuid('paid_from_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            // debit / credit, only on account lines of types with side lines (FR-M13.12-11).
            $table->string('side', 6)->nullable();
            $table->boolean('add_to_cost')->default(false);
            $table->jsonb('meta')->default('{}');
            $table->timestamps();

            $table->unique(['voucher_id', 'line_no']);
            $table->index(['business_id', 'account_id']);
            $table->index(['business_id', 'item_id']);
            $table->index(['business_id', 'party_id']);
        });

        Schema::table('voucher_lines', function (Blueprint $table) {
            $table->foreign('ref_line_id')->references('id')->on('voucher_lines')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE voucher_lines ADD CONSTRAINT voucher_lines_kind_check CHECK (line_kind IN ('item', 'account', 'payment', 'charge'))");
            DB::statement("ALTER TABLE voucher_lines ADD CONSTRAINT voucher_lines_side_check CHECK (side IS NULL OR side IN ('debit', 'credit'))");
            DB::statement('ALTER TABLE voucher_lines ADD CONSTRAINT voucher_lines_amount_check CHECK (amount_paisa >= 0 AND discount_paisa >= 0 AND discount_paisa <= amount_paisa)');
            DB::statement("ALTER TABLE voucher_lines ADD CONSTRAINT voucher_lines_charge_check CHECK (line_kind <> 'charge' OR paid_from_account_id IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_lines');
    }
};
