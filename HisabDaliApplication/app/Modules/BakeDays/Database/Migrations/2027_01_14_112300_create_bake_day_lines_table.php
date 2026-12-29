<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.02 The end of the day: what the ordinary stock paper (SA) of a good does
 * not say: why it was thrown away, and which form wrote it. Quantity and value
 * are read from the paper. Added by hand (batch 40).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_day_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('stock_entry_id')->unique()->constrained('stock_entries')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->date('day');
            $table->string('way', 10);
            $table->string('reason', 10)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'item_id']);
            $table->index(['business_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bake_day_lines ADD CONSTRAINT bake_day_lines_way_check CHECK (way IN ('waste', 'count'))");
            DB::statement("ALTER TABLE bake_day_lines ADD CONSTRAINT bake_day_lines_reason_check CHECK (reason IS NULL OR reason IN ('stale', 'burnt', 'broken', 'dropped', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_day_lines');
    }
};
