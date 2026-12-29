<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.04 One stop of the round (batch 40): which outlet, which day, and the
 * papers it made. Goods, quantities and sums stand on those papers only, so a
 * paper that is taken back elsewhere is right here at once. Written by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_supplies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bake_outlet_id')->constrained('bake_outlets')->cascadeOnDelete();
            $table->date('day');
            $table->string('note', 200)->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->string('undone_word', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['bake_outlet_id', 'day']);
        });

        Schema::create('bake_supply_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bake_supply_id')->constrained('bake_supplies')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('stock_entry_id')->nullable()->unique()->constrained('stock_entries')->cascadeOnDelete();
            $table->index('bake_supply_id');
            $table->index(['business_id', 'kind']);
        });

        // "What I got today" from many shops at once: a form sent twice is one.
        Schema::create('bake_takings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // sale and return: a shop; out and home: goods to and from an own outlet; waste: what came back and was thrown away.
            DB::statement("ALTER TABLE bake_supply_papers ADD CONSTRAINT bake_supply_papers_kind_check CHECK ((kind IN ('sale', 'return') AND voucher_id IS NOT NULL AND stock_entry_id IS NULL) OR (kind IN ('out', 'home', 'waste') AND stock_entry_id IS NOT NULL AND voucher_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_takings');
        Schema::dropIfExists('bake_supply_papers');
        Schema::dropIfExists('bake_supplies');
    }
};
