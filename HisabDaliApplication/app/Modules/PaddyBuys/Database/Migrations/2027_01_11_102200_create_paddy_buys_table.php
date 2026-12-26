<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61.01 What was weighed when paddy was bought: sacks, weight, what was taken
 * off for wet and dirt. The money, the dues and the stock are those of the
 * common purchase (voucher_id). Added by hand (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paddy_buys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->unsignedInteger('sacks')->nullable();
            // Kilos: on the scale, and taken off for wet or dirt; the rest is what was paid for and stands in the store.
            $table->decimal('gross_kg', 14, 3);
            $table->decimal('off_kg', 14, 3)->default(0);
            // Kilos taken off each maund, when it was said that way; and how many kilos a maund was that day.
            $table->decimal('off_per_maund', 8, 3)->nullable();
            $table->decimal('maund_kg', 8, 3);
            $table->unsignedBigInteger('maund_price_paisa');
            $table->decimal('moisture', 4, 1)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE paddy_buys ADD CONSTRAINT paddy_buys_off_check CHECK (off_kg >= 0 AND off_kg < gross_kg)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('paddy_buys');
    }
};
