<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.01 Goods of a bakery: what is made and what is needed for it. Generated
 * by "php artisan hisab:crud bake_goods", then hand-edited (batch 40): the
 * item of M09, once. Stock, unit and prices stay in M09.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_goods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The business this record belongs to (SRS M02.04: one business never sees another's data).
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            $table->string('kind', 10)->default('made');
            // Days a made good keeps, as the shop says; 0 is "today only", null is not said.
            $table->unsignedSmallInteger('shelf_days')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'kind']);
        });

        // Same list as the form's rule (Rule::in), kept in the database as well.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bake_goods ADD CONSTRAINT bake_goods_kind_check CHECK (kind IN ('made', 'raw', 'pack'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_goods');
    }
};
