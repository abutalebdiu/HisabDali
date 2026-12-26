<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M58.01 What a dairy farm knows of a cow beside the animal itself
 * (livestock_units, M30.02): is she in milk or dry and since when, how often
 * she calved before HisabDali, the father in words, and more pictures. Written
 * only by DairyCows\Support\{Cows, CowPhotos}. Added by hand (batch 35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dairy_cows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->unique()->constrained('livestock_units')->cascadeOnDelete();
            // milking and dry are said by the farmer (or a calving); heifer, calf and bull only when he wants another word than the age gives.
            $table->string('stage', 8)->nullable();
            // Days may be unknown for a cow that was there before.
            $table->date('in_milk_since')->nullable();
            $table->date('dry_since')->nullable();
            $table->unsignedSmallInteger('calvings_before')->default(0);
            // The bull or the straw, in words.
            $table->string('father', 120)->nullable();
            $table->decimal('birth_kg', 6, 2)->nullable();
            // Of a calf born here: how its mother stood before that day, so that a wrong calving can be taken back.
            $table->jsonb('mother_before')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'stage']);
        });

        // The cover is the picture of the animal itself (livestock_units.photo_path); these are the others.
        Schema::create('dairy_cow_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units')->cascadeOnDelete();
            $table->string('path', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['livestock_unit_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dairy_cow_photos');
        Schema::dropIfExists('dairy_cows');
    }
};
