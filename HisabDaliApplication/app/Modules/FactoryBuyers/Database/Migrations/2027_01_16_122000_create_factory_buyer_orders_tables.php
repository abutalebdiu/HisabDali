<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M70.05 Orders of buyers of a small factory (batch 42). The order itself is an
 * ordinary sales order (quotations, M12.07) with its buyer, goods, prices,
 * advances and bills; here is only what the factory adds, the presses that made
 * papers, and which production orders were given for which line. What was
 * delivered, made, paid and is left is never kept here. Started from "php
 * artisan hisab:crud factory_buyer_orders", then hand-edited: the place and who
 * took the goods are encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factory_buyer_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->unique()->constrained('quotations')->cascadeOnDelete();
            // The number on the buyer's own paper, in his words.
            $table->string('buyer_number', 60)->nullable();
            $table->date('needed_on');
            $table->text('place')->nullable();
            $table->string('packing', 200)->nullable();
            // Who agreed to the discount: its limit counts for them, not for who writes the bill.
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            // Called off after a part was delivered: the rest leaves the lists of work.
            $table->date('ended_on')->nullable();
            $table->string('ended_word', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'needed_on']);
        });

        // Which press made which paper: a form sent twice does it once. A delivery has who took it.
        Schema::create('factory_buyer_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('buyer_order_id')->constrained('factory_buyer_orders')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->uuid('form_key');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->text('took_by')->nullable();
            $table->text('vehicle')->nullable();
            // More than was ordered: why, and how much by order line; taken off the order again with the delivery.
            $table->string('more_word', 200)->nullable();
            $table->jsonb('more')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('buyer_order_id');
            $table->index('voucher_id');
        });

        Schema::create('factory_buyer_makes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('buyer_order_id')->constrained('factory_buyer_orders')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('quotation_lines')->cascadeOnDelete();
            $table->foreignUuid('order_id')->unique()->constrained('factory_orders')->cascadeOnDelete();
            $table->timestamps();
            $table->index('buyer_order_id');
            $table->index('line_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_buyer_makes');
        Schema::dropIfExists('factory_buyer_moves');
        Schema::dropIfExists('factory_buyer_orders');
    }
};
