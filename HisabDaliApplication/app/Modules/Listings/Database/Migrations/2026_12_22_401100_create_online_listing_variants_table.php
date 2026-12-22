<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.11, M15.05 What a listing sells: each size, colour or weight is a
 * stock product of its own (items, M09), sold in one of its units. Minimum
 * order, steps and wholesale prices are per row. price_paisa is the
 * seller's own online price; empty = the product's price (M12.06), which
 * price_now_paisa copies for the lists. Added by hand (batch 12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_listing_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('label', 60)->nullable();
            $table->bigInteger('price_paisa')->nullable();
            $table->decimal('min_order', 14, 3)->default(1);
            $table->decimal('order_step', 14, 3)->default(1);
            $table->decimal('max_order', 14, 3)->nullable();
            $table->bigInteger('price_now_paisa')->nullable();
            $table->boolean('in_stock')->default(false);
            $table->smallInteger('sort')->default(0);
            $table->timestamps();

            // One product in one unit is on one listing only, so its online stock is not shown twice.
            $table->unique(['item_id', 'unit_id']);
            $table->index(['online_listing_id', 'sort']);
        });

        Schema::create('online_listing_tiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('online_listing_variant_id')->constrained('online_listing_variants')->cascadeOnDelete();
            $table->decimal('min_qty', 14, 3);
            $table->bigInteger('price_paisa');
            $table->timestamps();

            $table->unique(['online_listing_variant_id', 'min_qty'], 'online_listing_tiers_qty_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE online_listing_variants ADD CONSTRAINT online_listing_variants_numbers_check CHECK (min_order > 0 AND order_step > 0 AND (max_order IS NULL OR max_order >= min_order) AND (price_paisa IS NULL OR price_paisa > 0))');
            DB::statement('ALTER TABLE online_listing_tiers ADD CONSTRAINT online_listing_tiers_numbers_check CHECK (min_qty > 0 AND price_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('online_listing_tiers');
        Schema::dropIfExists('online_listing_variants');
    }
};
