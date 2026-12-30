<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M82.03 What food took out of the stock: one row for a sale or for food
 * thrown away, and its materials: taken (with the voucher), or waiting because
 * the stock did not have them. Added by hand (batch 46).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 6)->default('sale');
            $table->foreignUuid('sale_voucher_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key')->nullable();
            $table->date('day');
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            $table->string('note', 160)->nullable();
            $table->string('state', 7)->default('stands');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('rest_use_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('use_id')->constrained('rest_uses')->cascadeOnDelete();
            // The material; for a recipe that could not be read, the dish itself.
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('qty_base', 16, 3)->default(0);
            // What the recipe says to a millionth: 0.4 gram of a plate is no whole gram.
            $table->decimal('qty_exact', 19, 6)->default(0);
            $table->string('state', 6)->default('wait');
            // stock, lot, books (the day is closed), recipe
            $table->string('why', 10)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->bigInteger('cost_paisa')->default(0);
            $table->index('use_id');
            $table->index('voucher_id');
        });

        // The crumbs of rounding by material, in millionths of its unit: they go into the next use, so that a thousand plates take what a thousand plates need.
        Schema::create('rest_use_crumbs', function (Blueprint $table) {
            $table->foreignUuid('item_id')->primary()->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('micro')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rest_uses ADD CONSTRAINT rest_uses_kind_check CHECK (kind IN ('sale', 'waste'))");
            DB::statement("ALTER TABLE rest_uses ADD CONSTRAINT rest_uses_state_check CHECK (state IN ('stands', 'undone'))");
            DB::statement("ALTER TABLE rest_use_lines ADD CONSTRAINT rest_use_lines_state_check CHECK (state IN ('wait', 'taken', 'off', 'undone'))");
            DB::statement("CREATE INDEX rest_use_lines_waiting ON rest_use_lines (business_id, item_id) WHERE state = 'wait'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_use_crumbs');
        Schema::dropIfExists('rest_use_lines');
        Schema::dropIfExists('rest_uses');
    }
};
