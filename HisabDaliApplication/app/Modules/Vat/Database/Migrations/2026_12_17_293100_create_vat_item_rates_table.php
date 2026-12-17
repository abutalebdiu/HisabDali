<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13.18 Which VAT rate an item or service takes (item → rate). An item
 * with no row takes the business's default rate (VatSettings::own()
 * default_rate_id). One row per item. Written by hand (set from the VAT
 * items page, not a CRUD). Primary key is a UUID (SRS Part 1 D-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_item_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            // A rate in use cannot be deleted (the delete is refused with a message).
            $table->foreignUuid('vat_rate_id')->constrained('vat_rates')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['business_id', 'item_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_item_rates');
    }
};
