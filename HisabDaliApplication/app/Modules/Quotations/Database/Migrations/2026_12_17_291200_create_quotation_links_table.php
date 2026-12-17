<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.07 Vouchers made from an order. Added by hand.
 *  - kind "invoice": a sale made by "make invoice"; lines holds, per
 *    quotation line id, the quantity (thousandths) and the discount (paisa)
 *    that sale took, so the next part invoice takes only what is left.
 *  - kind "advance": money taken on the order, a normal collection voucher
 *    (its meta also carries sales_order_id).
 * Only links whose voucher is still posted count: a reversed sale gives its
 * quantities back to the order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignUuid('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->bigInteger('amount_paisa')->default(0);
            $table->jsonb('lines')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['quotation_id', 'voucher_id']);
            $table->index(['business_id', 'voucher_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE quotation_links ADD CONSTRAINT quotation_links_kind_check CHECK (kind IN ('invoice', 'advance'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_links');
    }
};
