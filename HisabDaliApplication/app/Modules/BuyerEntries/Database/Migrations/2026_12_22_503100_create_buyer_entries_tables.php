<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.06 The buyer's side of an online order in their own books. Added by
 * hand (batch 13). These rows belong to the buyer: no seller page, export or
 * notice reads them, and the seller's own tables never point here.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Where the buyer wants one seller's part written: at most one per part.
        Schema::create('buyer_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->cascadeOnDelete();
            $table->foreignUuid('buyer_business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // purchase = goods bought into stock; expense = one expense.
            $table->string('kind', 10);
            // wanted (not arrived yet), written, failed (why is in error), reversed (everything went back).
            $table->string('state', 10)->default('wanted');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // For the way back: seller_order_line_id => voucher_line_id of the purchase.
            $table->json('line_map')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('written_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_business_id', 'state']);
            $table->index('user_id');
        });

        // Goods or money that came back from a part, also when nothing was written yet: writing it later must know.
        Schema::create('buyer_entry_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            // seller_order_line_id => {qty: thousandths of the line's unit, amount_paisa}
            $table->json('lines');
            $table->bigInteger('amount_paisa');
            $table->string('state', 10)->default('waiting');
            // The purchase return or, for an expense, the money back; and the difference in money when there is one.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('extra_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['seller_order_id', 'state']);
        });

        // Which product of the buyer's business a seller's product (in one unit) became, so the next one goes to the same.
        Schema::create('buyer_item_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('buyer_business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('seller_item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['buyer_business_id', 'seller_item_id', 'unit_id'], 'buyer_item_links_one');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE buyer_entries ADD CONSTRAINT buyer_entries_kind_check CHECK (kind IN ('purchase', 'expense'))");
            DB::statement("ALTER TABLE buyer_entries ADD CONSTRAINT buyer_entries_state_check CHECK (state IN ('wanted', 'written', 'failed', 'reversed'))");
            DB::statement("ALTER TABLE buyer_entry_returns ADD CONSTRAINT buyer_entry_returns_state_check CHECK (state IN ('waiting', 'done', 'failed'))");
            DB::statement('ALTER TABLE buyer_entry_returns ADD CONSTRAINT buyer_entry_returns_amount_check CHECK (amount_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_item_links');
        Schema::dropIfExists('buyer_entry_returns');
        Schema::dropIfExists('buyer_entries');
    }
};
