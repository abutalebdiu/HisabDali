<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M14.01 The outlet each person used last at the POS counter, per
 * business, so /panel/pos opens there next time (on any device). Written
 * by hand (batch 9); kept by PosOutlets::remember.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_last_outlets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('pos_outlet_id')->constrained('pos_outlets')->cascadeOnDelete();
            $table->string('price_kind', 20)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_last_outlets');
    }
};
