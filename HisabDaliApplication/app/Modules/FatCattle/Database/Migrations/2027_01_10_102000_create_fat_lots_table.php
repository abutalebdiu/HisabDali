<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M59.01 Lots of cattle that are fattened together. Generated with hisab:crud, changed by hand (batch 36). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fat_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->date('starts_on');
            // The day he means to sell; typed by him, never proposed (Eid follows the moon).
            $table->date('sell_on')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fat_lots');
    }
};
