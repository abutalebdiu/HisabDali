<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M14.04 Which staff may sell at which outlet. The owner may sell at every
 * outlet. An outlet with nobody on this list is open to everyone who may
 * use the POS (PosSettings open_when_no_staff). Written by hand (batch 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_outlet_staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('pos_outlet_id')->constrained('pos_outlets')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pos_outlet_id', 'user_id']);
            $table->index(['business_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_outlet_staff');
    }
};
