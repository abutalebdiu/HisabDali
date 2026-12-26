<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M62.02 What a tailor sews, and the measurements of customers (batch 37).
 *
 * A measurement is about a person's body: the figures are encrypted
 * (cast encrypted:array) and are read only through
 * App\Modules\TailorMeasures\Support\Measures. They go with the customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_garments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Key of the starting list (config hisabdali.tailoring.garments); null = written by the shop.
            $table->string('key', 40)->nullable();
            $table->string('name_bn', 60);
            $table->string('name_en', 60)->nullable();
            // Places to measure: list of {key, bn, en}.
            $table->jsonb('fields');
            // What the customer pays for sewing one; null = not set yet.
            $table->bigInteger('wage_paisa')->nullable();
            $table->unsignedSmallInteger('days')->default(7);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            // The row of the product list (type service) the sewing is billed with; made at the first bill.
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'key']);
            $table->index(['business_id', 'active', 'sort']);
        });

        Schema::create('tailor_measures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // For whom, in words ("ছেলে"); empty = the customer.
            $table->string('for_whom', 60)->default('');
            $table->foreignUuid('garment_id')->constrained('tailor_garments')->cascadeOnDelete();
            // Encrypted: the figures in quarters of an inch and how it should sit.
            $table->text('figures');
            // A day in Dhaka.
            $table->date('measured_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'party_id', 'for_whom', 'garment_id']);
            $table->index('party_id');
            $table->index('garment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tailor_garments ADD CONSTRAINT tailor_garments_check CHECK ((wage_paisa IS NULL OR wage_paisa >= 0) AND days BETWEEN 0 AND 365)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_measures');
        Schema::dropIfExists('tailor_garments');
    }
};
