<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M19.01 Which kind of goods a shop category is; a sub-category without a row is as its parent, a category without one is normal. Added by hand (batch 14). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_class_categories', function (Blueprint $table) {
            $table->foreignUuid('category_id')->primary()->constrained('product_categories')->cascadeOnDelete();
            $table->foreignUuid('delivery_class_id')->constrained('delivery_classes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_class_categories');
    }
};
