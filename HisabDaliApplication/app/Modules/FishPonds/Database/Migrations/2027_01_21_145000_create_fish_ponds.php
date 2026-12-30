<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.01 What only a fish farm knows of a pond (batch 47): what it is used
 * for and what it is (pond, gher, canal, tank). Name, size, depth and state
 * are the asset's; the pond itself is a livestock_unit of the form pond.
 * Added by hand, on the pattern of poultry_flocks; written by
 * App\Modules\FishPonds\Support\Ponds only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_ponds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->unique()->constrained('livestock_units')->cascadeOnDelete();
            // grow (চাষ), nursery, brood or tank (of a hatchery).
            $table->string('use', 10)->default('grow');
            // pond, gher, canal or tank.
            $table->string('kind', 10)->default('pond');
            // The size as he typed it; in শতাংশ it is on the asset.
            $table->decimal('size', 12, 4)->nullable();
            $table->string('size_unit', 20)->nullable();
            // Where its water comes from, in words.
            $table->string('water', 100)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'use']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fish_ponds ADD CONSTRAINT fish_ponds_check CHECK (\"use\" IN ('grow', 'nursery', 'brood', 'tank') AND kind IN ('pond', 'gher', 'canal', 'tank') AND (size IS NULL OR size > 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fish_ponds');
    }
};
