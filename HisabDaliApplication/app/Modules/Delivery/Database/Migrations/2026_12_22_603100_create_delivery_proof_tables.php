<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M19.02, M19.03 The buyer's code and how an order was finished, every time
 * the buyer was not there, and when goods are fetched from the shop.
 * Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->cascadeOnDelete();
            // Encrypted; emptied when the order is finished.
            $table->text('code')->nullable();
            $table->unsignedSmallInteger('wrong_tries')->default(0);
            $table->timestamp('made_at');
            // code = the buyer said it, why = the seller gave a reason instead, none = nobody asked.
            $table->string('proof', 10)->nullable();
            $table->string('why', 300)->nullable();
            $table->timestamp('proved_at')->nullable();
            $table->foreignUuid('proved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['proof', 'proved_at']);
        });

        Schema::create('delivery_tries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('try_no');
            $table->string('reason', 20);
            $table->string('note', 300)->nullable();
            // The day the seller comes again; null after the last one.
            $table->date('next_on')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tried_at');

            $table->unique(['seller_order_id', 'try_no']);
            $table->index(['business_id', 'next_on']);
        });

        Schema::create('pickup_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->cascadeOnDelete();
            // The day the buyer said they come.
            $table->date('comes_on')->nullable();
            $table->unsignedSmallInteger('longer_days')->nullable();
            $table->timestamp('longer_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE delivery_codes ADD CONSTRAINT delivery_codes_proof_check CHECK (proof IS NULL OR proof IN ('code', 'why', 'none'))");
            DB::statement("ALTER TABLE delivery_tries ADD CONSTRAINT delivery_tries_reason_check CHECK (reason IN ('away', 'no_answer', 'later', 'address', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_plans');
        Schema::dropIfExists('delivery_tries');
        Schema::dropIfExists('delivery_codes');
    }
};
