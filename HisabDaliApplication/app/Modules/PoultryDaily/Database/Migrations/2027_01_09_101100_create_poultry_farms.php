<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M57.02 What a poultry farm says once for its daily sheet: how many kg are
 * in a bag, and whether the app reminds in the evening. Added by hand
 * (batch 35); written by App\Modules\PoultryDaily\Support\FarmChoices only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poultry_farms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('bag_kg', 7, 3)->nullable();
            $table->boolean('notice')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE poultry_farms ADD CONSTRAINT poultry_farms_check CHECK (bag_kg IS NULL OR bag_kg > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poultry_farms');
    }
};
