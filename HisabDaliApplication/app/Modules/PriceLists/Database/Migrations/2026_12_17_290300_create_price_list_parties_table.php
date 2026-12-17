<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M12.06 Customers given a price list: the customers of one list are that
 * list's "customer group". A customer may be on more than one list (for
 * example a dealer list and a special list for a few items); PriceBook
 * takes the most specific kind first (PriceListSettings party_kind_order).
 * Written by hand (batch 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_parties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['price_list_id', 'party_id']);
            $table->index(['business_id', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_parties');
    }
};
