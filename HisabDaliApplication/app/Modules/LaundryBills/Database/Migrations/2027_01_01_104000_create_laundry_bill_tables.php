<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.05 The bill of an order of a laundry. The money is an ordinary POS sale
 * (M14); laundry_bills keeps which order it is for, laundry_bill_lines which
 * line of the sale is which line of the order. Money before the bill is an
 * ordinary collection with laundry_order_id in its meta. Written only by
 * App\Modules\LaundryBills\Support\Bills. Added by hand (batch 27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->restrictOnDelete();
            // The sale (SL-...): number, money and dues are there.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('outlet_id')->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->date('day');
            $table->string('state', 10)->default('open'); // open, reversed
            $table->bigInteger('total_paisa');
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            // Paid before the bill was made.
            $table->bigInteger('advance_paisa')->default(0);
            $table->bigInteger('tendered_paisa')->default(0);
            $table->bigInteger('change_paisa')->default(0);
            $table->uuid('form_key');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'day']);
            $table->index(['business_id', 'party_id', 'day']);
            $table->index('order_id');
        });

        Schema::create('laundry_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('laundry_bill_id')->constrained('laundry_bills')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('voucher_line_id')->unique()->constrained('voucher_lines')->restrictOnDelete();
            $table->string('kind', 10); // work, express, carry
            $table->foreignUuid('order_line_id')->nullable()->constrained('laundry_order_lines')->nullOnDelete();
            $table->string('name', 200);
            // Number or weight as the customer reads it; the sale line may be written as one.
            $table->string('qty_text', 60)->nullable();
            // Let off before the bill because of a claim.
            $table->bigInteger('letoff_paisa')->default(0);
            // What is income of it (without VAT) and its VAT.
            $table->bigInteger('net_paisa');
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->timestamps();
            $table->unique(['laundry_bill_id', 'line_no']);
            $table->index('order_line_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_bills ADD CONSTRAINT laundry_bills_state_check CHECK (state IN ('open', 'reversed'))");
            // One bill that stands for one order.
            DB::statement("CREATE UNIQUE INDEX laundry_bills_one_per_order ON laundry_bills (order_id) WHERE state = 'open'");
            DB::statement("ALTER TABLE laundry_bill_lines ADD CONSTRAINT laundry_bill_lines_check CHECK (kind IN ('work', 'express', 'carry') AND net_paisa >= 0 AND letoff_paisa >= 0)");
            // Money of an order before its bill, and what a customer has left of it: found by its order, by its customer.
            DB::statement("CREATE INDEX vouchers_laundry_order ON vouchers ((meta->>'laundry_order_id')) WHERE voucher_type = 'collection' AND meta->>'laundry_order_id' IS NOT NULL");
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vouchers_laundry_order');
        Schema::dropIfExists('laundry_bill_lines');
        Schema::dropIfExists('laundry_bills');
    }
};
