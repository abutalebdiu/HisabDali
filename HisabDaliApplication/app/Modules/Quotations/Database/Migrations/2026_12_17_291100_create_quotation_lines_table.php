<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.07 Item lines of a quotation or order. Added by hand (the generator
 * makes one table per definition). qty is in the entered unit (3 decimals);
 * the rate is per that unit in paisa; amount = round₂(qty × rate); the line's
 * own discount and its share of the bill discount are kept apart so a part
 * invoice can take its share of each. invoiced_qty is a cache of what posted
 * sales took (QuotationLinks), refreshed whenever the order is read or invoiced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('description', 200);
            $table->decimal('qty', 14, 3);
            $table->bigInteger('rate_paisa')->default(0);
            $table->bigInteger('amount_paisa')->default(0);
            $table->string('discount_type', 10)->default('amount');
            $table->string('discount_value', 20)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('bill_share_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->string('vat_percent', 10)->nullable();
            // Where the rate came from (M12.06 price list name), shown on the page only.
            $table->string('price_source', 100)->nullable();
            $table->decimal('invoiced_qty', 14, 3)->default(0);
            $table->timestamps();

            $table->unique(['quotation_id', 'line_no']);
            $table->index(['business_id', 'item_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE quotation_lines ADD CONSTRAINT quotation_lines_qty_check CHECK (qty > 0 AND invoiced_qty >= 0 AND invoiced_qty <= qty)');
            DB::statement('ALTER TABLE quotation_lines ADD CONSTRAINT quotation_lines_money_check CHECK (rate_paisa >= 0 AND amount_paisa >= 0 AND discount_paisa >= 0 AND bill_share_paisa >= 0 AND discount_paisa + bill_share_paisa <= amount_paisa AND vat_paisa >= 0)');
            DB::statement("ALTER TABLE quotation_lines ADD CONSTRAINT quotation_lines_discount_type_check CHECK (discount_type IN ('amount', 'percent'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_lines');
    }
};
