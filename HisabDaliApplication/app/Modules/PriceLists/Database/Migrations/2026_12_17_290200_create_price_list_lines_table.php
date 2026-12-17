<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.06 The rates of a price list: one item in one unit at a rate in
 * paisa per that unit (৳120.00 a কেজি = 12000). A rate in another unit of
 * the item is worked out by PriceBook from the item's unit factors
 * (ItemUnits). Written by hand (batch 9); saved only by
 * App\Modules\PriceLists\Support\PriceLists::saveLines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            $table->bigInteger('rate_paisa');
            $table->timestamps();

            $table->unique(['price_list_id', 'item_id', 'unit_id']);
            $table->index(['business_id', 'item_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_list_lines ADD CONSTRAINT price_list_lines_rate_check CHECK (rate_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_lines');
    }
};
