<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13.18 The BIN (VAT registration number) of a buyer or supplier, for the
 * tax invoice (Mushak 6.3) and the purchase and sales registers (Mushak
 * 6.1, 6.2). Kept in the VAT module so the Parties table stays as it is.
 * One row per party. Written by hand. Primary key is a UUID (SRS Part 1 D-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_party_bins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // Digits only (dashes typed on the form are dropped).
            $table->string('bin', 20);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['business_id', 'party_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_party_bins');
    }
};
