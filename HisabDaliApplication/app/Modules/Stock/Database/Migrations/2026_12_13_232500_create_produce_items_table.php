<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which of a business's items are produce (ফসল), and of which crop or
 * variety of the platform catalogue (M04.01).
 *
 * Stand-in: the SRS gives items the types crop and crop_variety (Part 1
 * §5, items.item_type); the Items module (BN-11) has goods, input and
 * service only, and crops live in their own tables (BN-15). This link
 * marks an item as produce, so its stock account is 1210 (BR-M13.07-03)
 * and a harvest knows its main crop from its by-products (BR-M08.01-03),
 * without changing the items table. When items get the crop types, the
 * link becomes items.item_type + items.crop_id and this table goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produce_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            // Both empty for a by-product such as খড় (straw).
            $table->foreignUuid('crop_id')->nullable()->constrained('crops')->restrictOnDelete();
            $table->foreignUuid('crop_variety_id')->nullable()->constrained('crop_varieties')->restrictOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'crop_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produce_items');
    }
};
