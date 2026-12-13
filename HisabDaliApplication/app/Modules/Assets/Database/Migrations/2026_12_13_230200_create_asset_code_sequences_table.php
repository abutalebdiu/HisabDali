<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M33.01 The last code number of each business and code prefix
 * (BR-M33.01-01): the server takes the next number under a row lock, so two
 * plots arriving at once get PL-004 and PL-005, and a deleted asset's code
 * is never given again. Written by hand (no hisab:crud page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_code_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 10);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'prefix']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_code_sequences');
    }
};
