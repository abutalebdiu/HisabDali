<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.02 Garments, kinds of work and prices of a laundry (batch 27).
 *
 * A kind of work stands on an Item of type service (item_id), so the bill
 * (POS), VAT and reports know it; name and "in use" are written here and
 * passed on to the item. A price is for one garment and one kind of work, or
 * for a kilo: then there is no garment. No row = not offered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_garments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Key of the sample it came from (config hisabdali.laundry.garments); null = written by the laundry.
            $table->string('key', 40)->nullable();
            $table->string('name_bn', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('icon', 20)->nullable();
            // A suit is two pieces: two tags.
            $table->unsignedSmallInteger('pieces')->default(1);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'key']);
            $table->index(['business_id', 'active', 'sort']);
        });

        Schema::create('laundry_works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            $table->string('key', 40)->nullable();
            $table->string('name_bn', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('unit', 5)->default('piece'); // piece, kg
            // Days it usually takes; the day an order is ready is proposed from it.
            $table->unsignedSmallInteger('days')->default(2);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'key']);
            $table->index(['business_id', 'active', 'sort']);
        });

        Schema::create('laundry_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('garment_id')->nullable()->constrained('laundry_garments')->cascadeOnDelete();
            $table->foreignUuid('work_id')->constrained('laundry_works')->cascadeOnDelete();
            $table->bigInteger('price_paisa');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['work_id', 'garment_id']);
            $table->index(['business_id', 'active']);
            $table->index('garment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_works ADD CONSTRAINT laundry_works_unit_check CHECK (unit IN ('piece', 'kg') AND days BETWEEN 0 AND 365)");
            DB::statement('ALTER TABLE laundry_garments ADD CONSTRAINT laundry_garments_pieces_check CHECK (pieces BETWEEN 1 AND 20)');
            DB::statement('ALTER TABLE laundry_prices ADD CONSTRAINT laundry_prices_price_check CHECK (price_paisa >= 0)');
            // One price a kilo for a kind of work.
            DB::statement('CREATE UNIQUE INDEX laundry_prices_kilo_unique ON laundry_prices (work_id) WHERE garment_id IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_prices');
        Schema::dropIfExists('laundry_works');
        Schema::dropIfExists('laundry_garments');
    }
};
