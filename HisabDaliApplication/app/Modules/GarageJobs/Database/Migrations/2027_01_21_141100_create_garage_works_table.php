<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M84.02 Usual work of a garage, to pick labour from (batch 47). Started from the generator (crud/garage_works.php). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 80);
            // The name in small letters and single spaces: one of a kind.
            $table->string('name_key', 80);
            // His own price; null = by the job.
            $table->bigInteger('price_paisa')->nullable();
            // List of kinds of vehicle; [] = all.
            $table->jsonb('kinds');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_works');
    }
};
