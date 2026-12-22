<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.01 The buyer's whole order: one row per checkout, with one
 * seller_orders row under it for each seller. Added by hand (batch 13).
 * It belongs to the buyer, not to a business, so it has no business_id; a
 * seller only ever sees their own seller_orders row. Name, place and money
 * are copies from the moment of ordering.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // HD-261222-0001: what the buyer is told.
            $table->string('number', 20)->unique();
            // The checkout page's own key: the same page sent twice makes one order.
            $table->uuid('client_key')->unique();
            $table->foreignUuid('buyer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('buyer_name', 100);
            $table->string('buyer_mobile', 20);
            $table->string('buyer_district', 30)->nullable();
            $table->string('buyer_upazila', 100)->nullable();
            $table->string('buyer_address', 300)->nullable();
            $table->string('buyer_note', 500)->nullable();
            $table->string('payment_method', 20)->default('cod');
            $table->smallInteger('sellers');
            $table->bigInteger('items_paisa');
            $table->bigInteger('vat_paisa')->default(0);
            $table->bigInteger('delivery_paisa')->default(0);
            $table->bigInteger('total_paisa');
            $table->timestamp('placed_at');
            $table->timestamps();

            $table->index(['buyer_user_id', 'placed_at']);
            $table->index(['buyer_mobile', 'placed_at']);
        });

        // M17.01 The bag of a signed-in buyer, the same on every device; a visitor's bag stays in the session.
        Schema::create('cart_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // ShopBag::key(): "slug~row" of a seller's product, or the slug of a sample.
            $table->string('line_key', 160);
            $table->decimal('qty', 14, 3);
            $table->timestamps();

            $table->unique(['user_id', 'line_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_orders ADD CONSTRAINT shop_orders_total_check CHECK (sellers > 0 AND total_paisa = items_paisa + vat_paisa + delivery_paisa)');
            DB::statement('ALTER TABLE cart_lines ADD CONSTRAINT cart_lines_qty_check CHECK (qty > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_lines');
        Schema::dropIfExists('shop_orders');
    }
};
