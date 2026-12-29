<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M71.01 Quotes and orders for furniture: an operation furniture_order with
 * the same id, its pieces with size, wood and price as they were agreed, up to
 * four private pictures, and what was changed. A customer is a party: no
 * mobile here; the name of a passer-by who only asked for a price and the
 * place of delivery are encrypted. Money is read from the vouchers. Generated
 * by "php artisan hisab:crud furniture_orders", then hand-edited (batch 42).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('furniture_orders', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // quote and ordered = the operation planned, making and ready = active, delivered = completed, cancelled.
            $table->string('state', 10)->default('quote');
            // Null while it is only a quote for a passer-by: then the name in words.
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->text('buyer_name')->nullable();
            // Days in Dhaka. quoted_on is empty for one that was an order from the start.
            $table->date('quoted_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->date('ordered_on')->nullable();
            $table->date('ready_on')->nullable();
            $table->date('started_on')->nullable();
            $table->date('finished_on')->nullable();
            $table->date('delivered_on')->nullable();
            // The customer said that sizes and design are right, and who wrote that down.
            $table->date('fits_on')->nullable();
            $table->foreignUuid('fits_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('place')->nullable();
            $table->string('note', 500)->nullable();
            // Before VAT: pieces, discount, what is left. A piece of a quote may have no price yet.
            $table->bigInteger('goods_paisa')->default(0);
            $table->string('discount_type', 10)->default('amount');
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('total_paisa')->default(0);
            // The bill: a sale; null while there is none, or when there was nothing to pay.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->date('billed_on')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'ready_on']);
            $table->index(['business_id', 'billed_on']);
            $table->index('party_id');
        });

        Schema::create('furniture_order_pieces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('furniture_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('what', 80);
            $table->unsignedSmallInteger('qty')->default(1);
            // As it was typed: "6.5", "6 ফুট 7 ইঞ্চি".
            $table->string('length', 24)->nullable();
            $table->string('width', 24)->nullable();
            $table->string('height', 24)->nullable();
            $table->string('unit', 4)->default('inch');
            $table->string('wood', 80)->nullable();
            $table->string('finish', 80)->nullable();
            $table->string('design', 300)->nullable();
            // Of one; null = not priced yet, only in a quote.
            $table->bigInteger('price_paisa')->nullable();
            $table->bigInteger('paisa')->default(0);
            $table->timestamps();
            $table->index(['order_id', 'position']);
        });

        Schema::create('furniture_order_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('furniture_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // On the private disk, drawn again.
            $table->string('path', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('order_id');
        });

        Schema::create('furniture_order_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('furniture_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // From and to: pieces, prices, discount, sum, day.
            $table->jsonb('before');
            $table->jsonb('after');
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE furniture_orders ADD CONSTRAINT furniture_orders_check CHECK (state IN ('quote', 'ordered', 'making', 'ready', 'delivered', 'cancelled') AND id = operation_id AND (party_id IS NOT NULL OR state IN ('quote', 'cancelled')) AND discount_type IN ('amount', 'percent') AND goods_paisa >= 0 AND discount_paisa >= 0 AND total_paisa = goods_paisa - discount_paisa AND total_paisa >= 0)");
            DB::statement("ALTER TABLE furniture_order_pieces ADD CONSTRAINT furniture_order_pieces_check CHECK (qty > 0 AND unit IN ('inch', 'ft') AND (price_paisa IS NULL OR price_paisa >= 0) AND paisa = coalesce(price_paisa, 0) * qty)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('furniture_order_changes');
        Schema::dropIfExists('furniture_order_photos');
        Schema::dropIfExists('furniture_order_pieces');
        Schema::dropIfExists('furniture_orders');
    }
};
