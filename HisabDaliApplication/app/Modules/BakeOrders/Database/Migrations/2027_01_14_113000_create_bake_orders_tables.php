<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.03 Orders for events at a bakery (batch 40). The order itself is an
 * ordinary sales order (quotations, M12.07) with its customer, goods, prices,
 * advances and bills; here is only what the event adds. What was handed over,
 * paid and is left is never kept here. Started from "php artisan hisab:crud
 * bake_orders", then hand-edited: place and words on the cake are encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->unique()->constrained('quotations')->cascadeOnDelete();
            $table->string('occasion', 20);
            $table->date('needed_on');
            $table->time('needed_at')->nullable();
            $table->string('given_how', 20)->default('fetch');
            $table->text('place')->nullable();
            $table->text('cake_words')->nullable();
            $table->string('packing', 200)->nullable();
            // Who agreed to the discount: its limit counts for them, not for who writes the bill.
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            // Called off after a part was handed over: the rest leaves the lists of work.
            $table->date('ended_on')->nullable();
            $table->string('ended_word', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'needed_on']);
        });

        // Which press made which papers: a form sent twice does it once.
        Schema::create('bake_order_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bake_order_id')->constrained('bake_orders')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->uuid('form_key');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('bake_order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bake_orders ADD CONSTRAINT bake_orders_occasion_check CHECK (occasion IN ('wedding', 'holud', 'birthday', 'milad', 'office', 'other'))");
            DB::statement("ALTER TABLE bake_orders ADD CONSTRAINT bake_orders_given_how_check CHECK (given_how IN ('fetch', 'take'))");
            DB::statement("ALTER TABLE bake_order_moves ADD CONSTRAINT bake_order_moves_kind_check CHECK (kind IN ('hand', 'money', 'off'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_order_moves');
        Schema::dropIfExists('bake_orders');
    }
};
