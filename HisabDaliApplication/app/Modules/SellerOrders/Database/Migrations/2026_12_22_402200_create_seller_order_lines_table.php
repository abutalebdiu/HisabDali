<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.08 The lines and the history of an online order. Added by hand
 * (batch 12). A line keeps copies of the name, unit and price. The size row
 * of a listing may be taken off later by its seller, so that link empties
 * by itself; the listing, the item and the store stay as long as an order
 * names them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            // The same number as stock_reservations.line_no.
            $table->smallInteger('line_no');
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->restrictOnDelete();
            $table->foreignUuid('online_listing_variant_id')->nullable()->constrained('online_listing_variants')->nullOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignUuid('stock_location_id')->constrained('stock_locations')->restrictOnDelete();
            $table->string('name', 140);
            $table->string('label', 120)->nullable();
            $table->string('unit_label', 60);
            $table->decimal('qty', 14, 3);
            $table->decimal('factor', 18, 6);
            $table->decimal('qty_base', 18, 3);
            $table->bigInteger('rate_paisa');
            $table->bigInteger('amount_paisa');

            $table->unique(['seller_order_id', 'line_no']);
            $table->index(['business_id', 'item_id']);
            $table->index('online_listing_id');
        });

        Schema::create('seller_order_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            // Who did it: seller, buyer or system.
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->timestamp('created_at');

            $table->index(['seller_order_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_order_lines ADD CONSTRAINT seller_order_lines_figures_check CHECK (qty > 0 AND qty_base > 0 AND rate_paisa >= 0 AND amount_paisa >= 0)');
            DB::statement("ALTER TABLE seller_order_steps ADD CONSTRAINT seller_order_steps_side_check CHECK (side IN ('seller', 'buyer', 'system'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_order_steps');
        Schema::dropIfExists('seller_order_lines');
    }
};
