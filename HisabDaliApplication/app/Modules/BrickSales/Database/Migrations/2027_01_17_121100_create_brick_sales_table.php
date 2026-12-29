<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M72.04 A truck with bricks (batch 43): one row beside one ordinary sale
 * (M12). Bricks, sums and the buyer stand on the voucher; here only the truck,
 * its driver and the place in words, encrypted. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brick_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->text('truck')->nullable();
            // A name in words, never a mobile.
            $table->text('driver')->nullable();
            $table->text('place')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brick_sales');
    }
};
